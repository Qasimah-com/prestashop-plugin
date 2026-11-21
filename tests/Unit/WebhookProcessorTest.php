<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;
use Qasimha\PrestaShop\WebhookProcessor;

final class WebhookProcessorTest extends ModuleTestCase
{
    private const V1_ORDER_ID = '9a2e6c4b-1111-4c2d-8a1f-000000000001';

    private function processor(?int $now = null, ?Settings $settings = null): WebhookProcessor
    {
        $settings ??= $this->settings();

        return new WebhookProcessor(
            $settings,
            $this->clients($settings),
            $this->store,
            $this->ledger,
            $this->texts(),
            $this->logger(),
            $now ?? (int) self::vectors()['nowWithinTolerance']
        );
    }

    /** @return array<string, mixed> */
    private static function v(string $format): array
    {
        $entry = self::vectors()[$format];
        self::assertIsArray($entry);

        return $entry;
    }

    /**
     * Signs an ad-hoc body in the sha256= format with the fixture secret.
     *
     * @param array<string, mixed> $payload
     * @return array{0: string, 1: array<string, string>}
     */
    private static function signed(array $payload): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $headers = [
            'X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, (string) self::vectors()['secret']),
            'X-Qasimha-Timestamp' => (string) self::vectors()['timestamp'],
            'X-Qasimha-Event-Id' => (string) $payload['eventId'],
            'X-Qasimha-Event' => (string) $payload['eventType'],
        ];

