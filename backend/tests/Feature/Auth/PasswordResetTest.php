<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_and_reset_views_render(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Lupa kata sandi');
        $this->get(route('password.reset', ['token' => 'dummy-token']))
            ->assertOk()
            ->assertSee('Reset kata sandi');
    }

    public function test_reset_token_is_single_use_and_password_is_changed(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );
        $this->assertIsString($token);

        // Simulate an existing database session for the user; a reset must revoke it.
        DB::table('sessions')->insert([
            'id' => 'pre-reset-session',
            'user_id' => $user->id,
            'tenant_id' => null,
            'membership_id' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'fixture',
            'authenticated_at' => null,
            'absolute_expires_at' => null,
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-synthetic-password',
            'password_confirmation' => 'new-synthetic-password',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-synthetic-password', (string) $user->fresh()?->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'pre-reset-session']);

        // Replaying the same token must fail and must not change the password.
        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('new-synthetic-password', (string) $user->fresh()?->password));
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->assertSame(60, config('auth.passwords.users.expire'));

        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-synthetic-password',
            'password_confirmation' => 'new-synthetic-password',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('synthetic-password', (string) $user->fresh()?->password));
    }

    public function test_unknown_email_gets_the_same_generic_status_and_no_mail(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'unknown@example.invalid'])
            ->assertSessionHas('status');

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'unknown@example.invalid']);
    }

    public function test_invalid_token_returns_a_generic_error(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.store'), [
            'token' => 'not-a-real-token',
            'email' => $user->email,
            'password' => 'new-synthetic-password',
            'password_confirmation' => 'new-synthetic-password',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('synthetic-password', (string) $user->fresh()?->password));
    }
}
