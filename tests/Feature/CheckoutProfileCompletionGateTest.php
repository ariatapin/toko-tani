<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckoutProfileCompletionGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_consumer_with_incomplete_profile_is_redirected_before_checkout(): void
    {
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'google_id' => 'google-incomplete-checkout',
            'phone_number' => null,
            'province_id' => null,
            'city_id' => null,
        ]);

        $productId = $this->createStoreProduct();

        $this->actingAs($consumer)->post(route('cart.store'), [
            'product_id' => $productId,
            'qty' => 1,
        ])->assertRedirect();

        $this->actingAs($consumer)
            ->post(route('checkout'), [
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('profile');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_google_consumer_with_complete_profile_can_checkout(): void
    {
        [$provinceId, $cityId] = $this->createRegion();
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'google_id' => 'google-complete-checkout',
            'phone_number' => '081234567890',
            'province_id' => $provinceId,
            'city_id' => $cityId,
        ]);

        $productId = $this->createStoreProduct();

        $this->actingAs($consumer)->post(route('cart.store'), [
            'product_id' => $productId,
            'qty' => 1,
        ])->assertRedirect();

        $this->actingAs($consumer)
            ->post(route('checkout'), [
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('orders.mine'));

        $this->assertDatabaseHas('orders', [
            'buyer_id' => $consumer->id,
            'payment_method' => 'bank_transfer',
            'order_status' => 'pending_payment',
        ]);
    }

    public function test_google_consumer_with_incomplete_profile_is_redirected_before_buy_now(): void
    {
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'google_id' => 'google-incomplete-buy-now',
            'phone_number' => null,
            'province_id' => null,
            'city_id' => null,
        ]);

        $this->actingAs($consumer)
            ->post(route('cart.store'), [
                'product_id' => $this->createStoreProduct(),
                'qty' => 1,
                'buy_now' => 1,
                'payment_method' => 'bank_transfer',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('profile');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_google_consumer_can_save_phone_number_from_profile(): void
    {
        $consumer = User::factory()->create([
            'role' => 'consumer',
            'google_id' => 'google-profile-phone',
            'phone_number' => null,
        ]);

        $this->actingAs($consumer)
            ->patch(route('profile.update'), [
                'name' => $consumer->name,
                'email' => $consumer->email,
                'phone_number' => '089876543210',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('users', [
            'id' => $consumer->id,
            'phone_number' => '089876543210',
        ]);
    }

    /**
     * @return array{0:int,1:int}
     */
    private function createRegion(): array
    {
        $provinceId = DB::table('provinces')->insertGetId([
            'name' => 'Jawa Barat',
            'code' => 'JB',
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

    private function createStoreProduct(): int
    {
        $mitra = User::factory()->create(['role' => 'mitra']);

        return (int) DB::table('store_products')->insertGetId([
            'mitra_id' => $mitra->id,
            'name' => 'Beras Premium',
            'description' => 'Produk untuk verifikasi gate profil checkout.',
            'price' => 45000,
            'stock_qty' => 20,
            'image_url' => null,
            'is_affiliate_enabled' => false,
            'affiliate_commission' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
