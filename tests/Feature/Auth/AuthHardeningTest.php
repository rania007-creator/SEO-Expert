<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'Str0ngPassword1',
            'password_confirmation' => 'Str0ngPassword1',
        ], $override);
    }

    public function test_tc01_register_with_valid_data_creates_a_pending_user_who_cannot_sign_in_yet(): void
    {
        $this->post('/register', $this->registerPayload())->assertRedirect('/login');

        $this->assertGuest();
        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertFalse($user->is_super_admin);
        $this->assertSame('UTC', $user->timezone);
        $this->assertSame('pending', $user->approval_status);
    }

    public function test_tc02_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'jane@example.com']);

        $this->post('/register', $this->registerPayload())->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
    }

    public function test_tc03_wrong_password_six_times_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(429);
        // Even the right password is blocked while limited.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_login_limit_is_per_email_and_ip(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => $a->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $b->email, 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_weak_passwords_are_rejected(): void
    {
        foreach (['short1A', 'alllowercase123', 'ALLUPPERCASE123', 'NoDigitsHereAtAll'] as $weak) {
            $this->post('/register', $this->registerPayload(['password' => $weak, 'password_confirmation' => $weak]))
                ->assertSessionHasErrors('password');
        }
        $this->assertSame(0, User::count());
    }

    public function test_registration_cannot_set_privileged_fields(): void
    {
        $this->post('/register', $this->registerPayload(['is_super_admin' => 1, 'email_verified_at' => now()->toDateTimeString()]));

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertFalse($user->is_super_admin);
        $this->assertNull($user->email_verified_at);
    }

    public function test_registration_is_limited_to_ten_per_hour_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/register', $this->registerPayload(['email' => "user{$i}@example.com"]));
            auth()->logout();
        }

        $this->post('/register', $this->registerPayload(['email' => 'eleventh@example.com']))->assertStatus(429);
    }

    public function test_password_reset_requests_are_limited_to_five_per_hour(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        }

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);
    }

    public function test_login_records_last_login_and_regenerates_session(): void
    {
        Carbon::setTestNow('2026-06-01 09:00:00');
        $user = User::factory()->create();
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');

        $this->assertNotSame($before, session()->getId(), 'session id must change on login (fixation)');
        $this->assertSame('2026-06-01 09:00:00', $user->fresh()->last_login_at->format('Y-m-d H:i:s'));
        Carbon::setTestNow();
    }

    public function test_passwords_are_stored_hashed(): void
    {
        $this->post('/register', $this->registerPayload());

        $stored = User::where('email', 'jane@example.com')->value('password');
        $this->assertNotSame('Str0ngPassword1', $stored);
        $this->assertTrue(Hash::check('Str0ngPassword1', $stored));
        $this->assertMatchesRegularExpression('/^\$(2y|argon2id?)\$/', $stored);
    }

    public function test_unverified_user_is_sent_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/verify-email');
        $this->actingAs($user)->get('/projects')->assertRedirect('/verify-email');
    }

    public function test_logout_ends_session_and_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');

        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('event', 'user.logout')->count());
    }

    public function test_profile_timezone_can_be_changed_and_must_be_valid(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => $user->email, 'timezone' => 'Asia/Karachi'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Asia/Karachi', $user->fresh()->timezone);

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => $user->email, 'timezone' => 'Mars/Olympus'])
            ->assertSessionHasErrors('timezone');
    }

    public function test_profile_update_cannot_escalate_to_super_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'X', 'email' => $user->email, 'timezone' => 'UTC', 'is_super_admin' => 1,
        ]);

        $this->assertFalse($user->fresh()->is_super_admin);
    }

    public function test_changing_email_requires_reverification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => 'new@example.com', 'timezone' => 'UTC']);

        $this->assertNull($user->fresh()->email_verified_at);
    }
}
