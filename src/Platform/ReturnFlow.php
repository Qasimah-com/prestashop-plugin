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

use Context;
use Customer;
use Module;
use Order;
use Qasimha\Exception\QasimhaException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order as ApiOrder;
use Qasimha\PrestaShop\OrderOutcomeRule;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\ReturnParams;

/**
 * The shopper's return from the hosted checkout (success, failure or cancel). Nothing changes on
 * the strength of the URL: the order is read back from the API first.
 */
final class ReturnFlow
{
    public function __construct(private readonly Module $module, private readonly Services $services)
    {
    }

    /**
     * @return array{action: string, url?: string, notifications?: array<string, list<string>>, vars?: array}
     */
    public function handle(?ReturnParams $params, Context $context): array
    {
        $logger = $this->services->logger();
        $store = $this->services->orderStore();
        $checkout = (string) $context->link->getPageLink('order', true);

        $record = $params === null ? null : $store->findByOrderId($params->idOrder);
        if ($params === null || $record === null || !$params->matches($record->token)) {
            $logger->warning('[return] rejected', ['id_order' => $params?->idOrder, 'reason' => 'token']);

            return $this->redirect($checkout, ['error' => [$this->notCompleted()]]);
        }

        if ($record->isPaid()) {
            return $this->redirect($this->confirmationUrl($record, $context));
        }

        $apiOrder = $this->read($record);
        if ($apiOrder !== null && OrderOutcomeRule::isPaid($apiOrder, $record->reference, $record->total)) {
            $store->markPaid($record, $apiOrder, 'return');
            $logger->info('[return] paid', ['id_order' => $record->idOrder, 'qasimha_order_id' => $apiOrder->id]);

            return $this->redirect($this->confirmationUrl($record, $context));
        }

        $status = $apiOrder?->status;
        if ($status === OrderStatus::DECLINED) {
            $store->cancel($record, OrderRecord::STATUS_DECLINED, $this->trans(
                'Qasimha declined the order (Qasimha order %id%, request %request%).',
                ['%id%' => $apiOrder->id, '%request%' => (string) $apiOrder->requestId]
            ));
            CartRestorer::restore($record, $context);
            $logger->info('[return] declined', ['id_order' => $record->idOrder, 'qasimha_order_id' => $apiOrder->id]);

            return $this->redirect($checkout, ['error' => [$this->declined()]]);
        }

        if ($params->isCancel() && ($apiOrder === null || OrderOutcomeRule::isOpen($apiOrder))) {
            $store->cancel($record, OrderRecord::STATUS_CANCELLED, $this->trans(
                'The shopper left the Qasimha checkout without paying.'
            ));
            CartRestorer::restore($record, $context);
            $logger->info('[return] cancelled', ['id_order' => $record->idOrder]);

            return $this->redirect($checkout, ['warning' => [$this->cancelled()]]);
        }

        if (in_array($status, [OrderStatus::EXPIRED, OrderStatus::CANCELLED, OrderStatus::VOIDED], true)) {
            $store->cancel($record, OrderRecord::STATUS_CANCELLED, $this->trans(
                'The Qasimha checkout ended without payment (status %status%).',
                ['%status%' => (string) $status]
            ));
            CartRestorer::restore($record, $context);
            $logger->info('[return] closed', ['id_order' => $record->idOrder, 'status' => $status]);

            return $this->redirect($checkout, ['error' => [$this->notCompleted()]]);
        }

        $store->addNote($record, $this->trans(
            'The shopper returned from Qasimha but the payment is not confirmed (status %status%).',
            ['%status%' => $status ?? 'unknown']
        ));
        $logger->info('[return] not completed', [
            'id_order' => $record->idOrder,
            'status' => $status,
            'outcome' => $params->outcome,
        ]);

        return [
            'action' => 'render',
            'vars' => [
                'qasimha_retry_url' => $apiOrder !== null && OrderOutcomeRule::isOpen($apiOrder)
                    ? (string) $apiOrder->paymentUrl
                    : '',
                'qasimha_shop_url' => (string) $context->link->getPageLink('index', true),
                'qasimha_reference' => $record->reference,
            ],
        ];
    }

    private function read(OrderRecord $record): ?ApiOrder
    {
        if ($record->qasimhaOrderId === '') {
            return null;
        }
        try {
            return $this->services->clients()->create($record->environment)->orders()->get($record->qasimhaOrderId);
        } catch (QasimhaException $exception) {
            $this->services->logger()->error('[return] could not read the order back', [
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $record->qasimhaOrderId,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);

            return null;
        }
    }

    private function confirmationUrl(OrderRecord $record, Context $context): string
    {
        $order = new Order($record->idOrder);
        $customer = new Customer((int) $order->id_customer);

        return (string) $context->link->getPageLink('order-confirmation', true, null, [
            'id_cart' => (int) $order->id_cart,
            'id_module' => (int) $this->module->id,
            'id_order' => (int) $order->id,
            'key' => (string) $customer->secure_key,
        ]);
    }

    /**
     * @param array<string, list<string>> $notifications
     * @return array{action: string, url: string, notifications: array<string, list<string>>}
     */
    private function redirect(string $url, array $notifications = []): array
    {
        return ['action' => 'redirect', 'url' => $url, 'notifications' => $notifications];
    }

    /** @param array<string, string> $parameters */
    private function trans(string $id, array $parameters = []): string
    {
        return Services::translate($this->module, $id, $parameters, Services::DOMAIN_ADMIN);
    }

    public function declined(): string
    {
        return Services::translate(
            $this->module,
            // phpcs:ignore Generic.Files.LineLength
            'Payment with Qasimha was not approved due to financial ineligibility. Please choose another payment method.',
            [],
            Services::DOMAIN_SHOP
        );
    }

    public function notCompleted(): string
    {
        return Services::translate(
            $this->module,
            'Your Qasimha payment was not completed. Please try again or choose another payment method.',
            [],
            Services::DOMAIN_SHOP
        );
    }

    public function cancelled(): string
    {
        return Services::translate(
            $this->module,
            'You cancelled the Qasimha payment. Your cart has been kept.',
            [],
            Services::DOMAIN_SHOP
        );
    }
}
