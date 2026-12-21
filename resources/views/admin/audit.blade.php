@extends('layouts.app')

@section('title', 'System audit · Student Masterlist Validation')
@section('page-title', 'System Audit')
@section('page-description', 'Administrator-only activity history across workbook sessions.')
@section('breadcrumb', 'CHEDRO III · ADMINISTRATION · SYSTEM AUDIT')

@section('content')
    <section class="panel relative mb-3 overflow-hidden p-3 sm:p-4" aria-labelledby="admin-access-heading">
        <span class="absolute inset-x-0 top-0 h-1 bg-[#E2B83F]" aria-hidden="true"></span>
        <div class="flex flex-col gap-3 pt-1 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex min-w-0 items-center gap-3">
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-[#EAF2FC] text-[#1555A5] ring-4 ring-blue-50 sm:size-14">
                    <x-icon name="shield" class="size-7" />
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#1555A5]">Administrator Access</p>
                    <h2 id="admin-access-heading" class="mt-1 text-xl font-extrabold tracking-tight text-[#102D59] sm:text-2xl">System Activity</h2>
                    <p class="mt-1 max-w-3xl text-sm leading-6 text-[#52657D]">This log records account approvals and workbook actions. It deliberately excludes student names, IDs, field values, and original files.</p>
                </div>
            </div>
            <a class="btn-secondary min-h-10 shrink-0 justify-center gap-2 rounded-xl border-[#CBD6E4] px-3.5 text-sm text-[#1555A5] hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ route('admin.index') }}">
                <x-icon name="arrow-left" class="size-4" />
                Back to Dashboard
            </a>
        </div>
    </section>

    <section class="panel overflow-hidden rounded-2xl border-[#DFE7F1] shadow-[0_12px_32px_rgba(16,45,89,0.08)]" aria-label="Administrator system audit">
        <div class="flex flex-col gap-3 border-b border-[#E3EAF3] px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div class="flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="audit" class="size-5" />
                </span>
                <div>
                    <h3 class="text-base font-extrabold tracking-tight text-[#102D59] sm:text-lg">Activity Entries</h3>
                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-[#52657D] sm:text-sm">
                        <span class="font-bold text-[#1555A5]">{{ number_format($entries->total()) }} entries</span>
                        <span class="text-[#A0AEC0]" aria-hidden="true">·</span>
                        <span>Newest first</span>
                    </p>
                </div>
            </div>
            @if ($filters['workbook'] ?? false)
                <x-status-badge tone="info">Workbook #{{ substr($filters['workbook'], 0, 8) }}</x-status-badge>
            @endif
        </div>

        <form class="grid gap-3 border-b border-[#E3EAF3] bg-[#F8FAFD] px-4 py-4 sm:grid-cols-2 lg:grid-cols-4 sm:px-5" method="GET" action="{{ route('admin.audit') }}" aria-label="Filter system audit">
            <label class="field-label">
                Account type
                <select class="form-control mt-1.5" name="actor_type">
                    <option value="">All accounts</option>
                    <option value="admin" @selected(($filters['actor_type'] ?? '') === 'admin')>Administrator</option>
                    <option value="staff" @selected(($filters['actor_type'] ?? '') === 'staff')>Staff</option>
                </select>
            </label>
            <label class="field-label">
                Administrator / staff
                <input class="form-control mt-1.5" type="search" name="actor" value="{{ $filters['actor'] ?? '' }}" placeholder="Search account name">
            </label>
            <label class="field-label">
                Action
                <input class="form-control mt-1.5" type="search" name="action" value="{{ $filters['action'] ?? '' }}" list="audit-action-options" placeholder="Search action">
                <datalist id="audit-action-options">
                    @foreach ($actions as $action)
                        <option value="{{ $action }}">
                    @endforeach
                </datalist>
            </label>
            <div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-4">
                <button class="btn-primary min-h-[2.7rem] rounded-lg border-[#102D59] bg-[#102D59] px-4 text-sm hover:border-[#1555A5] hover:bg-[#1555A5]" type="submit">Apply filters</button>
                <a class="btn-secondary min-h-[2.7rem] rounded-lg px-4 text-sm" href="{{ route('admin.audit') }}">Clear</a>
                <a class="btn-secondary min-h-[2.7rem] rounded-lg border-[#CBD6E4] px-4 text-sm text-[#1555A5] hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ route('admin.audit.export', request()->except('page')) }}">
                    <x-icon name="export" class="size-4" />
                    Export CSV
                </a>
                <p class="text-xs text-[#52657D] sm:ml-auto">Exports the filtered audit fields only; no student rows or workbook contents.</p>
            </div>
        </form>

        @if ($entries->total() === 0)
            <div class="px-5 py-14 text-center sm:py-16">
                <span class="mx-auto grid size-14 place-items-center rounded-full bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="audit" class="size-6" />
                </span>
                <p class="mt-4 font-bold text-[#102D59]">No system activity is recorded yet.</p>
                <p class="mt-1 text-sm text-[#52657D]">Account and workbook activity will appear here.</p>
            </div>
        @else
            <div class="table-wrap mx-4 mb-3 mt-3 rounded-xl border-[#DFE7F1] sm:mx-5">
                <table class="data-table min-w-[1050px] text-xs">
                    <thead>
                        <tr>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Date and Time</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Administrator / Staff</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Workbook</th>
                            <th class="min-w-56 bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Action</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Field</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-center text-[#102D59]" scope="col">Changes</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] px-3 py-2 text-[#102D59]" scope="col">Account Affected</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr class="transition-colors hover:bg-[#F3F8FF]" data-admin-audit-entry>
                                <td class="whitespace-nowrap px-3 py-2 font-medium text-[#52657D]">
                                    @if (! empty($entry['created_at']))
                                        <time datetime="{{ $entry['created_at'] }}">{{ \Illuminate\Support\Carbon::parse($entry['created_at'])->setTimezone(config('app.timezone'))->format('M j, Y · g:i A') }}</time>
                                    @else
                                        <span>Not recorded</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 font-bold text-[#102D59]">{{ $entry['actor'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 font-bold text-[#102D59]">
                                    @if ($entry['workbook_id'])
                                        Workbook #{{ substr($entry['workbook_id'], 0, 8) }}
                                    @else
                                        <span class="font-normal text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 font-medium text-[#34445A]">{{ $entry['action'] }}</td>
                                <td class="px-3 py-2">
                                    @if ($entry['field_name'] !== '—')
                                        <span class="inline-flex whitespace-nowrap rounded-full border border-blue-100 bg-blue-50 px-2 py-0.5 text-[0.68rem] font-semibold text-[#1555A5]">{{ $entry['field_name'] }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-center font-bold tabular-nums text-[#102D59]">{{ number_format($entry['change_count']) }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-[#52657D]">{{ $entry['subject_name'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-2 border-t border-[#E3EAF3] px-4 py-2 text-sm sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <p class="text-xs font-medium text-[#52657D]">
                    <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-[#EAF2FC] text-xs font-extrabold text-[#1555A5]" aria-hidden="true">i</span>
                    Showing {{ number_format($entries->firstItem()) }}–{{ number_format($entries->lastItem()) }} of {{ number_format($entries->total()) }} entries
                </p>
                @if ($entries->hasPages())
                    <nav class="flex items-center justify-between gap-3 sm:justify-end" aria-label="System audit pages">
                        @if ($entries->onFirstPage())
                            <span class="rounded-lg border border-[#E3EAF3] px-2.5 py-1.5 text-slate-400" aria-disabled="true">← Previous</span>
                        @else
                            <a class="rounded-lg border border-[#CBD6E4] px-2.5 py-1.5 font-bold text-[#1555A5] transition hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ $entries->previousPageUrl() }}">← Previous</a>
                        @endif
                        <span class="text-xs font-medium text-[#52657D]">Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}</span>
                        @if ($entries->hasMorePages())
                            <a class="rounded-lg border border-[#CBD6E4] px-2.5 py-1.5 font-bold text-[#1555A5] transition hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ $entries->nextPageUrl() }}">Next →</a>
                        @else
                            <span class="rounded-lg border border-[#E3EAF3] px-2.5 py-1.5 text-slate-400" aria-disabled="true">Next →</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </section>
@endsection
