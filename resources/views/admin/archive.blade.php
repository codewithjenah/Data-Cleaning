@extends('layouts.app')

@section('title', 'Workbook archive · Student Masterlist Validation')
@section('page-title', 'Workbook Archive')
@section('page-description', 'Retain older workbook sessions without automatic deletion.')
@section('breadcrumb', 'CHEDRO III · ADMINISTRATION · WORKBOOK ARCHIVE')

@section('content')
    <section class="panel relative overflow-hidden rounded-2xl border-[#DFE7F1] shadow-[0_12px_32px_rgba(16,45,89,0.07)]" aria-labelledby="archive-heading">
        <span class="absolute inset-x-0 top-0 h-1 bg-[#E2B83F]" aria-hidden="true"></span>
        <div class="flex flex-col gap-3 border-b border-[#E3EAF3] px-4 py-4 pt-5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div>
                <h2 id="archive-heading" class="text-lg font-extrabold text-[#102D59]">Archived workbook sessions</h2>
                <p class="mt-1 max-w-3xl text-sm leading-5 text-[#52657D]">Archiving adds a reversible marker only. Original workbooks, review state, exports, and audit history are retained; staff access is paused until a session is restored.</p>
            </div>
            <x-status-badge tone="info">{{ number_format($workbooks->total()) }} archived</x-status-badge>
        </div>

        @if ($workbooks->isEmpty())
            <div class="px-5 py-12 text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-[#EAF2FC] text-[#1555A5]"><x-icon name="file" class="size-6" /></span>
                <p class="mt-3 font-semibold text-[#102D59]">No workbooks have been archived.</p>
                <p class="mt-1 text-sm text-[#52657D]">Use Archive from the active workbook summaries to move older sessions here.</p>
                <a class="mt-4 inline-flex font-bold text-[#1555A5] hover:underline" href="{{ route('admin.index') }}">Back to Admin Dashboard <span class="ml-1" aria-hidden="true">→</span></a>
            </div>
        @else
            <div class="table-wrap mx-4 my-4 rounded-xl border-[#DFE7F1] sm:mx-5">
                <table class="data-table min-w-[850px] text-sm">
                    <thead>
                        <tr>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Workbook</th>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Uploaded by</th>
                            <th class="bg-[#EAF2FC] text-[#102D59]" scope="col">Archived on</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Records</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Needs review</th>
                            <th class="bg-[#EAF2FC] text-right text-[#102D59]" scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($workbooks as $workbook)
                            <tr class="transition-colors hover:bg-[#F3F8FF]">
                                <td class="font-bold text-[#102D59]">{{ $workbook['label'] }}</td>
                                <td class="text-[#52657D]">{{ $workbook['owner_name'] }}</td>
                                <td class="whitespace-nowrap text-[#52657D]">
                                    @if ($workbook['archived_at'] !== '')
                                        <time datetime="{{ $workbook['archived_at'] }}">{{ \Illuminate\Support\Carbon::parse($workbook['archived_at'])->setTimezone(config('app.timezone'))->format('M j, Y · g:i A') }}</time>
                                    @else
                                        <span>Not recorded</span>
                                    @endif
                                </td>
                                <td class="text-right font-semibold tabular-nums text-[#102D59]">{{ number_format($workbook['records']) }}</td>
                                <td class="text-right font-semibold tabular-nums {{ $workbook['needs_review'] > 0 ? 'text-amber-700' : 'text-green-700' }}">{{ number_format($workbook['needs_review']) }}</td>
                                <td class="text-right">
                                    <form class="inline" action="{{ route('admin.archive.update', $workbook['workbook_id']) }}" method="POST" inert data-confirm-title="Restore workbook?" data-confirm-message="The staff owner will be able to access this workbook again." data-confirm-action="Restore workbook">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="active">
                                        <button class="font-bold text-[#1555A5] hover:underline" type="submit">Restore</button>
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
