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

use Qasimha\Client;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Resource\Webhooks;

/**
 * Builds a Qasimha\Client for the selected environment, or for the environment an order was created in.
 */
final class ClientFactory
{
    /** @param array<string, mixed> $overrides extra SDK options (tests inject a transport here) */
    public function __construct(
        private readonly Settings $settings,
        private readonly Logger $logger,
        private readonly string $language = 'en',
        private readonly string $platformVersion = 'unknown',
        private readonly array $overrides = [],
    ) {
    }

    /** @throws ConfigurationException when no secret key is configured for the environment */
    public function create(?string $environment = null): Client
    {
        $environment ??= $this->settings->environment();
        $key = $this->settings->secretKey($environment);
        if ($key === null) {
            throw new ConfigurationException(sprintf('No %s secret key is configured', $environment));
        }

        $options = [
            'environment' => $environment,
            'language' => $this->language,
            'userAgentSuffix' => self::userAgentSuffix($this->platformVersion),
            'logger' => $this->logger->sdkCallback(),
        ];
        $secret = $this->settings->webhookSecret($environment);
        if ($secret !== null) {
            $options['webhookSecret'] = $secret;
        }

        return Client::create($key, $this->overrides + $options);
    }

    /** Signature verification needs no API key. */
    public function webhooks(): Webhooks
    {
        return new Webhooks(null);
    }

    public static function userAgentSuffix(string $platformVersion): string
    {
        return sprintf('prestashop/%s ps/%s', Version::MODULE, $platformVersion);
    }
}
