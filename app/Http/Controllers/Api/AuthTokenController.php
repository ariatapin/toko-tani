<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthTokenController extends Controller
{
    use ApiResponse;

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'phone_number' => ['required', 'string', 'max:20'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $city = $this->validatedCity(
            (int) $data['province_id'],
            (int) $data['city_id'],
            isset($data['district_id']) ? (int) $data['district_id'] : null
        );

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
            'password' => Hash::make($data['password']),
            'role' => 'consumer',
            'province_id' => (int) $city->province_id,
            'city_id' => (int) $city->id,
            'district_id' => isset($data['district_id']) ? (int) $data['district_id'] : null,
            'lat' => $city->lat,
            'lng' => $city->lng,
        ]);

        event(new Registered($user));

        return $this->apiSuccess(
            $this->tokenPayload($user, $request),
            'Registrasi berhasil.',
            201
        );
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check((string) $credentials['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        if ((bool) ($user->is_suspended ?? false)) {
            return $this->apiError(
                'Akun Anda sedang disuspend. Hubungi admin untuk aktivasi ulang.',
                ['suspended' => true],
                403
            );
        }

        return $this->apiSuccess(
            $this->tokenPayload($user, $request),
            'Login berhasil.'
        );
    }

    public function me(Request $request): JsonResponse
    {
        return $this->apiSuccess([
            'user' => $this->userPayload($request->user()),
        ], 'Profil token aktif.');
    }

    public function logout(Request $request): JsonResponse
    {
        $bearerToken = $request->bearerToken();
        $token = $bearerToken ? PersonalAccessToken::findToken($bearerToken) : $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken && (int) $token->tokenable_id === (int) $request->user()->id) {
            $token->delete();
        }

        return $this->apiSuccess(null, 'Logout berhasil.');
    }

    private function tokenPayload(User $user, Request $request): array
    {
        $tokenName = trim((string) $request->input('device_name', ''));
        if ($tokenName === '') {
            $tokenName = 'api-token';
        }

        return [
            'token_type' => 'Bearer',
            'access_token' => $user->createToken($tokenName)->plainTextToken,
            'user' => $this->userPayload($user),
        ];
    }

    private function userPayload(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'role' => $user->normalizedRole(),
            'phone_number' => $user->phone_number,
            'province_id' => $user->province_id ? (int) $user->province_id : null,
            'city_id' => $user->city_id ? (int) $user->city_id : null,
            'district_id' => $user->district_id ? (int) $user->district_id : null,
        ];
    }

    private function validatedCity(int $provinceId, int $cityId, ?int $districtId): object
    {
        $city = DB::table('cities')
            ->where('id', $cityId)
            ->first(['id', 'province_id', 'lat', 'lng']);

        if (! $city || (int) ($city->province_id ?? 0) !== $provinceId) {
            throw ValidationException::withMessages([
                'city_id' => 'Kota tidak sesuai dengan provinsi yang dipilih.',
            ]);
        }

        if ($districtId !== null) {
            $districtMatchesCity = DB::table('districts')
                ->where('id', $districtId)
                ->where('city_id', (int) $city->id)
                ->exists();

            if (! $districtMatchesCity) {
                throw ValidationException::withMessages([
                    'district_id' => 'Kecamatan tidak sesuai dengan kota yang dipilih.',
                ]);
            }
        }

        return $city;
    }
}
