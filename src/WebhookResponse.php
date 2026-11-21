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
 * The HTTP status and JSON body the webhook route answers with.
 */
final class WebhookResponse
{
    /** @param array<string, mixed> $body */
    public function __construct(public readonly int $status, public readonly array $body)
    {
    }

    /** @param array<string, mixed> $extra */
    public static function ok(bool $applied, array $extra = []): self
    {
        return new self(200, ['received' => true, 'applied' => $applied] + $extra);
    }

    public static function badRequest(string $error): self
    {
        return new self(400, ['received' => false, 'error' => $error]);
    }

    public static function unauthorized(string $error): self
    {
        return new self(401, ['received' => false, 'error' => $error]);
    }

    public static function retryLater(string $error): self
    {
        return new self(503, ['received' => false, 'error' => $error]);
    }

    public function json(): string
    {
        return (string) json_encode($this->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
