<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTokenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_use_sanctum_token_for_profile(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
            'email' => 'api.login@example.test',
            'password' => Hash::make('password-api'),
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'api.login@example.test',
            'password' => 'password-api',
            'device_name' => 'Feature Test',
        ]);

        $login->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Login berhasil.',
                'errors' => null,
                'data' => [
                    'token_type' => 'Bearer',
                    'user' => [
                        'id' => $user->id,
                        'email' => 'api.login@example.test',
                        'role' => 'consumer',
                    ],
                ],
            ]);

        $token = (string) $login->json('data.access_token');
        $this->assertNotSame('', $token);

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_logout_revokes_current_sanctum_token(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
            'email' => 'api.logout@example.test',
            'password' => Hash::make('password-api'),
        ]);

        $token = $this->postJson('/api/auth/login', [
            'email' => 'api.logout@example.test',
            'password' => 'password-api',
        ])->json('data.access_token');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Logout berhasil.',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'data' => null,
                'errors' => null,
            ]);

    }

    public function test_api_register_requires_phone_and_region_profile(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'API Consumer',
            'email' => 'api.register.missing@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['phone_number', 'province_id', 'city_id']);
    }

    public function test_api_register_creates_consumer_and_returns_token(): void
    {
        [$provinceId, $cityId] = $this->createRegion();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'API Consumer',
            'email' => 'api.register@example.test',
            'phone_number' => '081234567890',
            'province_id' => $provinceId,
            'city_id' => $cityId,
            'password' => 'password',
            'password_confirmation' => 'password',
            'device_name' => 'Register Test',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Registrasi berhasil.')
            ->assertJsonPath('data.user.role', 'consumer')
            ->assertJsonPath('data.user.phone_number', '081234567890')
            ->assertJsonPath('data.user.province_id', $provinceId)
            ->assertJsonPath('data.user.city_id', $cityId);

        $this->assertNotSame('', (string) $response->json('data.access_token'));
        $this->assertDatabaseHas('users', [
            'email' => 'api.register@example.test',
            'role' => 'consumer',
            'phone_number' => '081234567890',
            'province_id' => $provinceId,
            'city_id' => $cityId,
        ]);
    }

    public function test_suspended_user_cannot_receive_api_token(): void
    {
        User::factory()->create([
            'role' => 'consumer',
            'email' => 'api.suspended@example.test',
            'password' => Hash::make('password-api'),
            'is_suspended' => true,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'api.suspended@example.test',
            'password' => 'password-api',
        ])
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'message' => 'Akun Anda sedang disuspend. Hubungi admin untuk aktivasi ulang.',
                'data' => null,
                'errors' => ['suspended' => true],
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * @return array{0:int,1:int}
     */
    private function createRegion(): array
    {
        $provinceId = DB::table('provinces')->insertGetId([
            'name' => 'Jawa Barat',
            'code' => 'JABAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cityId = DB::table('cities')->insertGetId([
            'province_id' => $provinceId,
            'name' => 'Bandung',
            'type' => 'Kota',
            'lat' => -6.917464,
            'lng' => 107.619125,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [(int) $provinceId, (int) $cityId];
    }
}
