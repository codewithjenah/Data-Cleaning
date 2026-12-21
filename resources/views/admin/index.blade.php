@extends('layouts.app')

@section('title', 'Admin dashboard · Student Masterlist Validation')
@section('page-title', 'Admin Dashboard')
@section('page-description', 'Manage staff access and monitor workbook activity.')
@section('breadcrumb', 'CHEDRO III · ADMINISTRATION · ADMIN DASHBOARD')

@section('content')
    <section class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4" aria-label="Administration overview">
        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)]">
            <span class="absolute inset-x-0 top-0 h-1 bg-[#1555A5]" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Staff accounts</p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight text-[#102D59]">{{ number_format($staffCount) }}</p>
                </div>
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="record" class="size-5" />
                </span>
            </div>
            <p class="mt-3 text-xs text-[#52657D]">Approved and pending accounts</p>
            <a class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-[#1555A5] hover:underline" href="{{ route('admin.staff.index') }}">
                Manage staff accounts <span aria-hidden="true">→</span>
            </a>
        </article>

        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)]">
            <span class="absolute inset-x-0 top-0 h-1 {{ $pendingCount > 0 ? 'bg-amber-400' : 'bg-green-500' }}" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Pending approval</p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight {{ $pendingCount > 0 ? 'text-amber-700' : 'text-green-700' }}">{{ number_format($pendingCount) }}</p>
                </div>
                <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $pendingCount > 0 ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}">
                    <x-icon name="audit" class="size-5" />
                </span>
            </div>
            <p class="mt-3 text-xs text-[#52657D]">Requests waiting for access</p>
            <a class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-[#1555A5] hover:underline" href="{{ route('admin.staff.index') }}">
                Review requests <span aria-hidden="true">→</span>
            </a>
        </article>

        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)]">
            <span class="absolute inset-x-0 top-0 h-1 bg-[#E2B83F]" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Administrator accounts</p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight text-[#102D59]">{{ number_format($adminCount) }}</p>
                </div>
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#FFF9E9] text-[#8A6413]">
                    <x-icon name="shield" class="size-5" />
                </span>
            </div>
            <p class="mt-3 text-xs text-[#52657D]">Restricted system access</p>
        </article>

        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)]">
            <span class="absolute inset-x-0 top-0 h-1 bg-[#1555A5]" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Active workbooks</p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight text-[#102D59]">{{ number_format($workbookCount) }}</p>
                </div>
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="file" class="size-5" />
                </span>
            </div>
            <p class="mt-3 text-xs text-[#52657D]">{{ number_format($unresolvedCount) }} {{ $unresolvedCount === 1 ? 'record still needs' : 'records still need' }} review</p>
            <a class="mt-2 inline-flex items-center gap-1 text-xs font-bold text-[#1555A5] hover:underline" href="{{ route('admin.archive.index') }}">
                {{ number_format($archivedCount) }} archived {{ $archivedCount === 1 ? 'workbook' : 'workbooks' }} <span aria-hidden="true">→</span>
            </a>
        </article>
    </section>

    <section class="mt-5 grid gap-4 xl:grid-cols-[minmax(0,1.35fr)_minmax(18rem,0.65fr)]" aria-label="Workbook insights">
        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)] sm:p-5">
            <span class="absolute inset-x-0 top-0 h-1 bg-[#1555A5]" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-[#1555A5]">Activity trend</p>
                    <h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102D59]">Monthly uploads</h2>
                    <p class="mt-1 text-sm text-[#52657D]">Workbook sessions created in the last six months.</p>
                </div>
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]" aria-hidden="true">
                    <x-icon name="file" class="size-5" />
                </span>
            </div>
            <div class="mt-5 grid gap-3">
                @foreach ($monthlyUploads as $month)
                    <div class="grid grid-cols-[4.5rem_minmax(0,1fr)_2rem] items-center gap-3 text-xs">
                        <span class="font-semibold text-[#52657D]">{{ $month['label'] }}</span>
                        <div class="h-2.5 overflow-hidden rounded-full bg-[#EAF2FC]" role="progressbar" aria-label="{{ $month['label'] }} uploads" aria-valuemin="0" aria-valuemax="{{ max(1, $monthlyUploadMaximum) }}" aria-valuenow="{{ $month['count'] }}">
                            <span class="block h-full rounded-full bg-[#1555A5] transition-all" style="width: {{ $month['width'] }}%"></span>
                        </div>
                        <span class="text-right font-bold tabular-nums text-[#102D59]">{{ $month['count'] }}</span>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] p-4 shadow-[0_8px_24px_rgba(16,45,89,0.06)] sm:p-5">
            <span class="absolute inset-x-0 top-0 h-1 {{ $reviewWorkbookCount > 0 ? 'bg-amber-400' : 'bg-green-500' }}" aria-hidden="true"></span>
            <div class="flex items-start justify-between gap-3 pt-1">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-[#1555A5]">Data quality</p>
                    <h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102D59]">Needs review</h2>
                    <p class="mt-1 text-sm text-[#52657D]">Saved workbook sessions with unresolved records.</p>
                </div>
                <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $reviewWorkbookCount > 0 ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700' }}" aria-hidden="true">
                    <x-icon name="review" class="size-5" />
                </span>
            </div>
            <p class="mt-6 text-4xl font-extrabold tracking-tight {{ $reviewWorkbookCount > 0 ? 'text-amber-700' : 'text-green-700' }}">{{ number_format($reviewWorkbookCount) }}</p>
            <p class="mt-1 text-sm text-[#52657D]">workbook {{ $reviewWorkbookCount === 1 ? 'session' : 'sessions' }} · {{ number_format($unresolvedCount) }} {{ $unresolvedCount === 1 ? 'record' : 'records' }}</p>
        </article>
    </section>

    <section class="panel relative mt-5 overflow-hidden rounded-2xl border-[#DFE7F1] shadow-[0_12px_32px_rgba(16,45,89,0.07)]" aria-labelledby="workbook-summary-heading">
        <span class="absolute inset-x-0 top-0 h-1 bg-[#1555A5]" aria-hidden="true"></span>
        <div class="flex flex-col gap-3 border-b border-[#E3EAF3] px-4 py-4 pt-5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="file" class="size-5" />
                </span>
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-[#1555A5]">Monitoring</p>
                    <h2 id="workbook-summary-heading" class="mt-0.5 text-lg font-extrabold tracking-tight text-[#102D59]">Workbook Summaries</h2>
                    <p class="mt-1 text-sm leading-5 text-[#52657D]">Summary counts only; student rows and original workbooks are not shown.</p>
                </div>
            </div>
            <a class="btn-secondary min-h-10 justify-center gap-2 rounded-xl border-[#CBD6E4] px-4 text-[#1555A5] hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ route('admin.audit') }}">
                <x-icon name="audit" class="size-4" />
                View system audit
            </a>
        </div>

        <form class="grid gap-3 border-b border-[#E3EAF3] bg-[#F8FAFD] px-4 py-4 sm:grid-cols-2 lg:grid-cols-4 sm:px-5" method="GET" action="{{ route('admin.index') }}" aria-label="Search workbook summaries">
            <label class="field-label sm:col-span-2">
                Search staff or workbook
                <input class="form-control mt-1.5" type="search" name="search" value="{{ $workbookFilters['search'] }}" placeholder="Name or workbook ID">
            </label>
            <label class="field-label">
                Validation status
                <select class="form-control mt-1.5" name="status">
                    <option value="all" @selected($workbookFilters['status'] === 'all')>All statuses</option>
                    <option value="validated" @selected($workbookFilters['status'] === 'validated')>Validated</option>
                    <option value="needs_review" @selected($workbookFilters['status'] === 'needs_review')>Needs review</option>
                </select>
            </label>
            <div class="flex items-end gap-2">
                <button class="btn-primary min-h-[2.7rem] flex-1 rounded-lg border-[#102D59] bg-[#102D59] px-3 text-sm hover:border-[#1555A5] hover:bg-[#1555A5]" type="submit">Search</button>
                <a class="btn-secondary min-h-[2.7rem] rounded-lg px-3 text-sm" href="{{ route('admin.index') }}">Clear</a>
            </div>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3 text-xs text-[#52657D] sm:px-5">
            <p>Showing {{ number_format($workbooks->firstItem() ?? 0) }}–{{ number_format($workbooks->lastItem() ?? 0) }} of {{ number_format($workbooks->total()) }} matching sessions.</p>
            <p>{{ number_format($workbookCount) }} active saved sessions</p>
        </div>

        @if ($workbookCount === 0)
            <div class="px-5 py-10 text-center">
                <p class="font-semibold text-[#102D59]">No active workbook sessions are available.</p>
                <p class="mt-1 text-sm text-[#52657D]">Workbook summaries will appear here when activity is recorded.</p>
            </div>
        @elseif ($workbooks->isEmpty())
            <div class="px-5 py-10 text-center">
                <p class="font-semibold text-[#102D59]">No workbook summaries match these filters.</p>
                <p class="mt-1 text-sm text-[#52657D]">Try changing the search or status filter.</p>
            </div>
        @else
            <div class="table-wrap mx-4 mb-4 mt-4 rounded-xl border-[#DFE7F1] sm:mx-5">
                <table class="data-table min-w-[1040px] text-sm">
                    <thead>
                        <tr>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Workbook</th>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Uploaded by</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Records</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Validated</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Needs review</th>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Status</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Logged changes</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Activity</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Archive</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($workbooks as $workbook)
                            <tr class="transition-colors hover:bg-[#F3F8FF]" data-admin-workbook-row>
                                <td class="whitespace-nowrap font-bold text-[#102D59]">{{ $workbook['label'] }}</td>
                                <td class="text-[#52657D]">{{ $workbook['owner_name'] }}</td>
                                <td class="text-right font-semibold tabular-nums text-[#102D59]">{{ number_format($workbook['records']) }}</td>
                                <td class="text-right font-semibold tabular-nums text-green-700">{{ number_format($workbook['validated']) }}</td>
                                <td class="text-right font-semibold tabular-nums {{ $workbook['needs_review'] > 0 ? 'text-amber-700' : 'text-green-700' }}">{{ number_format($workbook['needs_review']) }}</td>
                                <td>
                                    @if ($workbook['needs_review'] > 0)
                                        <x-status-badge tone="warning">Needs review</x-status-badge>
                                    @else
                                        <x-status-badge tone="success">Validated</x-status-badge>
                                    @endif
                                </td>
                                <td class="text-right font-semibold tabular-nums text-[#102D59]">{{ number_format($workbook['audit_count']) }}</td>
                                <td class="text-right"><a class="font-bold text-[#1555A5] hover:underline" href="{{ route('admin.audit', ['workbook' => $workbook['workbook_id']]) }}">View audit</a></td>
                                <td class="text-right">
                                    <form action="{{ route('admin.archive.update', $workbook['workbook_id']) }}" method="POST" inert data-confirm-title="Archive workbook?" data-confirm-message="This workbook will move to the archive. Its files and review data will be kept." data-confirm-action="Archive workbook">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="archived">
                                        <button class="font-bold text-[#1555A5] hover:underline" type="submit">Archive</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($workbooks->hasPages())
                <div class="border-t border-[#E3EAF3] px-4 py-3 sm:px-5">{{ $workbooks->links() }}</div>
            @endif
        @endif
    </section>
@endsection
