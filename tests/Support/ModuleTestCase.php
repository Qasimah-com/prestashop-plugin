<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Support;

use PHPUnit\Framework\TestCase;
use Qasimha\PrestaShop\ClientFactory;
use Qasimha\PrestaShop\Logger;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\SecretStore;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Texts;

abstract class ModuleTestCase extends TestCase
{
    public const API_KEY = 'sk_test_Abc123Xyz9';
    public const LIVE_KEY = 'sk_live_Live123Abcd';
    public const WEBHOOK_SECRET = 'whsec_test_0123456789abcdef';
    public const PUBLISHABLE_KEY = 'pk_test_Widget123';

    protected FakeTransport $http;
    protected SecretStore $secrets;
    protected FakeOrderStore $store;
    protected FakeEventLedger $ledger;

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    protected array $logs = [];

    protected function setUp(): void
    {
        $this->http = new FakeTransport();
        $this->secrets = SecretStore::fromMaterial('cookie-key-for-tests');
        $this->store = new FakeOrderStore();
        $this->ledger = new FakeEventLedger();
        $this->logs = [];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function values(array $overrides = []): array
    {
        return $overrides + [
            Settings::ENABLED => '1',
            Settings::ENVIRONMENT => Settings::ENV_SANDBOX,
            Settings::SANDBOX_KEY => $this->secrets->encrypt(self::API_KEY),
            Settings::PRODUCTION_KEY => '',
            Settings::PUBLISHABLE_KEY => self::PUBLISHABLE_KEY,
            Settings::SANDBOX_WEBHOOK_SECRET => $this->secrets->encrypt(self::WEBHOOK_SECRET),
            Settings::PRODUCTION_WEBHOOK_SECRET => '',
            Settings::SANDBOX_WEBHOOK_ID => '',
            Settings::PRODUCTION_WEBHOOK_ID => '',
            Settings::MIN_AMOUNT => '',
            Settings::MAX_AMOUNT => '',
            Settings::WIDGET_PRODUCT => '1',
            Settings::WIDGET_CART => '1',
            Settings::DEBUG => '1',
            Settings::ORDER_STATE_AWAITING => '14',
        ];
    }

    /** @param array<string, mixed> $overrides */
    protected function settings(array $overrides = []): Settings
    {
        return new Settings($this->values($overrides), $this->secrets);
    }

    protected function logger(bool $debug = true): Logger
    {
        return new Logger($debug, function (string $level, string $message, array $context): void {
            $this->logs[] = [$level, $message, $context];
        });
    }

    /** @param array<string, mixed> $sdkOptions */
    protected function clients(?Settings $settings = null, array $sdkOptions = []): ClientFactory
    {
        return new ClientFactory($settings ?? $this->settings(), $this->logger(), 'en', '8.1.7', $sdkOptions + [
            'transport' => $this->http,
            'sleeper' => static function (int $milliseconds): void {
            },
            'maxRetries' => 0,
        ]);
    }

    protected function texts(): Texts
    {
        return Texts::plain();
    }

    /** An order this module created: reference ORDER-1 for 1200.00, as the fixture bodies describe. */
    protected function record(
        int $idOrder = 1001,
        string $qasimhaOrderId = 'ord-1',
        string $status = OrderRecord::STATUS_AWAITING,
        float $total = 1200.0,
        string $reference = 'ORDER-1',
        string $environment = Settings::ENV_SANDBOX
    ): OrderRecord {
        return $this->store->add(new OrderRecord(
            $idOrder,
            77,
            $qasimhaOrderId,
            $reference,
            str_repeat('a', 32),
            $environment,
            $status,
            false,
            $total
        ));
    }

    /**
     * An order detail as the API returns it.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected static function apiOrder(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'ord-1',
            'orderReferenceId' => 'ORDER-1',
            'status' => 'Confirmed',
            'paymentType' => 0,
            'channel' => 0,
            'totalAmount' => 1200.0,
            'taxAmount' => 0.0,
            'shippingAmount' => 25.0,
            'discountAmount' => 50.0,
            'currencyCode' => 'SAR',
            'countryCode' => 'SA',
            'capturedAmount' => 0,
            'refundedAmount' => 0,
            'refundableAmount' => 300.0,
            'paymentUrl' => 'https://checkout.example/pay/ord-1',
            'customer' => ['id' => 'cus-1', 'name' => 'N. A.', 'email' => null, 'phone' => '+9665*****999'],
            'items' => [],
            'installments' => [],
            'fulfillments' => [],
            'reversals' => [],
            'voids' => [],
            'statusHistory' => [],
        ];
    }

    /** @return array<string, mixed> */
    protected static function vectors(): array
    {
        $json = (string) file_get_contents(__DIR__ . '/../fixtures/webhook-signature.json');
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * The three-line basket: 899 + 3 × 33.33… (100.00 line) + 120 (digital), 25 shipping, a 50
     * cart rule, VAT inside the lines. Total 1094.00.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected static function basket(array $overrides = []): array
    {
        return $overrides + [
            'reference' => 'XKBKNABJK',
            'currency' => 'SAR',
            'total' => 1094.00,
            'shipping' => 25.00,
            'discount' => 50.00,
            'wrapping' => 0.0,
            'lines' => [
                ['reference' => '11', 'name' => 'Wireless Headphones', 'sku' => 'SKU-1', 'quantity' => 1, 'total' => 899.00, 'tax' => 117.26, 'digital' => false, 'imageUrl' => null],
                ['reference' => '12-3', 'name' => 'USB-C Cable', 'sku' => 'SKU-2', 'quantity' => 3, 'total' => 100.00, 'tax' => 13.04, 'digital' => false, 'imageUrl' => null],
                ['reference' => '13', 'name' => 'Extended Warranty', 'sku' => '', 'quantity' => 1, 'total' => 120.00, 'tax' => 15.65, 'digital' => true, 'imageUrl' => null],
            ],
            'consumer' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'phone' => '0512349999', 'email' => 'cart-shopper@qasimha.test'],
            'shippingAddress' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'line1' => 'Olaya St 12', 'line2' => 'Apt 4', 'city' => 'Riyadh', 'region' => 'Riyadh', 'postalCode' => '12211', 'country' => 'sa', 'phone' => '0512349999'],
            'billingAddress' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari', 'line1' => 'King Fahd Rd', 'line2' => '', 'city' => 'Riyadh', 'region' => '', 'postalCode' => '12345', 'country' => 'SA', 'phone' => ''],
            'description' => 'Demo Store - XKBKNABJK',
            'customer' => ['orderCount' => 3],
            'urls' => [
                'success' => 'https://shop.example/module/qasimha/return?qasimha_order=1001&qasimha_token=t&qasimha_outcome=success',
                'failure' => 'https://shop.example/module/qasimha/return?qasimha_order=1001&qasimha_token=t&qasimha_outcome=failure',
                'cancel' => 'https://shop.example/module/qasimha/cancel?qasimha_order=1001&qasimha_token=t&qasimha_outcome=cancel',
            ],
        ];
    }
}
