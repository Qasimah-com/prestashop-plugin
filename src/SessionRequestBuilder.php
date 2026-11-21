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
use Qasimha\Money;

/**
 * Turns a store order snapshot into the CreateSessionRequest array, keeping both basket identities
 * exact to the halala.
 *
 * Lines carry VAT-inclusive prices, as PrestaShop displays them. unitPrice is the line total divided
 * by the quantity, rounded up to the halala; the rounding residual goes into the line's
 * discountAmount so quantity × unitPrice − discountAmount equals the line total. The order-level
 * taxAmount is normally zero (VAT is inside the lines; each line's taxAmount reports its share).
 * PrestaShop rounds per line, so the difference between the order total and
 * Σ lines + shipping − discounts is absorbed: a positive residual becomes taxAmount, a negative one
 * is added to discountAmount. The identity therefore always holds for the amount the shopper pays.
 */
final class SessionRequestBuilder
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     * @throws ValidationException when the snapshot has no lines or a negative line
     */
    public static function build(array $snapshot): array
    {
        $lines = $snapshot['lines'] ?? null;
        if (!is_array($lines) || $lines === []) {
            throw ValidationException::forField('Items', 'the order has no purchasable lines');
        }

        $items = [];
        $sum = 0;
        $digitalOnly = true;
        $index = 0;
        foreach ($lines as $line) {
            $line = is_array($line) ? $line : [];
            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            $total = self::halalas($line['total'] ?? 0);
            if ($total < 0) {
                throw ValidationException::forField(sprintf('Items[%d].TotalAmount', $index), 'must not be negative');
            }
            $unit = intdiv($total + $quantity - 1, $quantity);
            $digital = (bool) ($line['digital'] ?? false);
            $digitalOnly = $digitalOnly && $digital;
            $reference = self::text($line['reference'] ?? '', 255);

            $items[] = [
                'referenceId' => $reference === '' ? 'line-' . $index : $reference,
                'name' => self::text($line['name'] ?? '', 500),
                'type' => $digital ? 'digital' : 'physical',
                'sku' => self::optional($line['sku'] ?? null, 255),
                'quantity' => $quantity,
                'unitPrice' => Money::toAmount($unit),
                'totalAmount' => Money::toAmount($total),
                'taxAmount' => Money::toAmount(max(0, self::halalas($line['tax'] ?? 0))),
                'discountAmount' => Money::toAmount($unit * $quantity - $total),
                'imageUrl' => self::optional($line['imageUrl'] ?? null, 2048),
            ];
            $sum += $total;
            $index++;
        }

        $wrapping = self::halalas($snapshot['wrapping'] ?? 0);
        if ($wrapping > 0) {
            $items[] = [
                'referenceId' => 'gift-wrapping',
                'name' => self::text($snapshot['wrappingLabel'] ?? 'Gift wrapping', 500),
                'type' => 'digital',
                'sku' => null,
                'quantity' => 1,
                'unitPrice' => Money::toAmount($wrapping),
                'totalAmount' => Money::toAmount($wrapping),
                'taxAmount' => 0.0,
                'discountAmount' => 0.0,
                'imageUrl' => null,
            ];
            $sum += $wrapping;
        }

        $total = self::halalas($snapshot['total'] ?? 0);
        $shipping = max(0, self::halalas($snapshot['shipping'] ?? 0));
        $discount = max(0, self::halalas($snapshot['discount'] ?? 0));
        $residual = $total - $sum - $shipping + $discount;
        $tax = 0;
        if ($residual >= 0) {
            $tax = $residual;
        } else {
            $discount += -$residual;
        }

        $billing = self::address($snapshot['billingAddress'] ?? null);
        $customer = is_array($snapshot['customer'] ?? null) ? $snapshot['customer'] : [];

        $request = [
            'orderReferenceId' => self::text($snapshot['reference'] ?? '', 255),
            'totalAmount' => Money::toAmount($total),
            'taxAmount' => Money::toAmount($tax),
            'shippingAmount' => Money::toAmount($shipping),
            'discountAmount' => Money::toAmount($discount),
            'currencyCode' => self::text($snapshot['currency'] ?? 'SAR', 3),
            'countryCode' => 'SA',
            'description' => self::optional($snapshot['description'] ?? null, 1000),
            'items' => $items,
            'consumer' => self::consumer(is_array($snapshot['consumer'] ?? null) ? $snapshot['consumer'] : []),
            'shippingAddress' => self::address($snapshot['shippingAddress'] ?? null) ?? $billing ?? [],
            'billingAddress' => $billing,
            'riskAssessment' => self::risk($customer, $digitalOnly),
        ];
        $urls = $snapshot['urls'] ?? null;
        if (is_array($urls) && $urls !== []) {
            $request['merchantUrl'] = $urls;
        }

        return $request;
    }

    /** Whole halalas after rounding the store amount to two decimals. */
    public static function halalas(mixed $value): int
    {
        return Money::halalas(OrderOutcomeRule::twoDecimals(is_numeric($value) ? (float) $value : 0.0));
    }

    /** A Saudi mobile number towards E.164; other numbers are passed through. */
    public static function phone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '05')) {
            return '+966' . substr($digits, 1);
        }
        if (strlen($digits) === 9 && str_starts_with($digits, '5')) {
            return '+966' . $digits;
        }

        return '+' . $digits;
    }

    /**
     * @param array<string, mixed> $consumer
     * @return array<string, mixed>
     */
    private static function consumer(array $consumer): array
    {
        return [
            'firstName' => self::text($consumer['firstName'] ?? '', 100),
            'lastName' => self::text($consumer['lastName'] ?? '', 100),
            'phoneNumber' => self::phone(self::text($consumer['phone'] ?? '', 40)),
            'email' => self::optional($consumer['email'] ?? null, 255),
            'nationalId' => null,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function address(mixed $address): ?array
    {
        if (!is_array($address) || $address === []) {
            return null;
        }
        $phone = self::phone(self::text($address['phone'] ?? '', 40));
        $country = strtoupper(self::text($address['country'] ?? '', 2));

        return [
            'firstName' => self::text($address['firstName'] ?? '', 100),
            'lastName' => self::text($address['lastName'] ?? '', 100),
            'line1' => self::text($address['line1'] ?? '', 255),
            'line2' => self::optional($address['line2'] ?? null, 255),
            'city' => self::text($address['city'] ?? '', 100),
            'region' => self::optional($address['region'] ?? null, 100),
            'postalCode' => self::optional($address['postalCode'] ?? null, 20),
            'countryCode' => $country === '' ? 'SA' : $country,
            'phoneNumber' => $phone === '' ? null : $phone,
        ];
    }

    /**
     * @param array<string, mixed> $customer
     * @return array<string, mixed>
     */
    private static function risk(array $customer, bool $digitalOnly): array
    {
        $risk = ['orderIsDigital' => $digitalOnly];
        if (isset($customer['orderCount']) && is_numeric($customer['orderCount'])) {
            $count = (int) $customer['orderCount'];
            $risk['isExistingCustomer'] = $count > 0;
            $risk['totalOrderCount'] = $count;
        }

        return $risk;
    }

    private static function text(mixed $value, int $length): string
    {
        $text = trim(is_scalar($value) ? (string) $value : '');

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) : $text;
    }

    private static function optional(mixed $value, int $length): ?string
    {
        $text = self::text($value, $length);

        return $text === '' ? null : $text;
    }
}
