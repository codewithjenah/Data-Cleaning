@extends('layouts.app')

@section('title', $isRecordReview ? 'Record review · Student Masterlist Validation' : ($state ? 'Validation dashboard · Student Masterlist Validation' : 'Upload masterlist · Student Masterlist Validation'))
@section('page-title', $isRecordReview ? 'Record review' : ($state ? 'Validation dashboard' : ''))
@section('page-description', $isRecordReview ? 'Review and correct the selected student record.' : ($state ? 'Review workbook quality, resolve issues, and prepare an accurate export.' : ''))
@section('breadcrumb', $isRecordReview ? 'CHEDRO III · Student Masterlist Validation' : ($state ? 'CHEDRO III · Student Masterlist Validation' : 'Dashboard  ›  Upload Masterlist'))

@if (! $state)
    @section('page-footer')
        <footer class="upload-footer mt-auto flex flex-col gap-2 border-t border-[#E2B83F] pt-4 text-[0.68rem] leading-5 text-navy-900 sm:flex-row sm:items-center sm:justify-between">
            <span><strong>CHEDRO III</strong> · Student Masterlist Validation System <span class="mx-1 text-slate-400">|</span> Version 1.0</span>
            <span>Independent review tool. Not an official CHED system.</span>
        </footer>
    @endsection
@endif

