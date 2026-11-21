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
 * The module's own parameters on a return, read from the query and nothing else.
 */
final class ReturnParams
{
    private const TOKEN_PATTERN = '/^[a-f0-9]{32}$/';

    public function __construct(
        public readonly int $idOrder,
        public readonly string $token,
        public readonly string $outcome,
    ) {
    }

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query): ?self
    {
        $idOrder = $query[ReturnUrlBuilder::PARAM_ORDER] ?? null;
        $token = $query[ReturnUrlBuilder::PARAM_TOKEN] ?? null;
        $outcome = $query[ReturnUrlBuilder::PARAM_OUTCOME] ?? null;

        if (!is_scalar($idOrder) || preg_match('/^\d{1,10}$/', (string) $idOrder) !== 1 || (int) $idOrder < 1) {
            return null;
        }
        if (!is_string($token) || preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return null;
        }
        if (!is_string($outcome) || !in_array($outcome, ReturnUrlBuilder::OUTCOMES, true)) {
            return null;
        }

        return new self((int) $idOrder, $token, $outcome);
    }

    public function matches(string $storedToken): bool
    {
        return $storedToken !== '' && hash_equals($storedToken, $this->token);
    }

    public function isCancel(): bool
    {
        return $this->outcome === ReturnUrlBuilder::OUTCOME_CANCEL;
    }
}
