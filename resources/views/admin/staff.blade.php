@extends('layouts.app')

@section('title', 'Staff accounts & activity · Student Masterlist Validation')
@section('page-title', 'Staff Accounts & Activity')
@section('page-description', 'Manage staff access and review aggregated activity.')
@section('breadcrumb', 'CHEDRO III · ADMINISTRATION · STAFF ACCOUNTS & ACTIVITY')

@section('content')
    <section class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] shadow-[0_12px_32px_rgba(16,45,89,0.07)]" aria-labelledby="staff-accounts-heading">
        <span class="absolute inset-x-0 top-0 h-1 bg-[#E2B83F]" aria-hidden="true"></span>
        <div class="flex flex-col gap-3 border-b border-[#E3EAF3] px-4 py-4 pt-5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="record" class="size-5" />
                </span>
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-[#1555A5]">Staff Management</p>
                    <h2 id="staff-accounts-heading" class="mt-0.5 text-lg font-extrabold tracking-tight text-[#102D59]">Staff Accounts &amp; Activity</h2>
                    <p class="mt-1 text-sm leading-5 text-[#52657D]">Manage account access and review activity counts. No student details are shown.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full border border-blue-100 bg-[#F3F8FF] px-3 py-1.5 text-xs font-bold text-[#1555A5]">
                    {{ number_format($staffCount) }} staff
                </span>
                <span class="inline-flex items-center rounded-full border {{ $pendingCount > 0 ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-green-200 bg-green-50 text-green-800' }} px-3 py-1.5 text-xs font-bold">
                    {{ number_format($pendingCount) }} pending
                </span>
                <a class="btn-secondary min-h-9 justify-center gap-1.5 rounded-xl border-[#CBD6E4] px-3 text-xs text-[#1555A5] hover:border-[#1555A5] hover:bg-[#F3F8FF]" href="{{ route('admin.index') }}">
                    <x-icon name="arrow-left" class="size-4" />
                    Back to Dashboard
                </a>
            </div>
        </div>

        <div class="grid gap-3 border-b border-[#E3EAF3] bg-[#F8FAFD] px-4 py-4 sm:grid-cols-2 sm:px-5" aria-label="Staff activity totals">
            <div class="rounded-xl border border-[#DFE7F1] bg-white p-3">
                <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Workbook uploads</p>
                <p class="mt-1 text-2xl font-extrabold text-[#1555A5]">{{ number_format($uploadCount) }}</p>
                <p class="text-xs text-[#52657D]">Recorded uploads across staff accounts</p>
            </div>
            <div class="rounded-xl border border-[#DFE7F1] bg-white p-3">
                <p class="text-xs font-bold uppercase tracking-[0.08em] text-[#52657D]">Other logged actions</p>
                <p class="mt-1 text-2xl font-extrabold text-[#102D59]">{{ number_format($actionCount) }}</p>
                <p class="text-xs text-[#52657D]">Corrections, exports, and workbook review actions</p>
            </div>
        </div>

        @if ($users->isEmpty())
            <div class="px-5 py-12 text-center">
                <span class="mx-auto grid size-14 place-items-center rounded-full bg-[#EAF2FC] text-[#1555A5]">
                    <x-icon name="record" class="size-6" />
                </span>
                <p class="mt-4 font-bold text-[#102D59]">No staff accounts are registered.</p>
                <p class="mt-1 text-sm text-[#52657D]">New staff access requests will appear here.</p>
            </div>
        @else
            <div class="table-wrap mx-4 mb-4 mt-4 rounded-xl border-[#DFE7F1] sm:mx-5">
                <table class="data-table min-w-[900px] text-sm">
                    <thead>
                        <tr>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Staff member</th>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Account status</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Uploads</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Other actions</th>
                            <th class="whitespace-nowrap bg-[#EAF2FC] text-[#102D59]" scope="col">Last activity</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            @php($activity = $activityByStaffId[$user->getKey()])
                            <tr class="transition-colors hover:bg-[#F3F8FF]">
                                <td>
                                    <p class="font-bold text-[#102D59]">{{ $user->name }}</p>
                                    <p class="text-xs text-[#52657D]">{{ $user->email }}</p>
                                    <p class="mt-1 text-xs text-[#718096]">Registered {{ $user->created_at?->setTimezone(config('app.timezone'))->format('M j, Y') }}</p>
                                </td>
                                <td>
                                    @if ($user->account_status === 'pending')
                                        <x-status-badge tone="warning">Pending approval</x-status-badge>
                                    @elseif ($user->account_status === 'suspended')
                                        <x-status-badge tone="error">Suspended</x-status-badge>
                                    @else
                                        <x-status-badge tone="success">Approved staff</x-status-badge>
                                    @endif
                                </td>
                                <td class="text-right font-bold tabular-nums text-[#1555A5]">{{ number_format($activity['uploads']) }}</td>
                                <td class="text-right font-semibold tabular-nums text-[#102D59]">{{ number_format($activity['actions']) }}</td>
                                <td class="whitespace-nowrap text-[#52657D]">
                                    @if ($activity['last_activity'])
                                        <time datetime="{{ $activity['last_activity'] }}">{{ \Illuminate\Support\Carbon::parse($activity['last_activity'])->setTimezone(config('app.timezone'))->format('M j, Y · g:i A') }}</time>
                                    @else
                                        <span class="text-slate-400">No activity recorded</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if ($user->account_status === 'pending')
                                        <form action="{{ route('admin.staff.approve', $user) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="page" value="{{ $users->currentPage() }}">
                                            <button class="btn-primary min-h-9 justify-center gap-1.5 rounded-lg border-[#102D59] bg-[#102D59] px-3 py-1.5 text-xs hover:border-[#1555A5] hover:bg-[#1555A5]" type="submit" aria-label="Approve {{ $user->name }}">
                                                <x-icon name="review" class="size-4" />
                                                Approve
                                            </button>
                                        </form>
                                    @elseif ($user->account_status === 'approved')
                                        <form action="{{ route('admin.staff.status', $user) }}" method="POST" inert data-confirm-title="Suspend {{ $user->name }}?" data-confirm-message="This staff member will be signed out and cannot sign in until you reactivate their account." data-confirm-action="Suspend account" data-confirm-danger>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="suspended">
                                            <button class="btn-secondary min-h-9 justify-center gap-1.5 rounded-lg border-red-200 px-3 py-1.5 text-xs text-red-700 hover:border-red-400 hover:bg-red-50" type="submit" aria-label="Suspend {{ $user->name }}">
                                                Suspend
                                            </button>
                                        </form>
                                    @elseif ($user->account_status === 'suspended')
                                        <form action="{{ route('admin.staff.status', $user) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="approved">
                                            <button class="btn-primary min-h-9 justify-center gap-1.5 rounded-lg border-[#102D59] bg-[#102D59] px-3 py-1.5 text-xs hover:border-[#1555A5] hover:bg-[#1555A5]" type="submit" aria-label="Reactivate {{ $user->name }}">
                                                Reactivate
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-400">No action</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="border-t border-[#E3EAF3] px-4 py-3 sm:px-5">{{ $users->links() }}</div>
            @endif
        @endif
    </section>
@endsection
