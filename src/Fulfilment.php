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

use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;

/**
 * Reports the store order's lifecycle to Qasimha after payment: fulfil on shipment, refund from
 * the credit slip, cancel an open checkout.
 */
final class Fulfilment
{
    public function __construct(
        private readonly ClientFactory $clients,
        private readonly OrderStoreInterface $store,
        private readonly Texts $texts,
        private readonly Logger $logger,
    ) {
    }

    /** Reports fulfilment once per order. */
    public function fulfil(OrderRecord $record): bool
    {
        if ($record->fulfilled || !$record->isPaid() || $record->qasimhaOrderId === '') {
            return false;
        }

        try {
            $result = $this->clients->create($record->environment)->orders()->fulfill(
                $record->qasimhaOrderId,
                ['shippedAmount' => OrderOutcomeRule::twoDecimals($record->total)]
            );
        } catch (QasimhaException $exception) {
            $this->store->addNote($record, $this->texts->trans(
                'Qasimha fulfilment failed: %message% (code %code%, request %request%).',
                [
                    '%message%' => $exception->getMessage(),
                    '%code%' => (string) $exception->errorCode,
                    '%request%' => (string) $exception->requestId,
                ]
            ));
            $this->logger->error('[fulfil] failed', [
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $record->qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);

            return false;
        }

        $this->store->markFulfilled($record);
        $this->store->addNote($record, $this->texts->trans(
            'Fulfilment reported to Qasimha (status %status%, request %request%).',
            ['%status%' => (string) $result->status, '%request%' => (string) $result->requestId]
        ));
        $this->logger->info('[fulfil] reported', [
            'id_order' => $record->idOrder,
            'qasimha_order_id' => $record->qasimhaOrderId,
            'api_status' => $result->status,
            'requestId' => $result->requestId,
        ]);

        return true;
    }

    /** Cancels the Qasimha order when the checkout is still open. */
    public function cancelOpen(OrderRecord $record): bool
    {
        if (!$record->isOpen() || $record->qasimhaOrderId === '') {
            return false;
        }

        try {
            $client = $this->clients->create($record->environment);
            $apiOrder = $client->orders()->get($record->qasimhaOrderId);
            if (!OrderOutcomeRule::isOpen($apiOrder)) {
                return false;
            }
            $result = $client->orders()->cancel($record->qasimhaOrderId);
        } catch (QasimhaException $exception) {
            $this->store->addNote($record, $this->texts->trans(
                'Qasimha cancellation failed: %message% (code %code%, request %request%).',
                [
                    '%message%' => $exception->getMessage(),
                    '%code%' => (string) $exception->errorCode,
                    '%request%' => (string) $exception->requestId,
                ]
            ));
            $this->logger->error('[cancel] failed', [
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $record->qasimhaOrderId,
                'code' => $exception->errorCode,
                'requestId' => $exception->requestId,
            ]);

            return false;
        }

        $this->store->setStatus($record, OrderRecord::STATUS_CANCELLED);
        $this->store->addNote($record, $this->texts->trans(
            'Qasimha order cancelled (status %status%, request %request%).',
            ['%status%' => (string) $result->status, '%request%' => (string) $result->requestId]
        ));
        $this->logger->info('[cancel] done', [
            'id_order' => $record->idOrder,
            'qasimha_order_id' => $record->qasimhaOrderId,
            'requestId' => $result->requestId,
        ]);

        return true;
    }

    /** Refunds through Qasimha. The API answers first; its message is passed back verbatim when it refuses. */
    public function refund(OrderRecord $record, float $amount, string $reason): RefundOutcome
    {
        $refundable = in_array($record->status, [OrderRecord::STATUS_PAID, OrderRecord::STATUS_REFUNDED], true);
        if ($record->qasimhaOrderId === '' || !$refundable) {
            return RefundOutcome::refused($this->texts->trans('This order has no Qasimha payment to refund.'));
        }
        if ($amount <= 0) {
            return RefundOutcome::refused($this->texts->trans('Enter a refund amount greater than zero.'));
        }

        $request = ['amount' => OrderOutcomeRule::twoDecimals($amount)];
        $reason = trim($reason);
        if ($reason !== '') {
            $request['reason'] = mb_substr($reason, 0, 500);
        }

        try {
            $result = $this->clients->create($record->environment)->orders()->refund($record->qasimhaOrderId, $request);
        } catch (QasimhaException $exception) {
            $note = $this->texts->trans(
                'Qasimha refused a refund of %amount%: %message% (code %code%, request %request%).',
                [
                    '%amount%' => $this->texts->money($amount),
                    '%message%' => $exception->getMessage(),
                    '%code%' => (string) $exception->errorCode,
                    '%request%' => (string) $exception->requestId,
                ]
            );
            $this->store->addNote($record, $note);
            $this->logger->error('[refund] refused', [
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $record->qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);

            return RefundOutcome::refused($exception->getMessage());
        }

        $note = $this->texts->trans(
            'Refund of %amount% sent to Qasimha (refunded so far %refunded%, status %status%, request %request%).',
            [
                '%amount%' => $this->texts->money($amount),
                '%refunded%' => $this->texts->money((float) ($result->refundedAmount ?? 0)),
                '%status%' => (string) $result->status,
                '%request%' => (string) $result->requestId,
            ]
        );
        $this->store->addNote($record, $note);
        if ($result->status === OrderStatus::FULLY_REVERSED) {
            $this->store->setStatus($record, OrderRecord::STATUS_REFUNDED);
        }
        $this->logger->info('[refund] sent', [
            'id_order' => $record->idOrder,
            'qasimha_order_id' => $record->qasimhaOrderId,
            'api_status' => $result->status,
            'requestId' => $result->requestId,
        ]);

        return RefundOutcome::accepted($note);
    }
}
