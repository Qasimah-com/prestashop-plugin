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
 * One row of qasimha_order plus the store order total it must match.
 */
final class OrderRecord
{
    public const STATUS_AWAITING = 'awaiting';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_REFUNDED = 'refunded';
    public const STATUS_ERROR = 'error';

    public function __construct(
        public readonly int $idOrder,
        public readonly int $idCart,
        public readonly string $qasimhaOrderId,
        public readonly string $reference,
        public readonly string $token,
        public readonly string $environment,
        public readonly string $status,
        public readonly bool $fulfilled,
        public readonly float $total,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_AWAITING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /** @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        return new self(
            $changes['idOrder'] ?? $this->idOrder,
            $changes['idCart'] ?? $this->idCart,
            $changes['qasimhaOrderId'] ?? $this->qasimhaOrderId,
            $changes['reference'] ?? $this->reference,
            $changes['token'] ?? $this->token,
            $changes['environment'] ?? $this->environment,
            $changes['status'] ?? $this->status,
            $changes['fulfilled'] ?? $this->fulfilled,
            $changes['total'] ?? $this->total,
        );
    }
}
