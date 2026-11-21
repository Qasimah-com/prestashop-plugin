<?php

declare(strict_types=1);

namespace Qasimha\PrestaShop\Tests\Support;

use Qasimha\PrestaShop\EventLedgerInterface;

final class FakeEventLedger implements EventLedgerInterface
{
    /** @var array<string, true> */
    public array $seen = [];

    public function seen(string $eventId): bool
    {
        return isset($this->seen[$eventId]);
    }

    public function remember(string $eventId): void
    {
        $this->seen[$eventId] = true;
    }
}
