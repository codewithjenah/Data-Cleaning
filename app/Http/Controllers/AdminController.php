<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditEvent;
use App\Models\User;
use App\Services\AdminAuditLogger;
use App\Services\WorkbookCleaner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private const PAGE_SIZE = 10;

    private const HIDDEN_AUDIT_ACTIONS = [
        'Successful sign-in',
        'Failed sign-in attempt',
        'Blocked sign-in attempt',
        'Signed out',
    ];

    public function index(Request $request, WorkbookCleaner $cleaner): View
    {
        $allWorkbooks = $this->workspaceData($cleaner)['workbooks'];
        $workbooks = array_values(array_filter(
            $allWorkbooks,
            fn (array $workbook): bool => $workbook['status'] === 'active',
        ));
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,validated,needs_review'],
        ]);
        $filteredWorkbooks = $this->filterWorkbooks($workbooks, $validated);
        $insights = $this->dashboardInsights($allWorkbooks);
        $staffCounts = $this->staffCounts();

        return view('admin.index', [
            ...$staffCounts,
            'adminCount' => User::query()->where('is_admin', true)->count(),
            'workbookCount' => count($workbooks),
            'archivedCount' => count($allWorkbooks) - count($workbooks),
            'unresolvedCount' => array_sum(array_column($workbooks, 'needs_review')),
            'reviewWorkbookCount' => count(array_filter(
                $workbooks,
                fn (array $workbook): bool => $workbook['needs_review'] > 0,
            )),
            'monthlyUploads' => $insights,
            'monthlyUploadMaximum' => max(array_column($insights, 'count') ?: [0]),
            'workbooks' => $this->paginate($request, $filteredWorkbooks),
            'workbookFilters' => [
                'search' => $validated['search'] ?? '',
                'status' => $validated['status'] ?? 'all',
            ],
        ]);
    }

    public function staff(WorkbookCleaner $cleaner): View
    {
        $staffActivity = Cache::remember(
            'admin:staff:'.$this->auditVersion(), 3600,
            fn () => $this->staffActivitySummary($cleaner),
        );

        return view('admin.staff', [
            ...$this->staffCounts(),
            'users' => User::query()
                ->where('is_admin', false)
                ->orderByRaw("CASE WHEN account_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')
                ->paginate(20),
            'activityByStaffId' => $staffActivity['by_staff_id'],
            'uploadCount' => $staffActivity['upload_count'],
            'actionCount' => $staffActivity['action_count'],
        ]);
    }

    public function activity(): RedirectResponse
    {
        return redirect()->route('admin.staff.index');
    }

    /**
     * @return array{
     *     by_staff_id: array<int, array{name: string, account_status: string, uploads: int, actions: int, last_activity: ?string, last_activity_timestamp: int}>,
     *     upload_count: int,
     *     action_count: int
     * }
     */
    private function staffActivitySummary(WorkbookCleaner $cleaner): array
    {
        $staffById = User::query()
            ->where('is_admin', false)
            ->get(['id', 'name', 'account_status'])
            ->mapWithKeys(fn (User $user): array => [
                $user->getKey() => [
                    'name' => $user->name,
                    'account_status' => $user->account_status,
                    'uploads' => 0,
                    'actions' => 0,
                    'last_activity' => null,
                    'last_activity_timestamp' => 0,
                ],
            ])
            ->all();
        $actions = [];

        foreach ($staffById === [] ? [] : $this->auditEntries([], $cleaner, $actions) as $entry) {
            $actorId = $entry['actor_user_id'] ?? null;

            if (! is_int($actorId) || ! isset($staffById[$actorId])) {
                continue;
            }

            if ($entry['action'] === 'Workbook uploaded') {
                $staffById[$actorId]['uploads']++;
            } else {
                $staffById[$actorId]['actions']++;
            }

            $timestamp = (int) $entry['sort_timestamp'];

            if ($timestamp > $staffById[$actorId]['last_activity_timestamp']) {
                $staffById[$actorId]['last_activity_timestamp'] = $timestamp;
                $staffById[$actorId]['last_activity'] = $entry['created_at'];
            }
        }

        return [
            'by_staff_id' => $staffById,
            'upload_count' => array_sum(array_column($staffById, 'uploads')),
            'action_count' => array_sum(array_column($staffById, 'actions')),
        ];
    }

    public function archive(Request $request, WorkbookCleaner $cleaner): View
    {
        $archivedWorkbooks = array_values(array_filter(
            $this->workspaceData($cleaner)['workbooks'],
            fn (array $workbook): bool => $workbook['status'] === 'archived',
        ));

        return view('admin.archive', [
            ...$this->staffCounts(),
            'workbooks' => $this->paginate($request, $archivedWorkbooks),
        ]);
    }

    public function updateArchive(
        Request $request,
        string $workbookId,
        AdminAuditLogger $auditLogger,
    ): RedirectResponse {
        abort_unless(Str::isUuid($workbookId), 404);
        $validated = $request->validate([
            'status' => ['required', 'in:active,archived'],
        ]);

        $disk = Storage::disk('local');
        $directory = 'workbooks/'.$workbookId;
        abort_unless($disk->exists($directory.'/state.json'), 404);

        $archivePath = $directory.'/archive.json';
        $isArchived = $disk->exists($archivePath);
        $shouldArchive = $validated['status'] === 'archived';

        if ($isArchived === $shouldArchive) {
            return redirect()->route($shouldArchive ? 'admin.archive.index' : 'admin.index')
                ->with('status', $shouldArchive
                    ? 'This workbook is already archived.'
                    : 'This workbook is already active.');
        }

        $administrator = $this->administrator($request);

        if ($shouldArchive) {
            $saved = $disk->put($archivePath, json_encode([
                'archived_at' => now()->toIso8601String(),
                'archived_by' => $administrator->name,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if (! $saved) {
                throw new \RuntimeException('The workbook archive marker could not be saved.');
            }
        } else {
            $restored = $disk->put($directory.'/restored.json', json_encode([
                'restored_at' => now()->toIso8601String(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if (! $restored) {
                throw new \RuntimeException('The workbook restoration marker could not be saved.');
            }

            if (! $disk->delete($archivePath)) {
                throw new \RuntimeException('The workbook archive marker could not be removed.');
            }
        }

        $auditLogger->record(
            $administrator,
            $shouldArchive ? 'Workbook session archived' : 'Workbook session restored',
            $workbookId,
        );

        return redirect()->route($shouldArchive ? 'admin.archive.index' : 'admin.index')
            ->with('status', $shouldArchive
                ? 'Workbook archived. Its files and review data have been retained.'
                : 'Workbook restored and available to its staff owner again.');
    }

    public function audit(Request $request, WorkbookCleaner $cleaner): View
    {
        $filters = $this->validatedAuditFilters($request);
        // Only cache the landing page, never the full audit or arbitrary search terms.
        if ($filters === [] && $request->integer('page', 1) === 1) {
            [$rows, $total, $actions] = Cache::remember(
                'admin:audit:'.$this->auditVersion(), 3600,
                function () use ($cleaner): array {
                    $actions = [];
                    $entries = $this->auditEntries([], $cleaner, $actions);

                    return [array_slice($entries, 0, self::PAGE_SIZE), count($entries), $actions];
                },
            );
            $entries = new LengthAwarePaginator($rows, $total, self::PAGE_SIZE, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);
        } else {
            $actions = [];
            $entries = $this->paginate($request, $this->auditEntries($filters, $cleaner, $actions));
        }

        return view('admin.audit', [
            ...$this->staffCounts(),
            'entries' => $entries,
            'filters' => $filters,
            'actions' => $actions,
        ]);
    }

    public function exportAudit(Request $request, WorkbookCleaner $cleaner): StreamedResponse
    {
        $filters = $this->validatedAuditFilters($request);
        $actions = [];
        $entries = $this->auditEntries($filters, $cleaner, $actions);

        return response()->streamDownload(function () use ($entries): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new \RuntimeException('The audit CSV export could not be opened.');
            }

            if (fwrite($stream, "\xEF\xBB\xBF") === false || fputcsv($stream, [
                'Date and Time',
                'Administrator / Staff',
                'Role',
                'Workbook',
                'Action',
                'Field',
                'Changes',
                'Account Affected',
            ], ',', '"', '') === false) {
                fclose($stream);

                throw new \RuntimeException('The audit CSV header could not be written.');
            }

            foreach ($entries as $entry) {
                if (fputcsv($stream, [
                    $this->safeCsvValue((string) ($entry['created_at'] ?? '')),
                    $this->safeCsvValue((string) $entry['actor']),
                    $this->safeCsvValue((string) ($entry['actor_role'] ?? 'Unknown')),
                    $this->safeCsvValue((string) ($entry['workbook_id'] ?? '')),
                    $this->safeCsvValue((string) $entry['action']),
                    $this->safeCsvValue((string) $entry['field_name']),
                    $this->safeCsvValue((string) $entry['change_count']),
                    $this->safeCsvValue((string) $entry['subject_name']),
                ], ',', '"', '') === false) {
                    fclose($stream);

                    throw new \RuntimeException('An audit CSV row could not be written.');
                }
            }

            fclose($stream);
        }, 'system-audit-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function approve(Request $request, User $user, AdminAuditLogger $auditLogger): RedirectResponse
    {
        $administrator = $this->administrator($request);
        $status = DB::transaction(function () use ($user, $administrator, $auditLogger): string {
            $user->refreshForUpdate();
            abort_unless(! $user->isAdmin(), 404);

            if ($user->isApproved()) {
                return 'This staff account is already approved.';
            }

            abort_unless($user->account_status === 'pending', 404);
            $user->forceFill([
                'account_status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $administrator->getKey(),
            ])->save();
            $auditLogger->record(
                $administrator,
                'Staff account approved',
                subject: $user,
            );

            return 'Staff account approved. The user can now sign in.';
        });

        return redirect()->route('admin.staff.index', [
            'page' => max(1, $request->integer('page', 1)),
        ])
            ->with('status', $status);
    }

    public function updateStaffStatus(Request $request, User $user, AdminAuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,suspended'],
        ]);
        abort_unless(
            ! $user->isAdmin()
            && in_array($user->account_status, ['approved', 'suspended'], true)
            && $user->account_status !== $validated['status'],
            404,
        );

        $administrator = $this->administrator($request);
        $isReactivating = $validated['status'] === 'approved';
        $user->forceFill([
            'account_status' => $validated['status'],
            'approved_at' => $isReactivating ? now() : $user->approved_at,
            'approved_by' => $isReactivating ? $administrator->getKey() : $user->approved_by,
        ])->save();
        $auditLogger->record(
            $administrator,
            $isReactivating ? 'Staff account reactivated' : 'Staff account suspended',
            subject: $user,
        );

        return redirect()->route('admin.staff.index')
            ->with('status', $isReactivating
                ? 'Staff account reactivated. The user can now sign in.'
                : 'Staff account suspended. The user can no longer sign in.');
    }

    public function workbookAudit(string $jobId): RedirectResponse
    {
        abort_unless(Str::isUuid($jobId), 404);

        return redirect()->route('admin.audit', ['workbook' => $jobId]);
    }

    private function administrator(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $user;
    }

    /**
     * @return array{staffCount: int, pendingCount: int}
     */
    private function staffCounts(): array
    {
        return [
            'staffCount' => User::query()->where('is_admin', false)->count(),
            'pendingCount' => User::query()
                ->where('is_admin', false)
                ->where('account_status', 'pending')
                ->count(),
        ];
    }

    /**
     * @param  array<int, array<string, int|string>>  $workbooks
     * @param  array<string, string|null>  $filters
     * @return array<int, array<string, int|string>>
     */
    private function filterWorkbooks(array $workbooks, array $filters): array
    {
        $search = Str::lower(trim($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        return array_values(array_filter($workbooks, function (array $workbook) use ($search, $status): bool {
            if ($search !== '') {
                $searchable = Str::lower(implode(' ', [
                    (string) $workbook['label'],
                    (string) $workbook['workbook_id'],
                    (string) $workbook['owner_name'],
                ]));

                if (! Str::contains($searchable, $search)) {
                    return false;
                }
            }

            if ($status === 'validated' && $workbook['needs_review'] > 0) {
                return false;
            }

            if ($status === 'needs_review' && $workbook['needs_review'] === 0) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @param  array<int, array<string, int|string>>  $workbooks
     * @return array<int, array{label: string, count: int, width: int}>
     */
    private function dashboardInsights(array $workbooks): array
    {
        $currentMonth = now()->startOfMonth();
        $months = [];

        for ($offset = 5; $offset >= 0; $offset--) {
            $month = $currentMonth->copy()->subMonths($offset);
            $months[$month->format('Y-m')] = [
                'label' => $month->format('M Y'),
                'count' => 0,
                'width' => 0,
            ];
        }

        foreach ($workbooks as $workbook) {
            $timestamp = strtotime((string) $workbook['created_at']);

            if ($timestamp === false) {
                continue;
            }

            $monthKey = date('Y-m', $timestamp);

            if (isset($months[$monthKey])) {
                $months[$monthKey]['count']++;
            }
        }

        $maximum = max(array_column($months, 'count') ?: [0]);

        foreach ($months as &$month) {
            $month['width'] = $maximum === 0 ? 0 : (int) round(($month['count'] / $maximum) * 100);
        }
        unset($month);

        return array_values($months);
    }

    /**
     * @return array<string, string|null>
     */
    private function validatedAuditFilters(Request $request): array
    {
        return $request->validate([
            'workbook' => ['nullable', 'uuid'],
            'actor_type' => ['nullable', 'in:admin,staff'],
            'actor' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
    }

    /**
     * @param  array<string, string|null>  $filters
     * @param  array<int, string>  $actions
     * @return array<int, array<string, int|string|null>>
     */
    private function auditEntries(array $filters, WorkbookCleaner $cleaner, array &$actions): array
    {
        $databaseEvents = AdminAuditEvent::query()
            ->whereNotIn('action', self::HIDDEN_AUDIT_ACTIONS)
            ->when(
                $filters['workbook'] ?? null,
                fn ($query, string $workbookId) => $query->where('workbook_id', $workbookId),
            )
            ->latest('created_at')
            ->get()
            ->map(fn (AdminAuditEvent $event): array => [
                'created_at' => $event->created_at?->toIso8601String(),
                'actor_user_id' => $this->actorId($event->actor_user_id),
                'actor' => $event->actor_name,
                'workbook_id' => $event->workbook_id,
                'action' => $event->action,
                'field_name' => $event->field_name ?? '—',
                'subject_name' => $event->subject_name ?? '—',
                'change_count' => $event->change_count,
                'sort_timestamp' => $event->created_at?->getTimestamp() ?? 0,
            ])
            ->all();
        $workspaceData = $this->workspaceData($cleaner, includeLegacyAudit: true);
        $entries = array_merge(
            $databaseEvents,
            array_filter(
                $workspaceData['legacy_audit'],
                fn (array $entry): bool => ! isset($filters['workbook'])
                    || $entry['workbook_id'] === $filters['workbook'],
            ),
        );
        $actions = array_values(array_unique(array_column($entries, 'action')));
        sort($actions);
        $actorIds = array_values(array_unique(array_filter(
            array_column($entries, 'actor_user_id'),
            fn (mixed $actorId): bool => is_int($actorId),
        )));
        $actorRoles = User::query()
            ->whereIn('id', $actorIds)
            ->get(['id', 'is_admin'])
            ->mapWithKeys(fn (User $user): array => [
                $user->getKey() => $user->isAdmin() ? 'admin' : 'staff',
            ])
            ->all();
        $actorNamesWithoutId = array_values(array_unique(array_map(
            fn (array $entry): string => (string) $entry['actor'],
            array_filter($entries, fn (array $entry): bool => ! is_int($entry['actor_user_id'] ?? null)),
        )));
        $legacyActors = User::query()
            ->whereIn('name', $actorNamesWithoutId)
            ->get(['id', 'name', 'is_admin'])
            ->groupBy('name')
            ->filter(fn ($users): bool => $users->count() === 1)
            ->map(fn ($users): array => [
                'id' => (int) $users->first()->getKey(),
                'role' => $users->first()->isAdmin() ? 'admin' : 'staff',
            ])
            ->all();

        foreach ($entries as &$entry) {
            $actorId = $entry['actor_user_id'] ?? null;

            if (! is_int($actorId) && isset($legacyActors[$entry['actor']])) {
                $actorId = $legacyActors[$entry['actor']]['id'];
                $entry['actor_user_id'] = $actorId;
            }

            $entry['actor_role'] = is_int($actorId)
                ? ($actorRoles[$actorId] ?? $legacyActors[$entry['actor']]['role'] ?? 'unknown')
                : ($legacyActors[$entry['actor']]['role'] ?? 'unknown');
        }
        unset($entry);

        $entries = array_values(array_filter($entries, function (array $entry) use ($filters): bool {
            if (isset($filters['actor_type']) && $entry['actor_role'] !== $filters['actor_type']) {
                return false;
            }

            if (isset($filters['actor']) && ! Str::contains(
                Str::lower((string) $entry['actor']),
                Str::lower($filters['actor']),
            )) {
                return false;
            }

            if (isset($filters['action']) && ! Str::contains(
                Str::lower((string) $entry['action']),
                Str::lower($filters['action']),
            )) {
                return false;
            }

            if (isset($filters['date_from']) || isset($filters['date_to'])) {
                $timestamp = strtotime((string) ($entry['created_at'] ?? ''));

                if ($timestamp === false) {
                    return false;
                }

                $entryDate = date('Y-m-d', $timestamp);

                if ((isset($filters['date_from']) && $entryDate < $filters['date_from'])
                    || (isset($filters['date_to']) && $entryDate > $filters['date_to'])) {
                    return false;
                }
            }

            return true;
        }));

        usort(
            $entries,
            fn (array $first, array $second): int => $second['sort_timestamp'] <=> $first['sort_timestamp'],
        );

        return $entries;
    }

    private function auditVersion(): string
    {
        $events = AdminAuditEvent::query()->selectRaw('count(*) as total, max(id) as latest, max(updated_at) as modified')->first();
        $accounts = User::query()->orderBy('id')->get(['id', 'name', 'is_admin', 'account_status']);

        return hash('sha256', serialize([$this->workspaceVersion(), $events->getAttributes(), $accounts->toArray()]));
    }

    private function workspaceVersion(): string
    {
        // Content hashes detect same-size edits even within one filesystem clock tick.
        $disk = Storage::disk('local');
        $versions = [];
        foreach ($disk->directories('workbooks') as $directory) {
            foreach (['state.json', 'archive.json'] as $file) {
                $path = $directory.'/'.$file;
                if ($disk->exists($path)) {
                    $versions[$path] = hash_file('xxh128', $disk->path($path));
                }
            }
        }

        return hash('sha256', serialize($versions));
    }

    private function safeCsvValue(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * @return array{
     *     workbooks: array<int, array<string, int|string>>,
     *     legacy_audit: array<int, array<string, int|string|null>>
     * }
     */
    private function workspaceData(WorkbookCleaner $cleaner, bool $includeLegacyAudit = false): array
    {
        if ($includeLegacyAudit) {
            return $this->readWorkspace($cleaner, true);
        }

        return Cache::remember(
            'admin:workbooks:'.$this->workspaceVersion(), 3600,
            fn () => $this->readWorkspace($cleaner, false),
        );
    }

    private function readWorkspace(WorkbookCleaner $cleaner, bool $includeLegacyAudit): array
    {
        $disk = Storage::disk('local');
        $trackedWorkbookIds = $includeLegacyAudit ? AdminAuditEvent::query()
            ->whereNotNull('workbook_id')
            ->distinct()
            ->pluck('workbook_id')
            ->all() : [];
        $workbooks = [];
        $legacyAudit = [];

        foreach ($disk->directories('workbooks') as $directory) {
            unset($state);
            $statePath = $directory.'/state.json';

            if (! $disk->exists($statePath)) {
                continue;
            }

            $state = json_decode($disk->get($statePath) ?? '', true);

            if (! is_array($state) || ! is_array($state['records'] ?? null) || ! is_array($state['audit'] ?? null)) {
                Log::warning('A stored workbook review state is invalid.', ['path' => $statePath]);

                continue;
            }

            $workbookId = (string) ($state['job_id'] ?? Str::afterLast($directory, '/'));
            $ownerName = (string) ($state['uploaded_by_name'] ?? $state['audit'][0]['user'] ?? 'Legacy account');
            $createdAt = (string) ($state['created_at'] ?? '');
            $archivePath = $directory.'/archive.json';
            $hasArchiveMarker = $disk->exists($archivePath);
            $archive = $hasArchiveMarker
                ? json_decode($disk->get($archivePath) ?? '', true)
                : null;

            if ($hasArchiveMarker && (! is_array($archive) || ! is_string($archive['archived_at'] ?? null))) {
                Log::warning('A stored workbook archive marker is invalid.', ['path' => $archivePath]);

                continue;
            }

            if (! $includeLegacyAudit) {
                $summary = $cleaner->summary($state);
                $workbooks[] = [
                    'workbook_id' => $workbookId,
                    'label' => 'Workbook #'.substr($workbookId, 0, 8),
                    'owner_name' => $ownerName,
                    'created_at' => $createdAt,
                    'records' => $summary['records'],
                    'validated' => $summary['validated'],
                    'needs_review' => $summary['needs_review'],
                    'issues' => $summary['issues'],
                    'audit_count' => $summary['changes'],
                    'status' => $hasArchiveMarker ? 'archived' : 'active',
                    'archived_at' => $archive['archived_at'] ?? '',
                    'archived_by' => $archive['archived_by'] ?? '',
                ];
            }

            if (! $includeLegacyAudit || in_array($workbookId, $trackedWorkbookIds, true)) {
                continue;
            }

            if ($createdAt !== '') {
                $legacyAudit[] = $this->legacyEvent(
                    $createdAt,
                    $ownerName,
                    $workbookId,
                    'Workbook uploaded',
                    '—',
                    0,
                    $this->actorId($state['uploaded_by_id'] ?? null),
                );
            }

            foreach ($state['audit'] ?? [] as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $reason = (string) ($entry['reason'] ?? '');
                $fieldName = (string) ($entry['column_name'] ?? 'Workbook');
                $action = $fieldName === 'Source Row'
                    ? 'Source template row skipped'
                    : (Str::contains($reason, 'Manually edited during review.')
                        ? 'Manual record correction'
                        : 'Automatic validation adjustment');

                $legacyAudit[] = $this->legacyEvent(
                    (string) ($entry['date_time'] ?? $createdAt),
                    (string) ($entry['user'] ?? $ownerName),
                    $workbookId,
                    $action,
                    $fieldName,
                    1,
                    $this->actorId($entry['user_id'] ?? null),
                );
            }

            foreach ($state['export_history'] ?? [] as $export) {
                if (! is_array($export)) {
                    continue;
                }

                $legacyAudit[] = $this->legacyEvent(
                    (string) ($export['downloaded_at'] ?? $createdAt),
                    (string) ($export['user'] ?? $ownerName),
                    $workbookId,
                    'Cleaned workbook exported',
                    '—',
                    0,
                    $this->actorId($export['user_id'] ?? null),
                );
            }
        }

        usort(
            $workbooks,
            fn (array $first, array $second): int => strcmp($second['created_at'], $first['created_at']),
        );

        return [
            'workbooks' => $workbooks,
            'legacy_audit' => $legacyAudit,
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function legacyEvent(
        string $createdAt,
        string $actor,
        string $workbookId,
        string $action,
        string $fieldName,
        int $changeCount,
        ?int $actorUserId = null,
    ): array {
        return [
            'created_at' => $createdAt,
            'actor_user_id' => $actorUserId,
            'actor' => $actor,
            'workbook_id' => $workbookId,
            'action' => $action,
            'field_name' => $fieldName,
            'subject_name' => '—',
            'change_count' => $changeCount,
            'sort_timestamp' => strtotime($createdAt) ?: 0,
        ];
    }

    private function actorId(mixed $actorId): ?int
    {
        $validatedId = filter_var($actorId, FILTER_VALIDATE_INT);

        return $validatedId === false ? null : $validatedId;
    }

    /**
     * @param  array<int, array<string, int|string|null>>  $entries
     */
    private function paginate(Request $request, array $entries, string $pageName = 'page'): LengthAwarePaginator
    {
        $total = count($entries);
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $currentPage = min(max(1, $request->integer($pageName, 1)), $lastPage);

        return new LengthAwarePaginator(
            array_slice($entries, ($currentPage - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            $total,
            self::PAGE_SIZE,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
                'pageName' => $pageName,
            ],
        );
    }
}
