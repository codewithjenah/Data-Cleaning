@extends('layouts.app')

@section('title', 'Export · Student Masterlist Validation')
@section('page-title', 'Export workbook')
@section('page-description', 'Confirm validation status and download the cleaned masterlist.')
@section('breadcrumb', 'CHEDRO III · Workbook review · Export')

@section('content')
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.13em] text-royal-700">Final workbook</p>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-navy-950">Export readiness</h2>
            <p class="mt-1 text-sm text-slate-600">Source workbook: <span class="font-semibold text-navy-950">{{ $state['original_name'] }}</span></p>
        </div>
        <a class="btn-secondary" href="{{ route('workbooks.index') }}#validation-dashboard"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Results</a>
    </div>

    @if ($exportReady)
        <section class="panel mb-5 overflow-hidden" aria-labelledby="export-ready-heading">
            <div class="border-l-4 border-green-600 bg-green-50 p-5 sm:p-7">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-green-100 text-green-800"><x-icon name="review" class="h-5 w-5" /></span>
                        <div>
                            <x-status-badge tone="success">Ready to export</x-status-badge>
                            <h3 id="export-ready-heading" class="mt-2 text-lg font-bold text-green-950">All records passed validation.</h3>
                            <p class="mt-1 max-w-2xl text-sm leading-6 text-green-900">The exported workbook keeps the original worksheets, order, and formatting. Saved changes are written to mapped cells; the uploaded source remains unchanged.</p>
                        </div>
                    </div>
                    <a class="btn-primary min-h-12 w-full shrink-0 sm:w-auto" href="{{ route('workbooks.download', ['jobId' => $state['job_id']]) }}">
                        <x-icon name="export" class="h-5 w-5" /> Download cleaned workbook
                    </a>
                </div>
            </div>
        </section>
    @else
        <section class="panel mb-5 overflow-hidden" aria-labelledby="export-blocked-heading">
            <div class="border-l-4 border-amber-500 bg-amber-50 p-5 sm:p-7">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <x-status-badge tone="warning">Needs review</x-status-badge>
                        <h3 id="export-blocked-heading" class="mt-2 text-lg font-bold text-amber-950">Resolve all issues before exporting.</h3>
                        <p class="mt-1 text-sm leading-6 text-amber-900">
                            {{ number_format($summary['needs_review']) }} record(s) still need review across {{ number_format($summary['issues']) }} validation issue(s). The download remains unavailable until a second validation pass confirms that all records are complete.
                        </p>
                    </div>
                    <a class="btn-primary w-full shrink-0 sm:w-auto" href="{{ route('workbooks.index', ['filter' => 'needs_review']) }}#record-review">Review flagged records</a>
                </div>
            </div>
        </section>
    @endif

    <section class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <article class="metric-card"><span>Total records</span><strong>{{ number_format($summary['records']) }}</strong><small>From the active workbook</small></article>
        <article class="metric-card"><span>Fully validated</span><strong class="text-green-700">{{ number_format($summary['validated']) }}</strong><small>Passed current checks</small></article>
        <article class="metric-card"><span>Unresolved records</span><strong class="{{ $summary['needs_review'] > 0 ? 'text-amber-700' : 'text-green-700' }}">{{ number_format($summary['needs_review']) }}</strong><small>Export {{ $exportReady ? 'available' : 'blocked' }}</small></article>
    </section>

    <section class="panel overflow-hidden" aria-labelledby="export-history-heading">
        <div class="border-b border-slate-100 px-5 py-4">
            <p class="text-xs font-bold uppercase tracking-[0.12em] text-royal-700">Export log</p>
            <h3 id="export-history-heading" class="mt-1 font-bold text-navy-950">Download history</h3>
            <p class="mt-1 text-xs leading-5 text-slate-500">History contains only successful downloads recorded for this workbook session.</p>
        </div>
        @if ($exportHistory === [])
            <div class="px-5 py-8 text-sm text-slate-600">No cleaned workbook has been downloaded for this session yet.</div>
        @else
            <div class="table-wrap m-4">
                <table class="data-table">
                    <thead><tr><th scope="col">Date and time</th><th scope="col">Downloaded by</th><th scope="col">File</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($exportHistory as $export)
                            <tr>
                                <td class="whitespace-nowrap text-slate-600">
                                    @if (! empty($export['downloaded_at']))
                                        <time datetime="{{ $export['downloaded_at'] }}">{{ \Illuminate\Support\Carbon::parse($export['downloaded_at'])->setTimezone(config('app.timezone'))->format('M j, Y · g:i A') }}</time>
                                    @else
                                        <span>Not recorded</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        @if (auth()->user()->avatar_path && ($export['user'] ?? null) === auth()->user()->name)
                                            <img class="h-9 w-9 shrink-0 rounded-full object-cover ring-2 ring-blue-100" src="{{ route('profile.avatar') }}" alt="">
                                        @else
                                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ice-100 text-sm font-bold text-royal-700" aria-hidden="true">{{ strtoupper(substr($export['user'] ?? '?', 0, 1)) }}</span>
                                        @endif
                                        <span class="font-medium text-slate-700">{{ $export['user'] ?? 'Not recorded' }}</span>
                                    </div>
                                </td>
                                <td class="font-semibold text-navy-950">{{ $export['file_name'] ?? 'Cleaned workbook' }}</td>
                                <td><x-status-badge tone="success">Downloaded</x-status-badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
