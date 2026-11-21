<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\Exception\ConfigurationException;
use Qasimha\PrestaShop\ClientFactory;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;
use Qasimha\PrestaShop\Version;

final class ClientFactoryTest extends ModuleTestCase
{
    public function testTheClientCarriesTheKeyEnvironmentAndUserAgent(): void
    {
        $this->http->envelope(200, 'OK', ['all' => 3]);

        $counts = $this->clients()->create()->orders()->counts();

        self::assertSame(3, $counts->all);
        $request = $this->http->last();
        self::assertStringStartsWith('https://api-uat.qasimha.com/api/v1/merchant/orders/counts', $request->url);
        self::assertSame(self::API_KEY, $request->headers['X-Api-Key']);
        self::assertStringContainsString('prestashop/' . Version::MODULE . ' ps/8.1.7', $request->headers['User-Agent']);
        self::assertSame('en', $request->headers['Accept-Language']);
    }

    public function testTheProductionEnvironmentUsesTheProductionHost(): void
    {
        $settings = $this->settings([
            Settings::ENVIRONMENT => Settings::ENV_PRODUCTION,
            Settings::PRODUCTION_KEY => $this->secrets->encrypt(self::LIVE_KEY),
        ]);
        $this->http->envelope(200, 'OK', ['all' => 0]);

        $this->clients($settings)->create()->orders()->counts();

        self::assertStringStartsWith('https://api.qasimha.com/', $this->http->last()->url);
    }

    public function testAMissingKeyIsAConfigurationError(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->clients()->create(Settings::ENV_PRODUCTION);
    }

    public function testTheKeyNeverReachesTheLog(): void
    {
        $this->http->networkFailure();
        try {
            $this->clients()->create()->orders()->counts();
        } catch (\Throwable) {
        }

        self::assertNotEmpty($this->logs);
        self::assertStringNotContainsString(self::API_KEY, json_encode($this->logs, JSON_THROW_ON_ERROR));
    }

    public function testWebhooksVerifyWithoutAnApiKey(): void
    {
        $vectors = self::vectors();
        $v1 = $vectors['v1'];

        $event = (new ClientFactory($this->settings(), $this->logger()))->webhooks()->constructEvent(
            (string) $v1['body'],
            $v1['headers'],
            (string) $vectors['secret'],
            ['now' => (int) $vectors['nowWithinTolerance']]
        );

        self::assertSame('evt_1', $event->id);
        self::assertSame('ORDER-1', $event->orderReferenceId);
    }
}
