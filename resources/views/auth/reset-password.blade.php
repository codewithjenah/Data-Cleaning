@extends('layouts.auth')

@section('title', 'Choose a new password · Student Masterlist Review')

@section('content')
    <section class="panel mx-auto w-full max-w-lg p-6 sm:p-8">
        <p class="text-xs font-bold uppercase tracking-[0.14em] text-royal-700">Account recovery</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-navy-950">Reset password</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">Choose a new password for your staff account.</p>

        <form class="mt-6 grid gap-4" action="{{ route('password.update') }}" method="POST">
            @csrf
            <input name="token" type="hidden" value="{{ $token }}">
            <label class="field-label grid gap-1.5" for="email">
                Work email
                <input class="form-control" id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required>
            </label>
            <div class="grid gap-1.5">
                <label class="field-label" for="password">New password</label>
                <div class="relative">
                    <input class="form-control pr-16" id="password" name="password" type="password" autocomplete="new-password" required>
                    <button class="absolute inset-y-0 right-2 my-auto grid h-8 w-8 place-items-center rounded-lg text-royal-700 hover:bg-ice-100" type="button" data-password-toggle aria-controls="password" aria-label="Show password" aria-pressed="false" title="Show password">
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6.75 9.75-6.75S21.75 12 21.75 12s-3.5 6.75-9.75 6.75S2.25 12 2.25 12Z" />
                            <circle cx="12" cy="12" r="3" />
                            <path class="hidden" data-password-slash stroke-linecap="round" d="m3 3 18 18" />
                        </svg>
                    </button>
                </div>
                <span class="text-xs text-slate-500">At least 12 characters with uppercase, lowercase, and numbers.</span>
            </div>
            <div class="grid gap-1.5">
                <label class="field-label" for="password_confirmation">Confirm new password</label>
                <div class="relative">
                    <input class="form-control pr-16" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                    <button class="absolute inset-y-0 right-2 my-auto grid h-8 w-8 place-items-center rounded-lg text-royal-700 hover:bg-ice-100" type="button" data-password-toggle aria-controls="password_confirmation" aria-label="Show password" aria-pressed="false" title="Show password">
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6.75 9.75-6.75S21.75 12 21.75 12s-3.5 6.75-9.75 6.75S2.25 12 2.25 12Z" />
                            <circle cx="12" cy="12" r="3" />
                            <path class="hidden" data-password-slash stroke-linecap="round" d="m3 3 18 18" />
                        </svg>
                    </button>
                </div>
            </div>
            <button class="btn-primary" type="submit">Save new password</button>
        </form>
    </section>
@endsection
