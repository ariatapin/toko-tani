<?php

namespace Tests\Unit\Bab4;

use App\Models\User;
use App\Services\Location\LocationResolver;
use App\Services\Recommendation\RuleBasedRecommendationService;
use App\Services\RoleAccessService;
use App\Services\Weather\WeatherAlertEngine;
use App\Services\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RuleBasedRecommendationServiceBab4Test extends TestCase
{
    use RefreshDatabase;

    public function test_sync_for_user_returns_empty_when_recommendation_feature_is_disabled(): void
    {
        config()->set('recommendation.enabled', false);
        $service = $this->makeService();
        $user = User::factory()->create(['role' => 'consumer']);

        $this->assertSame([], $service->syncForUser($user));
    }

    public function test_sync_for_user_returns_empty_for_unsupported_role_without_touching_recommendation_builders(): void
    {
        config()->set('recommendation.enabled', true);
        $service = $this->makeService(false);
        $user = User::factory()->create(['role' => 'admin']);

        $this->assertSame([], $service->syncForUser($user));
    }

    public function test_sync_for_roles_returns_zero_when_requested_roles_are_not_supported(): void
    {
        config()->set('recommendation.enabled', true);
        $service = $this->makeService();

        $this->assertSame([
            'processed' => 0,
            'dispatched' => 0,
        ], $service->syncForRoles(['admin', 'guest'], 50));
    }

    private function makeService(bool $sellerAccess = false): RuleBasedRecommendationService
    {
        $locationResolver = $this->createMock(LocationResolver::class);
        $roleAccess = $this->createMock(RoleAccessService::class);
        $weatherService = $this->createMock(WeatherService::class);
        $weatherAlertEngine = $this->createMock(WeatherAlertEngine::class);

        $roleAccess->method('canAccessSeller')->willReturn($sellerAccess);

        return new RuleBasedRecommendationService(
            $locationResolver,
            $roleAccess,
            $weatherService,
            $weatherAlertEngine
        );
    }
}
