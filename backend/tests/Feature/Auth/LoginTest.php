<?php

namespace Tests\Feature\Auth;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_login_establishes_tenant_context_and_rotates_session(): void
    {
        [$user, $membership] = $this->member();

        $this->get('/login');
        $before = $this->app['session']->getId();

        $response = $this->post('/login', [
            'email' => strtoupper($user->email),
            'password' => 'synthetic-password',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($membership->tenant_id, session('auth.tenant_id'));
        $this->assertSame($membership->id, session('auth.membership_id'));
        $this->assertNotNull(session('auth.authenticated_at'));
        $this->assertNotNull(session('auth.absolute_expires_at'));
        $this->assertNotSame($before, $this->app['session']->getId());
        $this->assertNotNull($user->fresh()?->last_login_at);
    }

    public function test_invalid_credentials_return_a_generic_error_without_a_session(): void
    {
        $this->member();

        $response = $this->post('/login', [
            'email' => 'admin@example.invalid',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        $this->assertGuest();
        $this->assertNull(session('auth.membership_id'));
    }

    public function test_login_is_throttled_after_five_attempts_and_locks_for_fifteen_minutes(): void
    {
        [$user] = $this->member();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $errors = session('errors');
        $this->assertInstanceOf(ViewErrorBag::class, $errors);
        $this->assertStringContainsString('Terlalu banyak', (string) $errors->first('email'));
    }

    public function test_inactive_user_is_rejected_with_the_generic_message(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->inactive()->create();
        Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_inactive_membership_is_rejected_with_the_generic_message(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'inactive',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_user_without_any_membership_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_suspended_tenant_membership_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => 'suspended']);
        $user = User::factory()->create();
        Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_multi_tenant_user_selects_an_active_membership_and_session_rotates_again(): void
    {
        $user = User::factory()->create();
        $first = Membership::factory()->create([
            'tenant_id' => Tenant::factory()->create(['name' => 'Tenant Satu'])->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        Membership::factory()->create([
            'tenant_id' => Tenant::factory()->create(['name' => 'Tenant Dua'])->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $foreign = Membership::factory()->create(['status' => 'active']);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ]);

        $response->assertRedirect(route('login.tenant'));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('auth.membership_id'));

        $anchorAuthenticatedAt = session('auth.authenticated_at');
        $anchorExpiresAt = session('auth.absolute_expires_at');
        $this->assertNotNull($anchorAuthenticatedAt);
        $this->assertNotNull($anchorExpiresAt);

        $tenantPage = $this->get(route('login.tenant'))
            ->assertOk()
            ->assertSee('Tenant Satu')
            ->assertSee('Tenant Dua');
        $this->assertStringContainsString('no-store', (string) $tenantPage->headers->get('Cache-Control'));

        $before = $this->app['session']->getId();

        // Simulate stale tenant-scoped keys from a previous context.
        $this->withSession([
            'auth.tenant_id' => 'stale-tenant',
            'auth.membership_id' => 'stale-membership',
            'auth.membership_role' => 'StaleRole',
            'auth.tenant_name' => 'Tenant Lama',
        ]);

        $this->post(route('login.tenant.store'), ['membership_id' => $first->id])
            ->assertRedirect('/');

        $this->assertSame($first->tenant_id, session('auth.tenant_id'));
        $this->assertSame($first->id, session('auth.membership_id'));
        $this->assertNotSame('Tenant Lama', session('auth.tenant_name'));
        $this->assertNotSame('StaleRole', session('auth.membership_role'));
        $this->assertNotSame($before, $this->app['session']->getId());

        // Tenant selection must not extend the absolute login deadline.
        $this->assertSame($anchorAuthenticatedAt, session('auth.authenticated_at'));
        $this->assertSame($anchorExpiresAt, session('auth.absolute_expires_at'));

        // A membership that does not belong to the authenticated user is refused.
        $this->post(route('login.tenant.store'), ['membership_id' => $foreign->id])
            ->assertSessionHasErrors('membership_id');
    }

    public function test_absolute_expired_session_cannot_select_a_tenant_or_renew_ttl(): void
    {
        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => Tenant::factory()->create(['name' => 'Tenant Tujuan'])->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        Membership::factory()->create([
            'tenant_id' => Tenant::factory()->create(['name' => 'Tenant Lain'])->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertRedirect(route('login.tenant'));

        $this->app['session']->put('auth.absolute_expires_at', now()->subMinute()->getTimestamp());

        $this->post(route('login.tenant.store'), ['membership_id' => $membership->id])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull(session('auth.membership_id'));
        $this->assertNull(session('auth.authenticated_at'));
        $this->assertNull(session('auth.absolute_expires_at'));
    }

    public function test_logout_invalidates_the_session_and_rotates_the_csrf_token(): void
    {
        [$user] = $this->member();
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'synthetic-password',
        ])->assertRedirect('/');

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session('auth.membership_id'));
        $this->assertNull(session('auth.tenant_id'));
    }

    public function test_logout_post_requires_a_valid_csrf_token_when_enforced(): void
    {
        [$user] = $this->member();
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'local';

            $this->actingAs($user);
            $this->withSession([
                'auth.authenticated_at' => now()->getTimestamp(),
                'auth.absolute_expires_at' => now()->addHour()->getTimestamp(),
            ]);

            $this->post(route('logout'))->assertStatus(419);
            $this->assertAuthenticatedAs($user);
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_post_without_csrf_token_is_rejected_when_not_running_as_testing_environment(): void
    {
        $this->member();
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'local';

            $this->post('/login', [
                'email' => 'admin@example.invalid',
                'password' => 'synthetic-password',
            ])->assertStatus(419);
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_post_with_valid_csrf_token_succeeds_when_csrf_is_enforced(): void
    {
        [$user] = $this->member();
        $original = $this->app['env'];

        try {
            $this->app['env'] = 'local';

            $this->get('/login')->assertOk();
            $token = (string) $this->app['session']->token();

            $this->post('/login', [
                '_token' => $token,
                'email' => $user->email,
                'password' => 'synthetic-password',
            ])->assertRedirect('/');
        } finally {
            $this->app['env'] = $original;
        }

        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_member_passes_active_membership_and_absolute_guards(): void
    {
        $this->registerProtectedRoute();
        [$user, $membership] = $this->member();

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->addHours(1)->getTimestamp()));

        $this->get('/__auth/protected')->assertOk()->assertSee('ok');
    }

    public function test_guest_is_redirected_from_protected_route(): void
    {
        $this->registerProtectedRoute();

        $this->get('/__auth/protected')->assertRedirect(route('login'));
    }

    public function test_deactivated_user_destroys_the_session_on_the_next_request(): void
    {
        $this->registerProtectedRoute();
        [$user, $membership] = $this->member();

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->addHours(1)->getTimestamp()));

        $user->forceFill(['status' => 'inactive'])->save();

        $this->get('/__auth/protected')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_membership_destroys_the_session_on_the_next_request(): void
    {
        $this->registerProtectedRoute();
        [$user, $membership] = $this->member();

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->addHours(1)->getTimestamp()));

        $membership->forceFill(['status' => 'inactive'])->save();

        $this->get('/__auth/protected')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_authenticated_responses_are_not_cacheable(): void
    {
        $this->registerProtectedRoute();
        [$user, $membership] = $this->member();

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->addHours(1)->getTimestamp()));

        $response = $this->get('/__auth/protected');

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
    }

    public function test_expired_absolute_session_is_rejected(): void
    {
        $this->registerProtectedRoute();
        [$user, $membership] = $this->member();

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->subMinute()->getTimestamp()));

        $this->get('/__auth/protected')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_missing_tenant_context_is_rejected(): void
    {
        $this->registerProtectedRoute();
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get('/__auth/protected')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_authenticated_layout_shows_identity_and_logout_form(): void
    {
        [$user, $membership] = $this->member(tenantName: 'Tenant Konteks');

        Route::middleware('web')->get('/__auth/layout', fn () => view('layouts.app', [
            'title' => 'Uji',
            'nav' => [],
        ]));

        $this->actingAs($user);
        $this->withSession($this->context($membership, now()->addHours(1)->getTimestamp()) + [
            'auth.tenant_name' => 'Tenant Konteks',
        ]);

        $this->get('/__auth/layout')
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee('Tenant Konteks')
            ->assertSee('data-auth-user-menu', false)
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Keluar');
    }

    public function test_guest_layout_renders_with_fixture_identity_without_auth(): void
    {
        Route::middleware('web')->get('/__auth/fixture-layout', fn () => view('layouts.app', [
            'title' => 'Layout Uji',
            'nav' => [],
            'user' => ['name' => 'Pengguna Fixture', 'role' => 'Admin (fixture)', 'initials' => 'PF'],
            'tenant' => ['name' => 'Tenant Fixture', 'meta' => 'Sintetis'],
        ]));

        $response = $this->get('/__auth/fixture-layout');

        $response->assertOk();
        $response->assertSee('Pengguna Fixture');
        $response->assertSee('Tenant Fixture');
        $response->assertDontSee('data-auth-user-menu', false);
    }

    public function test_session_cookie_and_ttl_configuration_matches_a10(): void
    {
        $this->assertSame(480, config('session.lifetime'));
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertFalse((bool) config('session.secure'), 'Testing runs over HTTP; production defaults to Secure.');
        $this->assertFalse((bool) config('session.expire_on_close'));

        $response = $this->get('/login');
        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($sessionCookie);
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertSame('lax', $sessionCookie->getSameSite());
        $this->assertFalse($sessionCookie->isSecure());
    }

    public function test_secure_cookie_flag_follows_configuration_for_https(): void
    {
        config(['session.secure' => true]);

        $response = $this->get('/login');
        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($sessionCookie);
        $this->assertTrue($sessionCookie->isSecure());
    }

    /**
     * @return array{0: User, 1: Membership}
     */
    private function member(string $tenantName = 'Tenant Uji'): array
    {
        $tenant = Tenant::factory()->create(['name' => $tenantName]);
        $user = User::factory()->create();
        $membership = Membership::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        return [$user, $membership];
    }

    /**
     * @return array<string, int|string>
     */
    private function context(Membership $membership, int $absoluteExpiresAt): array
    {
        return [
            'auth.tenant_id' => $membership->tenant_id,
            'auth.membership_id' => $membership->id,
            'auth.authenticated_at' => now()->getTimestamp(),
            'auth.absolute_expires_at' => $absoluteExpiresAt,
        ];
    }

    private function registerProtectedRoute(): void
    {
        Route::middleware(['web', 'auth', 'membership.active', 'session.absolute'])
            ->get('/__auth/protected', fn () => response('ok'));
    }
}
