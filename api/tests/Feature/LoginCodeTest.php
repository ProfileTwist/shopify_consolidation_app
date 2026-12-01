<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LoginCodeTest extends TestCase
{
    use RefreshDatabase;

    private function sentCode(): ?string
    {
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        if ($messages->count() === 0) {
            return null;
        }
        preg_match('/code is: (\d{6})/', $messages->last()->getOriginalMessage()->getTextBody(), $m);

        return $m[1] ?? null;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    public function test_emailed_code_signs_the_user_in_once(): void
    {
        $user = User::factory()->create(['email' => 'staff@liquorpilot.com']);
        $user->assignRole('admin');

        $this->postJson('/api/login/code', ['email' => 'Staff@LiquorPilot.com'])->assertOk();
        $code = $this->sentCode();
        $this->assertNotNull($code);

        $this->postJson('/api/login/code/verify', ['email' => 'staff@liquorpilot.com', 'code' => $code])
            ->assertOk()->assertJsonPath('user.email', 'staff@liquorpilot.com')->assertJsonStructure(['token']);

        // Codes are single-use.
        $this->postJson('/api/login/code/verify', ['email' => 'staff@liquorpilot.com', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_unknown_email_gets_same_answer_and_no_mail(): void
    {
        $this->postJson('/api/login/code', ['email' => 'nobody@example.com'])
            ->assertOk()->assertJsonPath('message', 'If that email has an account, a sign-in code is on its way.');
        $this->assertNull($this->sentCode());
    }

    public function test_wrong_code_is_rejected_and_locks_after_five_tries(): void
    {
        User::factory()->create(['email' => 'staff@liquorpilot.com']);
        $this->postJson('/api/login/code', ['email' => 'staff@liquorpilot.com'])->assertOk();
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login/code/verify', ['email' => 'staff@liquorpilot.com', 'code' => $wrong])->assertStatus(422);
        }
        // Even the right code no longer works once the attempts are used up.
        $this->postJson('/api/login/code/verify', ['email' => 'staff@liquorpilot.com', 'code' => $code])->assertStatus(422);
    }
}