@section('content')
    @if (! $state)
        <div class="-mx-4 -my-6 flex min-h-[calc(100vh-11rem)] flex-col overflow-hidden sm:-mx-7 sm:-my-8 sm:min-h-[calc(100vh-10rem)] lg:-mx-9 lg:min-h-[calc(100vh-8rem)]">
            <section class="relative isolate flex flex-1 flex-col overflow-hidden bg-[#F1F6FF] px-4 pb-4 pt-4 sm:px-7 sm:pt-5 lg:px-10">
                <svg class="pointer-events-none absolute inset-0 -z-10 h-full w-full" fill="none" preserveAspectRatio="xMidYMin slice" viewBox="0 0 1440 820" aria-hidden="true">
                    <defs>
                        <linearGradient id="upload-sky" x1="185" x2="1200" y1="0" y2="680" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#E5F0FF" />
                            <stop offset="1" stop-color="#F8FAFE" />
                        </linearGradient>
                        <pattern id="upload-windows" width="38" height="42" patternUnits="userSpaceOnUse">
                            <path d="M8 7h20v27H8z" stroke="#7FA4CF" stroke-opacity=".35" stroke-width="2" />
                        </pattern>
                    </defs>
                    <path fill="url(#upload-sky)" d="M0 0h1440v820H0z" />
                    <path fill="#D6E7FF" fill-opacity=".42" d="M0 0h465L0 420zM360 0h260L0 610V390zM845 0h210L175 820H0v-30z" />
                    <path fill="#1555A5" fill-opacity=".94" d="m1440 138-270 190 270-55z" />
                    <path fill="#E2B83F" d="m1440 93-214 151 214-108z" />
                    <path d="m752 371 174-290 242 120v241M724 200 927 53l267 148M778 370V194l150-94 210 106v235M812 219h287v211H812z" stroke="#fff" stroke-opacity=".7" stroke-width="4" />
                    <path d="M812 219h287v211H812z" fill="url(#upload-windows)" />
                    <path d="M858 430V276h72v154m70 0V276h72v154M788 249h318m-318 62h318m-318 62h318M930 103v327m85-278v278m85-234v234" stroke="#fff" stroke-opacity=".57" stroke-width="3" />
                    <path d="M0 770c188-72 323-70 476-140 118-54 177-68 295-69" stroke="#fff" stroke-opacity=".75" stroke-width="5" />
                    <path d="M0 799c166-77 250-92 355-113" stroke="#E2B83F" stroke-width="5" />
                </svg>

                <div class="relative mx-auto flex w-full max-w-6xl flex-1 flex-col">
                    <header class="mb-4 max-w-4xl">
                        <h2 class="text-2xl font-extrabold tracking-tight text-[#102D59] sm:text-3xl">Upload your masterlist</h2>
                        <span class="mt-2 block h-0.5 w-12 bg-[#E2B83F]" aria-hidden="true"></span>
                        <p class="mt-2 max-w-3xl text-sm leading-5 text-[#24466F] sm:text-base sm:leading-6">
                            Upload the student masterlist file. Missing required columns are added blank for manual review.
                        </p>
                    </header>

                    <section id="upload-masterlist" class="overflow-hidden rounded-2xl border border-white/80 bg-white shadow-[0_16px_44px_rgba(16,45,89,0.12)]" aria-labelledby="upload-file-heading">
                        <div class="flex items-center gap-3 px-5 pb-3 pt-4 sm:px-7">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#EAF2FC] text-[#1555A5]">
                                <x-icon name="upload" class="h-6 w-6" />
                            </span>
                            <div>
                                <h3 id="upload-file-heading" class="text-lg font-extrabold text-[#102D59] sm:text-xl">Upload File</h3>
                                <span class="mt-1 block h-0.5 w-20 bg-[#E2B83F]" aria-hidden="true"></span>
                            </div>
                        </div>

                        <div class="px-4 pb-4 sm:px-7">
                            <form id="workbook-upload-form" action="{{ route('workbooks.upload') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <label class="upload-dropzone block cursor-pointer rounded-xl border-2 border-dashed border-[#9FC3F6] bg-[#F0F6FF] px-4 py-5 text-center transition hover:border-[#1555A5] hover:bg-[#EAF2FC] focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#1555A5] sm:px-8" id="workbook-dropzone" for="workbook">
                                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-white text-[#1555A5] shadow-sm ring-1 ring-blue-100 sm:h-16 sm:w-16">
                                        <svg class="h-10 w-10" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M19.35 10.04A7.49 7.49 0 0 0 5.2 8.25a5.5 5.5 0 0 0 .3 11h13.5a4.5 4.5 0 0 0 .35-8.96ZM13 17v-4h3l-4-4-4 4h3v4h2Z" />
                                        </svg>
                                    </span>
                                    <span class="mt-2 block text-lg font-extrabold text-[#102D59] sm:text-xl">Drag and drop your Excel file here</span>
                                    <span class="mt-1 block text-sm text-[#49688F]">or browse your device</span>
                                    <span class="btn-primary mt-3 min-h-10 rounded-lg border-[#102D59] bg-[#102D59] px-5 py-2 hover:border-[#1555A5] hover:bg-[#1555A5]">
                                        <x-icon name="file" class="h-4 w-4" /> Browse Files
                                    </span>
                                    <input class="sr-only" id="workbook" name="workbook" type="file" accept=".xlsx" required aria-describedby="workbook-file-name upload-format">
                                    <span class="mt-2 block truncate text-xs font-semibold text-[#2457A7]" id="workbook-file-name" role="status" aria-live="polite">No file selected</span>
                                    <span id="upload-format" class="mt-1 block text-xs leading-5 text-[#49688F]">Supported file type: .xlsx <span class="mx-1 text-slate-400" aria-hidden="true">|</span> Max file size: 20 MB</span>
                                </label>

                                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <p class="text-xs leading-5 text-slate-500">Your file is checked before it is added to this private review session.</p>
                                    <button class="btn-primary w-full justify-center rounded-lg border-[#1555A5] bg-[#1555A5] px-5 hover:border-[#102D59] hover:bg-[#102D59] sm:w-auto disabled:cursor-not-allowed disabled:opacity-50" id="upload-submit" type="submit" disabled>
                                        Upload workbook <span aria-hidden="true">→</span>
                                    </button>
                                </div>
                                <div class="mt-3 hidden" id="upload-status" role="status" aria-live="polite">
                                    <p class="text-sm font-semibold text-royal-700">Uploading and checking your workbook. Keep this page open.</p>
                                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-blue-100" role="progressbar" aria-label="Workbook upload progress" aria-valuetext="Upload in progress; percentage is not available">
                                        <span class="upload-progress-indicator block h-full w-1/3 rounded-full bg-royal-700"></span>
                                    </div>
                                </div>
                            </form>

                            <div class="mt-3 flex items-start gap-3 rounded-xl border border-[#C8DFFF] bg-[#EAF2FC] px-4 py-2 text-sm text-[#124A9B]" role="note">
                                <x-icon name="shield" class="mt-0.5 h-5 w-5 shrink-0 text-[#1555A5]" />
                                <p class="font-semibold leading-5">Your original workbook will be preserved and not modified.</p>
                            </div>
                        </div>

                        <details class="group border-t border-slate-100 bg-white/90 px-4 py-2 sm:px-7">
                            <summary class="ml-auto flex w-fit cursor-pointer list-none items-center gap-2 rounded-full border border-blue-100 bg-[#F8FAFE] px-3 py-2 text-sm font-bold text-[#102D59] hover:bg-[#EAF2FC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1555A5]">
                                <span class="grid h-5 w-5 place-items-center rounded-full bg-[#1555A5] text-xs font-extrabold text-white" aria-hidden="true">i</span>
                                <span>How Validation Works</span>
                                <x-icon name="chevron-down" class="h-4 w-4 text-[#1555A5] transition group-open:rotate-180" />
                            </summary>
                            <p class="mt-2 max-w-5xl pb-1 text-sm leading-6 text-slate-600">
                                Only the active worksheet is validated; keep the masterlist sheet active before upload. Other worksheets and the original workbook layout are retained. The system applies its existing rule-based checks, standardizes only unambiguous values, and flags uncertain or invalid information for manual review. Birthdates must be valid dates in YYYY-MM-DD format. Unavailable LRNs use the audited 0 placeholder; the value is excluded from duplicate checks. Blank HEI UIIDs are filled only when the institution name has an exact, unique match in the supplied repository.
                            </p>
                        </details>
                    </section>
                </div>
            </section>
        </div>
    @else
        <div class="mb-3 flex flex-col gap-3 rounded-2xl border border-blue-100 bg-gradient-to-r from-white to-blue-50/70 px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div class="flex min-w-0 items-center gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-blue-50 text-royal-700 ring-1 ring-blue-100"><x-icon name="file" class="h-5 w-5" /></span>
                <div class="min-w-0">
                    <p class="text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-royal-700">Source workbook <span class="mx-1 text-gold-400">·</span> Original preserved</p>
                    <p class="mt-0.5 truncate text-sm font-bold text-navy-950 sm:text-base" title="{{ $state['original_name'] }}">{{ $state['original_name'] }}</p>
                </div>
            </div>
            <form class="shrink-0" action="{{ route('workbooks.reset') }}" method="POST" inert data-confirm-title="Discard workbook?" data-confirm-message="The workbook and its saved review changes will be discarded. You will return to the upload page." data-confirm-action="Discard workbook" data-confirm-danger>
                @csrf
                <button class="btn-secondary w-full border-blue-200 text-royal-700 hover:border-royal-700 hover:bg-blue-50 sm:w-auto" type="submit"><x-icon name="trash" class="h-4 w-4" /> Back to upload</button>
            </form>
        </div>

        @if ($missingSourceColumns !== [])
            <aside class="notice notice-warning mb-3 items-center border-amber-200 bg-amber-50/90 px-4 py-3" role="status">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-100 font-extrabold text-amber-800" aria-hidden="true">!</span>
                <div>
                    <p class="font-bold text-amber-950">Some required columns are missing from the uploaded file</p>
                    <p class="mt-0.5 text-sm leading-5 text-amber-900">{{ implode(', ', $missingSourceColumns) }} were added blank for review. The current workflow records the unavailable LRN placeholder when applicable; other missing values still need review.</p>
                </div>
            </aside>
        @endif
        @if ($summary['lrn_placeholders'] > 0 || $summary['contact_placeholders'] > 0 || $summary['email_placeholders'] > 0)
            <aside class="notice notice-warning mb-3 items-center border-amber-200 bg-amber-50/90 px-4 py-3" role="status" aria-label="Placeholder values to verify">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-100 font-extrabold text-amber-800" aria-hidden="true">!</span>
                <div>
                    <p class="font-bold text-amber-950">Placeholder values need verification before export</p>
                    <p class="mt-0.5 text-sm leading-5 text-amber-900">
                        @if ($summary['lrn_placeholders'] > 0)
                            <span class="mr-2">LRN placeholders: {{ number_format($summary['lrn_placeholders']) }} value(s) set to 0.</span>
                        @endif
                        @if ($summary['contact_placeholders'] > 0)
                            <span class="mr-2">Contact-number placeholders: {{ number_format($summary['contact_placeholders']) }}.</span>
                        @endif
                        @if ($summary['email_placeholders'] > 0)
                            <span>Email placeholders: {{ number_format($summary['email_placeholders']) }}.</span>
                        @endif
                    </p>
                    <p class="mt-1 text-xs leading-5 text-amber-900">The uploaded original workbook remains unchanged and is retained for comparison.</p>
                </div>
            </aside>
        @endif
        @if (isset($fieldColumns['hei_reference']) && empty($state['hei_lookup']['available']))
            <aside class="notice mb-3 items-center border-blue-200 bg-blue-50/90 px-4 py-3 text-blue-950" role="note">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-blue-100 text-royal-700"><x-icon name="file" class="h-4 w-4" /></span>
                <p class="text-sm leading-5"><strong>No HEI repository is installed.</strong> Source UIIDs are retained, and school names from the original District/Partylist column are still used when available. Repository matching can resume after the official lookup file is installed.</p>
            </aside>
        @endif
        @php
            $heiLookupReviewCount = ($state['hei_lookup']['unmatched_uiid_records'] ?? 0)
                + ($state['hei_lookup']['ambiguous_uiid_records'] ?? 0)
                + ($state['hei_lookup']['unmatched_name_records'] ?? 0)
                + ($state['hei_lookup']['ambiguous_name_records'] ?? 0);
        @endphp
        @if (
            ! empty($state['hei_lookup']['available'])
            && $heiLookupReviewCount > 0
        )
            <aside class="notice notice-warning mb-3 items-center border-amber-200 bg-amber-50/90 px-4 py-3" role="status">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-100 font-extrabold text-amber-800" aria-hidden="true">!</span>
                <p class="text-sm leading-5"><strong>Some HEI entries need verification.</strong> {{ $heiLookupReviewCount }} value(s) had no unique repository match. Source UIIDs are preserved.</p>
            </aside>
        @endif

        @if ($isRecordReview)
            @php
                $recordIndexes = array_keys($state['records']);
                $recordPosition = array_search($selectedRecordIndex, $recordIndexes, true);
                $previousRecordIndex = $recordPosition > 0 ? $recordIndexes[$recordPosition - 1] : null;
                $nextRecordIndex = $recordPosition < count($recordIndexes) - 1 ? $recordIndexes[$recordPosition + 1] : null;
                $currentRecordHasIssues = $records[$selectedRecordIndex]['issues'] !== [];
                $otherUnresolvedCount = $summary['needs_review'] - ($currentRecordHasIssues ? 1 : 0);
            @endphp
            <section class="mb-4 flex flex-col gap-4 rounded-2xl border border-blue-100 bg-white p-4 shadow-[0_8px_24px_rgba(16,45,89,0.07)] sm:flex-row sm:items-center sm:justify-between sm:p-5" aria-label="Record navigation">
                <div class="flex items-start gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-blue-50 text-royal-700"><x-icon name="record" class="h-5 w-5" /></span>
                    <div>
                        <p class="text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-royal-700">Record review</p>
                        <h2 class="mt-0.5 text-lg font-bold text-navy-950">Review the selected record</h2>
                        <p class="mt-1 text-sm text-slate-600">Record {{ $recordPosition + 1 }} of {{ count($recordIndexes) }} <span class="mx-1 text-gold-400">·</span> {{ count($records[array_key_first($records)]['issues']) }} detected issue(s)</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($otherUnresolvedCount > 0)
                        <a class="btn-primary min-h-10 justify-center rounded-lg border-royal-700 bg-royal-700 px-4 text-xs hover:border-royal-800 hover:bg-royal-800" href="{{ route('workbooks.next-unresolved', ['jobId' => $state['job_id'], 'current' => $selectedRecordIndex]) }}#record-review"><x-icon name="arrow-right" class="h-4 w-4" /> Next unresolved</a>
                    @endif
                    @if ($previousRecordIndex !== null)
                        <a class="btn-secondary border-blue-200 text-royal-700 hover:bg-blue-50" href="{{ route('workbooks.index', ['record' => $previousRecordIndex]) }}#record-review" aria-label="Previous record"><x-icon name="arrow-left" class="h-4 w-4" /> Previous</a>
                    @endif
                    @if ($nextRecordIndex !== null)
                        <a class="btn-secondary border-blue-200 text-royal-700 hover:bg-blue-50" href="{{ route('workbooks.index', ['record' => $nextRecordIndex]) }}#record-review" aria-label="Next record">Next <x-icon name="arrow-right" class="h-4 w-4" /></a>
                    @endif
                    <a class="btn-quiet inline-flex items-center gap-2" href="{{ route('workbooks.index', ['filter' => $needsReviewOnly ? 'needs_review' : null, 'issue' => $issueCategory, 'q' => $search]) }}#record-review"><x-icon name="arrow-left" class="h-4 w-4" /> Back to Results</a>
                </div>
            </section>
        @else
            <section id="validation-dashboard" aria-label="Validation summary" class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <article class="metric-card min-h-28 rounded-2xl border-blue-100 p-3 shadow-[0_6px_18px_rgba(16,45,89,0.06)]">
                    <div class="flex items-center gap-2">
                        <span class="metric-icon h-9 w-9 rounded-xl"><x-icon name="record" class="h-4 w-4" /></span>
                        <span class="text-xs font-bold text-slate-600">Total records</span>
                    </div>
                    <strong class="text-navy-950">{{ number_format($summary['records']) }}</strong>
                    <small>Records read from the active workbook</small>
                </article>
                <article class="metric-card min-h-28 rounded-2xl border-green-100 p-3 shadow-[0_6px_18px_rgba(16,45,89,0.06)]">
                    <div class="flex items-center gap-2">
                        <span class="metric-icon h-9 w-9 rounded-xl bg-green-50 text-green-700"><x-icon name="review" class="h-4 w-4" /></span>
                        <span class="text-xs font-bold text-slate-600">Fully validated</span>
                    </div>
                    <strong class="text-green-700">{{ number_format($summary['validated']) }}</strong>
                    <small>Passed all current checks</small>
                </article>
                <article class="metric-card min-h-28 rounded-2xl border-red-100 p-3 shadow-[0_6px_18px_rgba(16,45,89,0.06)]">
                    <div class="flex items-center gap-2">
                        <span class="metric-icon h-9 w-9 rounded-xl bg-red-50 text-red-700"><x-icon name="audit" class="h-4 w-4" /></span>
                        <span class="text-xs font-bold text-slate-600">Needs review</span>
                    </div>
                    <strong class="{{ $summary['needs_review'] > 0 ? 'text-red-700' : 'text-green-700' }}">{{ number_format($summary['needs_review']) }}</strong>
                    <small>{{ number_format($summary['issues']) }} issue(s) across flagged records</small>
                </article>
            </section>

            @if ($issueSummary === [])
                <section class="panel mb-3 overflow-hidden rounded-2xl border-blue-100 shadow-sm" aria-label="Export readiness">
                    <div class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="grid gap-1">
                            <x-status-badge tone="success"><x-icon name="review" class="mr-1 h-3.5 w-3.5" /> Ready to export</x-status-badge>
                            <span class="text-xs text-slate-600">No unresolved issues remain.</span>
                        </div>
                        <a class="btn-primary w-full justify-center rounded-lg border-royal-700 bg-royal-700 sm:w-auto" href="{{ route('workbooks.export', ['jobId' => $state['job_id']]) }}">Review export <span aria-hidden="true">→</span></a>
                    </div>
                </section>
            @else
                <section class="panel mb-3 overflow-hidden rounded-2xl border-blue-100 shadow-sm" aria-labelledby="validation-details-heading">
                    <div class="flex flex-col gap-3 border-b border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-royal-700"><x-icon name="record" class="h-5 w-5" /></span>
                            <div>
                                <span class="block text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-royal-700">Validation details</span>
                                <h2 id="validation-details-heading" class="mt-0.5 text-lg font-bold text-navy-950">Issue categories</h2>
                            </div>
                        </div>
                        <a class="btn-secondary min-h-10 self-start border-blue-200 px-3 text-xs text-royal-700 hover:bg-blue-50 sm:self-auto" href="{{ route('workbooks.index', ['filter' => 'needs_review']) }}#record-review">View all issues <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="px-3 pb-3 sm:px-4">
                        <div class="table-wrap">
                            <table class="data-table min-w-[700px]">
                                <thead>
                                    <tr>
                                        <th class="px-3 py-2" scope="col">Category</th>
                                        <th class="px-3 py-2" scope="col">Affected fields</th>
                                        <th class="px-3 py-2 text-right" scope="col">Issues</th>
                                        <th class="px-3 py-2 text-right" scope="col"><span class="sr-only">Action</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($issueSummary as $category)
                                        @php
                                            $categoryStyle = match ($category['key']) {
                                                'missing_required' => ['dot' => 'bg-red-500', 'badge' => 'bg-red-50 text-red-700'],
                                                'invalid_format' => ['dot' => 'bg-orange-500', 'badge' => 'bg-orange-50 text-orange-800'],
                                                'data_inconsistency' => ['dot' => 'bg-amber-500', 'badge' => 'bg-amber-50 text-amber-800'],
                                                'duplicate_record' => ['dot' => 'bg-rose-600', 'badge' => 'bg-rose-50 text-rose-700'],
                                                default => ['dot' => 'bg-slate-400', 'badge' => 'bg-slate-100 text-slate-700'],
                                            };
                                        @endphp
                                        <tr>
                                            <td class="whitespace-nowrap px-3 py-1.5">
                                                <span class="inline-flex items-center gap-2 rounded-full px-2.5 py-1 text-xs font-bold {{ $categoryStyle['badge'] }}">
                                                    <span class="h-2 w-2 rounded-full {{ $categoryStyle['dot'] }}" aria-hidden="true"></span>
                                                    {{ $category['label'] }}
                                                </span>
                                            </td>
                                            <td class="min-w-64 px-3 py-1.5 text-xs text-slate-600">
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($category['fields'] as $field)
                                                        <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-semibold">{{ $field }}</span>
                                                    @endforeach
                                                </div>
                                            </td>
                                            <td class="px-3 py-1.5 text-right font-extrabold tabular-nums text-navy-950">{{ number_format($category['count']) }}</td>
                                            <td class="px-3 py-1.5 text-right">
                                                <a class="inline-flex min-h-8 items-center justify-center rounded-lg border border-blue-100 bg-blue-50 px-3 py-1 text-xs font-bold text-royal-700 transition hover:border-royal-700 hover:bg-blue-100" href="{{ route('workbooks.index', ['filter' => 'needs_review', 'issue' => $category['key']]) }}#record-review">View records</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endif

        @endif

        <section id="record-review" class="panel overflow-hidden rounded-2xl border-blue-100 shadow-[0_8px_24px_rgba(16,45,89,0.07)]" aria-labelledby="record-review-heading">
            <div class="border-b border-slate-100 bg-gradient-to-r from-white to-blue-50/50 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-royal-700"><x-icon name="record" class="h-5 w-5" /></span>
                        <div>
                            <p class="text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-royal-700">{{ $isRecordReview ? 'Student record' : 'Validation results' }}</p>
                            <h2 id="record-review-heading" class="mt-0.5 text-lg font-bold text-navy-950">{{ $isRecordReview ? 'Review record details' : 'Record review' }}</h2>
                        @if (! $isRecordReview)
                            <p class="mt-1 text-xs font-medium text-slate-500">
                                Showing {{ $visibleRecordCount === 0 ? 0 : (($currentPage - 1) * $pageSize + 1) }}–{{ min($currentPage * $pageSize, $visibleRecordCount) }} of {{ $visibleRecordCount }} {{ $needsReviewOnly ? 'flagged records' : 'records' }}.
                            </p>
                        @endif
                        </div>
                    </div>
                    @if (! $isRecordReview && $summary['needs_review'] > 0)
                        <div class="flex">
                            <a class="btn-secondary min-h-10 border-blue-200 px-3 text-xs text-royal-700 hover:bg-blue-50" href="{{ route('workbooks.index', ['filter' => $needsReviewOnly ? null : 'needs_review', 'issue' => $issueCategory, 'q' => $search]) }}#record-review">
                                {{ $needsReviewOnly ? 'Show all records' : 'Show only flagged ('.$summary['needs_review'].')' }}
                            </a>
                        </div>
                    @endif
                </div>

                @unless ($isRecordReview)
                    <form class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_13rem_auto_auto]" action="{{ route('workbooks.index') }}" method="GET" role="search" aria-label="Search and filter student records">
                        <label class="relative min-w-0">
                            <span class="sr-only">Search by Student ID or student name</span>
                            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input class="form-control min-h-11 rounded-lg border-slate-200 bg-white pl-9 focus:border-royal-700" name="q" type="search" value="{{ $search }}" placeholder="Search Student ID or student name">
                        </label>
                        <label class="sr-only" for="issue-filter">Filter by issue category</label>
                        <select class="form-control min-h-11 rounded-lg border-slate-200 bg-white focus:border-royal-700" id="issue-filter" name="issue">
                            <option value="">All issue categories</option>
                            <option value="missing_required" @selected($issueCategory === 'missing_required')>Missing required field</option>
                            <option value="invalid_format" @selected($issueCategory === 'invalid_format')>Invalid format</option>
                            <option value="data_inconsistency" @selected($issueCategory === 'data_inconsistency')>Data inconsistency</option>
                            <option value="duplicate_record" @selected($issueCategory === 'duplicate_record')>Duplicate record</option>
                        </select>
                        @if ($needsReviewOnly)
                            <input type="hidden" name="filter" value="needs_review">
                        @endif
                        <button class="btn-primary min-h-11 justify-center rounded-lg border-royal-700 bg-royal-700 px-5" type="submit"><x-icon name="search" class="h-4 w-4" /> Search</button>
                        @if ($search !== '' || $issueCategory !== null || $needsReviewOnly)
                            <a class="btn-secondary min-h-11 justify-center border-slate-200 px-4 text-slate-600 hover:bg-white" href="{{ route('workbooks.index') }}#record-review">Clear</a>
                        @endif
                    </form>
                @endunless
            </div>

            @if ($records === [])
                <div class="px-5 py-10 text-center">
                    <span class="metric-icon mx-auto h-11 w-11 rounded-xl"><x-icon name="search" class="h-5 w-5" /></span>
                    <p class="mt-3 font-semibold text-navy-950">
                        {{ $needsReviewOnly && $summary['needs_review'] === 0 ? 'No flagged records remain. All student records have passed validation.' : ($needsReviewOnly ? 'No flagged records match these filters.' : 'No student records were found.') }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">Try another search or clear the current filters.</p>
                </div>
            @else
                @php
                    $sequenceColumn = array_search(
                        'seq',
                        array_map(
                            fn (string $header): string => strtolower((string) preg_replace('/[^a-z0-9]/i', '', $header)),
                            $state['headers'],
                        ),
                        true,
                    );
                @endphp
                <form data-workbook-review-form action="{{ route('workbooks.review', ['jobId' => $state['job_id'], 'page' => $currentPage, 'filter' => $needsReviewOnly ? 'needs_review' : null, 'issue' => $issueCategory, 'q' => $search, 'record' => $isRecordReview ? $selectedRecordIndex : null]) }}" method="POST">
                    @csrf
                    <div class="mx-3 my-3 flex items-center gap-2 rounded-xl border border-blue-100 bg-blue-50/80 px-3 py-2 sm:mx-5">
                        <x-icon name="review" class="h-4 w-4 shrink-0 text-royal-700" />
                        <p data-autosave-status class="text-xs font-semibold text-slate-600" role="status" aria-live="polite">Edits save automatically after a short pause. Save all changes to submit this page now.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach ($records as $recordIndex => $record)
                            @php
                                $studentName = $studentNames[$recordIndex] ?? '';
                                $sequenceValue = is_int($sequenceColumn)
                                    ? trim((string) ($record['values'][$sequenceColumn] ?? ''))
                                    : '';
                                $sexValue = trim((string) ($record['values'][$fieldColumns['sex'] ?? -1] ?? ''));
                                $philsysValue = trim((string) ($record['values'][$fieldColumns['philsys_id'] ?? -1] ?? ''));
                                $schoolValue = isset($fieldColumns['hei_name'])
                                    ? trim((string) ($record['values'][$fieldColumns['hei_name']] ?? ''))
                                    : trim((string) ($record['hei_name_override'] ?? ''));
                                $heiReference = trim((string) ($record['values'][$fieldColumns['hei_reference'] ?? -1] ?? ''));
                                $reviewFormRows = [
                                    array_intersect_key($editableFields, array_flip(['student_id', 'student_name', 'philsys_id', 'fourps_id'])),
                                    array_intersect_key($editableFields, array_flip(['sex', 'birthdate', 'contact_number', 'email'])),
                                    array_intersect_key($editableFields, array_flip(['year_level', 'lrn', 'hei_name'])),
                                ];
                            @endphp
                            <details class="record-review group" data-record-review data-record-index="{{ $recordIndex }}" @if ($record['issues'] !== [] || $isRecordReview) open @endif>
                                <summary class="grid cursor-pointer list-none grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 px-4 py-3 transition hover:bg-blue-50/60 focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-royal-700 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:px-5">
                                    <span class="col-span-2 grid min-w-0 gap-1 sm:col-span-1">
                                        <span class="block truncate text-sm font-extrabold text-navy-950" data-record-student-id data-source-row="{{ $record['source_row'] }}">
                                        Excel row {{ $record['source_row'] }}{{ $sequenceValue !== '' ? ' · Seq '.$sequenceValue : '' }} · {{ $record['values'][$fieldColumns['student_id']] ?? 'No Student ID' }}
                                        </span>
                                        <span class="block break-words text-sm text-slate-700" data-record-student-name title="{{ $studentName !== '' ? $studentName : 'Name not provided in uploaded file' }}">
                                            <span class="font-semibold text-slate-500">Name:</span> {{ $studentName !== '' ? $studentName : 'Not provided in file' }}
                                        </span>
                                        <span class="grid grid-cols-1 gap-1.5 pt-1 text-xs text-slate-600 sm:grid-cols-2 xl:grid-cols-4">
                                            <span class="block truncate" title="{{ $sexValue !== '' ? $sexValue : 'Sex not recorded in uploaded file' }}">
                                                <span class="font-semibold text-slate-500">Sex:</span>
                                                <span class="{{ in_array($sexValue, ['MALE', 'FEMALE'], true) ? 'font-semibold text-navy-950' : 'font-semibold text-amber-800' }}">{{ $sexValue !== '' ? $sexValue : 'Not recorded in file' }}</span>
                                            </span>
                                            @if (isset($fieldColumns['philsys_id']))
                                                <span class="block min-w-0 truncate" title="{{ $philsysValue !== '' ? $philsysValue : 'PhilSys ID not provided in uploaded file' }}">
                                                    <span class="font-semibold text-slate-500">PhilSys ID:</span>
                                                    <span data-record-philsys-id class="{{ $philsysValue !== '' ? 'text-navy-950' : 'font-semibold text-amber-800' }}">{{ $philsysValue !== '' ? $philsysValue : 'Not listed' }}</span>
                                                </span>
                                            @endif
                                            <span class="block break-words" title="{{ $schoolValue !== '' ? $schoolValue : 'Not listed in file' }}">
                                                <span class="font-semibold text-slate-500">School:</span>
                                                <span data-record-hei-name class="{{ $schoolValue !== '' ? 'text-navy-950' : 'font-semibold text-amber-800' }}">{{ $schoolValue !== '' ? $schoolValue : 'Not listed in file' }}</span>
                                            </span>
                                            <span class="block truncate" title="{{ $heiReference !== '' ? $heiReference : 'No HEI UIID in uploaded file' }}">
                                                <span class="font-semibold text-slate-500">HEI UIID:</span> <span data-record-hei-uiid class="text-navy-950">{{ $heiReference !== '' ? $heiReference : 'Not listed' }}</span>
                                            </span>
                                        </span>
                                    </span>
                                    <span data-record-review-indicator class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold {{ $record['issues'] === [] ? 'text-green-700' : 'text-red-700' }}">
                                        <span data-record-review-icon aria-hidden="true" class="inline-flex h-5 w-5 items-center justify-center rounded-full {{ $record['issues'] === [] ? 'bg-green-100' : 'bg-red-100' }} font-bold">{{ $record['issues'] === [] ? '✓' : '!' }}</span>
                                        <span data-record-review-message>{{ $record['issues'] === [] ? 'Clear' : count($record['issues']).' issue'.(count($record['issues']) === 1 ? '' : 's') }}</span>
                                    </span>
                                    <x-status-badge data-record-status-badge :tone="$record['issues'] === [] ? 'success' : 'error'" class="hidden sm:inline-flex">{{ $record['status'] }}</x-status-badge>
                                    @unless ($isRecordReview)
                                        <span class="col-span-2 text-[0.68rem] font-semibold text-royal-700 sm:hidden">{{ $record['issues'] !== [] ? 'Issues shown below' : 'Tap to review ↓' }}</span>
                                    @endunless
                                </summary>

                                <div class="border-t border-blue-100 bg-[#F6F9FE] px-3 py-4 sm:px-5 sm:py-5">
                                    @if ($record['issues'] !== [])
                                        <ul data-record-issue-list class="mb-4 grid gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs leading-5 text-red-900 shadow-sm sm:grid-cols-2" aria-label="Validation issues">
                                            @foreach ($record['issues'] as $issue)
                                                <li class="flex items-start gap-2"><span aria-hidden="true" class="mt-px grid h-4 w-4 shrink-0 place-items-center rounded-full bg-red-100 font-extrabold leading-none text-red-700">!</span><span>{{ $issue['message'] }}</span></li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <ul data-record-issue-list class="mb-4 hidden rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs leading-5 text-red-900 shadow-sm sm:grid-cols-2" aria-label="Validation issues"></ul>
                                    @endif

                                    <details class="group" data-record-fields @if ($record['issues'] === [] || $isRecordReview || $issueCategory !== null) open @endif>
                                        <summary class="cursor-pointer text-sm font-semibold text-navy-950">Record fields</summary>
                                        <div class="pt-3">
                                            <div class="review-fieldset rounded-xl border-slate-200 p-4 shadow-sm sm:p-5">
                                                <div class="review-form-grid grid grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2 xl:grid-cols-4 xl:gap-x-6">
                                                    <h3 class="col-span-full rounded-lg border-l-2 border-gold-400 bg-ice-50 px-3 py-2 text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-navy-800 xl:col-span-2">Student information</h3>
                                                    <h3 class="col-span-full rounded-lg border-l-2 border-gold-400 bg-ice-50 px-3 py-2 text-[0.68rem] font-extrabold uppercase tracking-[0.12em] text-navy-800 xl:col-span-2">Government IDs, contact & Institution information</h3>
                                                    @foreach ($reviewFormRows as $rowFields)
                                                        @foreach ($rowFields as $field => $label)
                                                                    @php
                                                                        $value = $field === 'hei_name' && ! isset($fieldColumns[$field])
                                                                            ? ($record['hei_name_override'] ?? '')
                                                                            : ($record['values'][$fieldColumns[$field] ?? -1] ?? '');
                                                                        $value = old('rows.'.$recordIndex.'.'.$field, $value);
                                                                        $fieldIssues = array_values(array_filter($record['issues'], fn (array $issue): bool => $issue['field'] === $field));
                                                                        $fieldIssueMessages = array_map(fn (array $issue): string => $issue['message'], $fieldIssues);
                                                                        $fieldIssueCodes = array_map(fn (array $issue): string => $issue['code'], $fieldIssues);
                                                                        $fieldHasIssue = $fieldIssueMessages !== [];
                                                                        $fieldHasValue = trim((string) $value) !== '';
                                                                        $fieldIsValid = ! $fieldHasIssue && $fieldHasValue;
                                                                        $contactDigits = preg_replace('/\D+/', '', (string) $value);
                                                                        $contactNeedsStandardization = $field === 'contact_number'
                                                                            && preg_match('/^09\d{9}$/', $contactDigits) === 1;
                                                                        $fieldNeedsVisibleMessage = $fieldHasIssue
                                                                            || ($field === 'lrn' && $value === '0')
                                                                            || (in_array($field, ['philsys_id', 'fourps_id'], true) && $fieldHasValue)
                                                                            || $contactNeedsStandardization;
                                                                        $fieldStatusMessage = $fieldHasIssue
                                                                            ? implode(' ', $fieldIssueMessages)
                                                                            : ($field === 'lrn' && $value === '0'
                                                                                ? 'Unavailable LRN placeholder; this is not an actual LRN.'
                                                                                : (in_array($field, ['philsys_id', 'fourps_id'], true) && $fieldHasValue
                                                                                    ? 'All 16 digits are present; hyphens will be standardized when saved.'
                                                                                    : ($contactNeedsStandardization
                                                                                        ? 'Valid number; it will be standardized when saved.'
                                                                                        : 'Value passes validation.')));
                                                                        $fieldWarningId = 'field-warning-'.$recordIndex.'-'.$field;
                                                                    @endphp
                                                                    <label class="field-label" data-review-field>
                                                                        {{ $label }}
                                                                        @if (in_array($field, ['student_id', 'lrn', 'sex', 'birthdate', 'year_level', 'contact_number', 'email'], true))
                                                                            <span class="text-red-600" aria-hidden="true">*</span>
                                                                        @endif
                                                                        @if ($field === 'sex')
                                                                            <select class="form-control mt-1.5 {{ $fieldHasIssue ? 'border-red-400 bg-red-50' : ($fieldIsValid ? 'border-green-300 bg-green-50/50' : '') }}"
                                                                                name="rows[{{ $recordIndex }}][sex]"
                                                                                data-validation-field="{{ $field }}"
                                                                                data-server-issues="{{ implode(',', $fieldIssueCodes) }}"
                                                                                data-validation-state="{{ $fieldHasIssue ? 'invalid' : ($fieldIsValid ? 'valid' : 'empty') }}"
                                                                                aria-invalid="{{ $fieldHasIssue ? 'true' : 'false' }}"
                                                                                aria-describedby="sex-help-{{ $recordIndex }} {{ $fieldWarningId }}">
                                                                                <option value="" @selected(! in_array($value, ['MALE', 'FEMALE'], true))>Choose after verifying</option>
                                                                                <option value="MALE" @selected($value === 'MALE')>MALE</option>
                                                                                <option value="FEMALE" @selected($value === 'FEMALE')>FEMALE</option>
                                                                            </select>
                                                                            <span id="sex-help-{{ $recordIndex }}" class="mt-1 block text-[0.68rem] font-normal leading-4 text-slate-500">
                                                                                Current value: {{ $value !== '' ? $value : 'Not provided' }}. Verify from the source; never infer from a name.
                                                                            </span>
                                                                        @elseif ($field === 'birthdate')
                                                                            <div class="mt-1.5 grid min-w-0 grid-cols-[minmax(0,1fr)_2.75rem] items-center gap-2">
                                                                                <input class="form-control min-w-0 w-full {{ $fieldHasIssue ? 'border-red-400 bg-red-50' : ($fieldIsValid ? 'border-green-300 bg-green-50/50' : '') }}"
                                                                                    name="rows[{{ $recordIndex }}][birthdate]"
                                                                                    value="{{ $value }}"
                                                                                    maxlength="1000"
                                                                                    data-validation-field="{{ $field }}"
                                                                                    data-server-issues="{{ implode(',', $fieldIssueCodes) }}"
                                                                                    data-validation-state="{{ $fieldHasIssue ? 'invalid' : ($fieldIsValid ? 'valid' : 'empty') }}"
                                                                                    aria-invalid="{{ $fieldHasIssue ? 'true' : 'false' }}"
                                                                                    aria-describedby="{{ $fieldWarningId }}"
                                                                                    placeholder="YYYY-MM-DD">
                                                                                <span class="relative grid h-11 w-11 place-items-center rounded-lg border border-slate-300 bg-white text-royal-700 transition hover:border-royal-500 hover:bg-ice-50 focus-within:ring-2 focus-within:ring-royal-200" title="Choose a birthdate from the calendar">
                                                                                    <x-icon name="calendar" class="h-5 w-5" />
                                                                                    <input type="date"
                                                                                        class="absolute inset-0 h-full w-full cursor-pointer touch-manipulation opacity-0"
                                                                                        value="{{ $fieldHasIssue ? '' : $value }}"
                                                                                        data-birthdate-picker
                                                                                        aria-label="Choose a birthdate from the calendar"
                                                                                        aria-invalid="{{ $fieldHasIssue ? 'true' : 'false' }}"
                                                                                        aria-describedby="{{ $fieldWarningId }}">
                                                                                </span>
                                                                            </div>
                                                                        @else
                                                                            <input class="form-control mt-1.5 {{ $fieldHasIssue ? 'border-red-400 bg-red-50' : ($fieldIsValid ? 'border-green-300 bg-green-50/50' : '') }}"
                                                                                name="rows[{{ $recordIndex }}][{{ $field }}]"
                                                                                value="{{ $value }}"
                                                                                maxlength="1000"
                                                                                data-validation-field="{{ $field }}"
                                                                                data-server-issues="{{ implode(',', $fieldIssueCodes) }}"
                                                                                data-validation-state="{{ $fieldHasIssue ? 'invalid' : ($fieldIsValid ? 'valid' : 'empty') }}"
                                                                                aria-invalid="{{ $fieldHasIssue ? 'true' : 'false' }}"
                                                                                aria-describedby="{{ $fieldWarningId }}"
                                                                                @if ($field === 'hei_name' && ! isset($fieldColumns[$field])) placeholder="Institution name" @endif
                                                                                @if ($field === 'contact_number') placeholder="9xxxxxxxxx" inputmode="numeric" @endif
                                                                                @if ($field === 'lrn') inputmode="numeric" @endif>
                                                                        @endif
                                                                        <span id="{{ $fieldWarningId }}" data-field-feedback class="mt-1 {{ $fieldHasIssue || $fieldIsValid ? 'flex' : 'hidden' }} items-start gap-1.5 text-[0.68rem] font-semibold leading-4 {{ $fieldHasIssue ? 'text-red-700' : 'text-green-700' }}" role="status" aria-live="polite">
                                                                            <span data-field-feedback-icon aria-hidden="true" class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full {{ $fieldHasIssue ? 'bg-red-100' : 'bg-green-100' }} font-bold">{{ $fieldHasIssue ? '!' : '✓' }}</span>
                                                                            <span data-field-feedback-message class="{{ $fieldNeedsVisibleMessage ? '' : 'sr-only' }}">{{ $fieldStatusMessage }}</span>
                                                                        </span>
                                                                    </label>
        
                                                                    @if ($field === 'hei_name')
                                                                        <label data-hei-uii-display class="field-label">
                                                                            HEI UIID
                                                                            <input class="form-control mt-1.5 border-blue-200 bg-blue-50 font-mono text-blue-950" value="{{ $heiReference }}" placeholder="Not listed" readonly aria-readonly="true" data-record-hei-uiid-input>
                                                                            <span class="mt-1 block text-[0.68rem] font-normal leading-4 text-slate-500">Institution names use a unique repository match or a school name from the original District/Partylist column; source UIIDs are retained when no repository match is available.</span>
                                                                        </label>
                                                                    @endif
                                                    @endforeach
                                                @endforeach
                                            </div>
                                            </div>
                                        </div>
                                    </details>
                                </div>
                            </details>
                        @endforeach
                    </div>
                    <div class="flex justify-end border-t border-slate-100 bg-white px-4 py-4 sm:px-5">
                        <button class="btn-primary w-full cursor-pointer justify-center rounded-lg border-royal-700 bg-royal-700 px-5 shadow-sm hover:border-royal-800 hover:bg-royal-800 sm:w-auto" type="submit" data-save-review-button><x-icon name="save" class="h-4 w-4" /> Save all changes</button>
                    </div>
                </form>

                @if (! $isRecordReview && $lastPage > 1)
                    <nav class="grid grid-cols-2 items-center gap-3 border-t border-slate-100 px-4 py-4 text-sm sm:grid-cols-[1fr_auto_1fr] sm:px-5" aria-label="Record pages">
                        @if ($currentPage > 1)
                            <a class="font-bold text-royal-700 hover:underline" href="{{ route('workbooks.index', ['page' => $currentPage - 1, 'filter' => $needsReviewOnly ? 'needs_review' : null, 'issue' => $issueCategory, 'q' => $search]) }}#record-review">← Previous</a>
                        @else
                            <span class="text-slate-400">← Previous</span>
                        @endif
                        <form class="col-span-2 flex items-center justify-center gap-2 sm:col-span-1" action="{{ route('workbooks.index') }}#record-review" method="GET" aria-label="Jump to record page" data-page-jump>
                            @if ($needsReviewOnly)
                                <input name="filter" type="hidden" value="needs_review">
                            @endif
                            @if ($issueCategory !== null)
                                <input name="issue" type="hidden" value="{{ $issueCategory }}">
                            @endif
                            @if ($search !== '')
                                <input name="q" type="hidden" value="{{ $search }}">
                            @endif
                            <label class="text-slate-600" for="workbook-page-number">Page</label>
                            <input class="form-control w-16 px-2 py-1 text-center" id="workbook-page-number" name="page" type="number" min="1" max="{{ $lastPage }}" step="1" value="{{ $currentPage }}" inputmode="numeric" required>
                            <span class="text-slate-600">of {{ $lastPage }}</span>
                            <button class="btn-secondary border-blue-200 px-3 py-1.5 text-royal-700 hover:bg-blue-50" type="submit">Go</button>
                        </form>
                        @if ($currentPage < $lastPage)
                            <a class="justify-self-end font-bold text-royal-700 hover:underline" href="{{ route('workbooks.index', ['page' => $currentPage + 1, 'filter' => $needsReviewOnly ? 'needs_review' : null, 'issue' => $issueCategory, 'q' => $search]) }}#record-review">Next →</a>
                        @else
                            <span class="justify-self-end text-slate-400">Next →</span>
                        @endif
                    </nav>
                @endif
            @endif
        </section>
    @endif
@endsection
