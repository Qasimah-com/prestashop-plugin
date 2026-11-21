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
 * The three merchant return URLs, each carrying the store order id, its one-time token and the
 * outcome the hosted checkout is reporting. The platform supplies the link factory.
 */
final class ReturnUrlBuilder
{
    public const PARAM_ORDER = 'qasimha_order';
    public const PARAM_TOKEN = 'qasimha_token';
    public const PARAM_OUTCOME = 'qasimha_outcome';

    public const OUTCOME_SUCCESS = 'success';
    public const OUTCOME_FAILURE = 'failure';
    public const OUTCOME_CANCEL = 'cancel';
    public const OUTCOMES = [self::OUTCOME_SUCCESS, self::OUTCOME_FAILURE, self::OUTCOME_CANCEL];

    public const CONTROLLER_RETURN = 'return';
    public const CONTROLLER_CANCEL = 'cancel';

    /** @param Closure(string, array<string, string|int>): string $link controller name + params → absolute URL */
    public function __construct(private readonly Closure $link)
    {
    }

    /** @return array{success: string, failure: string, cancel: string} */
    public function urls(int $idOrder, string $token): array
    {
        return [
            self::OUTCOME_SUCCESS => $this->url(self::CONTROLLER_RETURN, $idOrder, $token, self::OUTCOME_SUCCESS),
            self::OUTCOME_FAILURE => $this->url(self::CONTROLLER_RETURN, $idOrder, $token, self::OUTCOME_FAILURE),
            self::OUTCOME_CANCEL => $this->url(self::CONTROLLER_CANCEL, $idOrder, $token, self::OUTCOME_CANCEL),
        ];
    }

    public function url(string $controller, int $idOrder, string $token, string $outcome): string
    {
        return ($this->link)($controller, [
            self::PARAM_ORDER => $idOrder,
            self::PARAM_TOKEN => $token,
            self::PARAM_OUTCOME => $outcome,
        ]);
    }

    public static function token(): string
    {
        return bin2hex(random_bytes(16));
    }
}
