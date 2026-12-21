@extends('layouts.auth')

@section('title', 'Account recovery · Student Masterlist Review')

@section('content')
    <style>
        body {
            background: #eaf2fc;
            color: #092448;
        }

        .app-canvas {
            max-width: none;
            margin: 0;
            padding: 0;
            background: #eaf2fc;
        }

        .app-canvas > header,
        .app-canvas > footer,
        .app-canvas > main > .notice {
            display: none;
        }

        .app-canvas > main {
            display: block;
            min-height: 0;
            padding: 0;
        }

        [data-auth-submit-button][aria-busy="true"] [data-auth-submit-icon] {
            display: none;
        }
    </style>

    <div class="recovery-page flex min-h-screen flex-col overflow-hidden bg-[#EAF2FC] text-[#092448]">
        <x-auth-brand-header />

        <main class="relative isolate flex flex-1 items-center justify-center overflow-hidden px-4 py-8 sm:px-8 sm:py-8">
            <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_52%_45%,rgba(255,255,255,0.92),rgba(226,239,255,0.55)_55%,rgba(209,228,251,0.7))]" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-20 top-8 -z-10 h-[28rem] w-[40rem] rotate-[-18deg] border-l-[5rem] border-[#D5E7FC]/50 sm:right-[-5rem]" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-28 bottom-[-8rem] -z-10 h-[28rem] w-[48rem] rotate-[-18deg] border-l-[5rem] border-white/35" aria-hidden="true"></div>

            <svg class="pointer-events-none absolute -bottom-2 -left-16 -z-10 hidden w-[min(48vw,43rem)] text-[#6FA1D7] opacity-[0.2] lg:block" aria-hidden="true" fill="none" viewBox="0 0 680 510">
                <g stroke="currentColor" stroke-width="2">
                    <path d="M8 475V191l115-75 181 43v283M304 439V225l119-61 182 54v257M32 211l91-58 150 35v238M326 240l97-49 152 47v214" />
                    <path d="M27 241h247M27 281h247M27 322h247M27 363h247M27 404h247M326 278h228M326 319h228M326 360h228M326 401h228" />
                    <path d="M61 207v222m43-245v267m43-254v254m43-243v243m43-232v232M356 226v214m43-236v236m43-237v237m43-223v223m43-207v207" />
                    <path d="M0 476c136-60 285-68 435-35 91 20 169 19 245-2" />
                </g>
            </svg>

            <section class="relative w-full max-w-[34.5rem] overflow-hidden rounded-[1.35rem] border border-white/90 bg-white/95 px-5 py-7 shadow-[0_22px_60px_rgba(16,45,89,0.16)] backdrop-blur-sm sm:px-10 sm:py-8" aria-labelledby="recovery-heading">
                <span class="absolute inset-x-0 top-0 h-1 bg-[#E2B83F]" aria-hidden="true"></span>

                <div class="flex items-center gap-4" aria-hidden="true">
                    <span class="h-px flex-1 bg-[#D6E3F2]"></span>
                    <span class="grid size-14 shrink-0 place-items-center rounded-full bg-[#EAF2FC] text-[#1555A5] sm:size-16">
                        <svg class="size-8 sm:size-9" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 24 24">
                            <rect x="5" y="10" width="14" height="11" rx="2" fill="currentColor" stroke="none" />
                            <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                            <circle cx="12" cy="15" r="1" fill="white" stroke="white" />
                            <path d="M12 16v2" stroke="white" />
                        </svg>
                    </span>
                    <span class="h-px flex-1 bg-[#D6E3F2]"></span>
                </div>

                <div class="mt-3 text-center">
                    <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-[#1555A5]">Account recovery</p>
                    <span class="mx-auto mt-1.5 block h-[3px] w-12 rounded-full bg-[#E2B83F]" aria-hidden="true"></span>
                    <h1 id="recovery-heading" class="mt-2 text-[1.8rem] font-extrabold tracking-tight text-[#102D59] sm:text-[2rem]">Forgot password?</h1>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-[#52657D]">
                        Enter your account email to request a secure verification code.
                    </p>
                </div>

                @if (session('status'))
                    <div class="mt-5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm leading-5 text-[#102D59]" role="status" aria-live="polite">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-5 text-red-800" role="alert" aria-live="assertive">
                        <ul class="grid gap-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form class="mt-6 grid gap-4" action="{{ route('password.email') }}" method="POST" data-auth-submit-form>
                    @csrf
                    <label class="grid gap-1.5 text-sm font-bold text-[#102D59]" for="reset-email">
                        <span>Work email <span class="text-[#B42318]" aria-hidden="true">*</span></span>
                        <span class="relative block">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-[#1555A5]" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="14" rx="2" />
                                <path d="m4 7 8 6 8-6" />
                            </svg>
                            <input class="min-h-12 w-full rounded-xl border border-[#CBD6E4] bg-white py-3 pl-11 pr-4 text-sm font-normal text-[#092448] placeholder:text-[#8290A2] focus:border-[#1555A5] focus:outline-none focus:ring-4 focus:ring-[#1555A5]/10" id="reset-email" name="email" type="email" value="{{ old('email', session('password_reset_otp_email')) }}" placeholder="Enter your work email address" autocomplete="email" required autofocus>
                        </span>
                    </label>

                    <button class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-[#102D59] bg-gradient-to-r from-[#102D59] to-[#1555A5] px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:from-[#1555A5] hover:to-[#1C478E] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1555A5] disabled:cursor-wait disabled:opacity-80" type="submit" data-auth-submit-button data-loading-label="Sending code...">
                        <span class="hidden size-4 animate-spin rounded-full border-2 border-current border-r-transparent" data-auth-submit-indicator aria-hidden="true"></span>
                        <svg class="size-5" data-auth-submit-icon aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" viewBox="0 0 24 24">
                            <path d="m21 3-7.2 18-3.9-7.8L2 9.3 21 3Z" />
                            <path d="M21 3 9.9 13.2" />
                        </svg>
                        <span data-auth-submit-label>Send verification code</span>
                    </button>
                </form>

                @if (session('password_reset_otp_email'))
                    <div class="my-5 flex items-center gap-3 text-xs font-medium text-[#718096]" role="note">
                        <span class="h-px flex-1 bg-[#D6E3F2]" aria-hidden="true"></span>
                        <span>Enter your code</span>
                        <span class="h-px flex-1 bg-[#D6E3F2]" aria-hidden="true"></span>
                    </div>
                    <p class="mb-4 rounded-xl border border-blue-100 bg-[#F3F8FF] px-4 py-3 text-xs leading-5 text-[#52657D]">
                        If you receive a 6-digit code, enter it below. It expires in 10 minutes and allows up to 5 attempts.
                    </p>

                    <form class="grid gap-4 border-t border-[#E7EDF5] pt-5" action="{{ route('password.otp.verify') }}" method="POST" data-auth-submit-form>
                        @csrf
                        <input name="email" type="hidden" value="{{ session('password_reset_otp_email') }}">
                        <label class="grid gap-1.5 text-sm font-bold text-[#102D59]" for="reset-code">
                            Verification code
                            <input class="min-h-12 w-full rounded-xl border border-[#CBD6E4] bg-white px-4 py-3 text-sm font-normal tracking-[0.2em] text-[#092448] placeholder:text-[#8290A2] focus:border-[#1555A5] focus:outline-none focus:ring-4 focus:ring-[#1555A5]/10" id="reset-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="6-digit code" required>
                        </label>
                        <label class="grid gap-1.5 text-sm font-bold text-[#102D59]" for="new-password">
                            New password
                            <input class="min-h-12 w-full rounded-xl border border-[#CBD6E4] bg-white px-4 py-3 text-sm font-normal text-[#092448] focus:border-[#1555A5] focus:outline-none focus:ring-4 focus:ring-[#1555A5]/10" id="new-password" name="password" type="password" autocomplete="new-password" required>
                            <span class="text-xs font-normal text-[#718096]">At least 12 characters with uppercase, lowercase, and numbers.</span>
                        </label>
                        <label class="grid gap-1.5 text-sm font-bold text-[#102D59]" for="new-password-confirmation">
                            Confirm new password
                            <input class="min-h-12 w-full rounded-xl border border-[#CBD6E4] bg-white px-4 py-3 text-sm font-normal text-[#092448] focus:border-[#1555A5] focus:outline-none focus:ring-4 focus:ring-[#1555A5]/10" id="new-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                        </label>
                        <button class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-[#102D59] bg-[#102D59] px-4 py-3 text-sm font-bold text-white transition hover:bg-[#1555A5] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1555A5] disabled:cursor-wait disabled:opacity-80" type="submit" data-auth-submit-button data-loading-label="Verifying code...">
                            <span class="hidden size-4 animate-spin rounded-full border-2 border-current border-r-transparent" data-auth-submit-indicator aria-hidden="true"></span>
                            <span data-auth-submit-label>Verify code and save password</span>
                        </button>
                    </form>
                @endif

                <div class="my-5 flex items-center gap-3 text-xs font-medium text-[#718096]">
                    <span class="h-px flex-1 bg-[#D6E3F2]" aria-hidden="true"></span>
                    <span>or</span>
                    <span class="h-px flex-1 bg-[#D6E3F2]" aria-hidden="true"></span>
                </div>

                <a class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-[#CBD6E4] bg-white px-4 py-2.5 text-sm font-bold text-[#1555A5] transition hover:border-[#1555A5] hover:bg-[#F3F8FF] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1555A5]" href="{{ route('login') }}">
                    <svg class="size-5" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M19 12H5m7 7-7-7 7-7" />
                    </svg>
                    Back to sign in
                </a>
            </section>
        </main>

        <footer class="relative border-t-[3px] border-[#E2B83F] bg-gradient-to-r from-[#102D59] to-[#0A376D] text-white">
            <div class="mx-auto flex w-full max-w-[1500px] flex-col gap-2 px-4 py-4 text-center sm:flex-row sm:items-center sm:justify-between sm:px-8 sm:text-left lg:px-12">
                <div>
                    <p class="text-xs font-bold sm:text-sm">CHEDRO III – Student Masterlist Validation System</p>
                </div>
                <p class="text-[0.68rem] italic text-white/80">Quality Education. Reliable Data.</p>
            </div>
        </footer>
    </div>
@endsection
