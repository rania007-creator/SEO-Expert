<?php

namespace Tests\Feature\Admin;

use App\Enums\PlatformAlertType;
use App\Exceptions\CrawlNotAllowedException;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\RegistrationReviewed;
use App\Services\Admin\PlatformAlertService;
use App\Services\Crawler\CrawlStarter;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Super Admin portal: registration approval, notifications, sidebar, profile, modals' backing routes, filters and restrictions. */
class AdminPortalTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_super_admin' => true, 'email_verified_at' => now()]);
    }

    private function register(string $email = 'new@example.com'): User
    {
        $this->post('/register', ['name' => 'New Person', 'email' => $email, 'password' => 'Str0ngPassword1', 'password_confirmation' => 'Str0ngPassword1']);

        return User::where('email', $email)->firstOrFail();
    }

    // --- approval workflow ---------------------------------------------------------------------------------------------

    public function test_registration_is_pending_notifies_the_admin_and_blocks_sign_in(): void
    {
        $admin = $this->admin();
        $user = $this->register();

        $this->assertSame('pending', $user->approval_status);
        $this->assertGuest();
        $note = $admin->notifications()->sole();
        $this->assertSame('registration_pending', $note->data['kind']);
        $this->assertSame(route('admin.users.show', $user), $note->data['url']);

        $this->post('/login', ['email' => 'new@example.com', 'password' => 'Str0ngPassword1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_pending_account_with_an_open_session_is_signed_out_by_the_server(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->forceFill(['approval_status' => 'pending'])->save();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_approve_needs_confirmation_then_allows_sign_in_and_tells_the_user(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $user = $this->register();
        $user->forceFill(['email_verified_at' => now()])->save();
        auth()->logout();

        $this->actingAs($admin)->post(route('admin.users.approve', $user))->assertSessionHasErrors('confirmed');
        $this->assertSame('pending', $user->fresh()->approval_status);

        $this->post(route('admin.users.approve', $user), ['confirmed' => 1])->assertSessionHas('success');
        $this->assertSame('approved', $user->fresh()->approval_status);
        Notification::assertSentTo($user, RegistrationReviewed::class);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.user_approved']);

        auth()->logout();
        $this->post('/login', ['email' => 'new@example.com', 'password' => 'Str0ngPassword1'])->assertRedirect('/dashboard');
    }

    public function test_reject_blocks_sign_in_and_cannot_be_used_on_an_approved_account(): void
    {
        $admin = $this->admin();
        $user = $this->register();
        $this->actingAs($admin)->post(route('admin.users.reject', $user), ['confirmed' => 1])->assertSessionHas('success');
        $this->assertSame('rejected', $user->fresh()->approval_status);

        auth()->logout();
        $this->post('/login', ['email' => 'new@example.com', 'password' => 'Str0ngPassword1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $ok = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.users.reject', $ok), ['confirmed' => 1])->assertSessionHasErrors('user');
        $this->assertSame('approved', $ok->fresh()->approval_status);
    }

    public function test_existing_accounts_stay_approved_and_non_admins_cannot_decide(): void
    {
        $user = User::factory()->create();
        $this->assertSame('approved', $user->fresh()->approval_status);

        $pending = $this->register('p@example.com');
        $this->actingAs($user)->post(route('admin.users.approve', $pending), ['confirmed' => 1])->assertForbidden();
        $this->assertSame('pending', $pending->fresh()->approval_status);
    }

    public function test_users_list_status_filter_and_fragments(): void
    {
        $admin = $this->admin();
        $pending = $this->register('p@example.com');
        $off = User::factory()->create(['name' => 'Gone Person']);
        $off->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($admin);

        $names = fn (string $q) => $this->get('/admin/users?status='.$q)->viewData('users')->pluck('email')->all();
        $this->assertSame(['p@example.com'], $names('pending'));
        $this->assertSame([$off->email], $names('inactive'));
        $this->assertContains($admin->email, $names('active'));
        $this->get('/admin/users')->assertSee('Action')->assertSee('Inactive accounts')->assertSee('Pending');
        $this->get(route('admin.users.profile', $pending))->assertOk()->assertSee('p@example.com')->assertSee('Waiting for approval');
        $this->get(route('admin.users.inactive'))->assertOk()->assertSee('Gone Person')->assertDontSee('p@example.com');
    }

    // --- notifications -----------------------------------------------------------------------------------------------

    public function test_notifications_are_private_and_can_be_marked_read(): void
    {
        $a = $this->admin();
        $b = $this->admin();
        $this->register();
        $mine = $a->notifications()->sole();

        $this->actingAs($b)->postJson(route('admin.notifications.read', $mine->id))->assertNotFound();
        $this->actingAs($a)->get('/admin')->assertSee('Show all my notifications')->assertSee('New registration awaiting approval');
        $this->postJson(route('admin.notifications.read', $mine->id))->assertOk()->assertJson(['unread' => 0]);
        $this->assertNotNull($mine->fresh()->read_at);

        $this->get('/admin/notifications')->assertOk()->assertSee('All notifications')->assertSee('New registration awaiting approval');
        $this->postJson(route('admin.notifications.read-all'))->assertOk();
    }

    public function test_a_platform_alert_reaches_the_bell_and_the_alert_pages_are_split(): void
    {
        Notification::fake();
        $admin = $this->admin();
        app(PlatformAlertService::class)->raise(PlatformAlertType::IntegrationError, 'Integration down', 'm', [], 'x1');
        $this->assertSame('platform_alert', $admin->notifications()->sole()->data['kind']);

        $this->actingAs($admin)->get('/admin/alerts?type=integration_error')->assertOk()->assertSee('Integration down')->assertSee('Reset filters')->assertDontSee('My alert preferences');
        $this->assertCount(0, $this->get('/admin/alerts?type=security_event')->viewData('alerts'));
        $this->assertCount(1, $this->get('/admin/alerts?type=integration_error')->viewData('alerts'));
        $this->get('/admin/alert-settings')->assertOk()->assertSee('Alert settings')->assertSee('In the application');
    }

    // --- layout, sidebar, profile -----------------------------------------------------------------------------------------

    public function test_the_admin_sidebar_has_grouped_navigation_and_no_project_work(): void
    {
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

        foreach (['Dashboard', 'Operations', 'Administration', 'Overview', 'Platform users', 'All projects', 'Platform audit', 'Platform problems', 'Subscriptions', 'System settings', 'Platform alerts', 'Alert settings', 'Super Admin'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Crawl &amp; Audit', $html);
        $this->assertStringNotContainsString(route('crawls.overview'), $html);
        $this->assertStringNotContainsString(route('projects.index'), $html);
        $this->assertStringNotContainsString('No project selected', $html);
        $this->assertStringContainsString(route('admin.profile'), $html);
    }

    public function test_the_dashboard_of_a_super_admin_is_the_administration_overview(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertRedirect(route('admin.home'));
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get('/dashboard')->assertOk();
    }

    public function test_admin_profile_offers_no_password_change_and_no_account_deletion(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/profile')->assertRedirect(route('admin.profile'));
        $this->get('/admin/profile')->assertOk()->assertSee($admin->email)->assertDontSee('Delete Account')->assertDontSee('Update Password')->assertDontSee('current_password');

        $this->delete('/profile', ['password' => 'password'])->assertForbidden();
        $this->assertNotNull($admin->fresh());
    }

    // --- restrictions and project switch ---------------------------------------------------------------------------------------

    public function test_super_admin_cannot_create_projects_or_start_crawls(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/projects/create')->assertForbidden();
        $this->post('/projects', ['name' => 'X', 'domain' => 'x.example.com'])->assertForbidden();

        $project = $this->createProject();
        $this->expectException(CrawlNotAllowedException::class);
        app(CrawlStarter::class)->start($project, $admin);
    }

    public function test_project_status_switch_needs_confirmation_blocks_crawls_and_keeps_data(): void
    {
        $admin = $this->admin();
        $project = $this->createProject();

        $this->actingAs($admin)->post(route('admin.projects.status', [$project->id, 'inactive']))->assertSessionHasErrors('confirmed');
        $this->assertNull($project->fresh()->deactivated_at);

        $this->post(route('admin.projects.status', [$project->id, 'inactive']), ['confirmed' => 1])->assertSessionHas('success');
        $this->assertNotNull($project->fresh()->deactivated_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.project_deactivated']);
        $this->get('/admin/projects?status=inactive')->assertSee($project->name);
        $this->get(route('admin.projects.summary', $project->id))->assertOk()->assertSee('Inactive');
        $this->expectException(CrawlNotAllowedException::class);
        app(CrawlStarter::class)->start($project->fresh(), $project->owner);
    }

    public function test_project_status_switch_is_super_admin_only(): void
    {
        $project = $this->createProject();
        $this->actingAs($project->owner)->post(route('admin.projects.status', [$project->id, 'inactive']), ['confirmed' => 1])->assertForbidden();
        $this->assertNull($project->fresh()->deactivated_at);
    }

    // --- filters, back links, readable audit, settings, plans --------------------------------------------------------------------

    public function test_audit_to_date_earlier_than_from_is_ignored_and_filters_are_labelled(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/audit?from=2026-05-10&to=2026-05-01')->assertOk()->assertSee('From date')->assertSee('To date')->assertSee('Reset filters')->assertSee('Action');
        $this->assertSame('', $this->get('/admin/audit?from=2026-05-10&to=2026-05-01')->viewData('filters')['to']);
        $this->assertSame('2026-05-12', $this->get('/admin/audit?from=2026-05-10&to=2026-05-12')->viewData('filters')['to']);
    }

    public function test_audit_details_are_readable_not_json_and_back_link_is_safe(): void
    {
        $admin = $this->admin();
        $log = AuditLog::create(['event' => 'admin.user_approved', 'user_id' => $admin->id, 'new_values' => ['approval_status' => 'approved', 'flags' => ['a' => true]], 'meta' => ['target_user_id' => 7]]);

        $this->actingAs($admin)->get(route('admin.audit.show', [$log->id, 'back' => '/admin/audit?event=x&page=2']))
            ->assertOk()->assertSee('Approval Status')->assertSee('Target User ID')->assertSee('Yes')->assertDontSee('&quot;approval_status&quot;', false)->assertDontSee('JSON_')
            ->assertSee('href="/admin/audit?event=x&amp;page=2"', false);
        $this->get(route('admin.audit.show', [$log->id, 'back' => 'https://evil.example/x']))->assertSee('href="'.route('admin.audit').'"', false);
        $this->get(route('admin.audit.show', [$log->id, 'back' => '//evil.example']))->assertSee('href="'.route('admin.audit').'"', false);
    }

    public function test_settings_save_a_whole_group_together_or_nothing(): void
    {
        $this->actingAs($this->admin());
        $this->patch('/admin/settings', ['group' => 'Crawler', 'values' => ['crawler.max_pages' => '300', 'crawler.max_depth' => '999999']])->assertSessionHas('group_errors');
        $this->assertDatabaseCount('system_settings', 0);

        $depth = (int) config('seo.crawler.max_depth');
        $this->patch('/admin/settings', ['group' => 'Crawler', 'values' => ['crawler.max_pages' => '300', 'crawler.max_depth' => (string) $depth]])->assertSessionHas('success');
        $this->assertSame('300', (string) SystemSetting::where('key', 'crawler.max_pages')->value('value'));
        $this->delete('/admin/settings', ['group' => 'Crawler'])->assertSessionHas('success');
        $this->assertDatabaseCount('system_settings', 0);
        $this->get('/admin/settings')->assertOk()->assertDontSee('Save</button>', false)->assertDontSee('api_key');
    }

    public function test_subscription_page_shows_plan_cards_and_a_create_plan_dialog(): void
    {
        $this->seed(PlanSeeder::class);
        $this->actingAs($this->admin())->get('/admin/subscriptions')->assertOk()
            ->assertSee('Create plan')->assertSee('Not billed in the application')->assertSee('Includes')->assertDontSee('Create a plan');
        $this->post('/admin/subscriptions/plans', ['name' => 'Gold', 'limit_projects' => '5', 'limit_pages_per_crawl' => '100', 'limit_team_members' => '3'])->assertRedirect();
        $this->assertDatabaseHas('subscription_plans', ['name' => 'Gold']);
    }

    public function test_other_users_cannot_reach_new_admin_routes(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user);
        foreach (['/admin/notifications', '/admin/alert-settings', '/admin/profile', '/admin/users/inactive', '/admin/projects/1/summary'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
