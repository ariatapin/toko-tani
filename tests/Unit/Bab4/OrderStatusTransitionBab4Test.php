<?php

namespace Tests\Unit\Bab4;

use App\Support\OrderStatusTransition;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderStatusTransitionBab4Test extends TestCase
{
    public function test_allowed_targets_match_the_actual_transition_matrix(): void
    {
        $transition = new OrderStatusTransition();

        $this->assertSame(['paid', 'cancelled'], $transition->allowedTargets('pending_payment'));
        $this->assertSame(['packed'], $transition->allowedTargets('paid'));
        $this->assertSame(['shipped', 'cancelled'], $transition->allowedTargets('packed'));
        $this->assertSame(['completed'], $transition->allowedTargets('shipped'));
        $this->assertSame([], $transition->allowedTargets('completed'));
        $this->assertSame([], $transition->allowedTargets('cancelled'));
    }

    public function test_assert_transition_uses_specific_message_for_cancelled_target(): void
    {
        $transition = new OrderStatusTransition();

        try {
            $transition->assertTransition('paid', 'cancelled');
            $this->fail('Expected validation exception was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'order_status' => ['Order hanya dapat dibatalkan saat masih menunggu pembayaran/konfirmasi atau masih dikemas.'],
            ], $exception->errors());
        }
    }
}
