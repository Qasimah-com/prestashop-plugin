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
 * Structured log lines handed to a sink (the platform log). Errors and warnings always pass;
 * info and debug only with the debug setting on. Anything shaped like a key is redacted.
 */
final class Logger
{
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public const INFO = 'info';
    public const DEBUG = 'debug';

    private const ALWAYS = [self::ERROR, self::WARNING];
    private const SECRET_PATTERN = '/(?:sk|pk)_(?:test|live)_[A-Za-z0-9]+|whsec_[A-Za-z0-9_]+/';

    /** @param Closure(string, string, array<string, mixed>): void $sink */
    public function __construct(private readonly bool $debug, private readonly Closure $sink)
    {
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->log(self::ERROR, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->log(self::WARNING, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->log(self::INFO, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void
    {
        $this->log(self::DEBUG, $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        if (!$this->debug && !in_array($level, self::ALWAYS, true)) {
            return;
        }
        ($this->sink)($level, (string) self::redact($message), (array) self::redact($context));
    }

    /** The callback handed to the SDK; its fields are method, path, status, requestId and code only. */
    public function sdkCallback(): Closure
    {
        return function (string $level, string $message, array $fields): void {
            $this->log($level === 'warn' ? self::WARNING : $level, '[sdk] ' . $message, $fields);
        };
    }

    public static function redact(mixed $value): mixed
    {
        if (is_string($value)) {
            return preg_replace(self::SECRET_PATTERN, '[redacted]', $value);
        }
        if (is_array($value)) {
            return array_map(self::redact(...), $value);
        }

        return $value;
    }
}
