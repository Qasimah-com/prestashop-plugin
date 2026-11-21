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
use Qasimha\Exception\ValidationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\WebhookEvent;
use Qasimha\Webhook\EventType;

/**
 * One delivery: verify the signature, de-duplicate on the event id, find the store order, re-read
 * the Qasimha order from the API and apply the same rule as the return route. The event body is
 * never trusted on its own.
 */
final class WebhookProcessor
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly OrderStoreInterface $store,
        private readonly EventLedgerInterface $ledger,
        private readonly Texts $texts,
        private readonly Logger $logger,
        private readonly ?int $now = null,
    ) {
    }

    /**
     * @param string $rawBody the body exactly as received
     * @param array<string, string|list<string>|null> $headers the request headers
     */
    public function handle(string $rawBody, array $headers): WebhookResponse
    {
        $secrets = $this->candidateSecrets();
        if ($secrets === []) {
            $this->logger->warning('[webhook] no webhook secret configured');

            return WebhookResponse::unauthorized('webhook_secret_not_configured');
        }

        $event = $this->verify($rawBody, $headers, $secrets);
        if ($event instanceof WebhookResponse) {
            return $event;
        }

        $eventId = $event->id;
        if ($eventId !== null && $this->ledger->seen($eventId)) {
            $this->logger->info('[webhook] duplicate delivery', ['event_id' => $eventId]);

            return WebhookResponse::ok(false, ['duplicate' => true]);
        }

        $record = $this->findRecord($event);
        if ($record === null) {
            $this->logger->warning('[webhook] no store order for delivery', [
                'event_id' => $eventId,
                'type' => $event->type,
                'qasimha_order_id' => $event->orderId,
                'reference' => $event->orderReferenceId,
            ]);
            $this->remember($eventId);

            return WebhookResponse::ok(false, ['reason' => 'order_not_found']);
        }

        $qasimhaOrderId = $record->qasimhaOrderId !== '' ? $record->qasimhaOrderId : (string) $event->orderId;
        if ($qasimhaOrderId === '') {
            $this->remember($eventId);

            return WebhookResponse::ok(false, ['reason' => 'order_not_linked']);
        }

        try {
            $apiOrder = $this->clients->create($record->environment)->orders()->get($qasimhaOrderId);
        } catch (QasimhaException $exception) {
            $this->logger->error('[webhook] could not read the order back', [
                'event_id' => $eventId,
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);

            return WebhookResponse::retryLater('order_lookup_failed');
        }

        $applied = false;
        if (OrderOutcomeRule::isPaid($apiOrder, $record->reference, $record->total)) {
            $applied = $this->store->markPaid($record, $apiOrder, 'webhook');
            if ($applied) {
                $record = $record->with(['status' => OrderRecord::STATUS_PAID]);
            }
        }

        $type = strtolower((string) $event->type);
        $params = [
            '%id%' => $apiOrder->id,
            '%event%' => (string) $eventId,
            '%type%' => $type,
        ];
        switch ($type) {
            case 'order.reversed':
            case EventType::ORDER_REFUNDED:
            case EventType::ORDER_PARTIALLY_REFUNDED:
                $this->store->addNote($record, $this->texts->trans(
                    // phpcs:ignore Generic.Files.LineLength
                    'Qasimha reported a refund of %amount% on Qasimha order %id% (event %event%). Record a matching credit slip here if it was issued from the Merchant Portal.',
                    $params + ['%amount%' => $this->texts->money((float) ($event->amount ?? 0))]
                ));
                if ($apiOrder->status === OrderStatus::FULLY_REVERSED) {
                    $this->store->markRefunded(
                        $record,
                        $this->texts->trans('Qasimha order %id% is fully refunded (event %event%).', $params)
                    );
                }
                $applied = true;
                break;
            case EventType::ORDER_VOIDED:
                $applied = $this->cancel($record, OrderRecord::STATUS_CANCELLED, $params) || $applied;
                break;
            case EventType::ORDER_CANCELLED:
            case EventType::ORDER_EXPIRED:
                if (!$record->isPaid()) {
                    $applied = $this->cancel($record, OrderRecord::STATUS_CANCELLED, $params) || $applied;
                }
                break;
            case EventType::ORDER_DECLINED:
                if (!$record->isPaid()) {
                    $applied = $this->store->cancel(
                        $record,
                        OrderRecord::STATUS_DECLINED,
                        $this->texts->trans('Qasimha declined the order (Qasimha order %id%, event %event%).', $params)
                    ) || $applied;
                }
                break;
            default:
                break;
        }

        $this->remember($eventId);
        $this->logger->info('[webhook] processed', [
            'event_id' => $eventId,
            'type' => $type,
            'id_order' => $record->idOrder,
            'qasimha_order_id' => $apiOrder->id,
            'api_status' => $apiOrder->status,
            'applied' => $applied,
        ]);

        return WebhookResponse::ok($applied);
    }

    /**
     * @param array<string, string|list<string>|null> $headers
     * @param list<string> $secrets
     */
    private function verify(string $rawBody, array $headers, array $secrets): WebhookEvent|WebhookResponse
    {
        $webhooks = $this->clients->webhooks();
        $options = $this->now === null ? [] : ['now' => $this->now];
        foreach ($secrets as $secret) {
            try {
                return $webhooks->constructEvent($rawBody, $headers, $secret, $options);
            } catch (WebhookSignatureException $exception) {
                if ($exception->reason !== WebhookSignatureException::SIGNATURE_MISMATCH) {
                    $this->logger->warning('[webhook] signature rejected', ['reason' => $exception->reason]);

                    return WebhookResponse::unauthorized('signature_' . $exception->reason);
                }
            } catch (ValidationException) {
                $this->logger->warning('[webhook] body rejected');

                return WebhookResponse::badRequest('invalid_body');
            }
        }
        $this->logger->warning('[webhook] signature rejected', [
            'reason' => WebhookSignatureException::SIGNATURE_MISMATCH,
        ]);

        return WebhookResponse::unauthorized('signature_' . WebhookSignatureException::SIGNATURE_MISMATCH);
    }

    /** The selected environment's secret first, then the other one, so switching environments never drops a delivery. */
    private function candidateSecrets(): array
    {
        $secrets = [];
        foreach ([$this->settings->environment(), $this->settings->otherEnvironment()] as $environment) {
            $secret = $this->settings->webhookSecret($environment);
            if ($secret !== null && !in_array($secret, $secrets, true)) {
                $secrets[] = $secret;
            }
        }

        return $secrets;
    }

    private function findRecord(WebhookEvent $event): ?OrderRecord
    {
        $record = null;
        if ($event->orderId !== null && $event->orderId !== '') {
            $record = $this->store->findByQasimhaOrderId($event->orderId);
        }
        if ($record === null && $event->orderReferenceId !== null && $event->orderReferenceId !== '') {
            $record = $this->store->findByReference($event->orderReferenceId);
        }

        return $record;
    }

    /** @param array<string, string> $params */
    private function cancel(OrderRecord $record, string $status, array $params): bool
    {
        return $this->store->cancel(
            $record,
            $status,
            $this->texts->trans('Cancelled because Qasimha sent %type% (event %event%).', $params)
        );
    }

    private function remember(?string $eventId): void
    {
        if ($eventId !== null) {
            $this->ledger->remember($eventId);
        }
    }
}
