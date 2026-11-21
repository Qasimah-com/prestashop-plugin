<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Support;

use LogicException;
use Qasimha\Model\Order;
use Qasimha\PrestaShop\OrderRecord;
use Qasimha\PrestaShop\OrderStoreInterface;

/**
 * In-memory stand-in for the qasimha_order table and the PrestaShop order it drives.
 */
final class FakeOrderStore implements OrderStoreInterface
{
    private const CLOSED = [OrderRecord::STATUS_CANCELLED, OrderRecord::STATUS_DECLINED, OrderRecord::STATUS_ERROR];

    /** @var array<int, OrderRecord> */
    public array $records = [];

    /** @var array<int, list<string>> */
    public array $notes = [];

    /** @var list<array{0: string, 1: int, 2: string}> */
    public array $events = [];

    public function add(OrderRecord $record): OrderRecord
    {
        $this->records[$record->idOrder] = $record;

        return $record;
    }

    public function get(int $idOrder): OrderRecord
    {
        return $this->records[$idOrder] ?? throw new LogicException('No record ' . $idOrder);
    }

    /** @return list<string> */
    public function notesFor(int $idOrder): array
    {
        return $this->notes[$idOrder] ?? [];
    }

    public function findByOrderId(int $idOrder): ?OrderRecord
    {
        return $this->records[$idOrder] ?? null;
    }

    public function findByQasimhaOrderId(string $qasimhaOrderId): ?OrderRecord
    {
        foreach ($this->records as $record) {
            if ($qasimhaOrderId !== '' && $record->qasimhaOrderId === $qasimhaOrderId) {
                return $record;
            }
        }

        return null;
    }

    public function findByReference(string $reference): ?OrderRecord
    {
        foreach ($this->records as $record) {
            if ($reference !== '' && $record->reference === $reference) {
                return $record;
            }
        }

        return null;
    }

    public function markPaid(OrderRecord $record, Order $apiOrder, string $via): bool
    {
        $current = $this->get($record->idOrder);
        if ($current->isPaid()) {
            return false;
        }
        $this->records[$record->idOrder] = $current->with([
            'status' => OrderRecord::STATUS_PAID,
            'qasimhaOrderId' => $apiOrder->id,
        ]);
        $this->events[] = ['paid', $record->idOrder, $via];
        $this->notes[$record->idOrder][] = 'paid via ' . $via;

        return true;
    }

    public function cancel(OrderRecord $record, string $status, string $note): bool
    {
        $current = $this->get($record->idOrder);
        $changed = !in_array($current->status, self::CLOSED, true);
        $this->records[$record->idOrder] = $current->with(['status' => $status]);
        $this->events[] = ['cancel', $record->idOrder, $status];
        $this->notes[$record->idOrder][] = $note;

        return $changed;
    }

    public function markRefunded(OrderRecord $record, string $note): bool
    {
        $current = $this->get($record->idOrder);
        $changed = $current->status !== OrderRecord::STATUS_REFUNDED;
        $this->records[$record->idOrder] = $current->with(['status' => OrderRecord::STATUS_REFUNDED]);
        $this->events[] = ['refunded', $record->idOrder, ''];
        $this->notes[$record->idOrder][] = $note;

        return $changed;
    }

    public function markFulfilled(OrderRecord $record): void
    {
        $this->records[$record->idOrder] = $this->get($record->idOrder)->with(['fulfilled' => true]);
        $this->events[] = ['fulfilled', $record->idOrder, ''];
    }

    public function setStatus(OrderRecord $record, string $status): void
    {
        $this->records[$record->idOrder] = $this->get($record->idOrder)->with(['status' => $status]);
        $this->events[] = ['status', $record->idOrder, $status];
    }

    public function addNote(OrderRecord $record, string $note): void
    {
        $this->notes[$record->idOrder][] = $note;
    }
}
