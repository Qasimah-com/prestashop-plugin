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

use Qasimha\PrestaShop\Platform\ReturnFlow;
use Qasimha\PrestaShop\ReturnParams;
use Qasimha\PrestaShop\ReturnUrlBuilder;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The cancel return URL of the hosted checkout: the shopper left before paying.
 */
class QasimhaCancelModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /** @var array<string, mixed> */
    private array $vars = [];

    public function postProcess(): void
    {
        /** @var Qasimha $module */
        $module = $this->module;
        $outcome = (new ReturnFlow($module, $module->services()))->handle(ReturnParams::fromQuery([
            ReturnUrlBuilder::PARAM_ORDER => Tools::getValue(ReturnUrlBuilder::PARAM_ORDER),
            ReturnUrlBuilder::PARAM_TOKEN => Tools::getValue(ReturnUrlBuilder::PARAM_TOKEN),
            ReturnUrlBuilder::PARAM_OUTCOME => Tools::getValue(ReturnUrlBuilder::PARAM_OUTCOME),
        ]), $this->context);

        if ($outcome['action'] === 'redirect') {
            $notifications = $outcome['notifications'] ?? [];
            $this->errors = $notifications['error'] ?? [];
            $this->warning = $notifications['warning'] ?? [];
            $this->success = $notifications['success'] ?? [];
            $this->redirectWithNotifications((string) $outcome['url']);
        }
        $this->vars = $outcome['vars'] ?? [];
    }

    public function initContent(): void
    {
        parent::initContent();
        $this->context->smarty->assign($this->vars);
        $this->setTemplate('module:qasimha/views/templates/front/return.tpl');
    }
}
