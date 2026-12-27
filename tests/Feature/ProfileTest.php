<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumer_profile_separates_seller_p2p_and_mitra_b2b_sections(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
        ]);

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
        $response->assertSee('Ajukan Penjual P2P');
        $response->assertDontSee('Program Mitra B2B');
        $response->assertDontSee('Form Mitra Pengadaan Admin');
        $response->assertDontSee('Pengajuan Mitra B2B hanya bisa diakses melalui klik banner/promo mitra');
    }

    public function test_consumer_can_open_mitra_b2b_form_via_program_route(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
        ]);

        DB::table('feature_flags')->insert([
            'key' => 'accept_mitra',
            'is_enabled' => true,
            'description' => 'Pengajuan mitra dibuka.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $entryUrl = URL::temporarySignedRoute('program.mitra.entry', now()->addMinutes(5));
        $this->actingAs($user)->get($entryUrl)->assertRedirect(route('program.mitra.form'));

        $response = $this
            ->actingAs($user)
            ->get(route('program.mitra.form'));

        $response->assertOk();
        $response->assertSee('Form Mitra Pengadaan Admin');
    }

    public function test_consumer_cannot_open_mitra_program_directly_without_banner_access(): void
    {
        $user = User::factory()->create([
            'role' => 'consumer',
        ]);

        DB::table('feature_flags')->insert([
            'key' => 'accept_mitra',
            'is_enabled' => true,
            'description' => 'Pengajuan mitra dibuka.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->actingAs($user)
            ->get(route('program.mitra.form'));

        $response->assertRedirect(route('landing'));
    }

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_user_can_save_browser_coordinates_without_changing_region_fields(): void
    {
        $user = User::factory()->create([
            'province_id' => null,
            'city_id' => null,
            'district_id' => null,
            'lat' => null,
            'lng' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson(route('profile.location.coordinates'), [
                'lat' => -6.2000001,
                'lng' => 106.8166667,
                'accuracy' => 24,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('source', 'browser_geolocation');

        $user->refresh();

        $this->assertNull($user->province_id);
        $this->assertNull($user->city_id);
        $this->assertNull($user->district_id);
        $this->assertSame('-6.2000001', (string) $user->lat);
        $this->assertSame('106.8166667', (string) $user->lng);
    }

    public function test_user_browser_coordinates_can_sync_region_fields_when_nearest_city_is_available(): void
    {
        DB::table('provinces')->insert([
            'id' => 31,
            'name' => 'DKI Jakarta',
            'code' => 'ID-JK',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3171,
            'province_id' => 31,
            'name' => 'Jakarta Selatan',
            'type' => 'Kota',
            'lat' => -6.2614930,
            'lng' => 106.8106000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 3171010,
            'city_id' => 3171,
            'name' => 'Kebayoran Baru',
            'lat' => -6.2440000,
            'lng' => 106.7990000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'province_id' => null,
            'city_id' => null,
            'district_id' => null,
            'lat' => null,
            'lng' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson(route('profile.location.coordinates'), [
                'lat' => -6.2550000,
                'lng' => 106.8200000,
                'accuracy' => 18,
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('region_synced', true)
            ->assertJsonPath('province_id', 31)
            ->assertJsonPath('city_id', 3171)
            ->assertJsonPath('district_id', 3171010)
            ->assertJsonPath('location_label', 'Kota Jakarta Selatan');

        $user->refresh();

        $this->assertSame(31, (int) $user->province_id);
        $this->assertSame(3171, (int) $user->city_id);
        $this->assertSame(3171010, (int) $user->district_id);
        $this->assertSame('-6.2614930', number_format((float) $user->lat, 7, '.', ''));
        $this->assertSame('106.8106000', number_format((float) $user->lng, 7, '.', ''));
    }

    public function test_location_resolver_prefers_city_coordinates_when_region_is_synced(): void
    {
        DB::table('provinces')->insert([
            'id' => 32,
            'name' => 'Jawa Barat',
            'code' => 'ID-JB',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3273,
            'province_id' => 32,
            'name' => 'Bandung',
            'type' => 'Kota',
            'lat' => -6.9147440,
            'lng' => 107.6098100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 3273010,
            'city_id' => 3273,
            'name' => 'Coblong',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'province_id' => 32,
            'city_id' => 3273,
            'district_id' => 3273010,
            'lat' => -6.9000000,
            'lng' => 107.6500000,
        ]);

        $location = app(\App\Services\Location\LocationResolver::class)->forUser($user);

        $this->assertSame('district', $location['type']);
        $this->assertSame(3273010, (int) $location['id']);
        $this->assertSame('Kota Bandung', $location['label']);
        $this->assertSame('districts.city_latlng', $location['source']);
        $this->assertSame(-6.9147440, (float) $location['lat']);
        $this->assertSame(107.60981, (float) $location['lng']);
    }

    public function test_location_resolver_keeps_selected_city_when_region_synced_without_city_coordinates(): void
    {
        DB::table('provinces')->insert([
            'id' => 33,
            'name' => 'Jawa Tengah',
            'code' => 'ID-JT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3374,
            'province_id' => 33,
            'name' => 'Semarang',
            'type' => 'Kota',
            'lat' => null,
            'lng' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3375,
            'province_id' => 33,
            'name' => 'Fallback Kota',
            'type' => 'Kota',
            'lat' => -6.9666670,
            'lng' => 110.4166640,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 3374010,
            'city_id' => 3374,
            'name' => 'Semarang Tengah',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'province_id' => 33,
            'city_id' => 3374,
            'district_id' => 3374010,
            'lat' => null,
            'lng' => null,
        ]);

        $location = app(\App\Services\Location\LocationResolver::class)->forUser($user);

        $this->assertSame('district', $location['type']);
        $this->assertSame(3374010, (int) $location['id']);
        $this->assertSame('Kota Semarang (koordinat kota belum lengkap)', $location['label']);
        $this->assertSame('districts.city_label_only', $location['source']);
        $this->assertSame(0.0, (float) $location['lat']);
        $this->assertSame(0.0, (float) $location['lng']);
    }

    public function test_manual_location_without_city_coordinates_keeps_selected_city_label_on_profile_page(): void
    {
        DB::table('provinces')->insert([
            'id' => 34,
            'name' => 'DI Yogyakarta',
            'code' => 'ID-YO',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3471,
            'province_id' => 34,
            'name' => 'Yogyakarta',
            'type' => 'Kota',
            'lat' => null,
            'lng' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3472,
            'province_id' => 34,
            'name' => 'Fallback Kota',
            'type' => 'Kota',
            'lat' => -7.7955800,
            'lng' => 110.3694900,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 3471010,
            'city_id' => 3471,
            'name' => 'Gondokusuman',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'province_id' => null,
            'city_id' => null,
            'district_id' => null,
            'lat' => null,
            'lng' => null,
        ]);

        $this->actingAs($user)->post(route('profile.location.save'), [
            'province_id' => 34,
            'city_id' => 3471,
            'district_id' => 3471010,
        ])->assertRedirect();

        $response = $this
            ->actingAs($user->fresh())
            ->get('/profile');

        $response->assertOk();
        $response->assertSee('Kota Yogyakarta (koordinat kota belum lengkap)');
        $response->assertDontSee('Kota Fallback');
    }

    public function test_location_resolver_prioritizes_synced_city_without_coordinates_over_stale_user_coordinates(): void
    {
        DB::table('provinces')->insert([
            'id' => 35,
            'name' => 'Banten',
            'code' => 'ID-BT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cities')->insert([
            'id' => 3671,
            'province_id' => 35,
            'name' => 'Serang',
            'type' => 'Kota',
            'lat' => null,
            'lng' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 3671010,
            'city_id' => 3671,
            'name' => 'Serang Kota',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'province_id' => 35,
            'city_id' => 3671,
            'district_id' => 3671010,
            'lat' => -6.2000001,
            'lng' => 106.8166667,
        ]);

        $location = app(\App\Services\Location\LocationResolver::class)->forUser($user);

        $this->assertSame('district', $location['type']);
        $this->assertSame(3671010, (int) $location['id']);
        $this->assertSame('districts.city_label_only', $location['source']);
        $this->assertSame('Kota Serang (koordinat kota belum lengkap)', $location['label']);
        $this->assertSame(0.0, (float) $location['lat']);
        $this->assertSame(0.0, (float) $location['lng']);
    }

    public function test_browser_coordinates_are_validated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->postJson(route('profile.location.coordinates'), [
                'lat' => -91,
                'lng' => 181,
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'lng']);
    }

    public function test_profile_page_marks_location_as_active_when_user_only_has_coordinates(): void
    {
        $user = User::factory()->create([
            'province_id' => null,
            'city_id' => null,
            'district_id' => null,
            'lat' => -6.2000001,
            'lng' => 106.8166667,
        ]);

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
        $response->assertSee('Koordinat Tersimpan');
        $response->assertSee('Koordinat perangkat tersimpan');
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
