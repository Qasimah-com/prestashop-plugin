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

use Configuration;
use Context;
use Db;
use Order;
use OrderHistory;
use Qasimha\Model\Order as ApiOrder;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\OrderStoreInterface;
use Qasimha\PrestaShop\Texts;
use Validate;

/**
 * The qasimha_order table plus the PrestaShop order state changes it drives. A cart split over
 * several carriers gives several orders with one reference; they are moved together.
 */
final class DbOrderStore implements OrderStoreInterface
{
    public const TABLE = 'qasimha_order';

    public function __construct(private readonly OrderNotes $notes, private readonly Texts $texts)
    {
    }

    public function insert(Order $order, string $token, string $environment): void
    {
        Db::getInstance()->insert(self::TABLE, [
            'id_order' => (int) $order->id,
            'id_cart' => (int) $order->id_cart,
            'qasimha_order_id' => '',
            'reference' => pSQL((string) $order->reference),
            'token' => pSQL($token),
            'environment' => pSQL($environment),
            'status' => pSQL(OrderRecord::STATUS_AWAITING),
            'fulfilled' => 0,
            'created' => date('Y-m-d H:i:s'),
        ], false, true, Db::REPLACE);
    }

    public function link(string $reference, string $qasimhaOrderId): void
    {
        Db::getInstance()->update(
            self::TABLE,
            ['qasimha_order_id' => pSQL($qasimhaOrderId)],
            '`reference` = \'' . pSQL($reference) . '\''
        );
    }

    public function findByOrderId(int $idOrder): ?OrderRecord
    {
        return $this->find('`id_order` = ' . $idOrder);
    }

    public function findByQasimhaOrderId(string $qasimhaOrderId): ?OrderRecord
    {
        if ($qasimhaOrderId === '') {
            return null;
        }

        return $this->find('`qasimha_order_id` = \'' . pSQL($qasimhaOrderId) . '\'');
    }

    public function findByReference(string $reference): ?OrderRecord
    {
        if ($reference === '') {
            return null;
        }

        return $this->find('`reference` = \'' . pSQL($reference) . '\'');
    }

    public function findOpenByCart(int $idCart): ?OrderRecord
    {
        return $this->find('`id_cart` = ' . $idCart . ' AND `status` = \'' . pSQL(OrderRecord::STATUS_AWAITING) . '\'');
    }

    public function markPaid(OrderRecord $record, ApiOrder $apiOrder, string $via): bool
    {
        $db = Db::getInstance();
        $db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE . '`'
            . ' SET `status` = \'' . pSQL(OrderRecord::STATUS_PAID) . '\','
            . ' `qasimha_order_id` = \'' . pSQL($apiOrder->id) . '\''
            . ' WHERE `reference` = \'' . pSQL($record->reference) . '\''
            . ' AND `status` <> \'' . pSQL(OrderRecord::STATUS_PAID) . '\''
        );
        if ((int) $db->Affected_Rows() < 1) {
            return false;
        }

        $paidState = (int) Configuration::get('PS_OS_PAYMENT');
        foreach ($this->orders($record->reference) as $order) {
            if ((int) $order->getCurrentState() === $paidState) {
                continue;
            }
            $order->addOrderPayment((float) $order->total_paid_tax_incl, null, $apiOrder->id);
            $this->changeState($order, $paidState, true);
        }
        $this->addNote($record, $this->texts->trans(
            'Payment confirmed by Qasimha via %via% (Qasimha order %id%, request %request%).',
            ['%via%' => $via, '%id%' => $apiOrder->id, '%request%' => (string) $apiOrder->requestId]
        ));

        return true;
    }

    public function cancel(OrderRecord $record, string $status, string $note): bool
    {
        $stateId = (int) Configuration::get($status === OrderRecord::STATUS_ERROR ? 'PS_OS_ERROR' : 'PS_OS_CANCELED');
        $changed = false;
        foreach ($this->orders($record->reference) as $order) {
            if ((int) $order->getCurrentState() === $stateId) {
                continue;
            }
            $this->changeState($order, $stateId, false);
            $changed = true;
        }
        $this->setStatus($record, $status);
        $this->addNote($record, $note);

        return $changed;
    }

    public function markRefunded(OrderRecord $record, string $note): bool
    {
        $stateId = (int) Configuration::get('PS_OS_REFUND');
        $changed = false;
        foreach ($this->orders($record->reference) as $order) {
            if ((int) $order->getCurrentState() === $stateId) {
                continue;
            }
            $this->changeState($order, $stateId, false);
            $changed = true;
        }
        $this->setStatus($record, OrderRecord::STATUS_REFUNDED);
        $this->addNote($record, $note);

        return $changed;
    }

    public function markFulfilled(OrderRecord $record): void
    {
        Db::getInstance()->update(
            self::TABLE,
            ['fulfilled' => 1],
            '`reference` = \'' . pSQL($record->reference) . '\''
        );
    }

    public function setStatus(OrderRecord $record, string $status): void
    {
        Db::getInstance()->update(
            self::TABLE,
            ['status' => pSQL($status)],
            '`reference` = \'' . pSQL($record->reference) . '\''
        );
    }

    public function addNote(OrderRecord $record, string $note): void
    {
        $this->notes->add($record->idOrder, $note);
    }

    /** @return list<Order> */
    public function orders(string $reference): array
    {
        $orders = [];
        foreach (Order::getByReference($reference) as $order) {
            if ($order instanceof Order && Validate::isLoadedObject($order)) {
                $orders[] = $order;
            }
        }

        return $orders;
    }

    private function find(string $where): ?OrderRecord
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where . ' ORDER BY `id_order` ASC'
        );
        if (!is_array($row) || $row === []) {
            return null;
        }
        $reference = (string) $row['reference'];
        $total = (float) Db::getInstance()->getValue(
            'SELECT SUM(`total_paid_tax_incl`) FROM `' . _DB_PREFIX_ . 'orders`'
            . ' WHERE `reference` = \'' . pSQL($reference) . '\''
        );

        return new OrderRecord(
            (int) $row['id_order'],
            (int) $row['id_cart'],
            (string) $row['qasimha_order_id'],
            $reference,
            (string) $row['token'],
            (string) $row['environment'],
            (string) $row['status'],
            (bool) $row['fulfilled'],
            $total
        );
    }

    private function changeState(Order $order, int $stateId, bool $useExistingPayment): void
    {
        $employee = Context::getContext()->employee;
        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        $history->id_employee = $employee === null ? 0 : (int) $employee->id;
        $history->changeIdOrderState($stateId, $order, $useExistingPayment);
        $history->addWithemail(true);
    }
}
