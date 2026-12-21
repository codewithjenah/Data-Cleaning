<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $register ? 'Create account' : 'Sign in' }} · Student Masterlist Review</title>
    <link rel="icon" href="{{ asset('ched-seal.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('access.css') }}">
</head>
<body class="access {{ $register ? 'signup' : 'signin' }}">
    <header data-auth-brand-banner>
        <a href="{{ route('login') }}" aria-label="CHEDRO III – Student Masterlist Validation System">
            <img src="{{ asset('ched-seal.png') }}" width="56" height="56" alt="">
            <span>CHEDRO III<small>Student Masterlist Validation System</small></span>
        </a>
    </header>
    @unless ($register)
    <aside>
        <div>
            <p>Commission on Higher Education · Region III</p>
            <h2>Quality Education. Reliable Data.</h2>
        </div>
        @include('auth.regional-office')
    </aside>
    @endunless
    <main>
        <section>
            @if ($register)
                <div class="intro">
                    <div class="office-detail">@include('auth.regional-office')</div>
                    <strong>Staff registration</strong>
                    <h1>Create your account</h1>
                    <p>Use your institutional email address to request access.</p>
                </div>
            @else
                <div class="emblem" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 2 3 6v6c0 5 6 9 9 10 3-1 9-5 9-10V6Z"/><path d="m8 12 3 3 5-6"/></svg>
                </div>
                <h1>Welcome back<span>.</span></h1>
                <p>Sign in to review and validate student masterlists.</p>
            @endif
            @if (session('status'))
                <p role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <ul role="alert">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <form action="{{ route($register ? 'register.store' : 'login.store') }}" method="POST" data-auth-submit-form>
                @csrf
                @if ($register)
                    <div>
                        <label for="name">Full name</label>
                        <div class="entry">
                            <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 6 0 1 1 16 0v2"/></svg>
                            <input id="name" name="name" value="{{ old('name') }}" placeholder="Enter your full name" autocomplete="name" maxlength="255" required>
                        </div>
                    </div>
                @endif
                <div>
                    <label for="email">Email address</label>
                    <div class="entry">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="m3 6 9 7 9-7"/></svg>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="name@institution.edu.ph" autocomplete="{{ $register ? 'email' : 'username' }}" maxlength="255" required>
                    </div>
                </div>
                @foreach ($register ? ['password', 'password_confirmation'] : ['password'] as $field)
                    <div>
                        <label for="{{ $field }}">{{ $loop->first ? 'Password' : 'Confirm password' }}</label>
                        <div class="entry">
                            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3M12 15v2"/></svg>
                            <input id="{{ $field }}" name="{{ $field }}" type="password" placeholder="{{ $loop->first ? 'Enter your password' : 'Repeat your password' }}" autocomplete="{{ $register ? 'new-password' : 'current-password' }}" @if ($register) aria-describedby="password-requirements" @endif required>
                            <button type="button" data-password-toggle aria-controls="{{ $field }}" aria-label="Show password" aria-pressed="false" title="Show password">
                                <svg aria-hidden="true" viewBox="0 0 24 24">
                                    <path d="M2 12Q12-2 22 12Q12 26 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                    <path class="hidden" data-password-slash d="m3 3 18 18"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                @endforeach
                @if ($register)
                    <small id="password-requirements">Use at least 12 characters with uppercase and lowercase letters and numbers.</small>
                    <div class="approval">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        An administrator must approve your account before you can sign in.
                    </div>
                @else
                    <div class="options">
                        <label><input name="remember" type="checkbox" value="1" @checked(old('remember', false))> Remember me</label>
                        <a href="{{ route('password.request') }}">Forgot password?</a>
                    </div>
                @endif
                <button type="submit" data-auth-submit-button data-loading-label="{{ $register ? 'Creating account…' : 'Signing in…' }}">
                    <span class="hidden animate-spin" data-auth-submit-indicator>◌</span>
                    <span data-auth-submit-label>{{ $register ? 'Create account' : 'Sign in' }}</span>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                </button>
            </form>
            <footer>
                @if ($register)
                    Already have an account? <a href="{{ route('login') }}">Sign in</a>
                @else
                    Don't have an account? <a href="{{ route('register') }}">Create an account</a>
                @endif
            </footer>
        </section>
    </main>
    @if ($register)
        <p class="motto">Quality Education. Reliable Data.</p>
    @endif
</body>
</html>


