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

namespace Qasimha\PrestaShop\Platform;

use Closure;
use Configuration;
use Context;
use Module;
use PrestaShopLogger;
use Qasimha\PrestaShop\ClientFactory;
use Qasimha\PrestaShop\Fulfilment;
use Qasimha\PrestaShop\Logger;
use Qasimha\PrestaShop\ReturnUrlBuilder;
use Qasimha\PrestaShop\SecretStore;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Texts;
use Qasimha\PrestaShop\WebhookProcessor;
use Throwable;

/**
 * Wires the core classes to PrestaShop: configuration, logging, translation, links and the database.
 */
final class Services
{
    public const DOMAIN_ADMIN = 'Modules.Qasimha.Admin';
    public const DOMAIN_SHOP = 'Modules.Qasimha.Shop';

    private ?Settings $settings = null;
    private ?Logger $logger = null;
    private ?DbOrderStore $orderStore = null;

    public function __construct(private readonly Module $module)
    {
    }

    public function settings(): Settings
    {
        if ($this->settings === null) {
            $values = Configuration::getMultiple(Settings::KEYS);
            $this->settings = new Settings(is_array($values) ? $values : [], $this->secrets());
        }

        return $this->settings;
    }

    public function refresh(): void
    {
        $this->settings = null;
        $this->logger = null;
    }

    public function secrets(): SecretStore
    {
        return SecretStore::fromMaterial(defined('_COOKIE_KEY_') ? (string) _COOKIE_KEY_ : '');
    }

    public function logger(): Logger
    {
        if ($this->logger === null) {
            $this->logger = new Logger($this->settings()->debug(), self::logSink());
        }

        return $this->logger;
    }

    public function clients(): ClientFactory
    {
        return new ClientFactory(
            $this->settings(),
            $this->logger(),
            $this->language(),
            defined('_PS_VERSION_') ? (string) _PS_VERSION_ : 'unknown'
        );
    }

    public function language(): string
    {
        $language = Context::getContext()->language;

        return Settings::language($language === null ? 'en' : (string) $language->iso_code);
    }

    public function texts(): Texts
    {
        $module = $this->module;

        return new Texts(
            static fn (string $id, array $parameters): string
                => self::translate($module, $id, $parameters, self::DOMAIN_ADMIN),
            fn (float $amount): string => $this->formatPrice($amount)
        );
    }

    /**
     * Module::trans() is protected, so the module's helpers translate through the public translator,
     * with the same escaping Module::trans() applies.
     *
     * @param array<string, string> $parameters
     */
    public static function translate(Module $module, string $id, array $parameters, string $domain): string
    {
        return htmlspecialchars($module->getTranslator()->trans($id, $parameters, $domain), ENT_NOQUOTES);
    }

    public function formatPrice(float $amount): string
    {
        try {
            $locale = Context::getContext()->getCurrentLocale();
            if ($locale !== null) {
                return $locale->formatPrice($amount, Settings::CURRENCY);
            }
        } catch (Throwable) {
        }

        return number_format($amount, 2, '.', '');
    }

    public function orderStore(): DbOrderStore
    {
        if ($this->orderStore === null) {
            $this->orderStore = new DbOrderStore(new OrderNotes(), $this->texts());
        }

        return $this->orderStore;
    }

    public function eventLedger(): DbEventLedger
    {
        return new DbEventLedger();
    }

    public function returnUrls(): ReturnUrlBuilder
    {
        $name = $this->module->name;

        return new ReturnUrlBuilder(
            static fn (string $controller, array $params): string => (string) Context::getContext()->link
                ->getModuleLink($name, $controller, $params, true)
        );
    }

    public function webhookUrl(): string
    {
        return (string) Context::getContext()->link->getModuleLink($this->module->name, 'webhook', [], true);
    }

    public function webhookProcessor(): WebhookProcessor
    {
        return new WebhookProcessor(
            $this->settings(),
            $this->clients(),
            $this->orderStore(),
            $this->eventLedger(),
            $this->texts(),
            $this->logger()
        );
    }

    public function fulfilment(): Fulfilment
    {
        return new Fulfilment($this->clients(), $this->orderStore(), $this->texts(), $this->logger());
    }

    /** Writes to Advanced Parameters → Logs. Context is flattened to key="value" pairs; a failure to log never breaks a payment. */
    public static function logSink(): Closure
    {
        return static function (string $level, string $message, array $context): void {
            $severity = match ($level) {
                Logger::ERROR => 3,
                Logger::WARNING => 2,
                default => 1,
            };
            $pairs = [];
            foreach ($context as $key => $value) {
                $pairs[] = $key . '="' . str_replace('"', "'", is_scalar($value) || $value === null
                    ? (string) $value
                    : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"';
            }
            try {
                PrestaShopLogger::addLog(
                    '[Qasimha] ' . $message . ($pairs === [] ? '' : ' ' . implode(' ', $pairs)),
                    $severity,
                    null,
                    'Qasimha',
                    0,
                    true
                );
            } catch (Throwable) {
            }
        };
    }
}
