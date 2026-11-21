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

use Qasimha\Model\Order;

/**
 * What the core needs from the store: find the order this module created, and move it.
 */
interface OrderStoreInterface
{
    public function findByOrderId(int $idOrder): ?OrderRecord;

    public function findByQasimhaOrderId(string $qasimhaOrderId): ?OrderRecord;

    public function findByReference(string $reference): ?OrderRecord;

    /** Marks the store order paid once; false when it already was. */
    public function markPaid(OrderRecord $record, Order $apiOrder, string $via): bool;

    /** Cancels the store order with a private note; false when it already was cancelled. */
    public function cancel(OrderRecord $record, string $status, string $note): bool;

    public function markRefunded(OrderRecord $record, string $note): bool;

    public function markFulfilled(OrderRecord $record): void;

    public function setStatus(OrderRecord $record, string $status): void;

    public function addNote(OrderRecord $record, string $note): void;
}
