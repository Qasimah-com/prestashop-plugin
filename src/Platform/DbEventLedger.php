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

use Db;
use Qasimha\PrestaShop\EventLedgerInterface;

/**
 * The qasimha_webhook_event table: one row per handled event id, kept for a month.
 */
final class DbEventLedger implements EventLedgerInterface
{
    public const TABLE = 'qasimha_webhook_event';
    public const RETENTION_DAYS = 30;

    public function seen(string $eventId): bool
    {
        $count = Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `event_id` = \'' . pSQL($eventId) . '\''
        );

        return (int) $count > 0;
    }

    public function remember(string $eventId): void
    {
        $db = Db::getInstance();
        $db->insert(self::TABLE, [
            'event_id' => pSQL($eventId),
            'created' => date('Y-m-d H:i:s'),
        ], false, true, Db::INSERT_IGNORE);
        if (random_int(1, 50) === 1) {
            $db->execute(
                'DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '`'
                . ' WHERE `created` < DATE_SUB(NOW(), INTERVAL ' . self::RETENTION_DAYS . ' DAY)'
            );
        }
    }
}
