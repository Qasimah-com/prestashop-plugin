<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Unit;

use Qasimha\PrestaShop\Fulfilment;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\Tests\Support\ModuleTestCase;

final class FulfilmentTest extends ModuleTestCase
{
    private function fulfilment(): Fulfilment
    {
        return new Fulfilment($this->clients(), $this->store, $this->texts(), $this->logger());
    }

    public function testFulfilmentIsReportedOnce(): void
    {
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'FullyFulfilled', 'fulfilledAmount' => 1200.0]);
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        self::assertTrue($this->fulfilment()->fulfil($record));
        self::assertSame('/api/v1/merchant/orders/ord-1/fulfill', $this->http->lastPath());
        self::assertSame(['shippedAmount' => 1200.0], $this->http->lastJson());
        self::assertTrue($this->store->get(1001)->fulfilled);
        self::assertStringContainsString('FullyFulfilled', implode("\n", $this->store->notesFor(1001)));

        self::assertFalse($this->fulfilment()->fulfil($this->store->get(1001)));
        self::assertCount(1, $this->http->requests);
    }

    public function testAnUnpaidOrderIsNotFulfilled(): void
    {
        $record = $this->record();

        self::assertFalse($this->fulfilment()->fulfil($record));
        self::assertSame([], $this->http->requests);
    }

    public function testAFailedFulfilmentIsNotedAndStaysRetryable(): void
    {
        $this->http->envelope(400, 'INVALID_STATUS', null, false, 'req-9', 'Order is not confirmed');
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        self::assertFalse($this->fulfilment()->fulfil($record));
        self::assertFalse($this->store->get(1001)->fulfilled);
        $notes = implode("\n", $this->store->notesFor(1001));
        self::assertStringContainsString('Order is not confirmed', $notes);
        self::assertStringContainsString('req-9', $notes);
        self::assertSame('error', $this->logs[count($this->logs) - 1][0]);
    }

    public function testAnOpenCheckoutIsCancelled(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'AwaitingCheckout']));
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'Cancelled']);
        $record = $this->record();

        self::assertTrue($this->fulfilment()->cancelOpen($record));
        self::assertSame('/api/v1/merchant/orders/ord-1/cancel', $this->http->lastPath());
        self::assertSame(OrderRecord::STATUS_CANCELLED, $this->store->get(1001)->status);
    }

    public function testAConfirmedCheckoutIsNotCancelled(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder());
        $record = $this->record();

        self::assertFalse($this->fulfilment()->cancelOpen($record));
        self::assertCount(1, $this->http->requests);
        self::assertSame(OrderRecord::STATUS_AWAITING, $this->store->get(1001)->status);
    }

    public function testAClosedRecordIsNotCancelledAgain(): void
    {
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_CANCELLED);

        self::assertFalse($this->fulfilment()->cancelOpen($record));
        self::assertSame([], $this->http->requests);
    }

    public function testARefundIsSentAndNoted(): void
    {
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'PartiallyReversed', 'refundedAmount' => 200.0]);
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $outcome = $this->fulfilment()->refund($record, 200.0, 'Damaged item');

        self::assertTrue($outcome->accepted);
        self::assertSame('/api/v1/merchant/orders/ord-1/refund', $this->http->lastPath());
        self::assertSame(['amount' => 200.0, 'reason' => 'Damaged item'], $this->http->lastJson());
        self::assertStringContainsString('200.00', $outcome->message);
        self::assertSame(OrderRecord::STATUS_PAID, $this->store->get(1001)->status);
    }

    public function testAFullRefundMarksTheRecordRefunded(): void
    {
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'FullyReversed', 'refundedAmount' => 1200.0]);
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        self::assertTrue($this->fulfilment()->refund($record, 1200.0, '')->accepted);
        self::assertSame(OrderRecord::STATUS_REFUNDED, $this->store->get(1001)->status);
    }

    public function testTheApiMessageIsPassedBackVerbatimWhenItRefuses(): void
    {
        $this->http->envelope(400, 'AMOUNT_EXCEEDED', null, false, 'req-7', 'Refund amount exceeds the refundable amount of 300.00');
        $record = $this->record(1001, 'ord-1', OrderRecord::STATUS_PAID);

        $outcome = $this->fulfilment()->refund($record, 500.0, '');

        self::assertFalse($outcome->accepted);
        self::assertSame('Refund amount exceeds the refundable amount of 300.00', $outcome->message);
        self::assertStringContainsString('AMOUNT_EXCEEDED', implode("\n", $this->store->notesFor(1001)));
    }

    public function testRefundsNeedAPaidOrderAndAPositiveAmount(): void
    {
        $unpaid = $this->record(1001);
        $paid = $this->record(1002, 'ord-2', OrderRecord::STATUS_PAID);

        self::assertFalse($this->fulfilment()->refund($unpaid, 10.0, '')->accepted);
        self::assertFalse($this->fulfilment()->refund($paid, 0.0, '')->accepted);
        self::assertSame([], $this->http->requests);
    }
}
