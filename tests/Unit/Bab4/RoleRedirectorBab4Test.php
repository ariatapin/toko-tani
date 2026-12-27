<?php

namespace Tests\Unit\Bab4;

use App\Models\User;
use App\Services\RoleAccessService;
use App\Support\RoleRedirector;
use Tests\TestCase;

class RoleRedirectorBab4Test extends TestCase
{
    public function test_path_for_guest_falls_back_to_generic_dashboard(): void
    {
        $roleAccess = $this->createMock(RoleAccessService::class);
        $roleAccess->expects($this->never())->method('canAccessAffiliate');
        $roleAccess->expects($this->never())->method('canAccessSeller');

        $redirector = new RoleRedirector($roleAccess);

        $this->assertSame('/dashboard', $redirector->pathFor(null));
    }

    public function test_affiliate_dashboard_takes_priority_over_seller_dashboard_when_both_gates_return_true(): void
    {
        $user = new User(['role' => 'consumer']);
        $roleAccess = $this->createMock(RoleAccessService::class);
        $roleAccess->method('canAccessAffiliate')->willReturn(true);
        $roleAccess->expects($this->never())->method('canAccessSeller');

        $redirector = new RoleRedirector($roleAccess);

        $this->assertSame('/affiliate/dashboard', $redirector->pathFor($user));
        $this->assertSame('/', $redirector->postLoginPathFor($user));
    }

    public function test_post_login_redirect_keeps_admin_and_mitra_on_their_dashboard_routes(): void
    {
        $roleAccess = $this->createMock(RoleAccessService::class);
        $roleAccess->method('canAccessAffiliate')->willReturn(false);
        $roleAccess->method('canAccessSeller')->willReturn(false);
        $redirector = new RoleRedirector($roleAccess);

        $this->assertSame('/admin/dashboard', $redirector->postLoginPathFor(new User(['role' => 'admin'])));
        $this->assertSame('/mitra/dashboard', $redirector->postLoginPathFor(new User(['role' => 'mitra'])));
    }
}
