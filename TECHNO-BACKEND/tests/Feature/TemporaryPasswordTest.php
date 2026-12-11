<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Mail\TemporaryPasswordMail;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Accounts created by staff get a system-generated temporary password by
// email; it must be replaced at first sign-in and expires.
class TemporaryPasswordTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = School::create(['name' => 'S', 'slug' => 's', 'email' => 's@s.com']);
        $this->admin = User::factory()->role('admin')->school($this->school->id)->create();
    }

    private function createAccount(): array
    {
        Mail::fake();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/users', ['name' => 'Ben Reyes', 'email' => 'ben@example.com', 'role' => 'adviser'])
            ->assertCreated()
            ->assertJsonPath('temporary_password_emailed', true)
            ->assertJsonMissingPath('temporary_password');

        $temp = null;
        Mail::assertSent(TemporaryPasswordMail::class, function ($mail) use (&$temp) {
            $temp = $mail->password;
            return $mail->hasTo('ben@example.com') && !$mail->isReset;
        });
        $this->app['auth']->forgetGuards();
        return [User::where('email', 'ben@example.com')->first(), $temp];
    }

    public function test_admin_created_account_gets_an_emailed_temporary_password_and_must_change_it(): void
    {
        [$user, $temp] = $this->createAccount();
        $this->assertMatchesRegularExpression('/^[A-Za-z2-9]{4}-[A-Za-z2-9]{4}-[A-Za-z2-9]{4}$/', $temp);
        $this->assertTrue($user->must_change_password);
        $this->assertNull($user->email_verified_at);

        // Signing in with the emailed password proves the address.
        $login = $this->postJson('/api/login', ['email' => 'ben@example.com', 'password' => $temp])->assertOk();
        $this->assertTrue($login->json('user.must_change_password'));
        $this->assertNotNull($user->fresh()->email_verified_at);

        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/projects')->assertStatus(403)->assertJsonPath('code', 'password_change_required');

        $this->putJson('/api/profile/change-password', [
            'current_password' => $temp, 'new_password' => 'BensOwnPassword1', 'new_password_confirmation' => 'BensOwnPassword1',
        ])->assertOk();
        $this->assertNull($user->fresh()->temp_password_expires_at);

        // The temporary password is dead now.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => 'ben@example.com', 'password' => $temp])->assertStatus(422);
        $this->postJson('/api/login', ['email' => 'ben@example.com', 'password' => 'BensOwnPassword1'])->assertOk();
    }

    public function test_temporary_password_expires(): void
    {
        [, $temp] = $this->createAccount();
        $this->travel(73)->hours();
        $this->postJson('/api/login', ['email' => 'ben@example.com', 'password' => $temp])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_students_cannot_create_accounts(): void
    {
        $student = User::factory()->role('student')->school($this->school->id)->create();
        Sanctum::actingAs($student);
        $this->postJson('/api/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'student'])->assertStatus(403);
    }

    public function test_forgot_password_sends_the_branded_reset_email_and_the_link_works_once(): void
    {
        Mail::fake();
        $user = User::factory()->role('student')->create(['email' => 'cora@example.com']);
        $this->postJson('/api/password/forgot', ['email' => 'cora@example.com'])->assertOk();

        $url = null;
        Mail::assertSent(ResetPasswordMail::class, function ($mail) use (&$url) {
            $url = $mail->url;
            return $mail->hasTo('cora@example.com') && $mail->minutes === 60;
        });
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $body = ['email' => 'cora@example.com', 'token' => $q['token'], 'password' => 'CorasNewPassword1', 'password_confirmation' => 'CorasNewPassword1'];
        $this->postJson('/api/password/reset', $body)->assertOk();
        // Single use.
        $this->postJson('/api/password/reset', $body)->assertStatus(422);
        $this->assertDatabaseHas('activity_logs', ['action' => 'password_reset', 'user_id' => $user->id, 'status' => 'success']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'password_reset', 'status' => 'failed']);

        $html = (new ResetPasswordMail('Cora', 'cora@example.com', 'https://x.test/reset', 60))->render();
        $this->assertStringContainsString('email-logo.png', $html);
        $this->assertStringContainsString('expires in 60 minutes', $html);
    }
}
