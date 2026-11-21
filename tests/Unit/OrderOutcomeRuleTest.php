<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\Model\Order;
use Qasimha\PrestaShop\OrderOutcomeRule;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;

final class OrderOutcomeRuleTest extends ModuleTestCase
{
    /** @param array<string, mixed> $overrides */
    private static function model(array $overrides = []): Order
    {
        return Order::fromArray(self::apiOrder($overrides));
    }

    public function testConfirmedWithMatchingReferenceAndTotalIsPaid(): void
    {
        self::assertTrue(OrderOutcomeRule::isPaid(self::model(), 'ORDER-1', '1200.00'));
        self::assertTrue(OrderOutcomeRule::isPaid(self::model(), 'ORDER-1', 1200.0));
        self::assertTrue(OrderOutcomeRule::isPaid(self::model(['totalAmount' => 1200.0000]), 'ORDER-1', '1200.000'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function notPaid(): iterable
    {
        yield 'awaiting checkout' => [['status' => 'AwaitingCheckout'], 'ORDER-1', '1200.00'];
        yield 'declined' => [['status' => 'Declined'], 'ORDER-1', '1200.00'];
        yield 'fulfilled already' => [['status' => 'FullyFulfilled'], 'ORDER-1', '1200.00'];
        yield 'no status' => [['status' => null], 'ORDER-1', '1200.00'];
        yield 'reference differs' => [[], 'ORDER-2', '1200.00'];
        yield 'reference empty' => [[], '', '1200.00'];
        yield 'reference case differs' => [['orderReferenceId' => 'order-1'], 'ORDER-1', '1200.00'];
        yield 'one halala short' => [[], 'ORDER-1', '1199.99'];
        yield 'one halala over' => [['totalAmount' => 1200.01], 'ORDER-1', '1200.00'];
        yield 'no total' => [['totalAmount' => null], 'ORDER-1', '1200.00'];
    }

    /**
     * @dataProvider notPaid
     * @param array<string, mixed> $overrides
     */
    public function testAnythingElseIsNotPaid(array $overrides, string $reference, string $total): void
    {
        self::assertFalse(OrderOutcomeRule::isPaid(self::model($overrides), $reference, $total));
    }

    public function testIntegerStatusesFromTheApiAreNormalised(): void
    {
        self::assertTrue(OrderOutcomeRule::isPaid(self::model(['status' => 5]), 'ORDER-1', '1200.00'));
        self::assertFalse(OrderOutcomeRule::isPaid(self::model(['status' => 12]), 'ORDER-1', '1200.00'));
        self::assertTrue(OrderOutcomeRule::isOpen(self::model(['status' => 12])));
        self::assertFalse(OrderOutcomeRule::isOpen(self::model()));
    }

    public function testStoreTotalsWithMoreThanTwoDecimalsAreRoundedFirst(): void
    {
        self::assertTrue(OrderOutcomeRule::isPaid(self::model(), 'ORDER-1', '1199.999'));
        self::assertSame('1298.35', OrderOutcomeRule::twoDecimals(1298.3499));
        self::assertSame('0.00', OrderOutcomeRule::twoDecimals(''));
    }
}
