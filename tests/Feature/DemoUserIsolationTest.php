<?php

namespace Tests\Feature;

use App\Support\DemoUserProvisioner;
use Database\Seeders\AutomationLoadUsersSeeder;
use Database\Seeders\UsersSeeder;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoUserIsolationTest extends TestCase
{
    public static function demoWriters(): array
    {
        return [
            'bootstrap users' => [UsersSeeder::class, 'run'],
            'simulation users' => [AutomationLoadUsersSeeder::class, 'run'],
            'login provisioner' => [DemoUserProvisioner::class, 'ensureUsers'],
        ];
    }

    #[DataProvider('demoWriters')]
    public function test_demo_accounts_are_blocked_in_production(string $class, string $method): void
    {
        $this->app->instance('env', 'production');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Demo users may only');
        $this->app->make($class)->$method();
    }
}
