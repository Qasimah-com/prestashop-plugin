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

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;
use Qasimha\PrestaShop\Platform\AdminForm;
use Qasimha\PrestaShop\Platform\Installer;
use Qasimha\PrestaShop\Platform\Services;
use Qasimha\PrestaShop\Settings;
use Qasimha\PrestaShop\Version;
use Qasimha\PrestaShop\Widget;

if (!defined('_PS_VERSION_')) {
    exit;
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

class Qasimha extends PaymentModule
{
    private ?Services $services = null;

    public function __construct()
    {
        $this->name = 'qasimha';
        $this->tab = 'payments_gateways';
        $this->version = class_exists(Version::class) ? Version::MODULE : '0.1.0';
        $this->author = 'Qasimha';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;
        $this->controllers = ['validation', 'return', 'cancel', 'webhook'];
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        parent::__construct();

        $this->displayName = $this->trans('Qasimha — pay in instalments', [], 'Modules.Qasimha.Admin');
        $this->description = $this->trans(
            'Accept Qasimha, pay in instalments, at checkout. The shopper completes the payment on the Qasimha hosted checkout and returns to your store.',
            [],
            'Modules.Qasimha.Admin'
        );
        $this->confirmUninstall = $this->trans(
            'Uninstall the Qasimha module? Orders and their Qasimha references stay in the database.',
            [],
            'Modules.Qasimha.Admin'
        );
        if (!class_exists(Services::class)) {
            $this->warning = $this->trans(
                'The vendor directory is missing. Install the release zip, or run "composer install --no-dev" in the module directory.',
                [],
                'Modules.Qasimha.Admin'
            );
        }
    }

    public function install(): bool
    {
        if (!class_exists(Installer::class)) {
            $this->_errors[] = $this->trans(
                'The vendor directory is missing. Install the release zip, or run "composer install --no-dev" in the module directory.',
                [],
                'Modules.Qasimha.Admin'
            );

            return false;
        }

        return parent::install() && Installer::install($this);
    }

    public function uninstall(): bool
    {
        return Installer::uninstall() && parent::uninstall();
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function getContent(): string
    {
        return (new AdminForm($this, $this->services()))->render();
    }

    public function services(): Services
    {
        if ($this->services === null) {
            $this->services = new Services($this);
        }

        return $this->services;
    }

    /**
     * @param array{cart?: Cart} $params
     * @return list<PaymentOption>
     */
    public function hookPaymentOptions(array $params): array
    {
        $cart = $params['cart'] ?? null;
        if (!$this->active || !$cart instanceof Cart || !$this->isAvailableForCart($cart)) {
            return [];
        }
        $this->context->smarty->assign(['qasimha_lang' => $this->services()->language()]);

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->trans('Pay in instalments with Qasimha', [], 'Modules.Qasimha.Shop'))
            ->setAction($this->context->link->getModuleLink($this->name, 'validation', [], true))
            ->setInputs(['token' => ['name' => 'token', 'type' => 'hidden', 'value' => Tools::getToken(false)]])
            ->setAdditionalInformation($this->fetch('module:qasimha/views/templates/hook/payment_option.tpl'))
            ->setLogo(Media::getMediaPath(_PS_MODULE_DIR_ . $this->name . '/logo.png'));

        return [$option];
    }

    /** @param array{order?: Order} $params */
    public function hookDisplayPaymentReturn(array $params): string
    {
        $order = $params['order'] ?? null;
        if (!$this->active || !$order instanceof Order || $order->module !== $this->name) {
            return '';
        }
        $record = $this->services()->orderStore()->findByOrderId((int) $order->id);
        $this->context->smarty->assign([
            'qasimha_reference' => (string) $order->reference,
            'qasimha_order_id' => $record === null ? '' : $record->qasimhaOrderId,
            'qasimha_paid' => $record !== null && $record->isPaid(),
        ]);

        return $this->fetch('module:qasimha/views/templates/hook/payment_return.tpl');
    }

    public function hookDisplayHeader(): void
    {
        $controller = $this->context->controller;
        if (!$this->active || $controller === null || !$this->widgetOnPage((string) ($controller->php_self ?? ''))) {
            return;
        }
        $settings = $this->services()->settings();
        Media::addJsDef([
            'qasimhaWidgetConfig' => Widget::config((string) $settings->publishableKey(), $this->services()->language()),
        ]);
        $controller->registerJavascript(
            'modules-qasimha-widget',
            'modules/' . $this->name . '/views/js/qasimha-widget.js',
            ['position' => 'bottom', 'priority' => 200, 'attributes' => 'defer']
        );
    }

    /** @param array<string, mixed> $params */
    public function hookDisplayProductPriceBlock(array $params): string
    {
        if (($params['type'] ?? '') !== 'after_price' || !$this->widgetOnPage('product')) {
            return '';
        }
        $product = $params['product'] ?? null;
        if (!is_array($product) && !$product instanceof ArrayAccess) {
            return '';
        }
        if ((int) ($product['id_product'] ?? 0) !== (int) Tools::getValue('id_product')) {
            return '';
        }

        return $this->widget($product['price_amount'] ?? null);
    }

    /** @param array<string, mixed> $params */
    public function hookDisplayShoppingCartFooter(array $params): string
    {
        if (!$this->widgetOnPage('cart')) {
            return '';
        }
        $cart = $params['cart'] ?? $this->context->cart;
        if (!$cart instanceof Cart) {
            return '';
        }

        return $this->widget($cart->getOrderTotal(true, Cart::BOTH));
    }

    /** @param array<string, mixed> $params */
    public function hookActionOrderStatusPostUpdate(array $params): void
    {
        $state = $params['newOrderStatus'] ?? null;
        $idOrder = (int) ($params['id_order'] ?? 0);
        if (!$state instanceof OrderState || $idOrder <= 0) {
            return;
        }
        try {
            $record = $this->services()->orderStore()->findByOrderId($idOrder);
            if ($record === null) {
                return;
            }
            if ((int) $state->id === (int) Configuration::get('PS_OS_CANCELED')) {
                $this->services()->fulfilment()->cancelOpen($record);

                return;
            }
            if ($state->shipped || $state->delivery) {
                $this->services()->fulfilment()->fulfil($record);
            }
        } catch (Throwable $exception) {
            $this->services()->logger()->error('[status] hook failed', [
                'id_order' => $idOrder,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** @param array<string, mixed> $params */
    public function hookActionOrderSlipAdd(array $params): void
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order) {
            return;
        }
        try {
            $record = $this->services()->orderStore()->findByOrderId((int) $order->id);
            if ($record === null) {
                return;
            }
            $amount = $this->latestSlipAmount($order);
            $outcome = $this->services()->fulfilment()->refund($record, $amount, '');
            if ($outcome->accepted) {
                $this->flash('success', $outcome->message);
            } else {
                $this->flash('error', $this->trans(
                    'Qasimha did not accept the refund of %amount%: %message%. The credit slip exists in PrestaShop only.',
                    ['%amount%' => $this->services()->formatPrice($amount), '%message%' => $outcome->message],
                    'Modules.Qasimha.Admin'
                ));
            }
        } catch (Throwable $exception) {
            $this->services()->logger()->error('[refund] hook failed', [
                'id_order' => (int) $order->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** @param array<string, mixed> $params */
    public function hookDisplayAdminOrderSide(array $params): string
    {
        $idOrder = (int) ($params['id_order'] ?? 0);
        if ($idOrder <= 0) {
            return '';
        }
        $record = $this->services()->orderStore()->findByOrderId($idOrder);
        if ($record === null) {
            return '';
        }
        $this->context->smarty->assign([
            'qasimha_record' => [
                'qasimha_order_id' => $record->qasimhaOrderId,
                'reference' => $record->reference,
                'environment' => $record->environment,
                'status' => $record->status,
                'fulfilled' => $record->fulfilled,
            ],
        ]);

        return $this->fetch('module:qasimha/views/templates/admin/order_side.tpl');
    }

    public function isAvailableForCart(Cart $cart): bool
    {
        $settings = $this->services()->settings();
        if (!$settings->isReady() || !$this->checkCurrency($cart)) {
            return false;
        }

        return $settings->amountAllowed((float) $cart->getOrderTotal(true, Cart::BOTH));
    }

    public function isPaymentModuleAuthorized(): bool
    {
        foreach (Module::getPaymentModules() as $module) {
            if (($module['name'] ?? '') === $this->name) {
                return true;
            }
        }

        return false;
    }

    public function checkCurrency(Cart $cart): bool
    {
        $currency = new Currency((int) $cart->id_currency);
        if (strtoupper((string) $currency->iso_code) !== Settings::CURRENCY) {
            return false;
        }
        $allowed = $this->getCurrency((int) $cart->id_currency);
        if (!is_array($allowed)) {
            return false;
        }
        foreach ($allowed as $row) {
            if ((int) $currency->id === (int) ($row['id_currency'] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    private function widgetOnPage(string $page): bool
    {
        $settings = $this->services()->settings();
        if (!$settings->isEnabled() || $settings->publishableKey() === null || $settings->publishableKeyMismatch()) {
            return false;
        }
        $currency = $this->context->currency;
        if ($currency === null || strtoupper((string) $currency->iso_code) !== Settings::CURRENCY) {
            return false;
        }

        return match ($page) {
            'product' => $settings->showWidgetOnProduct(),
            'cart' => $settings->showWidgetOnCart(),
            'order' => true,
            default => false,
        };
    }

    private function widget(mixed $amount): string
    {
        $formatted = Widget::amount($amount);
        if ($formatted === null) {
            return '';
        }
        $this->context->smarty->assign([
            'qasimha_amount' => $formatted,
            'qasimha_lang' => $this->services()->language(),
        ]);

        return $this->fetch('module:qasimha/views/templates/hook/widget.tpl');
    }

    private function latestSlipAmount(Order $order): float
    {
        $latest = null;
        foreach ((array) OrderSlip::getOrdersSlip((int) $order->id_customer, (int) $order->id) as $slip) {
            if (!is_array($slip)) {
                continue;
            }
            if ($latest === null || (int) $slip['id_order_slip'] > (int) $latest['id_order_slip']) {
                $latest = $slip;
            }
        }
        if ($latest === null) {
            return 0.0;
        }
        $products = (float) ($latest['total_products_tax_incl'] ?? $latest['amount'] ?? 0);
        $shipping = (float) ($latest['total_shipping_tax_incl'] ?? $latest['shipping_cost_amount'] ?? 0);

        return $products + $shipping;
    }

    private function flash(string $type, string $message): void
    {
        try {
            $session = $this->get('session');
            if (is_object($session) && method_exists($session, 'getFlashBag')) {
                $session->getFlashBag()->add($type, $message);
            }
        } catch (Throwable) {
        }
    }
}
