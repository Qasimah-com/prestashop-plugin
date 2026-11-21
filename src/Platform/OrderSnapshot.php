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

use Address;
use Configuration;
use Country;
use Currency;
use Customer;
use Order;
use State;

/**
 * Reads the validated PrestaShop order(s) into the plain snapshot the session request builder
 * consumes: VAT-inclusive lines, totals, consumer and addresses.
 */
final class OrderSnapshot
{
    private function __construct()
    {
    }

    /**
     * @param list<Order> $orders the orders sharing one reference
     * @param array{success: string, failure: string, cancel: string} $urls
     * @return array<string, mixed>
     */
    public static function fromOrders(array $orders, array $urls): array
    {
        $first = $orders[0];
        $lines = [];
        $total = 0.0;
        $shipping = 0.0;
        $discount = 0.0;
        $wrapping = 0.0;
        foreach ($orders as $order) {
            foreach ($order->getProducts() as $row) {
                $attribute = (int) ($row['product_attribute_id'] ?? 0);
                $lines[] = [
                    'reference' => (string) $row['product_id'] . ($attribute > 0 ? '-' . $attribute : ''),
                    'name' => (string) ($row['product_name'] ?? ''),
                    'sku' => (string) ($row['product_reference'] ?? ''),
                    'quantity' => (int) ($row['product_quantity'] ?? 1),
                    'total' => (float) ($row['total_price_tax_incl'] ?? 0),
                    'tax' => (float) ($row['total_price_tax_incl'] ?? 0) - (float) ($row['total_price_tax_excl'] ?? 0),
                    'digital' => !empty($row['is_virtual']),
                    'imageUrl' => null,
                ];
            }
            $total += (float) $order->total_paid_tax_incl;
            $shipping += (float) $order->total_shipping_tax_incl;
            $discount += (float) $order->total_discounts_tax_incl;
            $wrapping += (float) $order->total_wrapping_tax_incl;
        }

        $customer = new Customer((int) $first->id_customer);
        $delivery = new Address((int) $first->id_address_delivery);
        $invoice = new Address((int) $first->id_address_invoice);
        $currency = new Currency((int) $first->id_currency);
        $phone = self::phone($delivery) ?? self::phone($invoice) ?? '';

        return [
            'reference' => (string) $first->reference,
            'currency' => (string) $currency->iso_code,
            'total' => $total,
            'shipping' => $shipping,
            'discount' => $discount,
            'wrapping' => $wrapping,
            'lines' => $lines,
            'consumer' => [
                'firstName' => (string) $customer->firstname,
                'lastName' => (string) $customer->lastname,
                'phone' => $phone,
                'email' => (string) $customer->email,
            ],
            'shippingAddress' => self::address($delivery),
            'billingAddress' => self::address($invoice),
            'description' => (string) Configuration::get('PS_SHOP_NAME') . ' - ' . (string) $first->reference,
            'customer' => ['orderCount' => (int) Order::getCustomerNbOrders((int) $first->id_customer)],
            'urls' => $urls,
        ];
    }

    /** @return array<string, string> */
    private static function address(Address $address): array
    {
        $state = (int) $address->id_state > 0 ? (string) State::getNameById((int) $address->id_state) : '';

        return [
            'firstName' => (string) $address->firstname,
            'lastName' => (string) $address->lastname,
            'line1' => (string) $address->address1,
            'line2' => (string) $address->address2,
            'city' => (string) $address->city,
            'region' => $state,
            'postalCode' => (string) $address->postcode,
            'country' => (string) Country::getIsoById((int) $address->id_country),
            'phone' => self::phone($address) ?? '',
        ];
    }

    private static function phone(Address $address): ?string
    {
        foreach ([(string) $address->phone_mobile, (string) $address->phone] as $phone) {
            if (trim($phone) !== '') {
                return trim($phone);
            }
        }

        return null;
    }
}
