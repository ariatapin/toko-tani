<?php

namespace Tests\Feature\Bab4;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlackBoxAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_berhasil_dengan_data_akun_valid(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
            'email' => 'blackbox.login.valid@example.test',
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(RouteServiceProvider::HOME);
    }

    public function test_login_gagal_dengan_email_atau_password_salah(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
            'email' => 'blackbox.login.invalid@example.test',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'kata-sandi-salah',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
    }
}
