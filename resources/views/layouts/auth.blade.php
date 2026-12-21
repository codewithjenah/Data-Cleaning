<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Student Masterlist Review')</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
        @php
            $isBrandedAuthPage = request()->routeIs('landing', 'login', 'register');
            $isCredentialPage = request()->routeIs('login', 'register');
        @endphp
</head>
<body class="min-h-screen {{ $isBrandedAuthPage ? 'bg-[#EAF2FC] text-[#092448]' : 'bg-slate-50 text-slate-900' }}">
        <div class="app-canvas mx-auto flex min-h-screen max-w-[1500px] flex-col px-4 sm:px-6 lg:px-10 {{ $isBrandedAuthPage ? 'bg-[#EAF2FC]' : '' }}">
            @if ($isCredentialPage)
                <x-auth-brand-header />
            @else
            <header class="flex min-h-20 items-center justify-between gap-4 border-b py-4 {{ $isBrandedAuthPage ? 'border-[#d4dfed]' : 'border-slate-200' }}">
            <a class="flex items-center gap-3" href="{{ route('landing') }}">
                <x-brand-emblem class="size-12" />
                <span>
                        <span class="block text-[0.65rem] font-bold uppercase tracking-[0.16em] {{ $isBrandedAuthPage ? 'text-[#1555A5]' : 'text-royal-700' }}">CHEDRO III · Data Quality</span>
                        <span class="block text-sm font-bold sm:text-base {{ $isBrandedAuthPage ? 'text-[#102D59]' : 'text-navy-950' }}">Student Masterlist Validation System</span>
                </span>
            </a>
            @auth
                <div class="flex items-center gap-3 text-xs">
                    <a class="btn-primary min-h-9 px-3 py-1.5 text-xs" href="{{ route('workbooks.index') }}">Open workspace</a>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-700 hover:bg-slate-100" type="submit">Sign out</button>
                    </form>
                </div>
            @endauth
            </header>
            @endif

        <main class="flex flex-1 flex-col justify-center py-3 sm:py-4">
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
                        <p class="font-semibold">Please check the following</p>
                        <ul class="mt-1 list-inside list-disc">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>

        @if (request()->routeIs('landing', 'login', 'register'))
            <footer class="relative left-1/2 mt-4 w-screen -translate-x-1/2 border-t-[3px] border-[#E2B83F] bg-gradient-to-r from-[#102D59] to-[#0A376D] text-white">
                <div class="mx-auto flex w-full max-w-[1500px] flex-col gap-2 px-4 py-4 text-center sm:flex-row sm:items-center sm:justify-between sm:px-8 sm:text-left lg:px-12">
                    <p class="text-xs font-bold sm:text-sm">CHEDRO III – Student Masterlist Validation System</p>
                    <p class="text-[0.68rem] italic text-white/80">Quality Education. Reliable Data.</p>
                </div>
            </footer>
        @else
            <footer class="flex flex-col gap-1 border-t py-4 text-center text-xs leading-5 text-slate-500 sm:flex-row sm:justify-between {{ $isBrandedAuthPage ? 'border-[#d4dfed]' : 'border-slate-200' }}">
                @if ($isBrandedAuthPage)
                <span class="font-semibold text-[#102D59]">CHEDRO III – Student Masterlist Validation System</span>
                @else
                    <span>Independent review tool · Not an official CHED system</span>
                    <span>Student data remains in private application storage</span>
                @endif
            </footer>
        @endif
    </div>
</body>
</html>
