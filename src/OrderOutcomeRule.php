<?php

/**
 * Copyright since 2026 Qasimha
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0 (AFL-3.0)
 * that is bundled with this module in the file LICENSE.
 *
 * @author    Qasimha
 * @copyright Since 2026 Qasimha
 * @license   AFL-3.0
 */

declare(strict_types=1);

namespace Qasimha\PrestaShop;

use Qasimha\Exception\ValidationException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;
use Qasimha\Money;

/**
 * The one rule that marks a store order as paid: the Qasimha order is Confirmed, carries the same
 * reference and the same total, to the halala.
 */
final class OrderOutcomeRule
{
    private function __construct()
    {
    }

    public static function isPaid(Order $apiOrder, string $expectedReference, float|int|string $expectedTotal): bool
    {
        if ($apiOrder->status !== OrderStatus::CONFIRMED) {
            return false;
        }
        if ($expectedReference === '' || $apiOrder->orderReferenceId !== $expectedReference) {
            return false;
        }
        if ($apiOrder->totalAmount === null) {
            return false;
        }
        try {
            return Money::halalas($apiOrder->totalAmount) === Money::halalas(self::twoDecimals($expectedTotal));
        } catch (ValidationException) {
            return false;
        }
    }

    public static function isOpen(Order $apiOrder): bool
    {
        return $apiOrder->status === OrderStatus::AWAITING_CHECKOUT;
    }

    public static function twoDecimals(float|int|string $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
