<?php

namespace Tests\Feature\Admin;

use App\Models\AdminSetupToken;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\SetupLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A1.3: first-start Super Admin setup (signed, expiring, single-use, hashed token). */
class AdminSetupLinkTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: string, 2: string} user, full link, plain token */
    private function createAdminWithLink(): array
    {
        $this->artisan('admin:create', ['email' => 'Boss@Example.com', '--name' => 'Boss'])->assertSuccessful();
        $user = User::where('email', 'boss@example.com')->sole();
        $link = app(SetupLinkService::class)->issue($user);
        preg_match('#/setup/admin/([A-Za-z0-9]+)#', $link, $m);

        return [$user, $link, $m[1]];
    }

    public function test_command_creates_a_super_admin_with_no_usable_password(): void
    {
        $this->artisan('admin:create', ['email' => 'boss@example.com'])->expectsOutputToContain('Setup link')->assertSuccessful();

        $user = User::where('email', 'boss@example.com')->sole();
        $this->assertTrue($user->is_super_admin);
        $this->post('/login', ['email' => 'boss@example.com', 'password' => ''])->assertSessionHasErrors();
        $this->assertDatabaseCount('admin_setup_tokens', 1);
    }

    public function test_command_refuses_existing_ordinary_accounts_and_invalid_emails(): void
    {
        User::factory()->create(['email' => 'normal@example.com']);

        $this->artisan('admin:create', ['email' => 'normal@example.com'])->assertFailed();
        $this->artisan('admin:create', ['email' => 'not-an-email'])->assertFailed();
        $this->assertFalse((bool) User::where('email', 'normal@example.com')->value('is_super_admin'));
    }

    public function test_token_is_stored_hashed_and_link_sets_the_password_once(): void
    {
        [$user, $link, $plain] = $this->createAdminWithLink();
        $this->assertNull(AdminSetupToken::where('token_hash', $plain)->first(), 'plain token is never stored');

        $this->get($link)->assertOk()->assertSee('Set password');
        $this->post("/setup/admin/$plain", ['password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1'])->assertRedirect('/login');
        $this->assertTrue(Hash::check('Str0ngPassword1', $user->fresh()->password));
        $this->assertSame(1, AuditLog::where('event', 'admin.setup_link_used')->count());

        $this->get($link)->assertStatus(410);
        $this->post("/setup/admin/$plain", ['password' => 'An0therPassword1', 'password_confirmation' => 'An0therPassword1'])->assertStatus(410);
        $this->assertTrue(Hash::check('Str0ngPassword1', $user->fresh()->password));

        $this->post('/login', ['email' => 'boss@example.com', 'password' => 'Str0ngPassword1'])->assertRedirect('/admin');
    }

    public function test_weak_or_mismatched_passwords_are_rejected_and_the_link_stays_valid(): void
    {
        [, $link, $plain] = $this->createAdminWithLink();

        foreach (['short1A', 'alllowercase123', 'NOLOWERCASE123', 'NoNumbersHere'] as $weak) {
            $this->post("/setup/admin/$plain", ['password' => $weak, 'password_confirmation' => $weak])->assertSessionHasErrors('password');
        }
        $this->post("/setup/admin/$plain", ['password' => 'Str0ngPassword1', 'password_confirmation' => 'Different1Pass'])->assertSessionHasErrors('password');
        $this->get($link)->assertOk();
    }

    public function test_unsigned_tampered_guessed_and_expired_links_are_refused(): void
    {
        [, $link, $plain] = $this->createAdminWithLink();

        $this->get("/setup/admin/$plain")->assertForbidden();
        $this->get(str_replace($plain, str_repeat('a', 64), $link))->assertForbidden();
        $this->post('/setup/admin/'.str_repeat('b', 64), ['password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1'])->assertStatus(410);

        $this->travel(25)->hours();
        $this->get($link)->assertForbidden();
        $this->post("/setup/admin/$plain", ['password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1'])->assertStatus(410);
    }

    public function test_a_new_link_replaces_the_old_one(): void
    {
        [$user, , $plain] = $this->createAdminWithLink();
        app(SetupLinkService::class)->issue($user);

        $this->post("/setup/admin/$plain", ['password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1'])->assertStatus(410);
    }

    public function test_setup_route_is_not_under_the_admin_prefix_and_is_rate_limited(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.setup.show');
        $this->assertStringStartsNotWith('admin', $route->uri());
        $this->assertContains('throttle:10,1', $route->gatherMiddleware());
    }
}
