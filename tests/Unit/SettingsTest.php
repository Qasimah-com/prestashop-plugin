<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\PrestaShop\SecretStore;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;

final class SettingsTest extends ModuleTestCase
{
    public function testSecretsAreDecryptedOnRead(): void
    {
        $settings = $this->settings();

        self::assertTrue($settings->isEnabled());
        self::assertSame(Settings::ENV_SANDBOX, $settings->environment());
        self::assertSame(Settings::ENV_PRODUCTION, $settings->otherEnvironment());
        self::assertSame(self::API_KEY, $settings->secretKey());
        self::assertSame(self::API_KEY, $settings->secretKey(Settings::ENV_SANDBOX));
        self::assertNull($settings->secretKey(Settings::ENV_PRODUCTION));
        self::assertSame(self::WEBHOOK_SECRET, $settings->webhookSecret());
        self::assertSame(self::PUBLISHABLE_KEY, $settings->publishableKey());
        self::assertTrue($settings->isReady());
        self::assertSame(14, $settings->awaitingOrderStateId());
    }

    public function testAKeyEncryptedUnderAnotherCookieKeyIsUnreadable(): void
    {
        $other = SecretStore::fromMaterial('another-cookie-key');
        $settings = $this->settings([Settings::SANDBOX_KEY => $other->encrypt(self::API_KEY)]);

        self::assertNull($settings->secretKey());
        self::assertTrue($settings->secretKeyStored());
        self::assertTrue($settings->secretKeyUnreadable());
        self::assertFalse($settings->isReady());
    }

    public function testPlaintextInTheConfigurationIsNeverAKey(): void
    {
        $settings = $this->settings([Settings::SANDBOX_KEY => self::API_KEY]);

        self::assertNull($settings->secretKey());
    }

    public function testTheProductionEnvironmentUsesTheLiveKey(): void
    {
        $settings = $this->settings([
            Settings::ENVIRONMENT => Settings::ENV_PRODUCTION,
            Settings::PRODUCTION_KEY => $this->secrets->encrypt(self::LIVE_KEY),
        ]);

        self::assertSame(self::LIVE_KEY, $settings->secretKey());
        self::assertNull($settings->webhookSecret());
        self::assertSame(self::WEBHOOK_SECRET, $settings->webhookSecret(Settings::ENV_SANDBOX));
        self::assertTrue($settings->publishableKeyMismatch());
    }

    public function testAmountRange(): void
    {
        $settings = $this->settings([Settings::MIN_AMOUNT => '100.00', Settings::MAX_AMOUNT => '5000']);

        self::assertSame(100.0, $settings->minAmount());
        self::assertSame(5000.0, $settings->maxAmount());
        self::assertTrue($settings->amountAllowed(100.0));
        self::assertTrue($settings->amountAllowed(5000.0));
        self::assertFalse($settings->amountAllowed(99.99));
        self::assertFalse($settings->amountAllowed(5000.01));
        self::assertFalse($settings->amountAllowed(0.0));

        $open = $this->settings();
        self::assertNull($open->minAmount());
        self::assertTrue($open->amountAllowed(1.0));
        self::assertFalse($this->settings([Settings::MIN_AMOUNT => 'abc'])->amountAllowed(0.0));
    }

    public function testFlagsAndDefaults(): void
    {
        $settings = $this->settings([
            Settings::ENABLED => '0',
            Settings::WIDGET_PRODUCT => false,
            Settings::WIDGET_CART => '1',
            Settings::DEBUG => null,
            Settings::PUBLISHABLE_KEY => 'not-a-key',
        ]);

        self::assertFalse($settings->isEnabled());
        self::assertFalse($settings->showWidgetOnProduct());
        self::assertTrue($settings->showWidgetOnCart());
        self::assertFalse($settings->debug());
        self::assertNull($settings->publishableKey());
        self::assertFalse($settings->publishableKeyMismatch());
        self::assertFalse($settings->isReady());
    }

    public function testKeyEnvironmentAndLanguageHelpers(): void
    {
        self::assertSame(Settings::ENV_PRODUCTION, Settings::environmentForKey('sk_live_x'));
        self::assertSame(Settings::ENV_PRODUCTION, Settings::environmentForKey('pk_live_x'));
        self::assertSame(Settings::ENV_SANDBOX, Settings::environmentForKey('sk_test_x'));
        self::assertSame('ar', Settings::language('ar'));
        self::assertSame('ar', Settings::language('AR-SA'));
        self::assertSame('en', Settings::language('en'));
        self::assertSame('en', Settings::language('fr'));
    }
}
