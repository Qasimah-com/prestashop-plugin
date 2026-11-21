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

use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use Qasimha\PrestaShop\OrderOutcomeRule;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\Platform\CartRestorer;
use Qasimha\PrestaShop\Platform\OrderSnapshot;
use Qasimha\PrestaShop\Platform\ReturnFlow;
use Qasimha\PrestaShop\ReturnUrlBuilder;
use Qasimha\PrestaShop\SessionRequestBuilder;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The checkout's POST: create the PrestaShop order in the awaiting state, create the Qasimha
 * session from it and send the shopper to the hosted checkout.
 */
class QasimhaValidationModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    public function postProcess(): void
    {
        /** @var Qasimha $module */
        $module = $this->module;
        $services = $module->services();
        $logger = $services->logger();
        $cart = $this->context->cart;
        $checkout = (string) $this->context->link->getPageLink('order', true);

        if (
            !$module->active
            || !Validate::isLoadedObject($cart)
            || (int) $cart->id_customer === 0
            || (int) $cart->id_address_delivery === 0
            || (int) $cart->id_address_invoice === 0
        ) {
            Tools::redirect($checkout);
        }
        if (!hash_equals((string) Tools::getToken(false), (string) Tools::getValue('token'))) {
            $this->errors[] = $this->trans('Invalid security token. Please try again.', [], 'Modules.Qasimha.Shop');
            $this->redirectWithNotifications($checkout);
        }
        if (!$module->isPaymentModuleAuthorized() || !$module->isAvailableForCart($cart)) {
            $this->errors[] = $this->trans(
                'This payment method is not available for your order.',
                [],
                'Modules.Qasimha.Shop'
            );
            $this->redirectWithNotifications($checkout);
        }
        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect($checkout);
        }

        $store = $services->orderStore();
        $flow = new ReturnFlow($module, $services);
        if ($cart->orderExists()) {
            $this->resumeExisting($store->findOpenByCart((int) $cart->id), $flow);
        }

        $settings = $services->settings();
        try {
            $module->validateOrder(
                (int) $cart->id,
                $settings->awaitingOrderStateId(),
                (float) $cart->getOrderTotal(true, Cart::BOTH),
                $module->displayName,
                null,
                [],
                (int) $cart->id_currency,
                false,
                $customer->secure_key
            );
        } catch (Throwable $exception) {
            $logger->error('[checkout] order validation failed', [
                'id_cart' => (int) $cart->id,
                'error' => $exception->getMessage(),
            ]);
            $this->errors[] = $flow->notCompleted();
            $this->redirectWithNotifications($checkout);
        }

        $reference = (string) $module->currentOrderReference;
        $orders = $store->orders($reference);
        if ($orders === []) {
            $logger->error('[checkout] no order for reference', ['reference' => $reference]);
            $this->errors[] = $flow->notCompleted();
            $this->redirectWithNotifications($checkout);
        }
        $token = ReturnUrlBuilder::token();
        foreach ($orders as $order) {
            $store->insert($order, $token, $settings->environment());
        }
        $record = $store->findByOrderId((int) $orders[0]->id);
        if ($record === null) {
            $this->errors[] = $flow->notCompleted();
            $this->redirectWithNotifications($checkout);
        }
        $urls = $services->returnUrls()->urls($record->idOrder, $token);

        try {
            $request = SessionRequestBuilder::build(OrderSnapshot::fromOrders($orders, $urls));
            $session = $services->clients()->create()->checkout()->createSession($request);
        } catch (DuplicateOrderReferenceException $exception) {
            $logger->warning('[checkout] duplicate order reference', [
                'id_order' => $record->idOrder,
                'reference' => $reference,
                'existing_order_id' => $exception->existingOrderId,
                'requestId' => $exception->requestId,
            ]);
            if ($exception->existingPaymentUrl !== null && $exception->existingPaymentUrl !== '') {
                if ($exception->existingOrderId !== null) {
                    $store->link($reference, $exception->existingOrderId);
                }
                Tools::redirect($exception->existingPaymentUrl);
            }
            $this->fail($record, OrderRecord::STATUS_ERROR, $this->trans(
                'Qasimha already holds reference %reference% (request %request%).',
                ['%reference%' => $reference, '%request%' => (string) $exception->requestId],
                'Modules.Qasimha.Admin'
            ), $flow->notCompleted(), $checkout);
        } catch (OrderDeclinedException $exception) {
            if ($exception->orderId !== null) {
                $store->link($reference, $exception->orderId);
            }
            $logger->info('[checkout] declined', [
                'id_order' => $record->idOrder,
                'qasimha_order_id' => $exception->orderId,
                'requestId' => $exception->requestId,
            ]);
            $this->fail($record, OrderRecord::STATUS_DECLINED, $this->trans(
                'Qasimha declined the order (Qasimha order %id%, reference %reference%, request %request%).',
                [
                    '%id%' => (string) $exception->orderId,
                    '%reference%' => $reference,
                    '%request%' => (string) $exception->requestId,
                ],
                'Modules.Qasimha.Admin'
            ), $flow->declined(), $checkout);
        } catch (ValidationException $exception) {
            $fields = array_map(static fn ($error): string => $error->field, $exception->errors);
            $logger->warning('[checkout] request refused locally', [
                'id_order' => $record->idOrder,
                'reference' => $reference,
                'fields' => $fields,
            ]);
            $this->fail($record, OrderRecord::STATUS_ERROR, $this->trans(
                'Qasimha refused the order before sending: %fields%.',
                ['%fields%' => implode(', ', $fields)],
                'Modules.Qasimha.Admin'
            ), $flow->notCompleted(), $checkout);
        } catch (QasimhaException $exception) {
            $logger->error('[checkout] session creation failed', [
                'id_order' => $record->idOrder,
                'reference' => $reference,
                'code' => $exception->errorCode,
                'status' => $exception->httpStatus,
                'requestId' => $exception->requestId,
            ]);
            $this->fail($record, OrderRecord::STATUS_ERROR, $this->trans(
                'Qasimha could not create the checkout session (code %code%, request %request%).',
                ['%code%' => (string) $exception->errorCode, '%request%' => (string) $exception->requestId],
                'Modules.Qasimha.Admin'
            ), $flow->notCompleted(), $checkout);
        }

        $store->link($reference, $session->orderId);
        $store->addNote($record, $this->trans(
            'Qasimha checkout session created (Qasimha order %id%, reference %reference%, request %request%).',
            [
                '%id%' => $session->orderId,
                '%reference%' => $reference,
                '%request%' => (string) $session->requestId,
            ],
            'Modules.Qasimha.Admin'
        ));
        $logger->info('[checkout] session created', [
            'id_order' => $record->idOrder,
            'qasimha_order_id' => $session->orderId,
            'reference' => $reference,
            'requestId' => $session->requestId,
        ]);

        if ($session->paymentUrl === null || $session->paymentUrl === '') {
            $this->fail($record, OrderRecord::STATUS_ERROR, $this->trans(
                'Qasimha answered without a payment URL (Qasimha order %id%).',
                ['%id%' => $session->orderId],
                'Modules.Qasimha.Admin'
            ), $flow->notCompleted(), $checkout);
        }
        Tools::redirect($session->paymentUrl);
    }

    /** The cart already has an order from an earlier attempt: send the shopper back to its open checkout when there is one. */
    private function resumeExisting(?OrderRecord $record, ReturnFlow $flow): void
    {
        /** @var Qasimha $module */
        $module = $this->module;
        $checkout = (string) $this->context->link->getPageLink('order', true);
        if ($record !== null && $record->qasimhaOrderId !== '') {
            try {
                $client = $module->services()->clients()->create($record->environment);
                $apiOrder = $client->orders()->get($record->qasimhaOrderId);
                $url = (string) $apiOrder->paymentUrl;
                if (OrderOutcomeRule::isOpen($apiOrder) && $url !== '') {
                    Tools::redirect($url);
                }
            } catch (QasimhaException $exception) {
                $module->services()->logger()->error('[checkout] could not read the existing order', [
                    'id_order' => $record->idOrder,
                    'code' => $exception->errorCode,
                    'requestId' => $exception->requestId,
                ]);
            }
        }
        $this->errors[] = $flow->notCompleted();
        $this->redirectWithNotifications($checkout);
    }

    private function fail(OrderRecord $record, string $status, string $note, string $shopperMessage, string $url): void
    {
        /** @var Qasimha $module */
        $module = $this->module;
        $module->services()->orderStore()->cancel($record, $status, $note);
        CartRestorer::restore($record, $this->context);
        $this->errors[] = $shopperMessage;
        $this->redirectWithNotifications($url);
    }
}
