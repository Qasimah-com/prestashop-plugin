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
use CustomerMessage;
use CustomerThread;
use Employee;
use Order;
use PrestaShopLogger;
use Throwable;
use Tools;
use Validate;

/**
 * Private notes on the order page (the order's customer thread, private flag) plus a line in the
 * shop log attached to the order. Notes never carry keys or a decline reason.
 */
final class OrderNotes
{
    public function add(int $idOrder, string $text): void
    {
        $text = trim($text);
        if ($idOrder <= 0 || $text === '') {
            return;
        }
        try {
            $order = new Order($idOrder);
            if (Validate::isLoadedObject($order)) {
                $this->addThreadMessage($order, $text);
            }
        } catch (Throwable $exception) {
            PrestaShopLogger::addLog(
                '[Qasimha] order note failed: ' . $exception->getMessage(),
                2,
                null,
                'Order',
                $idOrder,
                true
            );
        }
        PrestaShopLogger::addLog('[Qasimha] ' . $text, 1, null, 'Order', $idOrder, true);
    }

    private function addThreadMessage(Order $order, string $text): void
    {
        $customer = new Customer((int) $order->id_customer);
        $idThread = (int) CustomerThread::getIdCustomerThreadByEmailAndIdOrder(
            (string) $customer->email,
            (int) $order->id
        );
        if ($idThread <= 0) {
            $thread = new CustomerThread();
            $thread->id_contact = 0;
            $thread->id_customer = (int) $order->id_customer;
            $thread->id_shop = (int) $order->id_shop;
            $thread->id_order = (int) $order->id;
            $thread->id_lang = (int) $order->id_lang;
            $thread->email = (string) $customer->email;
            $thread->status = 'open';
            $thread->token = Tools::passwdGen(12);
            $thread->add();
            $idThread = (int) $thread->id;
        }
        $message = new CustomerMessage();
        $message->id_customer_thread = $idThread;
        $message->id_employee = $this->employeeId();
        $message->message = $text;
        $message->private = true;
        $message->add();
    }

    /** The acting employee, else the shop owner, so a system note is never shown as the customer's words. */
    private function employeeId(): int
    {
        $employee = Context::getContext()->employee;
        if ($employee !== null && (int) $employee->id > 0) {
            return (int) $employee->id;
        }
        $owners = Employee::getEmployeesByProfile((int) _PS_ADMIN_PROFILE_, true);

        return is_array($owners) && isset($owners[0]['id_employee']) ? (int) $owners[0]['id_employee'] : 0;
    }
}
