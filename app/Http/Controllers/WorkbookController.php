<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminAuditLogger;
use App\Services\WorkbookCleaner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkbookController extends Controller
{
    private const PAGE_SIZE = 10;

    public function index(Request $request, WorkbookCleaner $cleaner): View
    {
        $validatedQuery = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $state = null;
        $jobId = $request->session()->get('workbook_job');

        if (is_string($jobId) && Str::isUuid($jobId)) {
            if (Storage::disk('local')->exists('workbooks/'.$jobId.'/archive.json')) {
                $request->session()->forget('workbook_job');
                $jobId = null;
                $request->session()->flash(
                    'status',
                    'This workbook was archived by an administrator. Its files and review history have been retained.',
                );
            } else {
                $state = $this->loadState($jobId);
            }
        } else {
            $request->session()->forget('workbook_job');
            $jobId = null;
        }

        if ($state === null) {
            $actor = $request->user();
            $restoredJobId = $actor instanceof User ? $this->restoredWorkbookFor($actor) : null;

            if ($restoredJobId !== null) {
                $jobId = $restoredJobId;
                $request->session()->put('workbook_job', $jobId);
                $state = $this->loadState($jobId);
            }
        }

        if ($state !== null && is_string($jobId)) {
            $state = $this->ensureCurrentValidationState($jobId, $state, $cleaner);
        }

        $summary = $state === null ? null : $cleaner->summary($state);
        $needsReviewOnly = $request->query('filter') === 'needs_review';
        $issueCategory = $request->query('issue');
        $issueCategories = ['missing_required', 'invalid_format', 'data_inconsistency', 'duplicate_record'];
        $issueCategory = is_string($issueCategory) && in_array($issueCategory, $issueCategories, true)
            ? $issueCategory
            : null;
        $search = trim($validatedQuery['q'] ?? '');
        $recordQuery = $request->query('record');
        $isRecordReview = $state !== null && $recordQuery !== null;
        $recordIndex = null;
        $visibleRecords = $state['records'] ?? [];

        if ($isRecordReview) {
            abort_unless(is_string($recordQuery), 404);
            $recordIndex = filter_var($recordQuery, FILTER_VALIDATE_INT);

            abort_unless(
                is_int($recordIndex) && array_key_exists($recordIndex, $visibleRecords),
                404,
            );

            $visibleRecords = [$recordIndex => $visibleRecords[$recordIndex]];
        } elseif ($needsReviewOnly) {
            $visibleRecords = array_filter(
                $visibleRecords,
                fn (array $record): bool => $record['issues'] !== [],
            );
        }

        if (! $isRecordReview && $issueCategory !== null) {
            $visibleRecords = array_filter(
                $visibleRecords,
                fn (array $record): bool => $this->recordHasIssueCategory($record, $issueCategory),
            );
        }

        if (! $isRecordReview && $search !== '' && $state !== null) {
            $normalizedSearch = mb_strtolower($search);
            $visibleRecords = array_filter(
                $visibleRecords,
                function (array $record) use ($cleaner, $state, $normalizedSearch): bool {
                    $studentId = (string) ($record['values'][$state['field_columns']['student_id'] ?? -1] ?? '');
                    $studentName = $cleaner->studentDisplayName($record, $state);

                    return str_contains(mb_strtolower($studentId), $normalizedSearch)
                        || str_contains(mb_strtolower($studentName), $normalizedSearch);
                },
            );
        }

        $visibleRecordCount = count($visibleRecords);
        $currentPage = max(1, (int) $request->query('page', 1));
        $lastPage = max(1, (int) ceil($visibleRecordCount / self::PAGE_SIZE));
        $currentPage = min($currentPage, $lastPage);
        $records = array_slice($visibleRecords, ($currentPage - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true);
        $missingSourceColumns = [];
        $studentNames = [];
        $issueSummary = $state === null ? [] : $this->issueSummary($state['records']);

        if ($state !== null) {
            foreach ($records as $visibleRecordIndex => $record) {
                $studentNames[$visibleRecordIndex] = $cleaner->studentDisplayName($record, $state);
            }

            $missingSourceColumns = array_values(array_unique(array_column(
                array_filter(
                    $state['audit'],
                    fn (array $entry): bool => ($entry['original_value'] ?? null) === '[COLUMN MISSING]',
                ),
                'column_name',
            )));
        }

        $editableFields = [
            'student_id' => 'Student ID No.',
            'student_name' => 'Student Name',
            'sex' => 'Sex',
            'birthdate' => 'Birthdate',
            'year_level' => 'Year Level',
            'lrn' => 'LRN',
            'philsys_id' => 'PhilSys ID No.',
            'fourps_id' => "4P's ID No.",
            'contact_number' => 'Contact Number',
            'email' => 'Email',
            'hei_name' => 'HEI / Institution',
        ];

        if ($state !== null) {
            $editableFields = array_filter(
                $editableFields,
                fn (string $field): bool => $field === 'hei_name' || isset($state['field_columns'][$field]),
                ARRAY_FILTER_USE_KEY,
            );
        }

        return view('workbooks.index', [
            'state' => $state,
            'summary' => $summary,
            'records' => $records,
            'studentNames' => $studentNames,
            'issueSummary' => $issueSummary,
            'editableFields' => $editableFields,
            'fieldColumns' => $state['field_columns'] ?? [],
            'missingSourceColumns' => $missingSourceColumns,
            'pageSize' => self::PAGE_SIZE,
            'needsReviewOnly' => $needsReviewOnly,
            'issueCategory' => $issueCategory,
            'search' => $search,
            'isRecordReview' => $isRecordReview,
            'selectedRecordIndex' => $recordIndex,
            'visibleRecordCount' => $visibleRecordCount,
            'currentPage' => $currentPage,
            'lastPage' => $lastPage,
        ]);
    }

    public function nextUnresolved(Request $request, string $jobId, WorkbookCleaner $cleaner): RedirectResponse
    {
        $state = $this->loadOwnedState($request, $jobId);
        $state = $this->ensureCurrentValidationState($jobId, $state, $cleaner);
        $validated = $request->validate([
            'current' => ['sometimes', 'integer', 'min:0'],
        ]);
        $currentRecordIndex = isset($validated['current']) ? (int) $validated['current'] : null;

        if ($currentRecordIndex !== null) {
            abort_unless(array_key_exists($currentRecordIndex, $state['records']), 404);
        }

        $recordIndexes = array_keys($state['records']);
        $currentPosition = $currentRecordIndex === null
            ? false
            : array_search($currentRecordIndex, $recordIndexes, true);
        $candidateIndexes = $currentPosition === false
            ? $recordIndexes
            : array_merge(
                array_slice($recordIndexes, $currentPosition + 1),
                array_slice($recordIndexes, 0, $currentPosition),
            );

        foreach ($candidateIndexes as $recordIndex) {
            if (($state['records'][$recordIndex]['issues'] ?? []) !== []) {
                return redirect()->route('workbooks.index', ['record' => $recordIndex]);
            }
        }

        $summary = $cleaner->summary($state);

        if ($summary['needs_review'] === 0) {
            return redirect()->route('workbooks.index')
                ->with('status', 'All records are fully validated. You can continue to export.');
        }

        if (
            $currentRecordIndex !== null
            && ($state['records'][$currentRecordIndex]['issues'] ?? []) !== []
        ) {
            return redirect()->route('workbooks.index', ['record' => $currentRecordIndex])
                ->with('status', 'This is the only unresolved record remaining. Resolve its issues to complete the review.');
        }

        return redirect()->route('workbooks.index', ['filter' => 'needs_review'])
            ->withErrors(['workbook' => 'Unresolved records remain, but none could be opened. Refresh the workbook and try again.']);
    }

    public function audit(Request $request, string $jobId): RedirectResponse
    {
        abort_unless($this->authenticatedUser($request)->isAdmin(), 403);
        abort_unless(Str::isUuid($jobId), 404);

        return redirect()->route('admin.audit', ['workbook' => $jobId]);
    }

    public function exportPage(Request $request, string $jobId, WorkbookCleaner $cleaner): View
    {
        $state = $this->loadOwnedState($request, $jobId);
        $state = $this->ensureCurrentValidationState($jobId, $state, $cleaner);
        $summary = $cleaner->summary($state);

        return view('workbooks.export', [
            'state' => $state,
            'summary' => $summary,
            'exportReady' => $summary['records'] > 0 && $summary['needs_review'] === 0,
            'exportHistory' => array_reverse($state['export_history'] ?? []),
        ]);
    }

    public function upload(Request $request, WorkbookCleaner $cleaner, AdminAuditLogger $auditLogger): RedirectResponse
    {
        $actor = $this->authenticatedUser($request);
        $validated = $request->validate([
            'workbook' => ['required', 'file', 'max:20480', 'mimes:xlsx', 'extensions:xlsx'],
        ]);

        try {
            $state = $cleaner->import(
                $validated['workbook']->getRealPath(),
                $validated['workbook']->getClientOriginalName(),
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['workbook' => $exception->getMessage()]);
        } catch (PhpSpreadsheetException $exception) {
            Log::warning('Unable to parse uploaded workbook.', ['exception' => $exception]);

            return back()->withErrors([
                'workbook' => 'The workbook could not be read. Upload a valid, unencrypted .xlsx file.',
            ]);
        }

        foreach ($state['audit'] as &$entry) {
            $entry['user'] = $actor->name;
            $entry['user_id'] = $actor->getKey();
        }
        unset($entry);

        $jobId = (string) Str::uuid();
        if (! Storage::disk('local')->putFileAs('workbooks/'.$jobId, $validated['workbook'], 'original.xlsx')) {
            return back()->withErrors(['workbook' => 'The original workbook could not be saved safely. Please try again.']);
        }

        $state['job_id'] = $jobId;
        $state['uploaded_by_id'] = $actor->getKey();
        $state['uploaded_by_name'] = $actor->name;
        $this->saveState($jobId, $state);
        $request->session()->put('workbook_job', $jobId);
        $auditLogger->record($actor, 'Workbook uploaded', $jobId);
        $auditLogger->recordGroupedChanges($actor, $jobId, $state['audit'], 'Automatic validation adjustment');

        return redirect()->route('workbooks.index')->with('status', 'Workbook loaded. Review every flagged value before exporting.');
    }

    public function review(Request $request, string $jobId, WorkbookCleaner $cleaner, AdminAuditLogger $auditLogger): RedirectResponse|JsonResponse
    {
        $actor = $this->authenticatedUser($request);
        $state = $this->loadOwnedState($request, $jobId);
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*' => ['array'],
            'rows.*.*' => ['nullable', 'string', 'max:1000'],
        ]);

        $existingAuditCount = count($state['audit'] ?? []);
        $state = $cleaner->applyReview($state, $validated['rows']);
        $newAuditEntries = array_slice($state['audit'], $existingAuditCount, null, true);
        foreach (array_keys($newAuditEntries) as $auditIndex) {
            $state['audit'][$auditIndex]['user'] = $actor->name;
            $state['audit'][$auditIndex]['user_id'] = $actor->getKey();
        }
        $this->saveState($jobId, $state);
        $auditLogger->recordGroupedChanges($actor, $jobId, $newAuditEntries, 'Manual record correction');

        if ($request->expectsJson()) {
            $reviewedRecords = [];

            foreach ($validated['rows'] as $recordIndex => $submittedRow) {
                $recordIndex = filter_var($recordIndex, FILTER_VALIDATE_INT);

                if ($recordIndex === false || ! isset($state['records'][$recordIndex]) || ! is_array($submittedRow)) {
                    continue;
                }

                $record = $state['records'][$recordIndex];
                $values = [];

                foreach ($state['field_columns'] as $field => $column) {
                    if (array_key_exists($column, $record['values'])) {
                        $values[$field] = (string) $record['values'][$column];
                    }
                }

                $values['hei_name'] ??= (string) ($record['hei_name_override'] ?? '');
                $reviewedRecords[$recordIndex] = [
                    'values' => $values,
                    'display_name' => $cleaner->studentDisplayName($record, $state),
                    'issues' => array_map(
                        fn (array $issue): array => [
                            'field' => $issue['field'],
                            'code' => $issue['code'],
                        ],
                        $record['issues'],
                    ),
                    'status' => $record['status'],
                ];
            }

            return response()->json([
                'saved' => true,
                'records' => $reviewedRecords,
                'summary' => $cleaner->summary($state),
            ]);
        }

        $query = ['page' => max(1, (int) $request->query('page', 1))];

        if ($request->query('filter') === 'needs_review') {
            $query['filter'] = 'needs_review';
        }

        foreach (['issue', 'q', 'record'] as $queryKey) {
            $queryValue = $request->query($queryKey);

            if (is_string($queryValue) && $queryValue !== '') {
                $query[$queryKey] = $queryValue;
            }
        }

        return redirect()->route('workbooks.index', $query)
            ->with('review_saved', 'All changes saved successfully. Any remaining validation issues are still listed for review.');
    }

    public function download(Request $request, string $jobId, WorkbookCleaner $cleaner, AdminAuditLogger $auditLogger): BinaryFileResponse|RedirectResponse
    {
        $actor = $this->authenticatedUser($request);
        $state = $this->loadOwnedState($request, $jobId);
        $state = $cleaner->revalidate($state);
        $this->saveState($jobId, $state);

        $summary = $cleaner->summary($state);

        if ($summary['needs_review'] > 0) {
            return redirect()->route('workbooks.index')
                ->withErrors(['workbook' => 'Export blocked: resolve every validation issue before downloading the masterlist.']);
        }

        $path = 'workbooks/'.$jobId.'/final-cleaned-masterlist.xlsx';
        $cleaner->export($state, Storage::disk('local')->path($path));
        $baseName = Str::slug(pathinfo($state['original_name'], PATHINFO_FILENAME)) ?: 'student-masterlist';
        $downloadName = $baseName.'-FINAL-CLEANED-MASTERLIST.xlsx';
        $state['export_history'] ??= [];
        $state['export_history'][] = [
            'file_name' => $downloadName,
            'downloaded_at' => now()->toIso8601String(),
            'user' => $actor->name,
        ];
        $this->saveState($jobId, $state);
        $auditLogger->record($actor, 'Cleaned workbook exported', $jobId);

        return response()->download(
            Storage::disk('local')->path($path),
            $downloadName,
        );
    }

    public function reset(Request $request, AdminAuditLogger $auditLogger): RedirectResponse
    {
        $actor = $this->authenticatedUser($request);
        $jobId = $request->session()->get('workbook_job');

        if (is_string($jobId) && Str::isUuid($jobId)) {
            if (Storage::disk('local')->exists('workbooks/'.$jobId.'/archive.json')) {
                $request->session()->forget('workbook_job');

                return redirect()->route('workbooks.index')
                    ->with('status', 'This workbook has been archived and retained. Ask an administrator to restore it before making changes.');
            }

            $auditLogger->record($actor, 'Workbook session reset', $jobId);
            Storage::disk('local')->deleteDirectory('workbooks/'.$jobId);
        }

        $request->session()->forget('workbook_job');

        return redirect()->route('workbooks.index')->with('status', 'The current workbook and its private working files were discarded.');
    }

    private function loadOwnedState(Request $request, string $jobId): array
    {
        abort_unless(Str::isUuid($jobId) && $request->session()->get('workbook_job') === $jobId, 404);
        abort_if(Storage::disk('local')->exists('workbooks/'.$jobId.'/archive.json'), 404);

        return $this->loadState($jobId) ?? abort(404);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function ensureCurrentValidationState(string $jobId, array $state, WorkbookCleaner $cleaner): array
    {
        if (($state['validation_version'] ?? null) === WorkbookCleaner::CURRENT_VALIDATION_VERSION) {
            return $state;
        }

        $state = $cleaner->restoreOptionalFieldColumns($state);
        $state = $cleaner->standardizeMissingLrn($state, false);
        $state = $cleaner->standardizeMissingSexFromStudentProfile($state, false);
        $state = $cleaner->standardizeYearLevels($state);
        $state = $cleaner->applyHeiNameLookup($state, false, false);
        $state = $cleaner->revalidate($state);
        $state['validation_version'] = WorkbookCleaner::CURRENT_VALIDATION_VERSION;
        $this->saveState($jobId, $state);

        return $state;
    }

    private function loadState(string $jobId): ?array
    {
        $path = 'workbooks/'.$jobId.'/state.json';

        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        $state = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);

        return is_array($state) ? $state : null;
    }

    private function restoredWorkbookFor(User $actor): ?string
    {
        $disk = Storage::disk('local');
        $latestWorkbookId = null;
        $latestRestoredTimestamp = null;

        foreach ($disk->directories('workbooks') as $directory) {
            $restoredPath = $directory.'/restored.json';

            if (
                ! $disk->exists($restoredPath)
                || $disk->exists($directory.'/archive.json')
                || ! $disk->exists($directory.'/state.json')
            ) {
                continue;
            }

            $state = json_decode($disk->get($directory.'/state.json'), true, 512, JSON_THROW_ON_ERROR);
            $restore = json_decode($disk->get($restoredPath), true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($state) || ! is_array($restore) || ! is_string($restore['restored_at'] ?? null)) {
                throw new \RuntimeException('A restored workbook marker or review state is invalid.');
            }

            $ownerId = filter_var($state['uploaded_by_id'] ?? null, FILTER_VALIDATE_INT);

            if ($ownerId === false || $ownerId !== $actor->getKey()) {
                continue;
            }

            $workbookId = (string) ($state['job_id'] ?? Str::afterLast($directory, '/'));
            $restoredTimestamp = strtotime($restore['restored_at']);

            if (! Str::isUuid($workbookId) || $restoredTimestamp === false) {
                throw new \RuntimeException('A restored workbook marker contains invalid metadata.');
            }

            if ($latestRestoredTimestamp === null || $restoredTimestamp > $latestRestoredTimestamp) {
                $latestWorkbookId = $workbookId;
                $latestRestoredTimestamp = $restoredTimestamp;
            }
        }

        return $latestWorkbookId;
    }

    private function saveState(string $jobId, array $state): void
    {
        abort_if(Storage::disk('local')->exists('workbooks/'.$jobId.'/archive.json'), 404);

        $saved = Storage::disk('local')->put(
            'workbooks/'.$jobId.'/state.json',
            json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );

        if (! $saved) {
            throw new \RuntimeException('The private workbook review state could not be saved.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @return array<int, array{key: string, label: string, count: int, fields: array<int, string>}>
     */
    private function issueSummary(array $records): array
    {
        $categories = [
            'missing_required' => ['label' => 'Missing required field', 'count' => 0, 'fields' => []],
            'invalid_format' => ['label' => 'Invalid format', 'count' => 0, 'fields' => []],
            'data_inconsistency' => ['label' => 'Data inconsistency', 'count' => 0, 'fields' => []],
            'duplicate_record' => ['label' => 'Duplicate record', 'count' => 0, 'fields' => []],
        ];

        foreach ($records as $record) {
            foreach ($record['issues'] as $issue) {
                $category = $this->categoryForIssue($issue);
                $categories[$category]['count']++;

                $field = is_string($issue['field'] ?? null) ? $issue['field'] : 'record';
                $fieldLabel = match ($field) {
                    'student_id' => 'Student ID',
                    'student_name' => 'Student name',
                    'sex' => 'Sex',
                    'birthdate' => 'Birthdate',
                    'year_level' => 'Year level',
                    'lrn' => 'LRN',
                    'philsys_id' => 'PhilSys ID',
                    'fourps_id' => "4P's ID",
                    'contact_number' => 'Contact number',
                    'email' => 'Email',
                    'hei_name' => 'HEI / Institution',
                    'hei_reference' => 'HEI UIID',
                    'hei_uuid' => 'HEI UUID',
                    default => ucfirst(str_replace('_', ' ', $field)),
                };

                if (! in_array($fieldLabel, $categories[$category]['fields'], true)) {
                    $categories[$category]['fields'][] = $fieldLabel;
                }
            }
        }

        $summary = [];

        foreach ($categories as $key => $category) {
            if ($category['count'] === 0) {
                continue;
            }

            $summary[] = ['key' => $key, ...$category];
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function recordHasIssueCategory(array $record, string $category): bool
    {
        foreach ($record['issues'] as $issue) {
            if ($this->categoryForIssue($issue) === $category) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $issue
     */
    private function categoryForIssue(array $issue): string
    {
        if ($issue['code'] === 'duplicate') {
            return 'duplicate_record';
        }

        if ($issue['code'] === 'required' || str_starts_with($issue['message'], 'MISSING')) {
            return 'missing_required';
        }

        if ($issue['code'] === 'invalid') {
            return 'invalid_format';
        }

        return 'data_inconsistency';
    }
}
