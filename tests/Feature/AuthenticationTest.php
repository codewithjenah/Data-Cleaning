<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_landing_page_links_to_login_and_access_request(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('Student Masterlist Review')
            ->assertSee(route('login'))
            ->assertSee(route('register'))
            ->assertSee('Quality Education. Reliable Data.')
            ->assertDontSee('name="remember" type="checkbox" value="1" checked', false)
            ->assertDontSee('Upload workbook');
    }

    public function test_remember_me_is_unchecked_by_default_and_remembered_login_persists(): void
    {
        $user = User::factory()->create([
            'remember_token' => null,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-auth-brand-banner', false)
            ->assertSee('Quality Education. Reliable Data.')
            ->assertDontSee('name="remember" type="checkbox" value="1" checked', false);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => '1',
        ])->assertRedirect(route('workbooks.index'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->getRememberToken());
    }

    public function test_unchecked_remember_me_stays_unchecked_after_failed_login(): void
    {
        $this->from(route('login'))->post(route('login.store'), [
            'email' => 'staff@example.com',
            'password' => 'incorrect',
            'remember' => '0',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('name="remember" type="checkbox" value="1" checked', false);
    }

    public function test_registration_creates_a_pending_account_that_cannot_sign_in(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('data-auth-brand-banner', false)
            ->assertSee('CHEDRO III – Student Masterlist Validation System')
            ->assertSee('Quality Education. Reliable Data.');

        $this->post(route('register.store'), [
            'name' => 'Jamie Reviewer',
            'email' => 'STAFF@EXAMPLE.COM',
            'password' => 'ChedStaffPassword123',
            'password_confirmation' => 'ChedStaffPassword123',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your account request was submitted. An administrator must approve it before you can sign in.');

        $user = User::query()->where('email', 'staff@example.com')->firstOrFail();

        $this->assertNotSame('ChedStaffPassword123', $user->password);
        $this->assertTrue(Hash::check('ChedStaffPassword123', $user->password));
        $this->assertSame('pending', $user->account_status);
        $this->assertGuest();

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'ChedStaffPassword123',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registration_rejects_a_weak_password(): void
    {
        $this->from(route('register'))->post(route('register.store'), [
            'name' => 'Jamie Reviewer',
            'email' => 'jamie@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('register'))
            ->assertSessionHasErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'jamie@example.com']);
    }

    public function test_logout_invalidates_the_session_and_requires_sign_in_again(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['workbook_job' => 'private-job'])
            ->post(route('logout'))
            ->assertRedirect(route('landing'))
            ->assertSessionHas('status', 'You have been signed out.')
            ->assertSessionMissing('workbook_job');

        $this->assertGuest();
        $this->get(route('workbooks.index'))->assertRedirect(route('login'));
    }

    public function test_pending_account_cannot_sign_in(): void
    {
        $user = User::factory()->create([
            'email' => 'staff@example.com',
            'account_status' => 'pending',
        ]);

        $this->from(route('login'))->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_password_reset_code_is_sent_without_disclosing_unknown_emails(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status')
            ->assertSessionHas('password_reset_otp_email', $user->email);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('For security, we cannot confirm whether an email is registered.')
            ->assertSee('If you receive a 6-digit code, enter it below.');

        Notification::assertSentTo($user, PasswordResetOtpNotification::class);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status')
            ->assertSessionHas('password_reset_otp_email', 'unknown@example.com');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('For security, we cannot confirm whether an email is registered.');

        Notification::assertSentTimes(PasswordResetOtpNotification::class, 1);
    }

    public function test_password_reset_request_reports_when_mailer_cannot_deliver_email(): void
    {
        $user = User::factory()->create();
        Notification::fake();
        config(['mail.default' => 'log']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas(
                'status',
                'Password reset email delivery is unavailable. Please contact the system administrator.',
            )
            ->assertSessionMissing('password_reset_otp_email');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Password reset email delivery is unavailable. Please contact the system administrator.');

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->get(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]))->assertOk()->assertSee('Reset password');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewChedPassword123',
            'password_confirmation' => 'NewChedPassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewChedPassword123', $user->fresh()->password));
    }

    public function test_password_can_be_reset_with_a_valid_email_otp(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create([
            'password' => 'OldChedPassword123',
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Verification code')
            ->assertSee('Verify code and save password');

        $code = null;
        Notification::assertSentTo(
            $user,
            PasswordResetOtpNotification::class,
            function (PasswordResetOtpNotification $notification, array $channels) use (&$code): bool {
                $code = $notification->code;

                return $channels === ['mail'];
            },
        );
        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/D', $code);

        $this->from(route('password.request'))
            ->post(route('password.otp.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'NewChedPassword123',
                'password_confirmation' => 'NewChedPassword123',
            ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Your password has been reset. You can now sign in.')
            ->assertSessionMissing('password_reset_otp_email');

        $this->assertTrue(Hash::check('NewChedPassword123', $user->fresh()->password));

        $this->from(route('password.request'))
            ->post(route('password.otp.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'AnotherChedPassword123',
                'password_confirmation' => 'AnotherChedPassword123',
            ])->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('NewChedPassword123', $user->fresh()->password));
    }

    public function test_expired_password_reset_otp_cannot_change_the_password(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create([
            'password' => 'OldChedPassword123',
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        $code = null;
        Notification::assertSentTo(
            $user,
            PasswordResetOtpNotification::class,
            function (PasswordResetOtpNotification $notification, array $channels) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->assertIsString($code);
        $this->travel(11)->minutes();

        $this->from(route('password.request'))
            ->post(route('password.otp.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'NewChedPassword123',
                'password_confirmation' => 'NewChedPassword123',
            ])->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('OldChedPassword123', $user->fresh()->password));
    }

    public function test_five_invalid_password_reset_otp_attempts_invalidate_the_code(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $user = User::factory()->create([
            'password' => 'OldChedPassword123',
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'));

        $code = null;
        Notification::assertSentTo(
            $user,
            PasswordResetOtpNotification::class,
            function (PasswordResetOtpNotification $notification, array $channels) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->assertIsString($code);
        $wrongCode = $code === '000000' ? '000001' : '000000';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->travel(61)->seconds();

            $this->from(route('password.request'))
                ->post(route('password.otp.verify'), [
                    'email' => $user->email,
                    'code' => $wrongCode,
                    'password' => 'NewChedPassword123',
                    'password_confirmation' => 'NewChedPassword123',
                ])->assertRedirect(route('password.request'))
                ->assertSessionHasErrors('code');
        }

        $this->travel(61)->seconds();
        $this->from(route('password.request'))
            ->post(route('password.otp.verify'), [
                'email' => $user->email,
                'code' => $code,
                'password' => 'NewChedPassword123',
                'password_confirmation' => 'NewChedPassword123',
            ])->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('OldChedPassword123', $user->fresh()->password));
    }
}
