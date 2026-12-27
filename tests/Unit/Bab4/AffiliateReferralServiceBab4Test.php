<?php

namespace Tests\Unit\Bab4;

use App\Models\User;
use App\Services\AffiliateReferralService;
use App\Services\RoleAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AffiliateReferralServiceBab4Test extends TestCase
{
    use RefreshDatabase;

    public function test_capture_from_request_stores_valid_affiliate_referral_in_session(): void
    {
        $affiliate = User::factory()->create(['role' => 'consumer']);
        $service = $this->makeService((int) $affiliate->id);
        $code = $service->encodeReferralCode((int) $affiliate->id);
        $request = $this->makeRequest('/?ref=' . $code);

        $service->captureFromRequest($request);

        $this->assertSame($affiliate->id, $request->session()->get('marketplace.affiliate_referral_id'));
        $this->assertSame($code, $request->session()->get('marketplace.affiliate_referral_code'));
    }

    public function test_capture_from_request_ignores_invalid_referral_signature(): void
    {
        $affiliate = User::factory()->create(['role' => 'consumer']);
        $service = $this->makeService((int) $affiliate->id);
        $validCode = $service->encodeReferralCode((int) $affiliate->id);
        $invalidCode = substr($validCode, 0, -1) . '0';
        $request = $this->makeRequest('/?ref=' . $invalidCode);

        $service->captureFromRequest($request);

        $this->assertNull($request->session()->get('marketplace.affiliate_referral_id'));
        $this->assertNull($request->session()->get('marketplace.affiliate_referral_code'));
    }

    public function test_current_referral_returns_null_for_self_referral_buyer(): void
    {
        $affiliate = User::factory()->create(['role' => 'consumer', 'name' => 'Affiliate Satu']);
        $service = $this->makeService((int) $affiliate->id);
        $request = $this->makeRequest('/');
        $request->session()->put('marketplace.affiliate_referral_id', $affiliate->id);

        $result = $service->currentReferral($request, $affiliate);

        $this->assertNull($result);
    }

    public function test_referral_id_for_store_product_returns_null_when_product_is_expired(): void
    {
        $affiliate = User::factory()->create(['role' => 'consumer']);
        $buyer = User::factory()->create(['role' => 'consumer']);
        $service = $this->makeService((int) $affiliate->id);
        $request = $this->makeRequest('/');
        $request->session()->put('marketplace.affiliate_referral_id', $affiliate->id);
        $request->session()->put('marketplace.affiliate_referral_code', $service->encodeReferralCode((int) $affiliate->id));

        $storeProduct = (object) [
            'is_affiliate_enabled' => true,
            'affiliate_expire_date' => now()->subDay()->toDateString(),
        ];

        $this->assertNull($service->referralIdForStoreProduct($request, $buyer, $storeProduct));
    }

    public function test_build_landing_url_for_user_returns_null_when_user_is_not_eligible_affiliate(): void
    {
        $user = User::factory()->create(['role' => 'consumer']);
        $service = $this->makeService();

        $this->assertNull($service->buildLandingUrlForUser($user));
    }

    private function makeService(?int $eligibleAffiliateId = null): AffiliateReferralService
    {
        $roleAccess = $this->createMock(RoleAccessService::class);
        $roleAccess->method('canAccessAffiliate')
            ->willReturnCallback(static function (User $user) use ($eligibleAffiliateId): bool {
                return $eligibleAffiliateId !== null && (int) $user->id === $eligibleAffiliateId;
            });

        return new AffiliateReferralService($roleAccess);
    }

    private function makeRequest(string $uri): Request
    {
        $request = Request::create($uri, 'GET');
        $session = app('session.store');
        $session->start();
        $request->setLaravelSession($session);

        return $request;
    }
}
