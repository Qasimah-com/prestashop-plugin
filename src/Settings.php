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
 * The module configuration as a value object. Secrets are stored encrypted and decrypted on read.
 */
final class Settings
{
    public const ENV_SANDBOX = 'sandbox';
    public const ENV_PRODUCTION = 'production';
    public const CURRENCY = 'SAR';

    public const ENABLED = 'QASIMHA_ENABLED';
    public const ENVIRONMENT = 'QASIMHA_ENVIRONMENT';
    public const SANDBOX_KEY = 'QASIMHA_SANDBOX_KEY';
    public const PRODUCTION_KEY = 'QASIMHA_PRODUCTION_KEY';
    public const PUBLISHABLE_KEY = 'QASIMHA_PUBLISHABLE_KEY';
    public const SANDBOX_WEBHOOK_SECRET = 'QASIMHA_SANDBOX_WEBHOOK_SECRET';
    public const PRODUCTION_WEBHOOK_SECRET = 'QASIMHA_PRODUCTION_WEBHOOK_SECRET';
    public const SANDBOX_WEBHOOK_ID = 'QASIMHA_SANDBOX_WEBHOOK_ID';
    public const PRODUCTION_WEBHOOK_ID = 'QASIMHA_PRODUCTION_WEBHOOK_ID';
    public const MIN_AMOUNT = 'QASIMHA_MIN_AMOUNT';
    public const MAX_AMOUNT = 'QASIMHA_MAX_AMOUNT';
    public const WIDGET_PRODUCT = 'QASIMHA_WIDGET_PRODUCT';
    public const WIDGET_CART = 'QASIMHA_WIDGET_CART';
    public const DEBUG = 'QASIMHA_DEBUG';
    public const ORDER_STATE_AWAITING = 'QASIMHA_OS_AWAITING';

    public const KEYS = [
        self::ENABLED,
        self::ENVIRONMENT,
        self::SANDBOX_KEY,
        self::PRODUCTION_KEY,
        self::PUBLISHABLE_KEY,
        self::SANDBOX_WEBHOOK_SECRET,
        self::PRODUCTION_WEBHOOK_SECRET,
        self::SANDBOX_WEBHOOK_ID,
        self::PRODUCTION_WEBHOOK_ID,
        self::MIN_AMOUNT,
        self::MAX_AMOUNT,
        self::WIDGET_PRODUCT,
        self::WIDGET_CART,
        self::DEBUG,
        self::ORDER_STATE_AWAITING,
    ];

    public const SECRET_KEYS = [
        self::SANDBOX_KEY,
        self::PRODUCTION_KEY,
        self::SANDBOX_WEBHOOK_SECRET,
        self::PRODUCTION_WEBHOOK_SECRET,
    ];

    public const SECRET_KEY_PATTERN = '/^sk_(test|live)_[A-Za-z0-9]+$/';
    public const PUBLISHABLE_KEY_PATTERN = '/^pk_(test|live)_[A-Za-z0-9]+$/';
    public const WEBHOOK_SECRET_PATTERN = '/^whsec_[A-Za-z0-9_]+$/';

    /** @param array<string, mixed> $values Configuration values keyed by name, secrets as stored */
    public function __construct(private readonly array $values, private readonly SecretStore $secrets)
    {
    }

    public function isEnabled(): bool
    {
        return $this->bool(self::ENABLED);
    }

    public function environment(): string
    {
        return $this->string(self::ENVIRONMENT) === self::ENV_PRODUCTION ? self::ENV_PRODUCTION : self::ENV_SANDBOX;
    }

    public function otherEnvironment(): string
    {
        return $this->environment() === self::ENV_PRODUCTION ? self::ENV_SANDBOX : self::ENV_PRODUCTION;
    }

    public static function environmentForKey(string $key): string
    {
        return preg_match('/^(?:sk|pk)_live_/', $key) === 1 ? self::ENV_PRODUCTION : self::ENV_SANDBOX;
    }

    public static function language(string $isoCode): string
    {
        return strtolower(substr($isoCode, 0, 2)) === 'ar' ? 'ar' : 'en';
    }

    public function secretKey(?string $environment = null): ?string
    {
        return $this->secret(self::secretKeyName($environment ?? $this->environment()));
    }

    public function secretKeyStored(?string $environment = null): bool
    {
        return $this->string(self::secretKeyName($environment ?? $this->environment())) !== null;
    }

    public function secretKeyUnreadable(?string $environment = null): bool
    {
        return $this->secretKeyStored($environment) && $this->secretKey($environment) === null;
    }

    public function publishableKey(): ?string
    {
        $key = $this->string(self::PUBLISHABLE_KEY);

        return $key !== null && preg_match(self::PUBLISHABLE_KEY_PATTERN, $key) === 1 ? $key : null;
    }

    public function publishableKeyMismatch(): bool
    {
        $key = $this->publishableKey();

        return $key !== null && self::environmentForKey($key) !== $this->environment();
    }

    public function webhookSecret(?string $environment = null): ?string
    {
        return $this->secret(self::webhookSecretName($environment ?? $this->environment()));
    }

    public function webhookEndpointId(?string $environment = null): ?string
    {
        return $this->string(self::webhookEndpointName($environment ?? $this->environment()));
    }

    public function minAmount(): ?float
    {
        return $this->amount(self::MIN_AMOUNT);
    }

    public function maxAmount(): ?float
    {
        return $this->amount(self::MAX_AMOUNT);
    }

    public function amountAllowed(float $amount): bool
    {
        if ($amount <= 0) {
            return false;
        }
        $min = $this->minAmount();
        $max = $this->maxAmount();

        return ($min === null || $amount >= $min) && ($max === null || $amount <= $max);
    }

    public function showWidgetOnProduct(): bool
    {
        return $this->bool(self::WIDGET_PRODUCT);
    }

    public function showWidgetOnCart(): bool
    {
        return $this->bool(self::WIDGET_CART);
    }

    public function debug(): bool
    {
        return $this->bool(self::DEBUG);
    }

    public function isReady(): bool
    {
        return $this->isEnabled() && $this->secretKey() !== null;
    }

    public function awaitingOrderStateId(): int
    {
        return (int) ($this->values[self::ORDER_STATE_AWAITING] ?? 0);
    }

    public static function secretKeyName(string $environment): string
    {
        return $environment === self::ENV_PRODUCTION ? self::PRODUCTION_KEY : self::SANDBOX_KEY;
    }

    public static function webhookSecretName(string $environment): string
    {
        return $environment === self::ENV_PRODUCTION ? self::PRODUCTION_WEBHOOK_SECRET : self::SANDBOX_WEBHOOK_SECRET;
    }

    public static function webhookEndpointName(string $environment): string
    {
        return $environment === self::ENV_PRODUCTION ? self::PRODUCTION_WEBHOOK_ID : self::SANDBOX_WEBHOOK_ID;
    }

    private function secret(string $name): ?string
    {
        $stored = $this->string($name);
        if ($stored === null) {
            return null;
        }
        $plain = $this->secrets->decrypt($stored);

        return $plain === null || $plain === '' ? null : $plain;
    }

    private function amount(string $name): ?float
    {
        $value = $this->string($name);
        if ($value === null || !is_numeric($value)) {
            return null;
        }
        $amount = (float) $value;

        return $amount > 0 ? $amount : null;
    }

    private function string(string $name): ?string
    {
        $value = $this->values[$name] ?? null;
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function bool(string $name): bool
    {
        $value = $this->values[$name] ?? null;

        return $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'yes';
    }
}
