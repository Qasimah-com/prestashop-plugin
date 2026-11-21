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

/**
 * The on-site instalment widget: the amount attribute is the displayed price, strictly formatted;
 * the widget fetches the plans and renders the riyal symbol itself.
 */
final class Widget
{
    public const TYPE_SUMMARY = 'summary';
    public const TYPE_CARD_SNIPPET = 'card-snippet';

    private function __construct()
    {
    }

    /** The amount attribute for a displayed price, or null when nothing should render. */
    public static function amount(mixed $value): ?string
    {
        if (!is_numeric($value)) {
            return null;
        }
        $amount = (float) $value;
        if ($amount <= 0 || $amount >= 1000000000) {
            return null;
        }

        return number_format($amount, 2, '.', '');
    }

    /** @return array{publicKey: string, lang: string, country: string} */
    public static function config(string $publishableKey, string $language): array
    {
        return ['publicKey' => $publishableKey, 'lang' => $language, 'country' => 'SA'];
    }
}
