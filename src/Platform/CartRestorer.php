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

namespace Qasimha\PrestaShop\Platform;

use Cart;
use Context;
use Order;
use Qasimha\PrestaShop\OrderRecord;
use Validate;

/**
 * Gives the shopper their basket back after an order this module created did not get paid.
 */
final class CartRestorer
{
    private function __construct()
    {
    }

    public static function restore(OrderRecord $record, Context $context): bool
    {
        $order = new Order($record->idOrder);
        $customer = $context->customer;
        if (
            !Validate::isLoadedObject($order)
            || $customer === null
            || (int) $customer->id <= 0
            || (int) $customer->id !== (int) $order->id_customer
        ) {
            return false;
        }
        $cart = new Cart($record->idCart);
        if (!Validate::isLoadedObject($cart)) {
            return false;
        }
        $duplication = $cart->duplicate();
        if (!is_array($duplication) || empty($duplication['success']) || !($duplication['cart'] instanceof Cart)) {
            return false;
        }
        $context->cookie->id_cart = (int) $duplication['cart']->id;
        $context->cart = $duplication['cart'];
        $context->cookie->write();

        return true;
    }
}
