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

use Closure;

/**
 * Translation and money formatting supplied by the platform, so the core classes write order
 * notes without depending on it.
 */
final class Texts
{
    /**
     * @param Closure(string, array<string, string>): string $translate
     * @param Closure(float): string $formatMoney
     */
    public function __construct(private readonly Closure $translate, private readonly Closure $formatMoney)
    {
    }

    /** @param array<string, string> $parameters */
    public function trans(string $id, array $parameters = []): string
    {
        return ($this->translate)($id, $parameters);
    }

    public function money(float $amount): string
    {
        return ($this->formatMoney)($amount);
    }

    public static function plain(): self
    {
        return new self(
            static fn (string $id, array $parameters): string => strtr($id, $parameters),
            static fn (float $amount): string => number_format($amount, 2, '.', '')
        );
    }
}