        return [$body, $headers];
    }

    /** @return array<string, mixed> */
    private static function payload(string $type, string $eventId, float $amount = 1200.0, string $status = 'Confirmed'): array
    {
        return [
            'eventId' => $eventId,
            'eventType' => $type,
            'orderReferenceId' => 'ORDER-1',
            'status' => $status,
            'amount' => $amount,
            'currency' => 'SAR',
            'occurredAt' => '2026-09-25T09:00:00Z',
        ];
    }

    public function testALegacyDeliveryConfirmsThePaidOrder(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder());
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => true], $response->body);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
        self::assertSame(['paid', 1001, 'webhook'], $this->store->events[0]);
        self::assertSame('/api/v1/merchant/orders/ord-1', $this->http->lastPath());
        self::assertTrue($this->ledger->seen('evt_0123456789abcdef0123456789abcdef'));
        self::assertSame('{"received":true,"applied":true}', $response->json());
    }

    public function testADuplicateEventIdIsAcknowledgedWithoutReadingTheApi(): void
    {
        $v0 = self::v('v0');
        $this->ledger->remember('evt_0123456789abcdef0123456789abcdef');
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => false, 'duplicate' => true], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertSame(OrderRecord::STATUS_AWAITING, $this->store->get(1001)->status);
    }

    public function testABadSignatureIsRejected(): void
    {
        $v0 = self::v('v0');
        $headers = $v0['headers'];
        $headers['X-Qasimha-Signature'] = 'sha256=' . str_repeat('0', 64);
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $headers);

        self::assertSame(401, $response->status);
        self::assertSame(['received' => false, 'error' => 'signature_signature_mismatch'], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertSame([], $this->ledger->seen);
    }

    public function testAMissingSignatureHeaderIsRejected(): void
    {
        $v0 = self::v('v0');

        $response = $this->processor()->handle((string) $v0['body'], ['X-Qasimha-Event-Id' => 'evt_x']);

        self::assertSame(401, $response->status);
        self::assertSame('signature_missing_header', $response->body['error']);
    }

    public function testAStaleTimestampIsRejected(): void
    {
        $v1 = self::v('v1');
        $this->record(1001, self::V1_ORDER_ID);

        $response = $this->processor((int) self::vectors()['nowOutsideTolerance'])->handle((string) $v1['body'], $v1['headers']);

        self::assertSame(401, $response->status);
        self::assertSame('signature_timestamp_outside_tolerance', $response->body['error']);
        self::assertSame([], $this->http->requests);
    }

    public function testAMissingWebhookSecretIsRejected(): void
    {
        $v0 = self::v('v0');
        $settings = $this->settings([Settings::SANDBOX_WEBHOOK_SECRET => '', Settings::PRODUCTION_WEBHOOK_SECRET => '']);

        $response = $this->processor(null, $settings)->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(401, $response->status);
        self::assertSame('webhook_secret_not_configured', $response->body['error']);
    }

    public function testTheOtherEnvironmentsSecretIsTriedToo(): void
    {
        $v0 = self::v('v0');
        $settings = $this->settings([
            Settings::ENVIRONMENT => Settings::ENV_PRODUCTION,
            Settings::PRODUCTION_KEY => $this->secrets->encrypt(self::LIVE_KEY),
            Settings::PRODUCTION_WEBHOOK_SECRET => $this->secrets->encrypt('whsec_live_other'),
        ]);
        $this->http->envelope(200, 'OK', self::apiOrder());
        $this->record();

        $response = $this->processor(null, $settings)->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertStringContainsString('api-uat.qasimha.com', $this->http->last()->url);
    }

    public function testAnInvalidJsonBodyIsA400(): void
    {
        $body = '{not json';
        $headers = ['X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, (string) self::vectors()['secret'])];

        $response = $this->processor()->handle($body, $headers);

        self::assertSame(400, $response->status);
        self::assertSame(['received' => false, 'error' => 'invalid_body'], $response->body);
    }

    public function testATimestampedDeliveryFindsTheOrderByQasimhaId(): void
    {
        $v1 = self::v('v1');
        $this->http->envelope(200, 'OK', self::apiOrder(['id' => self::V1_ORDER_ID]));
        $this->record(1001, self::V1_ORDER_ID);

        $response = $this->processor()->handle((string) $v1['body'], $v1['headers']);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
        self::assertSame('/api/v1/merchant/orders/' . self::V1_ORDER_ID, $this->http->lastPath());
        self::assertTrue($this->ledger->seen('evt_1'));
    }

    public function testARotatedSecretHeaderIsAccepted(): void
    {
        $v1 = self::v('v1');
        $headers = $v1['headers'];
        $headers['X-Qasimha-Signature'] = (string) $v1['rotated'];
        $this->http->envelope(200, 'OK', self::apiOrder(['id' => self::V1_ORDER_ID]));
        $this->record(1001, self::V1_ORDER_ID);

        $response = $this->processor()->handle((string) $v1['body'], $headers);

        self::assertSame(200, $response->status);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
    }

    public function testAReversedEventAddsARefundNoteAndAFullReversalRefundsTheOrder(): void
    {
        [$body, $headers] = self::signed(self::payload('order.reversed', 'evt_r1', 200.0, 'PartiallyReversed'));
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'PartiallyReversed', 'refundedAmount' => 200.0]));
        $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $response = $this->processor()->handle($body, $headers);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
        $notes = implode("\n", $this->store->notesFor(1001));
        self::assertStringContainsString('200.00', $notes);
        self::assertStringContainsString('evt_r1', $notes);

        [$body, $headers] = self::signed(self::payload('order.reversed', 'evt_r2', 1000.0, 'FullyReversed'));
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'FullyReversed', 'refundedAmount' => 1200.0]));

        $this->processor()->handle($body, $headers);

        self::assertSame(OrderRecord::STATUS_REFUNDED, $this->store->get(1001)->status);
    }

    public function testAVoidedEventCancelsTheOrder(): void
    {
        [$body, $headers] = self::signed(self::payload('order.voided', 'evt_v1', 1200.0, 'Voided'));
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'Voided']));
        $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $response = $this->processor()->handle($body, $headers);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_CANCELLED, $this->store->get(1001)->status);
        self::assertStringContainsString('order.voided', implode("\n", $this->store->notesFor(1001)));
    }

    public function testAnExpiredEventCancelsOnlyUnpaidOrders(): void
    {
        [$body, $headers] = self::signed(self::payload('order.expired', 'evt_e1', 1200.0, 'Expired'));
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'Expired']));
        $this->record();

        $this->processor()->handle($body, $headers);

        self::assertSame(OrderRecord::STATUS_CANCELLED, $this->store->get(1001)->status);

        $this->ledger->seen = [];
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'Expired']));
        $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $response = $this->processor()->handle($body, $headers);

        self::assertFalse($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
    }

    public function testADeclinedEventCancelsThePendingOrderWithoutAReason(): void
    {
        [$body, $headers] = self::signed(self::payload('order.declined', 'evt_d1', 1200.0, 'Declined'));
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'Declined', 'declinedReason' => 'DBR too high']));
        $this->record();

        $response = $this->processor()->handle($body, $headers);

        self::assertTrue($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_DECLINED, $this->store->get(1001)->status);
        self::assertStringNotContainsString('DBR', implode("\n", $this->store->notesFor(1001)));
    }

    public function testAnUnknownOrderIsAcknowledged(): void
    {
        $v0 = self::v('v0');

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => false, 'reason' => 'order_not_found'], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertNotEmpty($this->ledger->seen);
    }

    public function testAnUnlinkedOrderIsAcknowledged(): void
    {
        $v0 = self::v('v0');
        $this->record(1001, '');

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(['received' => true, 'applied' => false, 'reason' => 'order_not_linked'], $response->body);
        self::assertSame([], $this->http->requests);
    }

    public function testAnApiLookupFailureAsksForARetry(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(503, 'UNAVAILABLE', null, false);
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(503, $response->status);
        self::assertSame(['received' => false, 'error' => 'order_lookup_failed'], $response->body);
        self::assertSame([], $this->ledger->seen);
        self::assertSame(OrderRecord::STATUS_AWAITING, $this->store->get(1001)->status);
    }

    public function testAConfirmedEventWithAMismatchedTotalDoesNotPay(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder(['totalAmount' => 1199.99]));
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(['received' => true, 'applied' => false], $response->body);
        self::assertSame(OrderRecord::STATUS_AWAITING, $this->store->get(1001)->status);
    }

    public function testTheEventBodyIsNeverTrustedOverTheApi(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'AwaitingCheckout']));
        $this->record();

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertFalse($response->body['applied']);
        self::assertSame(OrderRecord::STATUS_AWAITING, $this->store->get(1001)->status);
    }

    public function testThePaidOrderIsNotPaidTwice(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder());
        $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $response = $this->processor()->handle((string) $v0['body'], $v0['headers']);

        self::assertFalse($response->body['applied']);
        self::assertSame([], $this->store->events);
    }
}
