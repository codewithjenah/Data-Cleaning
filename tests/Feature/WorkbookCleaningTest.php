<?php

namespace Tests\Feature;

use App\Models\AdminAuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class WorkbookCleaningTest extends TestCase
{
    use RefreshDatabase;

    public function test_workbooks_page_is_available_at_its_upload_path(): void
    {
        $this->authenticateReviewer();

        $this->get('/workbooks')
            ->assertOk()
            ->assertSee('Student Masterlist')
            ->assertSee('Upload your masterlist')
            ->assertSee('Only the active worksheet is validated')
            ->assertSee(route('profile.avatar.update'), false)
            ->assertSee(route('logout'), false)
            ->assertSee('data-account-menu', false)
            ->assertSee('data-avatar-upload', false)
            ->assertDontSee('CHEDRO III · Staff profile')
            ->assertDontSee('Profile settings')
            ->assertDontSee('Private review workspace')
            ->assertSee('Sign out');
    }

    public function test_current_workbook_state_is_not_resaved_during_dashboard_navigation(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-130', '000000000130', '09123456130', 'student130@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $savedState = Storage::disk('local')->get($statePath);
        $state = json_decode($savedState, true);

        $this->assertSame(4, $state['validation_version']);

        $this->get(route('workbooks.index'))->assertOk();

        $this->assertSame($savedState, Storage::disk('local')->get($statePath));
    }

    public function test_export_page_migrates_legacy_validation_state_once(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-131', '000000000131', '09123456131', 'student131@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $yearLevelColumn = $state['field_columns']['year_level'];
        $state['records'][0]['values'][$yearLevelColumn] = '4TH YR';
        $state['validation_version'] = 2;
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.export', ['jobId' => $jobId]))
            ->assertOk()
            ->assertSee('Ready to export');

        $migratedState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame(4, $migratedState['validation_version']);
        $this->assertSame('4', $migratedState['records'][0]['values'][$yearLevelColumn]);
        $this->assertCount(1, array_filter(
            $migratedState['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Year Level'
                && $entry['original_value'] === '4TH YR'
                && $entry['updated_value'] === '4',
        ));
    }

    public function test_audit_and_export_pages_show_the_active_workbook_history(): void
    {
        $reviewer = User::factory()->create();
        $this->actingAs($reviewer);
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-130', '000000000130', '09123456130', 'student130@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->get(route('workbooks.audit', ['jobId' => $jobId]))
            ->assertForbidden();

        $this->get(route('workbooks.export', ['jobId' => $jobId]))
            ->assertOk()
            ->assertSee('Ready to export')
            ->assertSee('No cleaned workbook has been downloaded for this session yet.');

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');

        $this->get(route('workbooks.export', ['jobId' => $jobId]))
            ->assertOk()
            ->assertSee('Download history')
            ->assertSee('student-list-FINAL-CLEANED-MASTERLIST.xlsx')
            ->assertSee('Downloaded');

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $contactAuditEntry = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Contact Number',
        ))[0];
        $this->assertSame($reviewer->name, $contactAuditEntry['user']);
        $this->assertSame($reviewer->name, $state['export_history'][0]['user']);
    }

    public function test_audit_and_export_timestamps_are_displayed_in_philippine_time(): void
    {
        $this->authenticateAdministrator();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-130', '000000000130', '09123456130', 'student130@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $auditTimestamp = '2026-12-15 10:32:00';
        $exportTimestamp = '2026-12-15T02:32:00+00:00';
        $event = AdminAuditEvent::query()->where('workbook_id', $jobId)->firstOrFail();
        $event->created_at = $auditTimestamp;
        $event->save();
        $state['export_history'][] = [
            'file_name' => 'cleaned-masterlist.xlsx',
            'downloaded_at' => $exportTimestamp,
            'user' => 'Reviewer',
        ];
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $this->get(route('admin.audit', ['workbook' => $jobId]))
            ->assertOk()
            ->assertSee('Back to Dashboard')
            ->assertDontSee('Back to admin dashboard')
            ->assertSee('Dec 15, 2026 · 10:32 AM')
            ->assertSee('datetime="2026-12-15T10:32:00+08:00"', false);

        $this->get(route('workbooks.export', ['jobId' => $jobId]))
            ->assertOk()
            ->assertSee('Dec 15, 2026 · 10:32 AM')
            ->assertSee('datetime="'.$exportTimestamp.'"', false);
    }

    public function test_audit_entries_are_paginated_with_newest_entries_first(): void
    {
        $administrator = $this->authenticateAdministrator();
        Storage::fake('local');
        $workbookId = 'c0ffee00-0000-4000-8000-000000000001';
        $this->travelTo('2026-12-15 00:00:00');

        for ($entryNumber = 1; $entryNumber <= 55; $entryNumber++) {
            $event = AdminAuditEvent::query()->create([
                'actor_user_id' => $administrator->getKey(),
                'actor_name' => $administrator->name,
                'workbook_id' => $workbookId,
                'action' => sprintf('Audit event %03d', $entryNumber),
                'field_name' => 'Test field',
                'change_count' => 1,
            ]);
            $event->created_at = now()->addSeconds($entryNumber);
            $event->save();
        }

        $firstPage = $this->get(route('admin.audit', ['workbook' => $workbookId]))
            ->assertOk()
            ->assertSee('Audit event 055')
            ->assertSee('Audit event 046')
            ->assertSee('Next →')
            ->assertDontSee('Older →');

        preg_match_all(
            '/<tr[^>]*data-admin-audit-entry[^>]*>.*?<\/tr>/s',
            $firstPage->getContent(),
            $firstPageRows,
        );
        $this->assertCount(10, $firstPageRows[0]);
        $this->assertStringContainsString('Audit event 055', $firstPageRows[0][0]);
        $this->assertStringContainsString('Audit event 046', $firstPageRows[0][9]);

        $secondPage = $this->get(route('admin.audit', ['workbook' => $workbookId, 'page' => 2]))
            ->assertOk()
            ->assertSee('Audit event 045')
            ->assertSee('Page 2 of 6')
            ->assertSee('← Previous')
            ->assertSee('Next →');
        preg_match_all(
            '/<tr[^>]*data-admin-audit-entry[^>]*>.*?<\/tr>/s',
            $secondPage->getContent(),
            $secondPageRows,
        );
        $this->assertCount(10, $secondPageRows[0]);
        $this->assertStringContainsString('Audit event 045', $secondPageRows[0][0]);
        $this->assertStringContainsString('Audit event 036', $secondPageRows[0][9]);
    }

    public function test_audit_page_shows_empty_state_when_no_changes_are_recorded(): void
    {
        $this->authenticateAdministrator();
        Storage::fake('local');

        $this->get(route('admin.audit'))
            ->assertOk()
            ->assertSee('No system activity is recorded yet.');
    }

    public function test_audit_and_export_pages_require_authentication(): void
    {
        $jobId = '00000000-0000-4000-8000-000000000001';

        $this->get(route('workbooks.audit', ['jobId' => $jobId]))
            ->assertRedirect(route('login'));
        $this->get(route('admin.audit'))
            ->assertRedirect(route('login'));
        $this->get(route('workbooks.export', ['jobId' => $jobId]))
            ->assertRedirect(route('login'));
        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId]))
            ->assertRedirect(route('login'));
    }

    public function test_dashboard_search_and_record_navigation_filter_the_active_workbook(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $secondRecord = $this->validRecord('S-132', '000000000132', '09123456132', 'student132@example.com');
        $secondRecord[6] = '7';
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-131', '000000000131', '09123456131', 'student131@example.com'),
                $secondRecord,
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index', ['q' => 'S-131']))
            ->assertOk()
            ->assertSee('Excel row 2')
            ->assertSee('S-131')
            ->assertDontSee('S-132')
            ->assertSee('Showing 1–1 of 1');

        $this->get(route('workbooks.index', ['record' => 0]))
            ->assertOk()
            ->assertSee('Record 1 of 2')
            ->assertSee('Back to Results')
            ->assertSee('Excel row 2')
            ->assertSee('S-131')
            ->assertDontSee('S-132');

        $this->get(route('workbooks.index', ['filter' => 'needs_review', 'issue' => 'invalid_format']))
            ->assertOk()
            ->assertSee('Showing 1–1 of 1 flagged records')
            ->assertSee('Excel row 3')
            ->assertSee('S-132')
            ->assertDontSee('S-131');
    }

    public function test_next_unresolved_record_skips_passed_rows_and_wraps_around(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $firstRecord = $this->validRecord('S-133', '000000000133', '09123456133', 'student133@example.com');
        $firstRecord[6] = '7';
        $lastRecord = $this->validRecord('S-135', '000000000135', '09123456135', 'student135@example.com');
        $lastRecord[6] = '8';
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $firstRecord,
                $this->validRecord('S-134', '000000000134', '09123456134', 'student134@example.com'),
                $lastRecord,
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Show only flagged (2)')
            ->assertDontSee('Review next flagged record');
        $this->get(route('workbooks.index', ['record' => 0]))
            ->assertOk()
            ->assertDontSee('Review next flagged record');

        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId]))
            ->assertRedirect(route('workbooks.index', ['record' => 0]));
        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId, 'current' => 0]))
            ->assertRedirect(route('workbooks.index', ['record' => 2]));
        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId, 'current' => 2]))
            ->assertRedirect(route('workbooks.index', ['record' => 0]));
    }

    public function test_next_unresolved_record_returns_to_dashboard_after_the_last_issue_is_saved(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $record = $this->validRecord('S-136', '000000000136', '09123456136', 'student136@example.com');
        $record[6] = '7';
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $record,
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->postJson(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => [
                    'year_level' => '4',
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('summary.needs_review', 0);

        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId, 'current' => 0]))
            ->assertRedirect(route('workbooks.index'))
            ->assertSessionHas('status', 'All records are fully validated. You can continue to export.');
    }

    public function test_next_unresolved_record_keeps_the_only_flagged_record_open(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $record = $this->validRecord('S-137', '000000000137', '09123456137', 'student137@example.com');
        $record[6] = '7';
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $record,
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->get(route('workbooks.next-unresolved', ['jobId' => $jobId, 'current' => 0]))
            ->assertRedirect(route('workbooks.index', ['record' => 0]))
            ->assertSessionHas('status', 'This is the only unresolved record remaining. Resolve its issues to complete the review.');
    }

    public function test_back_to_upload_action_discards_the_current_workbook(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-090', '000000000090', '9123456790', 'ninety@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Back to upload')
            ->assertSee('data-confirm-title="Discard workbook?"', false)
            ->assertSee('data-confirm-action="Discard workbook"', false)
            ->assertSee('data-confirmation-dialog', false);

        $this->post(route('workbooks.reset'))
            ->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Upload your masterlist')
            ->assertDontSee('Record review');
        Storage::disk('local')->assertMissing("workbooks/{$jobId}/original.xlsx");
    }

    public function test_header_notes_do_not_hide_existing_required_columns(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $headers = $this->headers();
        $headers[5] = 'Sex (Male/Female)';
        $headers[6] = 'Year Level (1-6)';
        $headers[10] = 'HEI UUID (Official Registry)';
        $record = $this->validRecord('S-005', '000000000005', '09123456785', 'five@example.com');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([$headers, $record]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertSame(12, count($state['headers']));
        $this->assertSame(5, $state['field_columns']['sex']);
        $this->assertSame(6, $state['field_columns']['year_level']);
        $this->assertSame(11, $state['field_columns']['birthdate']);
        $this->assertArrayNotHasKey('hei_uuid', $state['field_columns']);
        $this->assertSame('MALE', $state['records'][0]['values'][5]);
        $this->assertSame('1', $state['records'][0]['values'][6]);
        $this->assertSame('12345678-1234-1234-1234-123456789abc', $state['records'][0]['values'][10]);
    }

    public function test_two_row_template_headers_map_birthdate_and_preserve_original_export_layout(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $parentHeaders = array_fill(0, 21, '');
        $parentHeaders[0] = 'SEQ';
        $parentHeaders[1] = 'STUDENT ID';
        $parentHeaders[2] = 'PhilSys ID Number';
        $parentHeaders[3] = 'LRN';
        $parentHeaders[4] = '4Ps ID';
        $parentHeaders[5] = "STUDENT'S NAME";
        $parentHeaders[9] = "STUDENT'S PROFILE";
        $parentHeaders[13] = 'PERMANENT ADDRESS';
        $parentHeaders[18] = 'CONTACT NUMBER';
        $parentHeaders[19] = 'EMAIL ADDRESS';
        $parentHeaders[20] = 'HEI UII';

        $subheaders = array_fill(0, 21, '');
        $subheaders[5] = 'LAST NAME';
        $subheaders[6] = 'GIVEN NAME';
        $subheaders[7] = 'EXT. NAME';
        $subheaders[8] = 'MIDDLE NAME';
        $subheaders[9] = 'SEX (Male or Female)';
        $subheaders[10] = 'BIRTHDATE (yyyy-mm-dd)';
        $subheaders[11] = 'COMPLETE PROGRAM NAME';
        $subheaders[12] = 'YEAR LEVEL (1,2,3,4,5)';
        $subheaders[13] = 'STREET & BARANGAY';
        $subheaders[14] = 'TOWN/CITY/MUNICIPALITY';
        $subheaders[15] = 'PROVINCE';
        $subheaders[16] = 'ZIPCODE';
        $subheaders[17] = 'DISABILITY';

        $record = array_fill(0, 21, '');
        $record[0] = '1';
        $record[1] = 'S-MULTI-001';
        $record[3] = '000000000101';
        $record[5] = 'ABACAN';
        $record[6] = 'ALEX';
        $record[9] = 'MALE';
        $record[10] = Date::PHPToExcel(new \DateTimeImmutable('2000-04-03'));
        $record[11] = 'Example Program';
        $record[12] = '1';
        $record[13] = '123 Example Street';
        $record[14] = 'Example City';
        $record[15] = 'Example Province';
        $record[16] = '4000';
        $record[18] = '09123456200';
        $record[19] = 'multirow@example.test';
        $record[20] = '12345678-1234-1234-1234-123456789abc';

        $spreadsheet = new Spreadsheet;
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->fromArray([$parentHeaders, $subheaders, $record], null, 'A1');
        $worksheet->setTitle('Masterlist');
        $worksheet->mergeCells('F1:I1');
        $worksheet->mergeCells('J1:M1');
        $worksheet->mergeCells('N1:R1');
        $worksheet->getStyle('K2')->getFill()->setFillType(Fill::FILL_SOLID);
        $worksheet->getStyle('K2')->getFill()->getStartColor()->setARGB('FFFF0000');
        $worksheet->getStyle('K3')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $worksheet->getColumnDimension('K')->setWidth(22);
        $worksheet->setAutoFilter('A2:U3');
        $spreadsheet->createSheet()->setTitle('Instructions');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeUpload($spreadsheet),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $birthdateColumn = $state['field_columns']['birthdate'];

        $this->assertSame(1, $state['source_header_row']);
        $this->assertSame(10, $birthdateColumn);
        $this->assertSame(9, $state['field_columns']['sex']);
        $this->assertSame(12, $state['field_columns']['year_level']);
        $this->assertSame(3, $state['records'][0]['source_row']);
        $this->assertSame('2000-04-03', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertNotContains('birthdate', array_column($state['records'][0]['issues'], 'field'));

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $exportSheet = $export->getSheet(0);
        $this->assertSame(2, $export->getSheetCount());
        $this->assertSame('Masterlist', $exportSheet->getTitle());
        $this->assertSame('BIRTHDATE (yyyy-mm-dd)', $exportSheet->getCell('K2')->getValue());
        $this->assertSame('2000-04-03', $exportSheet->getCell('K3')->getValue());
        $this->assertSame(22.0, $exportSheet->getColumnDimension('K')->getWidth());
        $this->assertSame('FFFF0000', $exportSheet->getStyle('K2')->getFill()->getStartColor()->getARGB());
        $this->assertContains('F1:I1', $exportSheet->getMergeCells());
        $this->assertSame('A2:U3', $exportSheet->getAutoFilter()->getRange());
        $export->disconnectWorksheets();
    }

    public function test_excel_birthdates_are_standardized_and_shown_in_iso_format(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $spreadsheet = new Spreadsheet;
        $headers = $this->headers();
        $headers[11] = 'Date of Birth';
        $record = $this->validRecord('S-006', '000000000006', '09123456786', 'six@example.com');
        $record[11] = Date::PHPToExcel(new \DateTimeImmutable('2000-04-03'));
        $spreadsheet->getActiveSheet()->fromArray([
            $headers,
            $record,
        ], null, 'A1');
        $spreadsheet->getActiveSheet()->getStyle('L2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeUpload($spreadsheet),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $birthdateColumn = $state['field_columns']['birthdate'];
        $birthdateAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate',
        ))[0];

        $this->assertSame('2000-04-03', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertSame('03/04/2000', $birthdateAudit['original_value']);
        $this->assertSame('2000-04-03', $birthdateAudit['updated_value']);
        $this->assertSame('Standardized Birthdate to YYYY-MM-DD.', $birthdateAudit['reason']);

        $this->get(route('workbooks.index', ['record' => 0]))
            ->assertOk()
            ->assertSee('Birthdate')
            ->assertSee('placeholder="YYYY-MM-DD"', false)
            ->assertSee('data-birthdate-picker', false)
            ->assertSee('Choose a birthdate from the calendar')
            ->assertSee('value="2000-04-03"', false);

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $this->assertSame('2000-04-03', $export->getSheet(0)->getCell('L2')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_unpadded_slash_birthdates_are_standardized_when_saved(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-006', '000000000006', '09123456786', 'six@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => ['birthdate' => '2008/1/1'],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $birthdateColumn = $state['field_columns']['birthdate'];
        $normalizationAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate'
                && $entry['original_value'] === '2008/1/1'
                && $entry['updated_value'] === '2008-01-01',
        ))[0];

        $this->assertSame('2008-01-01', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertNotContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
        $this->assertSame('Standardized Birthdate to YYYY-MM-DD.', $normalizationAudit['reason']);

        $this->get(route('workbooks.index', ['record' => 0]))
            ->assertOk()
            ->assertSee('value="2008-01-01"', false);
    }

    public function test_autosave_returns_normalized_values_and_persists_the_review(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-006', '000000000006', '09123456786', 'six@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->postJson(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => [
                    'birthdate' => '2006-01-6',
                    'year_level' => '4TH YR',
                    'email' => 'ibañezgelo31@gmail.com',
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('records.0.values.birthdate', '2006-01-06')
            ->assertJsonPath('records.0.values.year_level', '4')
            ->assertJsonPath('records.0.values.email', 'ibañezgelo31@gmail.com')
            ->assertJsonPath('records.0.status', 'FULLY VALIDATED')
            ->assertJsonPath('summary.needs_review', 0);

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $birthdateColumn = $state['field_columns']['birthdate'];
        $yearLevelColumn = $state['field_columns']['year_level'];
        $emailColumn = $state['field_columns']['email'];
        $birthdateAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate'
                && $entry['original_value'] === '2006-01-6'
                && $entry['updated_value'] === '2006-01-06',
        ))[0];
        $this->assertSame('2006-01-06', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertSame('4', $state['records'][0]['values'][$yearLevelColumn]);
        $this->assertSame('ibañezgelo31@gmail.com', $state['records'][0]['values'][$emailColumn]);
        $this->assertNotContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
        $this->assertSame('Standardized Birthdate to YYYY-MM-DD.', $birthdateAudit['reason']);
    }

    public function test_unpadded_hyphen_birthdates_are_standardized_when_saved(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-006', '000000000006', '09123456786', 'six@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => ['birthdate' => '2006-01-6'],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $birthdateColumn = $state['field_columns']['birthdate'];
        $normalizationAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate'
                && $entry['original_value'] === '2006-01-6'
                && $entry['updated_value'] === '2006-01-06',
        ))[0];

        $this->assertSame('2006-01-06', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertNotContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
        $this->assertSame('Standardized Birthdate to YYYY-MM-DD.', $normalizationAudit['reason']);
    }

    public function test_missing_invalid_and_ambiguous_birthdates_block_export_until_corrected(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $invalidBirthdate = $this->validRecord('S-007', '000000000007', '09123456787', 'seven@example.com');
        $invalidBirthdate[11] = '2023-02-29';
        $missingBirthdate = $this->validRecord('S-008', '000000000008', '09123456788', 'eight@example.com');
        $missingBirthdate[11] = '';
        $ambiguousBirthdate = $this->validRecord('S-009', '000000000009', '09123456789', 'nine@example.com');
        $ambiguousBirthdate[11] = '03/04/2000';

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $invalidBirthdate,
                $missingBirthdate,
                $ambiguousBirthdate,
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $birthdateColumn = $state['field_columns']['birthdate'];

        $this->assertContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
        $this->assertContains('birthdate', array_column($state['records'][1]['issues'], 'field'));
        $this->assertContains('birthdate', array_column($state['records'][2]['issues'], 'field'));
        $this->assertSame('2023-02-29', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertSame('03/04/2000', $state['records'][2]['values'][$birthdateColumn]);

        $this->get(route('workbooks.index', ['record' => 0]))
            ->assertOk()
            ->assertSee('Birthdate must be a valid calendar date in YYYY-MM-DD format.');

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertRedirect(route('workbooks.index'))
            ->assertSessionHasErrors();

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => ['birthdate' => '2000-02-29'],
                1 => ['birthdate' => '1999-12-31'],
                2 => ['birthdate' => '2000-04-03'],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $birthdateAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate'
                && $entry['student_id'] === 'S-007',
        ))[0];

        $this->assertSame('2000-02-29', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertSame([], $state['records'][0]['issues']);
        $this->assertSame('2023-02-29', $birthdateAudit['original_value']);
        $this->assertSame('2000-02-29', $birthdateAudit['updated_value']);

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');
    }

    public function test_existing_workbook_sessions_add_a_blank_birthdate_column_for_review(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $headers = array_slice($this->headers(), 0, 11);
        $record = array_slice($this->validRecord('S-010', '000000000010', '09123456780', 'ten@example.com'), 0, 11);

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([$headers, $record]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        unset($state['field_columns']['birthdate']);
        array_pop($state['headers']);
        array_pop($state['records'][0]['values']);
        $state['records'][0]['issues'] = [];
        $state['records'][0]['status'] = 'FULLY VALIDATED';
        $state['audit'] = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] !== 'Birthdate',
        ));
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Birthdate')
            ->assertSee('MISSING – REQUIRED: Birthdate.');

        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $birthdateColumn = $state['field_columns']['birthdate'];
        $birthdateAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Birthdate',
        ))[0];

        $this->assertSame('Birthdate', $state['headers'][$birthdateColumn]);
        $this->assertSame('', $state['records'][0]['values'][$birthdateColumn]);
        $this->assertSame('[COLUMN MISSING]', $birthdateAudit['original_value']);
        $this->assertContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
    }

    public function test_review_lists_ten_compact_records_per_page(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $rows = [$this->headers()];

        for ($number = 1; $number <= 11; $number++) {
            $rows[] = $this->validRecord(
                sprintf('S-%03d', $number),
                sprintf('%012d', $number),
                '09'.str_pad((string) $number, 9, '0', STR_PAD_LEFT),
                "student{$number}@example.com",
            );
        }

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook($rows),
        ])->assertRedirect(route('workbooks.index'));

        $response = $this->get(route('workbooks.index'));
        $response->assertOk()
            ->assertSee('Showing 1–10 of 11')
            ->assertSee('Excel row 2')
            ->assertSee('S-001')
            ->assertSee('Tap to review')
            ->assertSee('data-page-jump', false)
            ->assertSee('max="2"', false)
            ->assertSee('Save all changes')
            ->assertDontSee('Open full record review')
            ->assertDontSee('Audit log preview')
            ->assertDontSee('S-011');
        $this->assertSame(1, substr_count($response->getContent(), 'Save all changes</button>'));

        $this->get(route('workbooks.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11–11 of 11')
            ->assertSee('value="2"', false)
            ->assertSee('Excel row 12')
            ->assertSee('S-011');
    }

    public function test_review_summary_keeps_student_name_sex_and_school_visible(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $headers = $this->headers();
        $headers[9] = 'School Name';
        $recordWithIdentity = $this->validRecord('S-021', '000000000021', '09123456721', 'twenty-one@example.com');
        $recordWithIdentity[1] = 'Alexandra Marie Sample-Cruz';
        $recordWithIdentity[2] = '1234567890123456';
        $recordWithIdentity[9] = 'Example University - Main Campus';
        $recordWithMissingDetails = $this->validRecord('S-022', '000000000022', '09123456722', 'twenty-two@example.com');
        $recordWithMissingDetails[1] = 'Alex Sample';
        $recordWithMissingDetails[2] = '';
        $recordWithMissingDetails[5] = '';
        $recordWithMissingDetails[9] = '';

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $headers,
                $recordWithIdentity,
                $recordWithMissingDetails,
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Name:')
            ->assertSee('Alexandra Marie Sample-Cruz')
            ->assertSee('Sex:')
            ->assertSee('MALE')
            ->assertSee('PhilSys ID:')
            ->assertSee('1234-5678-9012-3456')
            ->assertSee('Not listed')
            ->assertSee('School:')
            ->assertSee('Example University - Main Campus')
            ->assertSee('Alex Sample')
            ->assertSee('Not recorded in file')
            ->assertSee('Not listed in file')
            ->assertDontSee('Age:');
    }

    public function test_record_summary_shows_source_sequence_separately_from_excel_row(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $record = $this->validRecord('S-023', '000000000023', '09123456723', 'twenty-three@example.com');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                array_merge(['SEQ'], $this->headers()),
                array_merge(['1107'], $record),
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Excel row 2 · Seq 1107 · S-023');
    }

    public function test_review_displays_full_name_split_across_adjacent_source_columns(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', "STUDENT'S NAME", '', '', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'Birthdate'],
                ['S-101', 'Cruz', 'Ana Maria', 'L.', '000000000101', 'FEMALE', '1', '09123456701', 'student101@example.com', '2000-01-02'],
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Name:</span> Cruz Ana Maria L.', false);

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame('Cruz Ana Maria L.', $state['audit'][0]['student_name']);

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');
        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $this->assertSame(1, $export->getSheetCount());
        $this->assertSame('Cruz', $export->getSheet(0)->getCell('B2')->getValue());
        $this->assertSame('Ana Maria', $export->getSheet(0)->getCell('C2')->getValue());
        $this->assertSame('L.', $export->getSheet(0)->getCell('D2')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_download_preserves_source_workbook_sheets_layout_and_formatting(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $spreadsheet = new Spreadsheet;
        $roster = $spreadsheet->getActiveSheet();
        $roster->setTitle('Original Roster');
        $roster->setCellValue('A1', 'Student Masterlist');
        $roster->fromArray([
            $this->headers(),
            $this->validRecord('S-102', '000000000102', '09123456702', 'student102@example.com'),
        ], null, 'A3');
        $roster->getStyle('A3')->getFont()->setBold(true);
        $notes = $spreadsheet->createSheet();
        $notes->setTitle('Source Notes');
        $notes->setCellValue('A1', 'Keep this source sheet');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeUpload($spreadsheet),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        unset($state['source_sheet_index'], $state['source_header_row'], $state['source_column_count']);
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $this->assertSame(2, $export->getSheetCount());
        $this->assertSame('Original Roster', $export->getSheet(0)->getTitle());
        $this->assertSame('Source Notes', $export->getSheet(1)->getTitle());
        $this->assertSame('Student Masterlist', $export->getSheet(0)->getCell('A1')->getValue());
        $this->assertSame('Student ID No.', $export->getSheet(0)->getCell('A3')->getValue());
        $this->assertSame('S-102', $export->getSheet(0)->getCell('A4')->getValue());
        $this->assertTrue($export->getSheet(0)->getStyle('A3')->getFont()->getBold());
        $this->assertSame('Keep this source sheet', $export->getSheet(1)->getCell('A1')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_upload_prefills_sex_only_from_exact_student_profile_values(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', "STUDENT'S NAME", "STUDENT'S PROFILE", 'LRN', 'CONTACT NUMBER', 'EMAIL ADDRESS'],
                ['S-071', 'Jordan Example', ' male ', '000000000071', '9123456710', 'jordan@example.com'],
                ['S-072', 'Avery Example', 'fEmAlE', '000000000072', '9123456711', 'avery@example.com'],
                ['S-073', 'Casey Example', 'Male/Female', '000000000073', '9123456712', 'casey@example.com'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $sexColumn = $state['field_columns']['sex'];

        $this->assertSame('MALE', $state['records'][0]['values'][$sexColumn]);
        $this->assertSame('FEMALE', $state['records'][1]['values'][$sexColumn]);
        $this->assertSame('', $state['records'][2]['values'][$sexColumn]);
        $this->assertSame(' male ', $state['records'][0]['values'][2]);
        $this->assertContains(
            'MISSING – REQUIRED: Sex. Student Profile is ambiguous; verify the source manually.',
            array_column($state['records'][2]['issues'], 'message'),
        );

        $sexAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['student_id'] === 'S-071'
                && $entry['column_name'] === 'Sex'
                && $entry['updated_value'] === 'MALE',
        ));
        $this->assertSame('MALE', $sexAudit[0]['updated_value']);
        $this->assertSame(
            "Filled the blank Sex field from an exact MALE or FEMALE value in Student Profile; did not infer from the student's name.",
            $sexAudit[0]['reason'],
        );

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('<option value="MALE" selected>MALE</option>', false)
            ->assertSee('<option value="FEMALE" selected>FEMALE</option>', false)
            ->assertSee('Student Profile is ambiguous');
    }

    public function test_hei_repository_preserves_source_uiids_and_fills_names_for_unique_matches(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            ['3166', 'Verified Example University'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'Birthdate', 'HEI UIID', 'HEI / Institution'],
                ['S-091', 'Alexandra Example One', '000000000091', 'FEMALE', '1', '9123456791', 'one@example.com', '2000-01-01', '3166', ''],
                ['S-092', 'Jordan Example Two', '000000000092', 'MALE', '2', '9123456792', 'two@example.com', '2000-01-01', 'UIID-NOT-LISTED', ''],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $heiNameColumn = $state['field_columns']['hei_name'];
        $uiidColumn = $state['field_columns']['hei_reference'];

        $this->assertSame('HEI / Institution', $state['headers'][$heiNameColumn]);
        $this->assertSame('Verified Example University', $state['records'][0]['values'][$heiNameColumn]);
        $this->assertSame('', $state['records'][1]['values'][$heiNameColumn]);
        $this->assertSame(['3166', 'UIID-NOT-LISTED'], array_column(array_column($state['records'], 'values'), $uiidColumn));
        $this->assertSame(0, $state['hei_lookup']['matched_uiid_records']);
        $this->assertSame(1, $state['hei_lookup']['matched_name_records']);
        $this->assertSame(1, $state['hei_lookup']['unmatched_name_records']);
        $clearedUiidAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'HEI UIID'
                && str_starts_with($entry['reason'], 'Cleared HEI UIID'),
        ));
        $this->assertCount(0, $clearedUiidAudit);

        $response = $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Not listed in file')
            ->assertSee('data-hei-uii-display', false)
            ->assertSee('value="3166"', false)
            ->assertSee('value="UIID-NOT-LISTED"', false)
            ->assertSee('value="Verified Example University"', false)
            ->assertSee('readonly', false)
            ->assertSee('Institution information')
            ->assertSee('source UIIDs are retained')
            ->assertSee('HEI UIID');

        $html = $response->getContent();
        $this->assertLessThan(strpos($html, 'data-hei-uii-display'), strpos($html, 'Institution information'));

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload();

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $exportSheet = $export->getSheet(0);
        $this->assertSame('3166', $exportSheet->getCell('I2')->getValue());
        $this->assertSame('Verified Example University', $exportSheet->getCell('J2')->getValue());
        $this->assertSame('UIID-NOT-LISTED', $exportSheet->getCell('I3')->getValue());
        $this->assertNull($exportSheet->getCell('J3')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_legacy_records_restore_school_names_from_district_partylist_source(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            ['3166', 'Verified Example University'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'Birthdate', 'HEI UIID', 'District/Partylist'],
                ['S-099', 'Taylor Abadilla', '000000000099', 'FEMALE', '4', '9123456799', 'taylor@example.com', '2000-01-01', '13373', 'BESTLINK COLLEGE OF THE PHILIPPINES'],
                ['S-100', 'Morgan Example', '000000000100', 'MALE', '2', '9123456700', 'morgan@example.com', '2000-02-02', 'UIID-NOT-LISTED', '20'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $heiNameColumn = $state['field_columns']['hei_name'];
        $uiidColumn = $state['field_columns']['hei_reference'];
        $state['records'][0]['values'][$heiNameColumn] = '';
        $state['audit'] = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => ! str_starts_with(
                $entry['reason'],
                'Restored HEI / Institution from the original workbook District/Partylist column.',
            ),
        ));
        $state['validation_version'] = 3;
        $state['hei_lookup_version'] = 5;
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('BESTLINK COLLEGE OF THE PHILIPPINES')
            ->assertSee('value="13373"', false);

        $migratedState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame('BESTLINK COLLEGE OF THE PHILIPPINES', $migratedState['records'][0]['values'][$heiNameColumn]);
        $this->assertSame('13373', $migratedState['records'][0]['values'][$uiidColumn]);
        $this->assertSame('', $migratedState['records'][1]['values'][$heiNameColumn]);
        $this->assertSame(4, $migratedState['validation_version']);
        $this->assertSame(6, $migratedState['hei_lookup_version']);
        $this->assertCount(1, array_filter(
            $migratedState['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'HEI / Institution'
                && $entry['original_value'] === ''
                && $entry['updated_value'] === 'BESTLINK COLLEGE OF THE PHILIPPINES'
                && str_starts_with(
                    $entry['reason'],
                    'Restored HEI / Institution from the original workbook District/Partylist column.',
                ),
        ));

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload();

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $exportSheet = $export->getSheet(0);
        $this->assertSame('13373', $exportSheet->getCell('I2')->getValue());
        $this->assertSame('BESTLINK COLLEGE OF THE PHILIPPINES', $exportSheet->getCell('J2')->getValue());
        $this->assertSame('BESTLINK COLLEGE OF THE PHILIPPINES', $exportSheet->getCell('K2')->getValue());
        $this->assertSame(20, $exportSheet->getCell('J3')->getValue());
        $this->assertNull($exportSheet->getCell('K3')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_source_school_names_are_restored_without_an_hei_repository(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'Birthdate', 'District/Partylist'],
                ['S-101', 'Jordan Example', '000000000101', 'MALE', '2', '9123456701', 'jordan@example.com', '2000-02-02', 'BESTLINK COLLEGE OF THE PHILIPPINES'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $heiNameColumn = $state['field_columns']['hei_name'];

        $this->assertSame('BESTLINK COLLEGE OF THE PHILIPPINES', $state['records'][0]['values'][$heiNameColumn]);
        $this->assertFalse($state['hei_lookup']['available']);
        $this->assertSame(1, $state['hei_lookup']['source_name_records']);
    }

    public function test_legacy_uiid_without_school_recovers_name_from_repository(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            [3100, 'University of the Assumption'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'HEI UIID', 'HEI / Institution'],
                ['S-093', 'Jordan Example Three', '000000000093', 'MALE', '3', '9123456793', 'three@example.com', '03100', ''],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        $heiNameColumn = $state['field_columns']['hei_name'];
        $heiUiiColumn = $state['field_columns']['hei_reference'];
        unset($state['field_columns']['hei_reference']);
        $state['hei_lookup'] = [
            'available' => true,
            'matched_uiid_records' => 0,
            'unmatched_uiid_records' => 0,
            'ambiguous_uiid_records' => 0,
        ];
        $state['hei_lookup_applied'] = true;
        $state['hei_lookup_version'] = 2;
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('value="03100"', false)
            ->assertSee('University of the Assumption');

        $restoredState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame('University of the Assumption', $restoredState['records'][0]['values'][$heiNameColumn]);
        $this->assertSame('03100', $restoredState['records'][0]['values'][$heiUiiColumn]);
        $this->assertSame($heiUiiColumn, $restoredState['field_columns']['hei_reference']);
        $this->assertSame(0, $restoredState['hei_lookup']['matched_uiid_records']);
        $this->assertSame(6, $restoredState['hei_lookup_version']);

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => ['hei_name' => 'University of the Assumption'],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $reviewedState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame('University of the Assumption', $reviewedState['records'][0]['values'][$heiNameColumn]);
        $this->assertSame('03100', $reviewedState['records'][0]['values'][$heiUiiColumn]);
    }

    public function test_legacy_lookup_restores_source_uiid_and_institution_from_original_workbook(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            ['3166', 'Verified Example University'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'HEI UIID', 'HEI / Institution'],
                ['S-098', 'Riley Example Eight', '000000000098', 'FEMALE', '4', '9123456798', 'eight@example.com', '3166', ''],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $heiNameColumn = $state['field_columns']['hei_name'];
        $uiidColumn = $state['field_columns']['hei_reference'];
        $state['validation_version'] = 1;
        $state['hei_lookup_version'] = 4;
        $state['records'][0]['values'][$heiNameColumn] = '';
        $state['records'][0]['values'][$uiidColumn] = '';
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('value="3166"', false)
            ->assertSee('value="Verified Example University"', false);

        $restoredState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame('3166', $restoredState['records'][0]['values'][$uiidColumn]);
        $this->assertSame('Verified Example University', $restoredState['records'][0]['values'][$heiNameColumn]);
        $this->assertSame(4, $restoredState['validation_version']);
        $this->assertSame(6, $restoredState['hei_lookup_version']);
        $this->assertCount(1, array_filter(
            $restoredState['audit'],
            fn (array $entry): bool => str_starts_with($entry['reason'], 'Restored HEI UIID from the original'),
        ));
    }

    public function test_hei_repository_fills_missing_uii_from_an_exact_unique_school_name(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            [3119, 'STI COLLEGE MEYCAUAYAN'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'HEI / Institution'],
                ['S-095', 'Taylor Example Five', '000000000095', 'FEMALE', '1', '9123456795', 'five@example.com', 'STI College Meycauayan'],
                ['S-097', 'Morgan Example Seven', '000000000097', 'MALE', '2', '9123456797', 'seven@example.com', 'STI College Meycauayan'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $uiiColumn = $state['field_columns']['hei_reference'];
        $lookupAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['student_id'] === 'S-095'
                && $entry['column_name'] === 'HEI UIID'
                && $entry['updated_value'] === '3119',
        ));
        $secondRecordLookupAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['student_id'] === 'S-097'
                && $entry['column_name'] === 'HEI UIID'
                && $entry['updated_value'] === '3119',
        ));

        $this->assertSame('HEI UIID', $state['headers'][$uiiColumn]);
        $this->assertSame(['3119', '3119'], array_column(array_column($state['records'], 'values'), $uiiColumn));
        $this->assertSame(2, $state['hei_lookup']['matched_uiid_records']);
        $this->assertSame('', $lookupAudit[0]['original_value']);
        $this->assertSame('3119', $lookupAudit[0]['updated_value']);
        $this->assertStringContainsString('exact, unique institution-name match', $lookupAudit[0]['reason']);
        $this->assertCount(1, $secondRecordLookupAudit);
    }

    public function test_hei_repository_leaves_uii_blank_when_a_school_name_is_ambiguous(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            [3119, 'STI COLLEGE MEYCAUAYAN'],
            [3120, 'STI COLLEGE MEYCAUAYAN'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'HEI / Institution'],
                ['S-096', 'Casey Example Six', '000000000096', 'MALE', '2', '9123456796', 'six@example.com', 'STI College Meycauayan'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $uiiColumn = $state['field_columns']['hei_reference'];

        $this->assertSame('', $state['records'][0]['values'][$uiiColumn]);
        $this->assertSame(1, $state['hei_lookup']['ambiguous_uiid_records']);
        $this->assertSame([], array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['student_id'] === 'S-096'
                && $entry['column_name'] === 'HEI UIID'
                && $entry['updated_value'] !== '',
        )));
    }

    public function test_hei_lookup_leaves_blank_uiid_unfilled_when_repository_id_is_conflicting(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $repository = $this->makeWorkbook([
            ['HEI UIID', 'HEI Name'],
            [3100, 'University of the Assumption'],
            ['03100', 'Conflicting Institution'],
        ]);
        Storage::disk('local')->put('hei-repository.xlsx', file_get_contents($repository->getRealPath()));
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', 'Student Name', 'LRN', 'Sex', 'Year Level', 'Contact Number', 'Email', 'HEI UIID', 'HEI / Institution'],
                ['S-094', 'Taylor Example Four', '000000000094', 'FEMALE', '4', '9123456794', 'four@example.com', '', 'University of the Assumption'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $uiidColumn = $state['field_columns']['hei_reference'];

        $this->assertSame('', $state['records'][0]['values'][$uiidColumn]);
        $this->assertSame(1, $state['hei_lookup']['ambiguous_uiid_records']);
    }

    public function test_legacy_workbook_recovers_student_name_and_retains_source_uiid_without_repository(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['STUDENT ID', "STUDENT'S NAME", 'LRN', 'CONTACT NUMBER', 'EMAIL ADDRESS', 'HEI UII (Refer to HEIs sheet)'],
                ['S-031', 'Jordan Example', '000000000031', '9123456789', 'jordan@example.com', 'UII-031'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        unset($state['field_columns']['student_name'], $state['field_columns']['hei_reference']);
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Jordan Example')
            ->assertSee('Sex:')
            ->assertSee('Not recorded in file')
            ->assertSee('School:')
            ->assertSee('Not listed in file')
            ->assertSee('HEI UIID:')
            ->assertSee('value="UII-031"', false)
            ->assertSee('Some required columns are missing from the uploaded file')
            ->assertSee('No HEI repository is installed')
            ->assertSee('Source UIIDs are retained');

        $restoredState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame(1, $restoredState['field_columns']['student_name']);
        $this->assertSame(5, $restoredState['field_columns']['hei_reference']);
        $this->assertSame('UII-031', $restoredState['records'][0]['values'][5]);
    }

    public function test_legacy_workbook_prefills_sex_from_an_exact_student_profile_value(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                ['Student ID No.', "STUDENT'S NAME", "STUDENT'S PROFILE", 'LRN', 'CONTACT NUMBER', 'EMAIL ADDRESS'],
                ['S-075', 'Morgan Example', 'Male', '000000000075', '9123456715', 'morgan@example.com'],
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        $sexColumn = $state['field_columns']['sex'];
        $state['records'][0]['values'][$sexColumn] = '';
        unset($state['field_columns']['student_profile']);
        $state['audit'] = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => ! ($entry['column_name'] === 'Sex' && $entry['updated_value'] === 'MALE'),
        ));
        $state['records'][0]['issues'] = [];
        $state['records'][0]['status'] = 'NEEDS REVIEW';
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('<option value="MALE" selected>MALE</option>', false);

        $restoredState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame(2, $restoredState['field_columns']['student_profile']);
        $this->assertSame('MALE', $restoredState['records'][0]['values'][$sexColumn]);
        $this->assertContains(
            "Filled the blank Sex field from an exact MALE or FEMALE value in Student Profile; did not infer from the student's name.",
            array_column($restoredState['audit'], 'reason'),
        );
    }

    public function test_needs_review_filter_shows_only_flagged_rows_and_stays_active_after_saving(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $needsReviewRecord = $this->validRecord('S-011', '000000000011', '09123456781', 'eleven@example.com');
        $needsReviewRecord[3] = 'invalid';

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-010', '000000000010', '09123456780', 'ten@example.com'),
                $needsReviewRecord,
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => [],
                1 => [],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]))
            ->assertSessionHas('review_saved', 'All changes saved successfully. Any remaining validation issues are still listed for review.');

        $reviewResponse = $this->get(route('workbooks.index', ['filter' => 'needs_review']));
        $reviewResponse->assertOk()
            ->assertSee('data-review-save-toast', false)
            ->assertSee('All changes saved successfully. Any remaining validation issues are still listed for review.')
            ->assertSee('Issue categories')
            ->assertDontSee('Show details')
            ->assertSee('id="validation-details-heading"', false)
            ->assertSee('Affected fields')
            ->assertSee('Issues')
            ->assertSee('View all issues')
            ->assertSee('Showing 1–1 of 1 flagged records')
            ->assertSee('Excel row 3')
            ->assertSee('S-011')
            ->assertDontSee('S-010')
            ->assertSee(route('workbooks.review', [
                'jobId' => $jobId,
                'page' => 1,
                'filter' => 'needs_review',
            ]));
        $this->assertMatchesRegularExpression(
            '/<details class="record-review group"[^>]*data-record-index="1"[^>]*\bopen\b[^>]*>/',
            $reviewResponse->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/<details class="group" data-record-fields\s*>/',
            $reviewResponse->getContent(),
        );

        $issueCategoryResponse = $this->get(route('workbooks.index', [
            'filter' => 'needs_review',
            'issue' => 'invalid_format',
        ]));
        $issueCategoryResponse->assertOk()
            ->assertSee('Record fields')
            ->assertDontSee('Show fields to review or edit');

        $this->post(route('workbooks.review', [
            'jobId' => $jobId,
            'page' => 1,
            'filter' => 'needs_review',
        ]), [
            'rows' => [
                1 => [
                    'lrn' => '000000000011',
                ],
            ],
        ])->assertRedirect(route('workbooks.index', [
            'page' => 1,
            'filter' => 'needs_review',
        ]));

        $this->get(route('workbooks.index', ['filter' => 'needs_review']))
            ->assertOk()
            ->assertSee('No flagged records remain')
            ->assertSee('No unresolved issues')
            ->assertSee('Review export')
            ->assertDontSee('Validation passed — ready to export')
            ->assertDontSee('What happens next?')
            ->assertDontSee('Additional workbook statistics');

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame(['FULLY VALIDATED', 'FULLY VALIDATED'], array_column($state['records'], 'status'));
    }

    public function test_upload_rejects_a_workbook_without_student_records(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->from(route('workbooks.index'))->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([$this->headers()]),
        ])->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('No student records were found below the header row.')
            ->assertDontSee('Download final masterlist');
    }

    public function test_upload_ignores_formatting_only_cells_outside_the_data_range(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            $this->headers(),
            $this->validRecord('S-006', '000000000006', '09123456786', 'six@example.com'),
        ], null, 'A1');
        $sheet->getStyle('XFD1000000')->getNumberFormat()->setFormatCode('General');

        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeUpload($spreadsheet),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertSame(12, count($state['headers']));
        $this->assertSame(1, count($state['records']));
        $this->assertSame('S-006', $state['records'][0]['values'][0]);
    }

    public function test_import_skips_the_known_non_student_second_row(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $upload = $this->makeWorkbook([
            ['SEQ', 'STUDENT ID', 'LRN', "STUDENT'S NAME", "STUDENT'S PROFILE", 'CONTACT NUMBER', 'EMAIL ADDRESS', 'HEI UII (Refer to HEIs sheet)', 'PERMANENT ADDRESS'],
            ['', '', '', 'Template note', 'Profile note', '', '', '', ''],
            ['1', 'S-081', '000000000081', 'Alexandra Example Name', 'Female', '9123456781', 'alexandra@example.com', 'UII-081', 'Example City'],
        ]);
        $originalContents = file_get_contents($upload->getRealPath());
        $this->post(route('workbooks.upload'), [
            'workbook' => $upload,
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertSame([2], $state['skipped_rows']);
        $this->assertCount(1, $state['records']);
        $this->assertSame(3, $state['records'][0]['source_row']);
        $this->assertSame(
            'Alexandra Example Name',
            $state['records'][0]['values'][$state['field_columns']['student_name']],
        );
        $this->assertContains('Skipped', array_column($state['audit'], 'updated_value'));
        $this->assertSame($originalContents, Storage::disk('local')->get("workbooks/{$jobId}/original.xlsx"));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertDontSee('Non-student source row(s) skipped: 2')
            ->assertSee('Alexandra Example Name');
    }

    public function test_upload_standardizes_safe_values_and_flags_unresolved_data(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');

        $femaleAbbreviation = $this->validRecord('S-004', '000000000004', '09123456784', 'jordan@example.com');
        $femaleAbbreviation[5] = ' f ';
        $femaleAbbreviation[7] = '9234567890';
        $femaleAbbreviation[8] = 'ibañezgelo31@gmail.com';

        $upload = $this->makeWorkbook([
            $this->headers(),
            [
                ' S-001 ',
                'Alex Student',
                '1234567890123456',
                '001234567890',
                '1234567890123456',
                'fEmAlE',
                '2nd Year',
                '(0912) 345-6789',
                ' Alex @Example.COM ',
                'Example University',
                '12345678-1234-1234-1234-123456789abc',
            ],
            [
                '',
                'Jamie Student',
                '123456789012345',
                '',
                '',
                'M',
                '7',
                '',
                '',
                'Example University',
                '12345678-1234-1234-1234-123456789def',
            ],
            [
                'S-003',
                'Taylor Student',
                '',
                '12345678901',
                '123456789012345',
                '',
                '4TH YR',
                '09123456781',
                'taylor@example.com',
                'Example University',
                '12345678-1234-1234-1234-123456789fed',
            ],
            $femaleAbbreviation,
        ]);
        $originalContents = file_get_contents($upload->getRealPath());

        $this->post(route('workbooks.upload'), ['workbook' => $upload])
            ->assertRedirect(route('workbooks.index'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Record review')
            ->assertSee('MISSING – REQUIRED')
            ->assertSee('name="rows[1][sex]"', false)
            ->assertSee('MALE')
            ->assertSee('FEMALE')
            ->assertSee('<option value="MALE" selected>MALE</option>', false)
            ->assertSee('<option value="FEMALE" selected>FEMALE</option>', false)
            ->assertSee('<option value="" selected>Choose after verifying</option>', false)
            ->assertSee('Current value: MALE')
            ->assertSee('Current value: Not provided')
            ->assertSee('placeholder="9xxxxxxxxx"', false)
            ->assertSee('never infer from a name')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('data-validation-state="invalid"', false);

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $lrnColumn = $state['field_columns']['lrn'];

        $this->assertSame('S-001', $state['records'][0]['values'][0]);
        $this->assertSame('1234-5678-9012-3456', $state['records'][0]['values'][2]);
        $this->assertSame('001234567890', $state['records'][0]['values'][3]);
        $this->assertSame('12345678-9-0123456', $state['records'][0]['values'][4]);
        $this->assertSame('FEMALE', $state['records'][0]['values'][5]);
        $this->assertSame('2', $state['records'][0]['values'][6]);
        $this->assertSame('4', $state['records'][2]['values'][6]);
        $this->assertSame('9123456789', $state['records'][0]['values'][7]);
        $this->assertSame('alex@example.com', $state['records'][0]['values'][8]);

        $this->assertSame('12345678910', $state['records'][1]['values'][7]);
        $this->assertSame('none@none.none', $state['records'][1]['values'][8]);
        $this->assertSame('0', $state['records'][1]['values'][$lrnColumn]);
        $this->assertSame('MALE', $state['records'][1]['values'][5]);
        $this->assertSame('7', $state['records'][1]['values'][6]);
        $this->assertSame('', $state['records'][1]['values'][0]);
        $this->assertSame('FEMALE', $state['records'][3]['values'][5]);
        $this->assertSame('9234567890', $state['records'][3]['values'][7]);
        $this->assertSame('ibañezgelo31@gmail.com', $state['records'][3]['values'][8]);
        $this->assertNotContains('email', array_column($state['records'][3]['issues'], 'field'));
        $this->assertNotContains('contact_number', array_column($state['records'][3]['issues'], 'field'));
        $this->assertContains('student_id', array_column($state['records'][1]['issues'], 'field'));
        $this->assertNotContains('lrn', array_column($state['records'][1]['issues'], 'field'));
        $this->assertNotContains('sex', array_column($state['records'][1]['issues'], 'field'));
        $this->assertContains('year_level', array_column($state['records'][1]['issues'], 'field'));
        $this->assertContains('lrn', array_column($state['records'][2]['issues'], 'field'));
        $this->assertContains('fourps_id', array_column($state['records'][2]['issues'], 'field'));
        $this->assertNotContains('hei_uuid', array_column($state['records'][0]['issues'], 'field'));
        $sexAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Sex' && $entry['original_value'] === 'M',
        ));
        $this->assertSame(1, count($sexAudit));
        $this->assertSame('MALE', $sexAudit[0]['updated_value']);
        $this->assertSame('Expanded single-letter Sex value to MALE.', $sexAudit[0]['reason']);
        $femaleAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Sex' && $entry['original_value'] === ' f ',
        ));
        $this->assertSame(1, count($femaleAudit));
        $this->assertSame('FEMALE', $femaleAudit[0]['updated_value']);
        $this->assertSame('Expanded single-letter Sex value to FEMALE.', $femaleAudit[0]['reason']);
        $contactAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Contact Number'
                && $entry['original_value'] === '(0912) 345-6789',
        ));
        $this->assertSame(1, count($contactAudit));
        $this->assertSame('9123456789', $contactAudit[0]['updated_value']);
        $this->assertSame(
            'Standardized 11-digit Contact Number to the required 10-digit format by removing the leading 0.',
            $contactAudit[0]['reason'],
        );
        $yearLevelAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'Year Level'
                && $entry['original_value'] === '4TH YR'
                && $entry['updated_value'] === '4',
        ));
        $this->assertCount(1, $yearLevelAudit);
        $this->assertSame('Standardized an unambiguous Year Level to a single digit.', $yearLevelAudit[0]['reason']);
        $this->assertNotEmpty($state['audit']);
        Storage::disk('local')->assertExists("workbooks/{$jobId}/original.xlsx");
        $this->assertSame($originalContents, Storage::disk('local')->get("workbooks/{$jobId}/original.xlsx"));
    }

    public function test_upload_adds_absent_required_columns_blank_and_flags_them_for_review(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');

        $upload = $this->makeWorkbook([
            ['Student ID No.', 'Student Name', 'LRN', 'Contact Number', 'Email'],
            ['S-004', 'Jordan Student', '000000000004', '09123456784', 'jordan@example.com'],
        ]);
        $originalContents = file_get_contents($upload->getRealPath());

        $this->post(route('workbooks.upload'), ['workbook' => $upload])
            ->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertSame(
            ['Sex', 'Year Level', 'Birthdate'],
            array_slice($state['headers'], -3),
        );
        $this->assertSame(['', '', ''], array_slice($state['records'][0]['values'], -3));
        $this->assertContains('sex', array_column($state['records'][0]['issues'], 'field'));
        $this->assertContains('year_level', array_column($state['records'][0]['issues'], 'field'));
        $this->assertContains('birthdate', array_column($state['records'][0]['issues'], 'field'));
        $this->assertNotContains('hei_uuid', array_column($state['records'][0]['issues'], 'field'));
        $this->assertSame(3, count(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['original_value'] === '[COLUMN MISSING]',
        )));
        $this->assertSame($originalContents, Storage::disk('local')->get("workbooks/{$jobId}/original.xlsx"));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Needs review')
            ->assertSee('Show only flagged (1)')
            ->assertDontSee('Export locked')
            ->assertDontSee('Review flagged records');
    }

    public function test_hei_uuid_is_not_validated_or_edited_and_is_preserved_in_export(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $upload = $this->makeWorkbook([
            $this->headers(),
            $this->validRecord('S-007', '000000000007', '09123456787', 'seven@example.com'),
            $this->validRecord('S-008', '000000000008', '09123456788', 'eight@example.com'),
        ]);
        $this->post(route('workbooks.upload'), ['workbook' => $upload]);
        $jobId = session('workbook_job');

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertDontSee('HEI UUID')
            ->assertDontSee('hei_verified')
            ->assertDontSee('hei_source');

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame(['FULLY VALIDATED', 'FULLY VALIDATED'], array_column($state['records'], 'status'));
        $this->assertArrayNotHasKey('hei_uuid', $state['field_columns']);
        $this->assertSame(
            ['12345678-1234-1234-1234-123456789abc', '12345678-1234-1234-1234-123456789abc'],
            array_column(array_column($state['records'], 'values'), 10),
        );

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');
        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $this->assertSame('HEI UUID', $export->getSheet(0)->getCell('K1')->getValue());
        $this->assertSame('12345678-1234-1234-1234-123456789abc', $export->getSheet(0)->getCell('K2')->getValue());
        $export->disconnectWorksheets();
    }

    public function test_saved_uuid_verification_issues_are_cleared_when_reopening_a_workbook(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-009', '000000000009', '09123456789', 'nine@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        $state['records'][0]['issues'][] = [
            'field' => 'hei_uuid',
            'type' => 'needs_verification',
            'message' => 'NEEDS VERIFICATION: confirm the HEI UUID.',
        ];
        $state['records'][0]['status'] = 'NEEDS REVIEW';
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Ready to export');

        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame([], $state['records'][0]['issues']);
        $this->assertSame('FULLY VALIDATED', $state['records'][0]['status']);
    }

    public function test_export_is_blocked_until_duplicate_student_records_are_resolved(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');

        $headers = $this->headers();
        $headers[] = 'HEI UIID';
        $headers[] = "STUDENT'S PROFILE";
        $firstRecord = $this->validRecord('S-001', '000000000001', '09123456789', 'one@example.com');
        $firstRecord[] = '03119';
        $firstRecord[] = 'Female';
        $secondRecord = $this->validRecord('S-001', '000000000001', '09123456780', 'two@example.com');
        $secondRecord[] = '03119';
        $secondRecord[] = 'Male';
        $upload = $this->makeWorkbook([
            $headers,
            $firstRecord,
            $secondRecord,
        ]);
        $originalContents = file_get_contents($upload->getRealPath());

        $this->post(route('workbooks.upload'), ['workbook' => $upload]);
        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertContains('student_id', array_column($state['records'][0]['issues'], 'field'));
        $this->assertNotContains('lrn', array_column($state['records'][0]['issues'], 'field'));
        $this->assertNotContains('lrn', array_column($state['records'][1]['issues'], 'field'));
        $this->assertStringContainsString(
            'Contact Number differs',
            implode(' ', array_column($state['records'][0]['issues'], 'message')),
        );

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertRedirect(route('workbooks.index'))
            ->assertSessionHasErrors();

        $this->post(route('workbooks.review', ['jobId' => $jobId, 'page' => 1]), [
            'rows' => [
                0 => [
                    'student_id' => 'S-001',
                ],
                1 => [
                    'student_id' => 'S-002',
                    'lrn' => '000000000002',
                ],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame(
            ['FULLY VALIDATED', 'FULLY VALIDATED'],
            array_column($state['records'], 'status'),
            json_encode(array_map(
                fn (array $record): array => [$record['issues'], $record['values'][9]],
                $state['records'],
            ), JSON_UNESCAPED_UNICODE),
        );

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame(['FULLY VALIDATED', 'FULLY VALIDATED'], array_column($state['records'], 'status'));
        $this->assertSame('S-002', $state['records'][1]['values'][0]);
        $this->assertSame('000000000002', $state['records'][1]['values'][3]);
        $this->assertNotEmpty($state['audit']);
        $this->assertSame($originalContents, Storage::disk('local')->get("workbooks/{$jobId}/original.xlsx"));

        $export = IOFactory::load(Storage::disk('local')->path("workbooks/{$jobId}/final-cleaned-masterlist.xlsx"));
        $this->assertSame(1, $export->getSheetCount());
        $this->assertSame('Worksheet', $export->getSheet(0)->getTitle());
        $this->assertSame('000000000002', $export->getSheet(0)->getCell('D3')->getValue());
        $this->assertSame('s', $export->getSheet(0)->getCell('H2')->getDataType());
        $this->assertSame('HEI / Institution', $export->getSheet(0)->getCell('J1')->getValue());
        $this->assertSame('HEI UUID', $export->getSheet(0)->getCell('K1')->getValue());
        $this->assertSame('Example University', $export->getSheet(0)->getCell('J2')->getValue());
        $this->assertSame('12345678-1234-1234-1234-123456789abc', $export->getSheet(0)->getCell('K2')->getValue());
        $this->assertSame('2000-01-02', $export->getSheet(0)->getCell('L2')->getValue());
        $this->assertSame('HEI UIID', $export->getSheet(0)->getCell('M1')->getValue());
        $this->assertSame("STUDENT'S PROFILE", $export->getSheet(0)->getCell('N1')->getValue());
        $this->assertSame('03119', $export->getSheet(0)->getCell('M2')->getValue());
        $this->assertSame('Female', $export->getSheet(0)->getCell('N2')->getValue());
        $this->assertSame('Male', $export->getSheet(0)->getCell('N3')->getValue());
        $masterListRows = $export->getSheet(0)->toArray('', true, false, false);
        $heiUiidColumn = $state['field_columns']['hei_reference'];
        $this->assertSame($state['headers'], $masterListRows[0]);
        foreach ($state['records'] as $recordIndex => $record) {
            $this->assertSame($record['values'], $masterListRows[$recordIndex + 1]);
        }
        $export->disconnectWorksheets();
    }

    public function test_numeric_lrn_with_a_zero_mask_keeps_its_leading_zeros(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            $this->headers(),
            $this->validRecord('S-001', '1234567890', '09123456789', 'one@example.com'),
        ], null, 'A1');
        $sheet->setCellValue('D2', 1234567890);
        $sheet->getStyle('D2')->getNumberFormat()->setFormatCode('000000000000');
        $upload = $this->makeUpload($spreadsheet);

        $this->post(route('workbooks.upload'), ['workbook' => $upload]);

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);

        $this->assertSame('001234567890', $state['records'][0]['values'][3]);
        $this->assertNotContains('lrn', array_column($state['records'][0]['issues'], 'field'));
    }

    public function test_later_duplicate_lrns_are_replaced_with_valid_zero_placeholders(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $duplicateLrn = '000000000047';
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-047', $duplicateLrn, '09123456047', 'forty-seven@example.com'),
                $this->validRecord('S-048', $duplicateLrn, '09123456048', 'forty-eight@example.com'),
                $this->validRecord('S-049', $duplicateLrn, '09123456049', 'forty-nine@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $lrnColumn = $state['field_columns']['lrn'];

        $this->assertSame([$duplicateLrn, '0', '0'], array_column(
            array_map(
                fn (array $record): array => ['lrn' => $record['values'][$lrnColumn]],
                $state['records'],
            ),
            'lrn',
        ));
        $this->assertSame(['FULLY VALIDATED', 'FULLY VALIDATED', 'FULLY VALIDATED'], array_column($state['records'], 'status'));
        foreach ($state['records'] as $record) {
            $this->assertNotContains('lrn', array_column($record['issues'], 'field'));
        }

        $duplicateAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'LRN'
                && $entry['updated_value'] === '0',
        ));
        $this->assertSame(2, count($duplicateAudit));
        $this->assertSame($duplicateLrn, $duplicateAudit[0]['original_value']);
        $this->assertSame('S-048', $duplicateAudit[0]['student_id']);
        $this->assertSame('Student S-048', $duplicateAudit[0]['student_name']);
        $this->assertStringContainsString('later duplicate LRN', $duplicateAudit[0]['reason']);
        $this->assertNotEmpty($duplicateAudit[0]['date_time']);

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');
    }

    public function test_missing_lrns_are_filled_with_valid_zero_placeholders(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $firstRecord = $this->validRecord('S-041', '000000000041', '09123456041', 'forty-one@example.com');
        $secondRecord = $this->validRecord('S-042', '', '09123456042', 'forty-two@example.com');
        $thirdRecord = $this->validRecord('S-043', '', '09123456043', 'forty-three@example.com');
        $upload = $this->makeWorkbook([
            $this->headers(),
            $firstRecord,
            $secondRecord,
            $thirdRecord,
        ]);
        $originalContents = file_get_contents($upload->getRealPath());
        $this->post(route('workbooks.upload'), [
            'workbook' => $upload,
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $lrnColumn = $state['field_columns']['lrn'];

        $this->assertSame('000000000041', $state['records'][0]['values'][$lrnColumn]);
        $this->assertSame(['0', '0'], array_column(
            array_map(
                fn (array $record): array => ['lrn' => $record['values'][$lrnColumn]],
                array_slice($state['records'], 1),
            ),
            'lrn',
        ));
        $this->assertNotContains('lrn', array_column($state['records'][1]['issues'], 'field'));
        $this->assertNotContains('lrn', array_column($state['records'][2]['issues'], 'field'));

        $placeholderAudit = array_values(array_filter(
            $state['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'LRN'
                && $entry['updated_value'] === '0',
        ));
        $this->assertSame(2, count($placeholderAudit));
        $this->assertSame('', $placeholderAudit[0]['original_value']);
        $this->assertStringContainsString('prescribed 0 placeholder', $placeholderAudit[0]['reason']);

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('LRN placeholders: 2');

        $this->assertSame($originalContents, Storage::disk('local')->get("workbooks/{$jobId}/original.xlsx"));
    }

    public function test_legacy_saved_workbooks_fill_blank_lrns_with_audited_zero_placeholders(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-044', '000000000044', '09123456044', 'forty-four@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $statePath = "workbooks/{$jobId}/state.json";
        $state = json_decode(Storage::disk('local')->get($statePath), true);
        $state['validation_version'] = 0;
        $lrnColumn = $state['field_columns']['lrn'];
        $state['records'][0]['values'][$lrnColumn] = '';
        Storage::disk('local')->put($statePath, json_encode($state, JSON_THROW_ON_ERROR));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('data-field-feedback-message class="">Unavailable LRN placeholder', false);

        $restoredState = json_decode(Storage::disk('local')->get($statePath), true);
        $this->assertSame('0', $restoredState['records'][0]['values'][$lrnColumn]);
        $this->assertNotContains('lrn', array_column($restoredState['records'][0]['issues'], 'field'));
        $placeholderAudit = array_values(array_filter(
            $restoredState['audit'],
            fn (array $entry): bool => $entry['column_name'] === 'LRN'
                && $entry['updated_value'] === '0',
        ));
        $this->assertSame(1, count($placeholderAudit));
        $this->assertSame('', $placeholderAudit[0]['original_value']);
    }

    public function test_zero_lrn_values_are_valid_and_allow_export(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-046', '0', '09123456046', 'forty-six@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));
        $jobId = session('workbook_job');

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertSame('0', $state['records'][0]['values'][$state['field_columns']['lrn']]);
        $this->assertNotContains('lrn', array_column($state['records'][0]['issues'], 'field'));
        $this->assertSame('FULLY VALIDATED', $state['records'][0]['status']);

        $this->get(route('workbooks.download', ['jobId' => $jobId]))
            ->assertDownload('student-list-FINAL-CLEANED-MASTERLIST.xlsx');
    }

    public function test_lrn_warning_turns_green_after_a_valid_value_is_saved(): void
    {
        $this->authenticateReviewer();
        Storage::fake('local');
        $this->post(route('workbooks.upload'), [
            'workbook' => $this->makeWorkbook([
                $this->headers(),
                $this->validRecord('S-045', '12345', '09123456045', 'forty-five@example.com'),
            ]),
        ])->assertRedirect(route('workbooks.index'));

        $jobId = session('workbook_job');
        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('name="rows[0][lrn]"', false)
            ->assertSee('data-validation-state="invalid"', false);

        $this->post(route('workbooks.review', ['jobId' => $jobId]), [
            'rows' => [
                0 => ['lrn' => '000000000045'],
            ],
        ])->assertRedirect(route('workbooks.index', ['page' => 1]));

        $state = json_decode(Storage::disk('local')->get("workbooks/{$jobId}/state.json"), true);
        $this->assertNotContains('lrn', array_column($state['records'][0]['issues'], 'field'));

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('value="000000000045"', false)
            ->assertSee('data-validation-state="valid"', false)
            ->assertSee('bg-green-50/50', false)
            ->assertSee('data-field-feedback-message class="sr-only">Value passes validation.</span>', false);
    }

    /**
     * @return array<int, string>
     */
    private function headers(): array
    {
        return [
            'Student ID No.',
            'Student Name',
            'PhilSys ID No.',
            'LRN',
            "4P's ID No.",
            'Sex',
            'Year Level',
            'Contact Number',
            'Email',
            'HEI / Institution',
            'HEI UUID',
            'Birthdate',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function validRecord(string $studentId, string $lrn, string $contactNumber, string $email): array
    {
        return [
            $studentId,
            'Student '.$studentId,
            '',
            $lrn,
            '',
            'MALE',
            '1',
            $contactNumber,
            $email,
            'Example University',
            '12345678-1234-1234-1234-123456789abc',
            '2000-01-02',
        ];
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function makeWorkbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');

        return $this->makeUpload($spreadsheet);
    }

    private function makeUpload(Spreadsheet $spreadsheet): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'student-workbook-');

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $contents = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('student-list.xlsx', $contents);
    }

    private function authenticateReviewer(): void
    {
        $this->actingAs(User::factory()->create());
    }

    private function authenticateAdministrator(): User
    {
        $administrator = User::factory()->create();
        $administrator->forceFill([
            'is_admin' => true,
            'account_status' => 'approved',
        ])->save();

        $this->actingAs($administrator);

        return $administrator;
    }
}
