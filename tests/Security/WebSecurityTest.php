<?php

namespace Tests\Security;

use App\Enums\Role;
use App\Mail\ProjectInvitationMail;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

class WebSecurityTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private const XSS = '<script>alert(1)</script>';

    public function test_tc21_every_state_changing_web_route_enforces_csrf(): void
    {
        $user = User::factory()->create();
        // Laravel skips CSRF verification when the app environment is "testing"; switch it off for this test.
        $this->app->instance('env', 'local');

        $checked = 0;
        foreach (app('router')->getRoutes() as $route) {
            $methods = array_diff($route->methods(), ['GET', 'HEAD']);
            if ($methods === [] || ! in_array('web', $route->gatherMiddleware(), true)) {
                continue;
            }
            $uri = preg_replace('/\{[^}]+\}/', '1', '/'.ltrim($route->uri(), '/'));
            foreach ($methods as $method) {
                $response = $this->actingAs($user)->call($method, $uri);
                $this->assertSame(419, $response->getStatusCode(), "$method $uri accepted a request without a CSRF token");
                $checked++;
            }
        }

        $this->assertGreaterThan(15, $checked);
    }

    public function test_tc22_user_and_project_names_are_escaped_everywhere(): void
    {
        $owner = User::factory()->create(['name' => self::XSS]);
        $project = $this->createProject($owner, attributes: ['name' => self::XSS, 'industry' => self::XSS]);
        $member = User::factory()->create(['name' => self::XSS]);
        ProjectUser::create(['project_id' => $project->id, 'user_id' => $member->id, 'role' => 'viewer']);
        $admin = $this->superAdmin();

        $pages = [
            [$owner, '/projects'], [$owner, "/projects/{$project->id}"], [$owner, "/projects/{$project->id}/settings"],
            [$owner, "/projects/{$project->id}/team"], [$owner, '/profile'], [$admin, '/admin/users'],
        ];
        foreach ($pages as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString(self::XSS, $html, "unescaped markup on $url");
        }
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $this->actingAs($owner)->get('/projects')->getContent());
    }

    public function test_invitation_page_escapes_project_name(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $project = $this->createProject($owner, attributes: ['name' => self::XSS]);
        $invitee = User::factory()->create(['email' => 'i@example.com']);
        ProjectInvitation::create([
            'project_id' => $project->id, 'email' => 'i@example.com', 'role' => 'viewer',
            'token_hash' => ProjectInvitation::hashToken('tok'), 'expires_at' => now()->addDay(),
        ]);

        $html = $this->actingAs($invitee)->get('/invitations/tok')->assertOk()->getContent();

        $this->assertStringNotContainsString(self::XSS, $html);
    }

    public function test_tc23_sql_injection_strings_in_filters_are_harmless(): void
    {
        $admin = $this->superAdmin();
        $owner = User::factory()->create();
        $this->createProject($owner);
        $payloads = ["' OR '1'='1", '1; DROP TABLE users; --', "%' UNION SELECT * FROM users --", '\\', '"'];

        foreach ($payloads as $payload) {
            $this->actingAs($owner)->get('/projects?q='.urlencode($payload))->assertOk();
            $this->actingAs($admin)->get('/admin/users?q='.urlencode($payload))->assertOk();
        }

        $this->assertGreaterThan(0, User::count());
        $this->assertSame(1, Project::count());
    }

    public function test_sql_injection_in_route_parameters_returns_404_not_500(): void
    {
        $user = User::factory()->create();

        foreach (['1 OR 1=1', "1'", '0x1', '-1', '99999999999999999999'] as $id) {
            $this->actingAs($user)->get('/projects/'.rawurlencode($id))->assertNotFound();
        }
    }

    public function test_mass_assignment_of_privileged_columns_is_blocked_on_models(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.com', 'password' => 'Str0ngPassword1',
            'is_super_admin' => true, 'email_verified_at' => now(), 'last_login_at' => now()]);

        $this->assertFalse((bool) $user->fresh()->is_super_admin);
        $this->assertNull($user->fresh()->email_verified_at);

        $project = new Project(['name' => 'P', 'owner_id' => 99, 'verified_at' => now(), 'verification_token' => 'x', 'status' => 'unverified']);
        $this->assertNull($project->owner_id);
        $this->assertNull($project->verified_at);
        $this->assertNull($project->verification_token);
    }

    public function test_sensitive_columns_never_appear_in_rendered_pages(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $member = $this->userWithRole($project, Role::Editor);
        $invitation = ProjectInvitation::create([
            'project_id' => $project->id, 'email' => 'p@example.com', 'role' => 'viewer',
            'token_hash' => ProjectInvitation::hashToken('secret-plain'), 'expires_at' => now()->addDay(),
        ]);
        $admin = $this->superAdmin();

        $secrets = [$owner->password, $member->password, $admin->password, $invitation->token_hash, 'secret-plain', (string) $owner->remember_token];
        $pages = [[$owner, '/projects'], [$owner, "/projects/{$project->id}"], [$owner, "/projects/{$project->id}/team"],
            [$owner, "/projects/{$project->id}/settings"], [$admin, '/admin/users'], [$owner, '/profile']];

        foreach ($pages as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->getContent();
            foreach (array_filter($secrets) as $secret) {
                $this->assertStringNotContainsString($secret, $html, "secret leaked on $url");
            }
        }
    }

    public function test_plain_invitation_token_is_never_stored(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $this->actingAs($owner)->post("/projects/{$project->id}/team/invitations", ['email' => 'p@example.com', 'role' => 'viewer']);
        $plain = null;
        Mail::assertSent(ProjectInvitationMail::class, function ($mail) use (&$plain) {
            $plain = basename(parse_url($mail->acceptUrl, PHP_URL_PATH));

            return true;
        });

        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            $dump = json_encode(DB::table($table)->get());
            $this->assertStringNotContainsString($plain, $dump, "plain token stored in $table");
        }
    }

    public function test_session_cookie_is_http_only_and_same_site_lax(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    public function test_session_cookie_is_secure_in_production(): void
    {
        $previous = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null, getenv('APP_ENV')];
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
        putenv('APP_ENV=production');
        putenv('SESSION_SECURE_COOKIE');
        unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);

        $config = require config_path('session.php');

        [$_ENV['APP_ENV'], $_SERVER['APP_ENV']] = [$previous[0], $previous[1]];
        putenv($previous[2] === false ? 'APP_ENV' : 'APP_ENV='.$previous[2]);
        $this->assertTrue($config['secure']);
    }

    public function test_logout_invalidates_the_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/projects')->assertOk();

        $this->post('/logout');

        $this->assertGuest();
        $this->get('/projects')->assertRedirect('/login');
    }

    public function test_guest_cannot_reach_any_authenticated_route(): void
    {
        $protected = ['/dashboard', '/projects', '/projects/create', '/projects/1', '/projects/1/settings', '/projects/1/team',
            '/invitations/abc', '/admin/users', '/profile'];

        foreach ($protected as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_login_errors_do_not_reveal_whether_an_email_exists(): void
    {
        $user = User::factory()->create();

        $known = $this->post('/login', ['email' => $user->email, 'password' => 'nope'])->getSession()->get('errors')->get('email');
        $unknown = $this->post('/login', ['email' => 'ghost@example.com', 'password' => 'nope'])->getSession()->get('errors')->get('email');

        $this->assertSame($known, $unknown);
    }
}
