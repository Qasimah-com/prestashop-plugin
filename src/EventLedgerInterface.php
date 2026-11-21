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
 * Remembers handled webhook event ids so a redelivery is acknowledged without being applied twice.
 */
interface EventLedgerInterface
{
    public function seen(string $eventId): bool;

    public function remember(string $eventId): void;
}
