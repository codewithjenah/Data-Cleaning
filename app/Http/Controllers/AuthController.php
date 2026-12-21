<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    private const PASSWORD_RESET_OTP_LENGTH = 6;

    private const PASSWORD_RESET_OTP_EXPIRY_MINUTES = 10;

    private const PASSWORD_RESET_OTP_MAX_ATTEMPTS = 5;

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();

            return redirect()->route($user instanceof User && $user->isAdmin() ? 'admin.index' : 'workbooks.index');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('workbooks.index');
        }

        $this->normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'The email or password is incorrect.',
            ])->withInput([
                'email' => $credentials['email'],
                'remember' => $request->boolean('remember'),
            ]);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            Auth::logout();

            throw new \LogicException('The authenticated account could not be loaded.');
        }

        if (! $user->isApproved()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => $user->account_status === 'pending'
                    ? 'This account is awaiting administrator approval before sign-in is available.'
                    : 'This account is not active. Contact an administrator for assistance.',
            ])->withInput([
                'email' => $credentials['email'],
                'remember' => $request->boolean('remember'),
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended($user->isAdmin() ? route('admin.index') : route('workbooks.index'));
    }

    public function showRegistration(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();

            return redirect()->route($user instanceof User && $user->isAdmin() ? 'admin.index' : 'workbooks.index');
        }

        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('workbooks.index');
        }

        $this->normalizeEmail($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12)->letters()->mixedCase()->numbers(),
            ],
        ]);

        $user = new User([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $user->forceFill(['account_status' => 'pending'])->save();

        return redirect()->route('login')
            ->with('status', 'Your account request was submitted. An administrator must approve it before you can sign in.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing')
            ->with('status', 'You have been signed out.');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendPasswordResetLink(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $defaultMailer = config('mail.default');
        $transport = is_string($defaultMailer)
            ? config("mail.mailers.{$defaultMailer}.transport")
            : null;

        if (in_array($transport, ['log', 'array'], true)) {
            return back()->with(
                'status',
                'Password reset email delivery is unavailable. Please contact the system administrator.',
            )->onlyInput('email');
        }

        $email = $validated['email'];
        $cacheKey = $this->passwordResetOtpCacheKey($email);
        $attemptKey = $this->passwordResetOtpAttemptKey($email);
        $code = str_pad(
            (string) random_int(0, (10 ** self::PASSWORD_RESET_OTP_LENGTH) - 1),
            self::PASSWORD_RESET_OTP_LENGTH,
            '0',
            STR_PAD_LEFT,
        );
        $resetUser = null;

        try {
            Password::sendResetLink(
                ['email' => $email],
                function (User $user, string $token) use ($cacheKey, $attemptKey, $code, &$resetUser): ?string {
                    $resetUser = $user;
                    Cache::put($cacheKey, [
                        'code_hash' => Hash::make($code),
                        'reset_token' => Crypt::encryptString($token),
                    ], now()->addMinutes(self::PASSWORD_RESET_OTP_EXPIRY_MINUTES));
                    RateLimiter::clear($attemptKey);
                    $user->notify(new PasswordResetOtpNotification($code));

                    return null;
                },
            );
        } catch (TransportExceptionInterface $exception) {
            Cache::forget($cacheKey);
            RateLimiter::clear($attemptKey);

            if ($resetUser instanceof User) {
                Password::broker()->deleteToken($resetUser);
            }

            Log::warning('Password reset OTP email delivery failed.', [
                'exception' => $exception::class,
            ]);
        }

        $request->session()->put('password_reset_otp_email', $email);

        return back()->with(
            'status',
            'For security, we cannot confirm whether an email is registered. If an account exists and email delivery is available, check its inbox and spam folder for a verification code. If none arrives, contact the system administrator.',
        )->onlyInput('email');
    }

    public function resetPasswordWithOtp(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/D'],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12)->letters()->mixedCase()->numbers(),
            ],
        ]);
        $email = $validated['email'];
        $cacheKey = $this->passwordResetOtpCacheKey($email);
        $attemptKey = $this->passwordResetOtpAttemptKey($email);

        if (RateLimiter::tooManyAttempts($attemptKey, self::PASSWORD_RESET_OTP_MAX_ATTEMPTS)) {
            Cache::forget($cacheKey);

            return $this->invalidPasswordResetOtp($email);
        }

        $challenge = Cache::get($cacheKey);
        $codeHash = is_array($challenge) ? ($challenge['code_hash'] ?? null) : null;
        $resetToken = is_array($challenge) ? ($challenge['reset_token'] ?? null) : null;

        if (
            ! is_string($codeHash)
            || ! is_string($resetToken)
            || ! Hash::check($validated['code'], $codeHash)
        ) {
            if (is_string($codeHash)) {
                RateLimiter::hit($attemptKey, self::PASSWORD_RESET_OTP_EXPIRY_MINUTES * 60);

                if (RateLimiter::tooManyAttempts($attemptKey, self::PASSWORD_RESET_OTP_MAX_ATTEMPTS)) {
                    Cache::forget($cacheKey);
                    $this->deletePasswordResetToken($email);
                }
            }

            return $this->invalidPasswordResetOtp($email);
        }

        $status = Password::reset(
            [
                'email' => $email,
                'token' => Crypt::decryptString($resetToken),
                'password' => $validated['password'],
            ],
            function (User $user, string $password): void {
                $this->updatePassword($user, $password);
            },
        );

        if ($status !== Password::PasswordReset) {
            Cache::forget($cacheKey);

            return $this->invalidPasswordResetOtp($email);
        }

        Cache::forget($cacheKey);
        RateLimiter::clear($attemptKey);
        $request->session()->forget('password_reset_otp_email');

        return redirect()->route('login')->with('status', 'Your password has been reset. You can now sign in.');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12)->letters()->mixedCase()->numbers(),
            ],
        ]);

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $this->updatePassword($user, $password);
            },
        );

        if ($status === Password::PasswordReset) {
            return redirect()->route('login')->with('status', 'Your password has been reset. You can now sign in.');
        }

        return back()->withErrors([
            'email' => 'This password reset link is invalid or expired. Request a new one.',
        ]);
    }

    private function invalidPasswordResetOtp(string $email): RedirectResponse
    {
        return back()->withErrors([
            'code' => 'The verification code is invalid or expired. Request a new code and try again.',
        ])->with('password_reset_otp_email', $email);
    }

    private function passwordResetOtpCacheKey(string $email): string
    {
        return 'password-reset-otp:'.hash('sha256', $email);
    }

    private function passwordResetOtpAttemptKey(string $email): string
    {
        return 'password-reset-otp-attempts:'.hash('sha256', $email);
    }

    private function deletePasswordResetToken(string $email): void
    {
        $user = User::query()->where('email', $email)->first();

        if ($user instanceof User) {
            Password::broker()->deleteToken($user);
        }
    }

    private function updatePassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
        ])->setRememberToken(Str::random(60));
        $user->save();

        event(new PasswordReset($user));
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
