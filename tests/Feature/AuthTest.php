<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_login_and_registration_pages(): void
    {
        $this->get('/register')->assertOk();
        $this->get('/login')->assertOk();
    }

    public function test_user_can_register_with_a_hashed_password(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertRedirect('/');

        $this->assertAuthenticated();

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertNotSame('password123', $user->getRawOriginal('password'));
        $this->assertTrue(Hash::check('password123', $user->getRawOriginal('password')));
    }

    public function test_registration_validates_required_fields(): void
    {
        $this->post('/register', [])->assertSessionHasErrors([
            'name' => 'お名前は必須です。',
            'email' => 'メールアドレスは必須です。',
            'password' => 'パスワードは必須です。',
        ]);
    }

    public function test_registration_validates_email_format_and_uniqueness(): void
    {
        $this->post('/register', $this->registrationData(['email' => 'invalid']))
            ->assertSessionHasErrors(['email' => 'メールアドレスは正しい形式で入力してください。']);

        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', $this->registrationData(['email' => 'taken@example.com']))
            ->assertSessionHasErrors(['email' => 'このメールアドレスはすでに登録されています。']);
    }

    public function test_registration_validates_password_length_and_confirmation(): void
    {
        $this->post('/register', $this->registrationData(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors(['password' => 'パスワードは8文字以上で入力してください。']);

        $this->post('/register', $this->registrationData(['password_confirmation' => 'different']))
            ->assertSessionHasErrors(['password' => 'パスワードが確認用の入力と一致しません。']);
    }

    public function test_registration_validates_name_length(): void
    {
        $this->post('/register', $this->registrationData(['name' => str_repeat('a', 256)]))
            ->assertSessionHasErrors(['name' => 'お名前は255文字以内で入力してください。']);
    }

    public function test_user_can_login_and_is_redirected_to_root(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->withSession(['url.intended' => '/somewhere-else'])
            ->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_returns_login_error(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'ログイン情報が登録されていません。']);

        $this->assertGuest();
    }

    public function test_login_validates_required_fields(): void
    {
        $this->post('/login', [])->assertSessionHasErrors([
            'email' => 'メールアドレスは必須です。',
            'password' => 'パスワードは必須です。',
        ]);
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_authenticated_users_are_redirected_from_auth_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/login')->assertRedirect('/');
        $this->get('/register')->assertRedirect('/');
    }

    /** @return array<string, string> */
    private function registrationData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }
}
