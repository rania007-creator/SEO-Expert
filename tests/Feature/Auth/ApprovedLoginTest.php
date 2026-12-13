<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Registration, Super Admin decision and first sign-in while no email service exists: no verification screen for approved users. */
class ApprovedLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Str0ngPassword1';

    private function registered(string $email = 'new@example.com'): User
    {
        $this->post('/register', ['name' => 'New Person', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        auth()->logout();

        return User::where('email', $email)->firstOrFail();
    }

    private function decide(User $user, string $action): void
    {
        Notification::fake();
        $admin = User::factory()->create(['is_super_admin' => true, 'email_verified_at' => now()]);
        $this->actingAs($admin)->post(route("admin.users.$action", $user), ['confirmed' => 1])->assertSessionHas('success');
        auth()->logout();
        $this->flushSession();
    }

    public function test_pending_user_cannot_sign_in_or_reach_the_dashboard(): void
    {
        $this->registered();

        $this->post('/login', ['email' => 'new@example.com', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_rejected_user_cannot_sign_in_or_reach_the_dashboard(): void
    {
        $this->decide($this->registered(), 'reject');

        $this->post('/login', ['email' => 'new@example.com', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_approved_user_goes_straight_to_their_own_dashboard_without_a_verification_page(): void
    {
        $user = $this->registered();
        $this->assertNull($user->email_verified_at, 'the email is not falsely marked as verified');
        $this->decide($user, 'approve');

        $this->post('/login', ['email' => 'new@example.com', 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk()->assertDontSee('Verify your email')->assertDontSee('Resend Verification Email');
        $this->get('/projects')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_approved_user_is_never_sent_to_the_verification_notice(): void
    {
        $user = $this->registered();
        $this->decide($user, 'approve');

        $this->actingAs($user->fresh())->get('/verify-email')->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_an_unverified_account_that_no_administrator_approved_is_still_held_at_verification(): void
    {
        $user = User::factory()->unverified()->create();

        $this->assertFalse($user->hasVerifiedEmail());
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice', absolute: false));
    }
}
