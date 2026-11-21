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

use Qasimha\PrestaShop\WebhookResponse;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Webhook deliveries: raw body plus the X-Qasimha-* headers, answered as JSON. No CSRF token by
 * design; the HMAC signature and the event ledger protect the route.
 */
class QasimhaWebhookModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    /** @var bool */
    public $ajax = true;

    private ?WebhookResponse $response = null;

    public function postProcess(): void
    {
        /** @var Qasimha $module */
        $module = $this->module;
        $body = (string) Tools::file_get_contents('php://input');
        $this->response = $module->services()->webhookProcessor()->handle($body, $this->headers());
    }

    public function initContent(): void
    {
    }

    public function displayAjax(): void
    {
        $response = $this->response ?? WebhookResponse::badRequest('not_processed');
        http_response_code($response->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $this->ajaxRender($response->json());
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                if (is_string($value) && stripos((string) $name, 'x-qasimha-') === 0) {
                    $headers[(string) $name] = $value;
                }
            }
        }
        if ($headers === []) {
            foreach ($_SERVER as $name => $value) {
                if (is_string($value) && str_starts_with((string) $name, 'HTTP_X_QASIMHA_')) {
                    $headers[(string) $name] = $value;
                }
            }
        }

        return $headers;
    }
}
