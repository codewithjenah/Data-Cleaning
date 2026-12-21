<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workspace · Student Masterlist Validation')</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="app-canvas min-h-screen text-slate-900">
    @php
        $activeJobId = session('workbook_job');
        $hasActiveWorkbook = is_string($activeJobId) && \Illuminate\Support\Str::isUuid($activeJobId);
        $isAdmin = auth()->user()->isAdmin();
    @endphp
    <div class="min-h-screen lg:flex">
        <aside id="workspace-sidebar" class="group/sidebar sticky top-0 z-30 hidden h-screen w-80 shrink-0 flex-col data-collapsed:w-20 motion-safe:transition-[width] motion-safe:duration-200 bg-navy-950 text-white lg:flex">
            <button id="sidebar-toggle" type="button" aria-controls="workspace-navigation" aria-expanded="true"
                aria-label="Collapse sidebar" title="Collapse sidebar"
                class="absolute top-9 right-0 z-10 grid size-8 translate-x-1/2 cursor-pointer place-items-center rounded-full border border-slate-200 bg-white text-navy-950 shadow-md transition-colors hover:border-royal-700 hover:bg-royal-700 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold-400">
                <svg aria-hidden="true" class="size-4 motion-safe:transition-transform group-data-collapsed/sidebar:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m15 6-6 6 6 6" />
                </svg>
            </button>
            <a class="flex min-h-26 shrink-0 items-center gap-3 overflow-hidden group-data-collapsed/sidebar:justify-center group-data-collapsed/sidebar:px-0 border-b border-white/10 px-6 py-5" href="{{ $isAdmin ? route('admin.index') : route('workbooks.index') }}">
                <x-brand-emblem class="size-16 group-data-collapsed/sidebar:size-11" />
                <span class="min-w-0 group-data-collapsed/sidebar:sr-only">
                    <span class="block text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-blue-200 sm:text-xs">CHEDRO III</span>
                    <span class="mt-0.5 block max-w-[18rem] text-sm font-extrabold leading-tight sm:max-w-none sm:text-lg">Student Masterlist Validation</span>
                    <span class="sr-only">Student Masterlist Validation</span>
                </span>
            </a>
            <nav id="workspace-navigation" class="min-h-0 flex-1 overflow-y-auto space-y-1 px-3 py-5" aria-label="Primary navigation">
                @if ($isAdmin)
                    <a class="sidebar-link {{ request()->routeIs('admin.index') ? 'sidebar-link-active' : '' }}" href="{{ route('admin.index') }}" @if (request()->routeIs('admin.index')) aria-current="page" @endif>
                        <x-icon name="dashboard" /> <span>Admin dashboard</span>
                    </a>
                    <a class="sidebar-link {{ request()->routeIs('admin.staff.*') ? 'sidebar-link-active' : '' }}" href="{{ route('admin.staff.index') }}" @if (request()->routeIs('admin.staff.*')) aria-current="page" @endif>
                        <x-icon name="record" />
                        <span class="flex flex-1 items-center justify-between gap-2">
                            <span>Staff accounts &amp; activity</span>
                            @if (($pendingCount ?? 0) > 0)
                                <span class="grid min-h-5 min-w-5 place-items-center rounded-full bg-gold-400 px-1.5 text-[0.65rem] font-extrabold text-navy-950" aria-label="{{ number_format($pendingCount) }} pending account requests">{{ $pendingCount }}</span>
                            @endif
                        </span>
                    </a>
                    <a class="sidebar-link {{ request()->routeIs('admin.audit') ? 'sidebar-link-active' : '' }}" href="{{ route('admin.audit') }}" @if (request()->routeIs('admin.audit')) aria-current="page" @endif>
                        <x-icon name="audit" /> <span>System audit</span>
                    </a>
                    <a class="sidebar-link {{ request()->routeIs('admin.archive.*') ? 'sidebar-link-active' : '' }}" href="{{ route('admin.archive.index') }}" @if (request()->routeIs('admin.archive.*')) aria-current="page" @endif>
                        <x-icon name="file" /> <span>Workbook archive</span>
                    </a>
                @endif
                @unless ($isAdmin)
                    <a class="sidebar-link {{ request()->routeIs('workbooks.index') ? 'sidebar-link-active' : '' }}" href="{{ route('workbooks.index') }}" @if (request()->routeIs('workbooks.index')) aria-current="page" @endif>
                        <x-icon name="dashboard" /> <span>Dashboard</span>
                    </a>
                    @if ($hasActiveWorkbook)
                        <form action="{{ route('workbooks.reset') }}" method="POST" inert data-confirm-title="Discard workbook?" data-confirm-message="The workbook and its saved review changes will be discarded. You will return to the upload page." data-confirm-action="Discard workbook" data-confirm-danger>
                            @csrf
                            <button class="sidebar-link w-full text-left" type="submit">
                                <x-icon name="upload" /> <span>Upload masterlist</span>
                            </button>
                        </form>
                        <a class="sidebar-link" href="{{ route('workbooks.index') }}#validation-dashboard"><x-icon name="review" /> <span>Validation results</span></a>
                        <a class="sidebar-link" href="{{ route('workbooks.index', ['filter' => 'needs_review']) }}#record-review"><x-icon name="record" /> <span>Record review</span></a>
                        <a class="sidebar-link {{ request()->routeIs('workbooks.export') ? 'sidebar-link-active' : '' }}" href="{{ route('workbooks.export', ['jobId' => $activeJobId]) }}" @if (request()->routeIs('workbooks.export')) aria-current="page" @endif><x-icon name="export" /> <span>Export</span></a>
                    @else
                        <a class="sidebar-link" href="{{ route('workbooks.index') }}#upload-masterlist"><x-icon name="upload" /> <span>Upload masterlist</span></a>
                @endif
                @endunless
            </nav>
            <div class="shrink-0 border-t border-white/10 px-4 py-4 group-data-collapsed/sidebar:px-2">
                <div class="flex items-center gap-2 group-data-collapsed/sidebar:flex-col">
                    <form class="shrink-0" action="{{ route('profile.avatar.update') }}" method="POST" enctype="multipart/form-data" data-avatar-upload-form>
                        @csrf
                        @method('PATCH')
                        <label class="group relative grid h-10 w-10 cursor-pointer place-items-center rounded-full focus-within:ring-2 focus-within:ring-gold-400" title="Choose a new profile image">
                            @if (auth()->user()->avatar_path)
                                <img class="h-10 w-10 rounded-full object-cover ring-2 ring-white/15" src="{{ route('profile.avatar') }}" alt="">
                            @else
                                <span class="grid h-10 w-10 place-items-center rounded-full bg-blue-50 text-sm font-bold text-royal-700">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                            @endif
                            <span class="pointer-events-none absolute -bottom-0.5 -right-0.5 grid h-4 w-4 translate-x-1/4 translate-y-1/4 place-items-center rounded-full border-2 border-navy-950 bg-gold-400 text-navy-950 shadow-sm">
                                <x-icon name="camera" class="h-2.5 w-2.5" />
                            </span>
                            <input class="absolute inset-0 h-full w-full cursor-pointer rounded-full opacity-0" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" aria-label="Choose a new profile image" data-avatar-upload required>
                        </label>
                        <span class="sr-only" data-avatar-upload-status role="status" aria-live="polite"></span>
                    </form>
                    <details class="group relative min-w-0 flex-1" data-account-menu>
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg px-2 py-2 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-200" aria-label="Open account menu for {{ auth()->user()->name }}">
                            <span class="min-w-0 flex-1 text-left group-data-collapsed/sidebar:sr-only">
                                <span class="block truncate text-sm font-semibold text-white">{{ auth()->user()->name }}</span>
                                <span class="block text-xs text-blue-200">{{ $isAdmin ? 'Administrator' : 'Staff account' }}</span>
                            </span>
                            <x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-blue-200 transition group-open:rotate-180" />
                        </summary>
                        <div class="absolute bottom-full right-0 group-data-collapsed/sidebar:right-auto group-data-collapsed/sidebar:-left-4 z-30 mb-2 w-56 rounded-xl border border-blue-100 bg-white p-2 text-navy-950 shadow-xl">
                            <div class="border-b border-slate-100 px-3 py-2">
                                <p class="truncate text-sm font-bold text-navy-950">{{ auth()->user()->name }}</p>
                                <p class="text-xs text-slate-500">CHEDRO III · {{ $isAdmin ? 'Administrator' : 'Staff account' }}</p>
                            </div>
                            <form class="mt-1 pt-1" action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-600" type="submit">
                                    <x-icon name="logout" class="h-5 w-5" />
                                    <span>Sign out</span>
                                </button>
                            </form>
                        </div>
                    </details>
                </div>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="border-b border-slate-200 bg-white/95">
                <div class="flex min-h-20 items-center justify-between gap-4 px-4 py-3 sm:px-7 lg:px-9">
                    <div class="flex min-w-0 items-center gap-3">
                        <a class="flex items-center gap-2 lg:hidden" href="{{ $isAdmin ? route('admin.index') : route('workbooks.index') }}" aria-label="Student Masterlist Validation dashboard">
                            <x-brand-emblem class="size-10" />
                        </a>
                        <div class="min-w-0">
                            @if (trim($__env->yieldContent('breadcrumb')) !== '')
                                <p class="hidden text-[0.65rem] font-bold uppercase tracking-[0.16em] text-royal-700 sm:block">@yield('breadcrumb', 'CHEDRO III · Data quality workspace')</p>
                            @endif
                            @if (trim($__env->yieldContent('page-title')) !== '')
                                <h1 class="truncate text-lg font-bold tracking-tight text-navy-950 sm:text-xl">@yield('page-title', 'Dashboard')</h1>
                            @endif
                            @if (trim($__env->yieldContent('page-description')) !== '')
                                <p class="hidden truncate text-xs text-slate-500 sm:block">@yield('page-description')</p>
                            @endif
                        </div>
                    </div>
                    @hasSection('page-header-actions')
                        @yield('page-header-actions')
                    @endif
                </div>
                <details class="border-t border-slate-100 px-4 py-2 lg:hidden">
                    <summary class="cursor-pointer list-none text-sm font-semibold text-navy-950">Workspace navigation <span class="ml-1 text-slate-500" aria-hidden="true">⌄</span></summary>
                    <nav class="grid gap-1 pb-2 pt-3 sm:grid-cols-2" aria-label="Mobile workspace navigation">
                        @if ($isAdmin)
                            <a class="sidebar-link sidebar-link-mobile" href="{{ route('admin.index') }}"><x-icon name="dashboard" />Admin dashboard</a>
                            <a class="sidebar-link sidebar-link-mobile" href="{{ route('admin.staff.index') }}" @if (request()->routeIs('admin.staff.*')) aria-current="page" @endif>
                                <x-icon name="record" />
                                <span class="flex flex-1 items-center justify-between gap-2">
                                    <span>Staff accounts &amp; activity</span>
                                    @if (($pendingCount ?? 0) > 0)
                                        <span class="grid min-h-5 min-w-5 place-items-center rounded-full bg-gold-400 px-1.5 text-[0.65rem] font-extrabold text-navy-950" aria-label="{{ number_format($pendingCount) }} pending account requests">{{ $pendingCount }}</span>
                                    @endif
                                </span>
                            </a>
                            <a class="sidebar-link sidebar-link-mobile" href="{{ route('admin.audit') }}" @if (request()->routeIs('admin.audit')) aria-current="page" @endif><x-icon name="audit" />System audit</a>
                            <a class="sidebar-link sidebar-link-mobile" href="{{ route('admin.archive.index') }}" @if (request()->routeIs('admin.archive.*')) aria-current="page" @endif><x-icon name="file" />Workbook archive</a>
                        @endif
                        @unless ($isAdmin)
                            <a class="sidebar-link sidebar-link-mobile" href="{{ route('workbooks.index') }}"><x-icon name="dashboard" />Dashboard</a>
                            @if ($hasActiveWorkbook)
                                <form action="{{ route('workbooks.reset') }}" method="POST" inert data-confirm-title="Discard workbook?" data-confirm-message="The workbook and its saved review changes will be discarded. You will return to the upload page." data-confirm-action="Discard workbook" data-confirm-danger>
                                    @csrf
                                    <button class="sidebar-link sidebar-link-mobile w-full text-left" type="submit"><x-icon name="upload" />Upload masterlist</button>
                                </form>
                                <a class="sidebar-link sidebar-link-mobile" href="{{ route('workbooks.index') }}#validation-dashboard"><x-icon name="review" />Validation results</a>
                                <a class="sidebar-link sidebar-link-mobile" href="{{ route('workbooks.index', ['filter' => 'needs_review']) }}#record-review"><x-icon name="record" />Record review</a>
                                <a class="sidebar-link sidebar-link-mobile" href="{{ route('workbooks.export', ['jobId' => $activeJobId]) }}"><x-icon name="export" />Export</a>
                            @else
                                <a class="sidebar-link sidebar-link-mobile" href="{{ route('workbooks.index') }}#upload-masterlist"><x-icon name="upload" />Upload masterlist</a>
                            @endif
                        @endunless
                        <div class="col-span-full my-1 border-t border-slate-200"></div>
                        <div class="col-span-full flex min-w-0 items-center gap-2">
                            <form class="shrink-0" action="{{ route('profile.avatar.update') }}" method="POST" enctype="multipart/form-data" data-avatar-upload-form>
                                @csrf
                                @method('PATCH')
                                <label class="group relative grid h-9 w-9 cursor-pointer place-items-center rounded-full focus-within:ring-2 focus-within:ring-royal-700" title="Choose a new profile image">
                                    @if (auth()->user()->avatar_path)
                                        <img class="h-9 w-9 rounded-full object-cover ring-2 ring-blue-100" src="{{ route('profile.avatar') }}" alt="">
                                    @else
                                        <span class="grid h-9 w-9 place-items-center rounded-full bg-blue-50 text-sm font-bold text-royal-700">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                                    @endif
                                    <span class="pointer-events-none absolute -bottom-0.5 -right-0.5 grid h-4 w-4 translate-x-1/4 translate-y-1/4 place-items-center rounded-full border-2 border-white bg-gold-400 text-navy-950 shadow-sm">
                                        <x-icon name="camera" class="h-2.5 w-2.5" />
                                    </span>
                                    <input class="absolute inset-0 h-full w-full cursor-pointer rounded-full opacity-0" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" aria-label="Choose a new profile image" data-avatar-upload required>
                                </label>
                                <span class="sr-only" data-avatar-upload-status role="status" aria-live="polite"></span>
                            </form>
                            <details class="group relative min-w-0 flex-1" data-account-menu>
                                <summary class="sidebar-link sidebar-link-mobile cursor-pointer list-none" aria-label="Open account menu for {{ auth()->user()->name }}">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold">{{ auth()->user()->name }}</span>
                                        <span class="block text-xs text-slate-500">{{ $isAdmin ? 'Administrator' : 'Staff account' }}</span>
                                    </span>
                                    <x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-500 transition group-open:rotate-180" />
                                </summary>
                                <div class="absolute left-0 top-full z-30 mt-2 w-full rounded-xl border border-blue-100 bg-white p-2 text-navy-950 shadow-xl">
                                    <form action="{{ route('logout') }}" method="POST">
                                        @csrf
                                        <button class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-600" type="submit">
                                            <x-icon name="logout" class="h-5 w-5" />
                                            <span>Sign out</span>
                                        </button>
                                    </form>
                                </div>
                            </details>
                        </div>
                    </nav>
                </details>
            </header>

            <main class="mx-auto w-full max-w-[1500px] px-4 py-6 sm:px-7 sm:py-8 lg:px-9">
                @if (session('review_saved'))
                    <div data-review-save-toast class="notice notice-success fixed right-4 top-4 z-[100] w-[calc(100%-2rem)] max-w-lg items-center shadow-xl sm:right-6 sm:top-6" role="status" aria-live="polite">
                        <x-icon name="review" class="h-5 w-5 shrink-0" />
                        <p class="min-w-0 flex-1 font-semibold">{{ session('review_saved') }}</p>
                        <button class="rounded-md px-2 py-1 text-xs font-bold text-green-900 hover:bg-green-100 focus-visible:outline-2 focus-visible:outline-green-800" type="button" data-dismiss-review-save-toast>Dismiss</button>
                    </div>
                @endif

                @if (session('status'))
                    <div class="notice notice-success mb-5" role="status">
                        <x-icon name="review" class="h-5 w-5 shrink-0" />
                        <p>{{ session('status') }}</p>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="notice notice-error mb-5" role="alert">
                        <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-red-100 font-bold text-red-700" aria-hidden="true">!</span>
                        <div>
                            <p class="font-semibold">Please review the following</p>
                            <ul class="mt-1 list-inside list-disc">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                @yield('content')

                @hasSection('page-footer')
                    @yield('page-footer')
                @endif
            </main>
        </div>
    </div>
    <x-confirmation-dialog />
</body>
</html>
