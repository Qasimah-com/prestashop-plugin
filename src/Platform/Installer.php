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
use Db;
use Language;
use Module;
use OrderState;
use Qasimha\PrestaShop\Settings;

/**
 * Tables, the "awaiting checkout" order state, configuration defaults and hooks.
 */
final class Installer
{
    public const HOOKS = [
        'paymentOptions',
        'displayPaymentReturn',
        'actionOrderSlipAdd',
        'actionOrderStatusPostUpdate',
        'displayProductPriceBlock',
        'displayShoppingCartFooter',
        'displayHeader',
        'displayAdminOrderSide',
    ];

    private function __construct()
    {
    }

    public static function install(Module $module): bool
    {
        if (!self::createTables() || !self::createOrderState($module) || !self::defaults()) {
            return false;
        }
        foreach (self::HOOKS as $hook) {
            if (!$module->registerHook($hook)) {
                return false;
            }
        }

        return true;
    }

    public static function uninstall(): bool
    {
        $db = Db::getInstance();
        $ok = $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'qasimha_webhook_event`')
            && $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'qasimha_order`');
        $stateId = (int) Configuration::get(Settings::ORDER_STATE_AWAITING);
        if ($stateId > 0) {
            $state = new OrderState($stateId);
            if ((int) $state->id === $stateId) {
                $state->deleted = true;
                $state->update();
            }
        }
        foreach (Settings::KEYS as $key) {
            Configuration::deleteByName($key);
        }

        return $ok;
    }

    private static function createTables(): bool
    {
        $db = Db::getInstance();
        $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';

        return $db->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'qasimha_order` ('
            . '`id_order` INT UNSIGNED NOT NULL,'
            . '`id_cart` INT UNSIGNED NOT NULL,'
            . '`qasimha_order_id` VARCHAR(64) NOT NULL DEFAULT "",'
            . '`reference` VARCHAR(255) NOT NULL,'
            . '`token` CHAR(64) NOT NULL,'
            . '`environment` VARCHAR(16) NOT NULL,'
            . '`status` VARCHAR(32) NOT NULL DEFAULT "awaiting",'
            . '`fulfilled` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,'
            . '`created` DATETIME NOT NULL,'
            . 'PRIMARY KEY (`id_order`),'
            . 'KEY `qasimha_order_id` (`qasimha_order_id`),'
            . 'KEY `reference` (`reference`(191)),'
            . 'KEY `id_cart` (`id_cart`)'
            . ') ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4'
        ) && $db->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'qasimha_webhook_event` ('
            . '`event_id` VARCHAR(128) NOT NULL,'
            . '`created` DATETIME NOT NULL,'
            . 'PRIMARY KEY (`event_id`)'
            . ') ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    private static function createOrderState(Module $module): bool
    {
        $existing = (int) Db::getInstance()->getValue(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state`'
            . ' WHERE `module_name` = \'' . pSQL($module->name) . '\' AND `deleted` = 0'
        );
        if ($existing > 0) {
            return Configuration::updateValue(Settings::ORDER_STATE_AWAITING, $existing);
        }

        $state = new OrderState();
        $state->name = [];
        $state->template = [];
        foreach (Language::getLanguages(false) as $language) {
            $id = (int) $language['id_lang'];
            $state->name[$id] = Settings::language((string) $language['iso_code']) === 'ar'
                ? 'قسّمها — بانتظار إتمام الدفع'
                : 'Qasimha — awaiting checkout';
            $state->template[$id] = '';
        }
        $state->send_email = false;
        $state->color = '#34209E';
        $state->hidden = false;
        $state->delivery = false;
        $state->logable = false;
        $state->invoice = false;
        $state->paid = false;
        $state->pdf_invoice = false;
        $state->pdf_delivery = false;
        $state->shipped = false;
        $state->unremovable = true;
        $state->module_name = $module->name;
        if (!$state->add()) {
            return false;
        }
        $logo = _PS_MODULE_DIR_ . $module->name . '/logo.png';
        if (defined('_PS_ORDER_STATE_IMG_DIR_') && is_file($logo) && is_writable(_PS_ORDER_STATE_IMG_DIR_)) {
            @copy($logo, _PS_ORDER_STATE_IMG_DIR_ . (int) $state->id . '.gif');
        }

        return Configuration::updateValue(Settings::ORDER_STATE_AWAITING, (int) $state->id);
    }

    private static function defaults(): bool
    {
        $defaults = [
            Settings::ENABLED => 0,
            Settings::ENVIRONMENT => Settings::ENV_SANDBOX,
            Settings::WIDGET_PRODUCT => 1,
            Settings::WIDGET_CART => 1,
            Settings::DEBUG => 0,
            Settings::MIN_AMOUNT => '',
            Settings::MAX_AMOUNT => '',
        ];
        foreach ($defaults as $key => $value) {
            if (Configuration::hasKey($key)) {
                continue;
            }
            if (!Configuration::updateValue($key, $value)) {
                return false;
            }
        }

        return true;
    }
}
