<?php

namespace Tests\Feature;

use App\Models\AdminAuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_cannot_access_admin_pages_or_the_system_audit(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff);

        $this->get(route('admin.index'))->assertForbidden();
        $this->get(route('admin.staff.index'))->assertForbidden();
        $this->get(route('admin.activity'))->assertForbidden();
        $this->get(route('admin.audit'))->assertForbidden();
        $this->get(route('admin.archive.index'))->assertForbidden();
        $this->patch(route('admin.archive.update', 'c0ffee00-0000-4000-8000-000000000001'), [
            'status' => 'archived',
        ])->assertForbidden();
        $this->patch(route('admin.staff.approve', User::factory()->create([
            'account_status' => 'pending',
        ])))->assertForbidden();
        $this->patch(route('admin.staff.status', User::factory()->create()), [
            'status' => 'suspended',
        ])->assertForbidden();
        $this->get(route('workbooks.audit', ['jobId' => 'c0ffee00-0000-4000-8000-000000000001']))
            ->assertForbidden();

        $this->get(route('workbooks.index'))
            ->assertOk()
            ->assertSee('Upload masterlist')
            ->assertSee('Dashboard')
            ->assertDontSee('System audit')
            ->assertDontSee('Admin dashboard')
            ->assertDontSee(route('admin.index'), false);
    }

    public function test_admin_sidebar_shows_only_administration_navigation(): void
    {
        $this->createAdministrator();
        Storage::disk('local')->put('workbooks/c0ffee00-0000-4000-8000-000000000001/state.json', '{');

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Admin dashboard')
            ->assertSee('Staff accounts')
            ->assertSee('Staff accounts & activity')
            ->assertSee('System audit')
            ->assertSee('Workbook archive')
            ->assertDontSee(route('admin.activity'), false)
            ->assertDontSee('Workbook workspace')
            ->assertDontSee('Login / security')
            ->assertDontSee('System health')
            ->assertDontSee('Upload masterlist')
            ->assertDontSee(route('workbooks.index'), false);

        $this->get('/admin/security')->assertNotFound();
        $this->get('/admin/system-health')->assertNotFound();
    }

    public function test_staff_accounts_have_a_separate_admin_page_and_dashboard_shows_only_summaries(): void
    {
        $this->createAdministrator();
        $pendingStaff = User::factory()->create([
            'name' => 'Pending Staff',
            'account_status' => 'pending',
        ]);

        $this->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Staff Accounts')
            ->assertSee('Pending Staff')
            ->assertSee($pendingStaff->email)
            ->assertSee('Approve')
            ->assertSee(route('admin.staff.approve', $pendingStaff), false);

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee(route('admin.staff.index'), false)
            ->assertDontSee('Pending Staff');
    }

    public function test_admin_can_approve_pending_staff_and_approval_is_audited(): void
    {
        $administrator = $this->createAdministrator();
        $staff = User::factory()->create([
            'account_status' => 'pending',
        ]);

        $this->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee($staff->name)
            ->assertSee('Pending approval');

        $this->actingAs($administrator)
            ->patch(route('admin.staff.approve', $staff))
            ->assertRedirect(route('admin.staff.index', ['page' => 1]))
            ->assertSessionHas('status', 'Staff account approved. The user can now sign in.');

        $staff->refresh();
        $this->assertSame('approved', $staff->account_status);
        $this->assertNotNull($staff->approved_at);
        $this->assertSame($administrator->getKey(), $staff->approved_by);
        $this->assertDatabaseHas('admin_audit_events', [
            'actor_user_id' => $administrator->getKey(),
            'subject_user_id' => $staff->getKey(),
            'action' => 'Staff account approved',
        ]);

        $this->post(route('admin.staff.approve', $staff), ['_method' => 'PATCH', 'page' => 2])
            ->assertRedirect(route('admin.staff.index', ['page' => 2]))
            ->assertSessionHas('status', 'This staff account is already approved.');
        $this->assertDatabaseCount('admin_audit_events', 1);

        $this->post(route('logout'));
        $this->from(route('login'))->post(route('login.store'), [
            'email' => $staff->email,
            'password' => 'password',
        ])->assertRedirect(route('workbooks.index'));
        $this->assertAuthenticatedAs($staff);
        $this->assertDatabaseMissing('admin_audit_events', [
            'actor_user_id' => $staff->getKey(),
            'action' => 'Successful sign-in',
        ]);
    }

    public function test_admin_can_suspend_and_reactivate_staff_accounts_and_suspension_blocks_access(): void
    {
        $administrator = $this->createAdministrator();
        $staff = User::factory()->create(['name' => 'Managed Staff']);

        $this->patch(route('admin.staff.status', $staff), [
            'status' => 'suspended',
        ])->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('status', 'Staff account suspended. The user can no longer sign in.');

        $staff->refresh();
        $this->assertSame('suspended', $staff->account_status);
        $this->assertDatabaseHas('admin_audit_events', [
            'actor_user_id' => $administrator->getKey(),
            'subject_user_id' => $staff->getKey(),
            'action' => 'Staff account suspended',
        ]);

        $this->actingAs($staff)
            ->get(route('workbooks.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->from(route('login'))->post(route('login.store'), [
            'email' => $staff->email,
            'password' => 'password',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->actingAs($administrator)
            ->patch(route('admin.staff.status', $staff), [
                'status' => 'approved',
            ])->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('status', 'Staff account reactivated. The user can now sign in.');

        $this->assertSame('approved', $staff->fresh()->account_status);
        $this->assertDatabaseHas('admin_audit_events', [
            'actor_user_id' => $administrator->getKey(),
            'subject_user_id' => $staff->getKey(),
            'action' => 'Staff account reactivated',
        ]);

        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => $staff->email,
            'password' => 'password',
        ])->assertRedirect(route('workbooks.index'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_admin_dashboard_filters_and_paginates_workbooks_and_shows_dynamic_insights(): void
    {
        $this->createAdministrator();
        Storage::fake('local');
        $this->travelTo('2026-12-16 08:00:00');

        for ($number = 1; $number <= 11; $number++) {
            $workbookId = sprintf('c0ffee00-0000-4000-8000-%012x', $number);
            $overrides = [
                'created_at' => sprintf('2026-12-%02dT08:00:00+08:00', $number),
                'uploaded_by_name' => $number === 11 ? 'Target Staff' : 'Other Staff '.$number,
            ];

            if ($number === 5) {
                $overrides['records'] = [[
                    'issues' => [['field' => 'email']],
                    'values' => [],
                ]];
            }

            $this->storeWorkbookState($workbookId, $overrides);
        }

        $firstPage = $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Monthly uploads')
            ->assertSee('Dec 2026')
            ->assertSee('11 active saved sessions')
            ->assertSee('workbook session · 1 record')
            ->assertSee('1 record still needs review')
            ->assertDontSee('View sessions needing review')
            ->assertSee(route('admin.index', ['page' => 2]), false);

        $this->assertSame(10, substr_count($firstPage->getContent(), 'data-admin-workbook-row'));

        $this->get(route('admin.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Other Staff 1')
            ->assertDontSee('Target Staff');

        $this->get(route('admin.index', [
            'search' => 'Target',
            'status' => 'validated',
        ]))
            ->assertOk()
            ->assertSee('Target Staff')
            ->assertSee('1 matching sessions')
            ->assertDontSee('Uploaded from')
            ->assertDontSee('Uploaded to')
            ->assertDontSee('Other Staff');

        $this->get(route('admin.index', ['status' => 'needs_review']))
            ->assertOk()
            ->assertSee('Other Staff 5')
            ->assertSee('1 matching sessions')
            ->assertDontSee('Target Staff');
    }

    public function test_admin_can_filter_audit_and_export_the_filtered_safe_csv(): void
    {
        $administrator = $this->createAdministrator();
        $staff = User::factory()->create(['name' => 'Target Staff']);
        Storage::fake('local');
        $workbookId = 'c0ffee00-0000-4000-8000-000000000021';
        $matchingEvent = AdminAuditEvent::query()->create([
            'actor_user_id' => $staff->getKey(),
            'actor_name' => $staff->name,
            'workbook_id' => $workbookId,
            'action' => 'Workbook uploaded',
            'field_name' => 'Workbook',
            'change_count' => 0,
        ]);
        $matchingEvent->created_at = '2026-12-15 10:00:00';
        $matchingEvent->save();
        AdminAuditEvent::query()->create([
            'actor_user_id' => $administrator->getKey(),
            'actor_name' => $administrator->name,
            'workbook_id' => $workbookId,
            'action' => 'Staff account suspended',
            'change_count' => 0,
        ]);
        AdminAuditEvent::query()->create([
            'actor_user_id' => $staff->getKey(),
            'actor_name' => $staff->name,
            'workbook_id' => 'c0ffee00-0000-4000-8000-000000000022',
            'action' => 'Cleaned workbook exported',
            'change_count' => 0,
        ]);
        $filters = [
            'actor_type' => 'staff',
            'actor' => 'Target',
            'action' => 'Workbook uploaded',
            'workbook' => $workbookId,
            'date_from' => '2026-12-15',
            'date_to' => '2026-12-15',
        ];

        $auditResponse = $this->get(route('admin.audit', $filters))
            ->assertOk()
            ->assertSee('Target Staff')
            ->assertSee('Workbook uploaded')
            ->assertDontSee('name="workbook"', false)
            ->assertDontSee('name="date_from"', false)
            ->assertDontSee('name="date_to"', false)
            ->assertSee('1 entries');
        $this->assertSame(1, substr_count($auditResponse->getContent(), 'data-admin-audit-entry'));

        $csvResponse = $this->get(route('admin.audit.export', $filters))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition');
        $csv = $csvResponse->streamedContent();

        $this->assertStringContainsString('Administrator / Staff', $csv);
        $this->assertStringContainsString('Target Staff', $csv);
        $this->assertStringContainsString('Workbook uploaded', $csv);
        $this->assertStringNotContainsString('Staff account suspended', $csv);
        $this->assertStringNotContainsString('STUDENT-PII-123', $csv);

        AdminAuditEvent::query()->create([
            'actor_user_id' => $administrator->getKey(),
            'actor_name' => '=2+2',
            'action' => 'Formula safety check',
            'change_count' => 0,
        ]);
        $formulaCsv = $this->get(route('admin.audit.export', ['action' => 'Formula safety check']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString(",'=2+2,", $formulaCsv);
        $this->assertStringNotContainsString(',"=2+2",', $formulaCsv);
    }

    public function test_staff_accounts_page_combines_activity_aggregates_without_student_details(): void
    {
        $this->createAdministrator();
        $staff = User::factory()->create(['name' => 'Activity Staff']);
        Storage::fake('local');
        $workbookId = 'c0ffee00-0000-4000-8000-000000000031';
        $this->storeWorkbookState($workbookId, [
            'uploaded_by_id' => $staff->getKey(),
            'uploaded_by_name' => $staff->name,
            'audit' => [[
                'student_id' => 'STUDENT-PII-123',
                'student_name' => 'Student Example',
                'column_name' => 'Email',
                'reason' => 'Manually edited during review.',
                'date_time' => now()->toIso8601String(),
                'user' => $staff->name,
                'user_id' => $staff->getKey(),
            ]],
            'export_history' => [[
                'downloaded_at' => now()->toIso8601String(),
                'user' => $staff->name,
                'user_id' => $staff->getKey(),
            ]],
        ]);

        $response = $this->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Activity Staff')
            ->assertSee('Workbook uploads')
            ->assertSee('Other logged actions')
            ->assertSee('No student details are shown.')
            ->assertDontSee('Student Example')
            ->assertDontSee('STUDENT-PII-123');

        $response->assertSeeInOrder([
            'Workbook uploads',
            '1',
            'Recorded uploads across staff accounts',
            'Other logged actions',
            '2',
            'Corrections, exports, and workbook review actions',
        ]);

        $this->get(route('admin.activity'))
            ->assertRedirect(route('admin.staff.index'));
    }

    public function test_archiving_and_restoring_preserves_workbook_data_and_blocks_staff_edits_while_archived(): void
    {
        $administrator = $this->createAdministrator();
        $staff = User::factory()->create(['name' => 'Archive Staff']);
        Storage::fake('local');
        $this->actingAs($staff)
            ->post(route('workbooks.upload'), [
                'workbook' => $this->makeWorkbook(),
            ])
            ->assertRedirect(route('workbooks.index'));
        $workbookId = session('workbook_job');
        $statePath = "workbooks/{$workbookId}/state.json";
        $originalPath = "workbooks/{$workbookId}/original.xlsx";
        $originalState = Storage::disk('local')->get($statePath);
        $originalWorkbook = Storage::disk('local')->get($originalPath);

        $this->actingAs($administrator)
            ->patch(route('admin.archive.update', $workbookId), [
                'status' => 'archived',
            ])->assertRedirect(route('admin.archive.index'))
            ->assertSessionHas('status', 'Workbook archived. Its files and review data have been retained.');

        Storage::disk('local')->assertExists("workbooks/{$workbookId}/archive.json");
        Storage::disk('local')->assertExists($originalPath);
        $this->assertSame($originalState, Storage::disk('local')->get($statePath));
        $this->assertSame($originalWorkbook, Storage::disk('local')->get($originalPath));
        $this->assertDatabaseHas('admin_audit_events', [
            'actor_user_id' => $administrator->getKey(),
            'workbook_id' => $workbookId,
            'action' => 'Workbook session archived',
        ]);
        $this->get(route('admin.archive.index'))
            ->assertOk()
            ->assertSee('Workbook #'.substr($workbookId, 0, 8))
            ->assertDontSee('Ada Example');
        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('0 active saved sessions')
            ->assertDontSee('Workbook #'.substr($workbookId, 0, 8));

        $this->actingAs($staff)
            ->withSession(['workbook_job' => $workbookId])
            ->post(route('workbooks.review', ['jobId' => $workbookId]), [])
            ->assertNotFound();

        $this->actingAs($staff)
            ->withSession(['workbook_job' => $workbookId])
            ->get(route('workbooks.index'))
            ->assertOk()
            ->assertSessionMissing('workbook_job')
            ->assertSessionHas('status', 'This workbook was archived by an administrator. Its files and review history have been retained.')
            ->assertDontSee('Ada Example');
        $this->withSession(['workbook_job' => $workbookId])
            ->post(route('workbooks.reset'))
            ->assertRedirect(route('workbooks.index'))
            ->assertSessionHas('status', 'This workbook has been archived and retained. Ask an administrator to restore it before making changes.');
        Storage::disk('local')->assertExists("workbooks/{$workbookId}/state.json");
        Storage::disk('local')->assertExists($originalPath);

        $this->actingAs($administrator)
            ->patch(route('admin.archive.update', $workbookId), [
                'status' => 'active',
            ])->assertRedirect(route('admin.index'))
            ->assertSessionHas('status', 'Workbook restored and available to its staff owner again.');

        Storage::disk('local')->assertMissing("workbooks/{$workbookId}/archive.json");
        Storage::disk('local')->assertExists("workbooks/{$workbookId}/restored.json");
        Storage::disk('local')->assertExists($originalPath);
        $this->assertSame($originalState, Storage::disk('local')->get($statePath));
        $this->assertSame($originalWorkbook, Storage::disk('local')->get($originalPath));
        $this->actingAs($staff)
            ->withSession(['workbook_job' => null])
            ->get(route('workbooks.index'))
            ->assertOk()
            ->assertSessionHas('workbook_job', $workbookId);
        $this->assertDatabaseHas('admin_audit_events', [
            'actor_user_id' => $administrator->getKey(),
            'workbook_id' => $workbookId,
            'action' => 'Workbook session restored',
        ]);
    }

    public function test_admin_dashboard_uses_live_account_and_workbook_data_without_student_rows(): void
    {
        $this->createAdministrator();
        User::factory()->create(['name' => 'Approved Staff']);
        User::factory()->create([
            'name' => 'Pending Staff',
            'account_status' => 'pending',
        ]);
        Storage::fake('local');
        $this->storeWorkbookState('c0ffee00-0000-4000-8000-000000000001');

        $response = $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Approved Staff')
            ->assertSee('Workbook #c0ffee00')
            ->assertSee('Summary counts only; student rows and original workbooks are not shown.')
            ->assertDontSee('staff request is waiting for approval.')
            ->assertSee('aria-label="1 pending account requests"', false)
            ->assertDontSee('Student Example')
            ->assertDontSee('STUDENT-PII-123')
            ->assertDontSee('original-source.xlsx');

        $response->assertSeeInOrder([
            'Staff accounts',
            '2',
            'Approved and pending accounts',
            'Pending approval',
            '1',
            'Requests waiting for access',
        ]);
    }

    public function test_admin_pages_refresh_after_same_size_workbook_edits_and_new_audit_events(): void
    {
        $admin = $this->createAdministrator();
        Storage::fake('local');
        $id = 'c0ffee00-0000-4000-8000-000000000002';

        foreach (['First Owner', 'Other Owner'] as $owner) {
            $this->storeWorkbookState($id, ['uploaded_by_name' => $owner]);
            $this->get(route('admin.index'))->assertOk()->assertSee($owner);
            $this->get(route('admin.audit'))->assertOk()->assertSee($owner);
        }

        AdminAuditEvent::query()->create([
            'actor_user_id' => $admin->getKey(),
            'actor_name' => $admin->name,
            'workbook_id' => $id,
            'action' => 'Workbook archived',
            'change_count' => 0,
        ]);
        $this->get(route('admin.audit'))->assertOk()
            ->assertSee('Workbook archived')->assertDontSee('Other Owner');
    }

    public function test_admin_audit_shows_safe_legacy_activity_without_student_data_or_values(): void
    {
        $this->createAdministrator();
        Storage::fake('local');
        $this->storeWorkbookState('c0ffee00-0000-4000-8000-000000000002', [
            'audit' => [[
                'student_id' => 'STUDENT-PII-123',
                'student_name' => 'Student Example',
                'column_name' => 'Email',
                'original_value' => 'private-before@example.com',
                'updated_value' => 'private-after@example.com',
                'reason' => 'Manually edited during review.',
                'date_time' => '2026-12-15T02:32:00+00:00',
                'user' => 'Approved Staff',
            ]],
        ]);

        $this->get(route('admin.audit'))
            ->assertOk()
            ->assertSee('Manual record correction')
            ->assertSee('Email')
            ->assertSee('Approved Staff')
            ->assertDontSee('STUDENT-PII-123')
            ->assertDontSee('Student Example')
            ->assertDontSee('private-before@example.com')
            ->assertDontSee('private-after@example.com');
    }

    public function test_admin_bootstrap_command_promotes_an_existing_account_and_reports_missing_accounts(): void
    {
        $user = User::factory()->create([
            'email' => 'bootstrap@example.com',
            'account_status' => 'pending',
        ]);

        $this->artisan('app:make-admin', ['email' => 'BOOTSTRAP@example.com'])
            ->expectsOutput('bootstrap@example.com is now an administrator.')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->isApproved());

        $this->artisan('app:make-admin', ['email' => 'missing@example.com'])
            ->expectsOutput('No account was found for that email address.')
            ->assertExitCode(1);
    }

    public function test_workbook_reset_keeps_its_admin_audit_event_after_deleting_files(): void
    {
        $staff = User::factory()->create();
        Storage::fake('local');
        $this->actingAs($staff)
            ->post(route('workbooks.upload'), [
                'workbook' => $this->makeWorkbook(),
            ])
            ->assertRedirect(route('workbooks.index'));
        $workbookId = session('workbook_job');

        $this->post(route('workbooks.reset'))
            ->assertRedirect(route('workbooks.index'));

        Storage::disk('local')->assertMissing("workbooks/{$workbookId}/state.json");
        $this->assertDatabaseHas('admin_audit_events', [
            'workbook_id' => $workbookId,
            'action' => 'Workbook session reset',
        ]);

        $this->createAdministrator();
        $this->get(route('admin.audit'))
            ->assertOk()
            ->assertSee('Workbook session reset');
    }

    private function createAdministrator(): User
    {
        $administrator = User::factory()->create();
        $administrator->forceFill([
            'is_admin' => true,
            'account_status' => 'approved',
        ])->save();
        $this->actingAs($administrator);

        return $administrator;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeWorkbookState(string $workbookId, array $overrides = []): void
    {
        $state = array_replace([
            'job_id' => $workbookId,
            'created_at' => '2026-12-15T00:00:00+00:00',
            'uploaded_by_name' => 'Approved Staff',
            'original_file_name' => 'original-source.xlsx',
            'original_name' => 'original-source.xlsx',
            'records' => [[
                'issues' => [],
                'values' => ['name' => 'Student Example', 'id' => 'STUDENT-PII-123'],
            ]],
            'field_columns' => [],
            'audit' => [],
            'export_history' => [],
        ], $overrides);
        Storage::disk('local')->put(
            "workbooks/{$workbookId}/state.json",
            json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    private function makeWorkbook(): UploadedFile
    {
        $workbook = new Spreadsheet;
        $workbook->getActiveSheet()->fromArray([
            [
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
            ],
            [
                'S-001',
                'Ada Example',
                '',
                '000000000001',
                '',
                'FEMALE',
                '1',
                '09123456789',
                'ada@example.com',
                'Example University',
                '12345678-1234-1234-1234-123456789abc',
                '2000-01-02',
            ],
        ]);
        $temporaryFile = tempnam(sys_get_temp_dir(), 'admin-audit-test-');
        (new Xlsx($workbook))->save($temporaryFile);
        $workbook->disconnectWorksheets();
        $contents = file_get_contents($temporaryFile);
        unlink($temporaryFile);

        if ($contents === false) {
            throw new \RuntimeException('Unable to read the generated test workbook.');
        }

        return UploadedFile::fake()->createWithContent('masterlist.xlsx', $contents);
    }
}
