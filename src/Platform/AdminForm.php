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

use AdminController;
use Configuration;
use Context;
use Currency;
use HelperForm;
use Module;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\PermissionException;
use Qasimha\Exception\QasimhaException;
use Qasimha\PrestaShop\SecretStore;
use Qasimha\PrestaShop\Settings;
use Qasimha\Webhook\EventType;
use Tools;
use Validate;

/**
 * The configuration page: HelperForm, the admin token check, the Test-connection and
 * Register-webhook actions.
 */
final class AdminForm
{
    public const SUBMIT_SETTINGS = 'submitQasimhaSettings';
    public const SUBMIT_TEST = 'submitQasimhaTest';
    public const SUBMIT_WEBHOOK = 'submitQasimhaWebhook';

    /** @var list<string> */
    private array $errors = [];
    /** @var list<string> */
    private array $confirmations = [];
    /** @var list<string> */
    private array $warnings = [];

    public function __construct(private readonly Module $module, private readonly Services $services)
    {
    }

    public function render(): string
    {
        $submitted = Tools::isSubmit(self::SUBMIT_SETTINGS)
            || Tools::isSubmit(self::SUBMIT_TEST)
            || Tools::isSubmit(self::SUBMIT_WEBHOOK);
        if ($submitted) {
            if (!$this->adminTokenValid()) {
                $this->errors[] = $this->trans('Invalid security token. Reload the page and try again.');
            } elseif (Tools::isSubmit(self::SUBMIT_SETTINGS)) {
                $this->save();
            } elseif (Tools::isSubmit(self::SUBMIT_TEST)) {
                $this->testConnection();
            } else {
                $this->registerWebhook();
            }
            $this->services->refresh();
        }
        $this->checks();

        $html = '';
        foreach ($this->errors as $error) {
            $html .= $this->module->displayError($error);
        }
        foreach ($this->confirmations as $confirmation) {
            $html .= $this->module->displayConfirmation($confirmation);
        }
        foreach ($this->warnings as $warning) {
            $html .= $this->module->displayWarning($warning);
        }

        return $html . $this->form();
    }

    private function adminTokenValid(): bool
    {
        $token = (string) Tools::getValue('token');

        return $token !== '' && hash_equals((string) Tools::getAdminTokenLite('AdminModules'), $token);
    }

    private function save(): void
    {
        $secrets = $this->services->secrets();
        $updates = [
            Settings::ENABLED => (int) (bool) Tools::getValue(Settings::ENABLED),
            Settings::ENVIRONMENT => Tools::getValue(Settings::ENVIRONMENT) === Settings::ENV_PRODUCTION
                ? Settings::ENV_PRODUCTION
                : Settings::ENV_SANDBOX,
            Settings::WIDGET_PRODUCT => (int) (bool) Tools::getValue(Settings::WIDGET_PRODUCT),
            Settings::WIDGET_CART => (int) (bool) Tools::getValue(Settings::WIDGET_CART),
            Settings::DEBUG => (int) (bool) Tools::getValue(Settings::DEBUG),
        ];

        foreach ([Settings::SANDBOX_KEY => 'sk_test_', Settings::PRODUCTION_KEY => 'sk_live_'] as $name => $prefix) {
            $value = trim((string) Tools::getValue($name));
            if ($value === '') {
                continue;
            }
            if (preg_match(Settings::SECRET_KEY_PATTERN, $value) !== 1 || !str_starts_with($value, $prefix)) {
                $this->errors[] = $this->trans(
                    'The secret key must start with %prefix% and contain letters and digits only.',
                    ['%prefix%' => $prefix]
                );
                continue;
            }
            $updates[$name] = $secrets->encrypt($value);
        }

        $publishable = trim((string) Tools::getValue(Settings::PUBLISHABLE_KEY));
        if ($publishable !== '' && preg_match(Settings::PUBLISHABLE_KEY_PATTERN, $publishable) !== 1) {
            $this->errors[] = $this->trans('The publishable key must start with pk_test_ or pk_live_.');
        } else {
            $updates[Settings::PUBLISHABLE_KEY] = $publishable;
        }

        foreach ([Settings::SANDBOX_WEBHOOK_SECRET, Settings::PRODUCTION_WEBHOOK_SECRET] as $name) {
            $value = trim((string) Tools::getValue($name));
            if ($value === '') {
                continue;
            }
            if (preg_match(Settings::WEBHOOK_SECRET_PATTERN, $value) !== 1) {
                $this->errors[] = $this->trans('The webhook secret must start with whsec_.');
                continue;
            }
            $updates[$name] = $secrets->encrypt($value);
        }

        $amounts = [];
        foreach ([Settings::MIN_AMOUNT, Settings::MAX_AMOUNT] as $name) {
            $value = trim((string) Tools::getValue($name));
            if ($value === '') {
                $updates[$name] = '';
                continue;
            }
            if (!Validate::isPrice($value)) {
                $this->errors[] = $this->trans('The minimum and maximum amounts must be positive numbers.');
                continue;
            }
            $amounts[$name] = (float) $value;
            $updates[$name] = number_format((float) $value, 2, '.', '');
        }
        if (
            isset($amounts[Settings::MIN_AMOUNT], $amounts[Settings::MAX_AMOUNT])
            && $amounts[Settings::MIN_AMOUNT] > $amounts[Settings::MAX_AMOUNT]
        ) {
            $this->errors[] = $this->trans('The minimum amount must not exceed the maximum amount.');
        }

        if ($this->errors !== []) {
            return;
        }
        foreach ($updates as $name => $value) {
            Configuration::updateValue($name, $value);
        }
        $this->confirmations[] = $this->trans('Settings saved.');
    }

    private function testConnection(): void
    {
        $settings = $this->services->settings();
        $environment = $settings->environment();
        try {
            $client = $this->services->clients()->create($environment);
            $counts = $client->orders()->counts();
            $this->confirmations[] = $this->trans(
                'Connected to Qasimha (%environment%, key %key%): %count% orders on the account.',
                [
                    '%environment%' => $environment,
                    '%key%' => $client->maskedKey(),
                    '%count%' => (string) $counts->all,
                ]
            );
        } catch (ConfigurationException) {
            $this->errors[] = $this->noKey($environment);
        } catch (QasimhaException $exception) {
            $this->errors[] = $this->trans(
                'Connection failed: %message% (code %code%).',
                ['%message%' => $exception->getMessage(), '%code%' => (string) $exception->errorCode]
            );
        }
    }

    private function registerWebhook(): void
    {
        $settings = $this->services->settings();
        $environment = $settings->environment();
        $url = $this->services->webhookUrl();
        try {
            $client = $this->services->clients()->create($environment);
            $endpoints = $client->webhookEndpoints();
            $endpoint = null;
            $existing = $settings->webhookEndpointId($environment);
            if ($existing !== null) {
                try {
                    $endpoint = $endpoints->rotateSecret($existing);
                } catch (NotFoundException) {
                    $endpoint = null;
                }
            }
            if ($endpoint === null) {
                $endpoint = $endpoints->create([
                    'url' => $url,
                    'description' => mb_substr('PrestaShop ' . (string) Configuration::get('PS_SHOP_NAME'), 0, 200),
                    'events' => array_values(array_filter(
                        EventType::ALL,
                        static fn (string $event): bool => str_starts_with($event, 'order.')
                    )),
                ]);
            }
            Configuration::updateValue(
                Settings::webhookSecretName($environment),
                $this->services->secrets()->encrypt($endpoint->secret)
            );
            Configuration::updateValue(Settings::webhookEndpointName($environment), $endpoint->id);
            $this->confirmations[] = $this->trans(
                'Webhook registered for %environment% (endpoint %id%, secret %hint%). Deliveries go to %url%.',
                [
                    '%environment%' => $environment,
                    '%id%' => $endpoint->id,
                    '%hint%' => SecretStore::mask($endpoint->secret),
                    '%url%' => $url,
                ]
            );
        } catch (ConfigurationException) {
            $this->errors[] = $this->noKey($environment);
        } catch (PermissionException) {
            $this->errors[] = $this->trans(
                // phpcs:ignore Generic.Files.LineLength
                'This API key cannot manage webhooks. Ask for the webhooks:manage scope, or paste the secret from the Merchant Portal.'
            );
        } catch (QasimhaException $exception) {
            $this->errors[] = $this->trans(
                'Webhook registration failed: %message% (code %code%).',
                ['%message%' => $exception->getMessage(), '%code%' => (string) $exception->errorCode]
            );
        }
    }

    private function checks(): void
    {
        $settings = $this->services->settings();
        $environment = $settings->environment();
        $currency = Currency::getDefaultCurrency();
        if ($currency instanceof Currency && strtoupper((string) $currency->iso_code) !== Settings::CURRENCY) {
            $this->warnings[] = $this->trans(
                'The shop currency must be the Saudi riyal for this payment method to be offered.'
            );
        }
        if ($settings->isEnabled() && $settings->secretKey() === null) {
            $this->warnings[] = $this->trans(
                'The module is enabled but no %environment% secret key is saved, so the payment method is hidden.',
                ['%environment%' => $environment]
            );
        }
        foreach ([Settings::ENV_SANDBOX, Settings::ENV_PRODUCTION] as $candidate) {
            if ($settings->secretKeyUnreadable($candidate)) {
                $this->warnings[] = $this->trans(
                    // phpcs:ignore Generic.Files.LineLength
                    'The saved %environment% secret key can no longer be decrypted (the shop cookie key changed). Paste it again.',
                    ['%environment%' => $candidate]
                );
            }
        }
        if ($settings->publishableKeyMismatch()) {
            $this->warnings[] = $this->trans(
                'The publishable key belongs to the other environment; the widget will not render.'
            );
        }
        if ($settings->isEnabled() && $settings->webhookSecret() === null) {
            $this->warnings[] = $this->trans(
                // phpcs:ignore Generic.Files.LineLength
                'No webhook secret is saved for %environment%. Use "Register webhook" or paste the secret from the Merchant Portal.',
                ['%environment%' => $environment]
            );
        }
        if (!(bool) Configuration::get('PS_SSL_ENABLED')) {
            $this->warnings[] = $this->trans('Enable SSL: Qasimha accepts plain http return URLs on localhost only.');
        }
    }

    private function form(): string
    {
        $context = Context::getContext();
        $helper = new HelperForm();
        $helper->module = $this->module;
        $helper->name_controller = $this->module->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->module->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->show_toolbar = false;
        $helper->submit_action = self::SUBMIT_SETTINGS;
        $helper->fields_value = $this->fieldsValue();
        $helper->tpl_vars = [
            'fields_value' => $this->fieldsValue(),
            'languages' => method_exists($context->controller, 'getLanguages')
                ? $context->controller->getLanguages()
                : [],
            'id_language' => (int) $context->language->id,
        ];

        return $helper->generateForm([$this->fieldsForm()]);
    }

    /** @return array<string, mixed> */
    private function fieldsValue(): array
    {
        $settings = $this->services->settings();

        return [
            Settings::ENABLED => (int) $settings->isEnabled(),
            Settings::ENVIRONMENT => $settings->environment(),
            Settings::SANDBOX_KEY => '',
            Settings::PRODUCTION_KEY => '',
            Settings::PUBLISHABLE_KEY => (string) Configuration::get(Settings::PUBLISHABLE_KEY),
            Settings::SANDBOX_WEBHOOK_SECRET => '',
            Settings::PRODUCTION_WEBHOOK_SECRET => '',
            Settings::MIN_AMOUNT => (string) Configuration::get(Settings::MIN_AMOUNT),
            Settings::MAX_AMOUNT => (string) Configuration::get(Settings::MAX_AMOUNT),
            Settings::WIDGET_PRODUCT => (int) $settings->showWidgetOnProduct(),
            Settings::WIDGET_CART => (int) $settings->showWidgetOnCart(),
            Settings::DEBUG => (int) $settings->debug(),
            'qasimha_webhook_url' => '',
        ];
    }

    /** @return array<string, mixed> */
    private function fieldsForm(): array
    {
        $settings = $this->services->settings();
        $webhookUrl = $this->services->webhookUrl();

        return ['form' => [
            'legend' => ['title' => $this->trans('Qasimha settings'), 'icon' => 'icon-cogs'],
            'input' => [
                $this->switch(Settings::ENABLED, $this->trans('Enable Qasimha')),
                [
                    'type' => 'select',
                    'label' => $this->trans('Environment'),
                    'name' => Settings::ENVIRONMENT,
                    'desc' => $this->trans(
                        'Sandbox uses sk_test_ and pk_test_ keys; production uses sk_live_ and pk_live_ keys.'
                    ),
                    'options' => [
                        'query' => [
                            ['id' => Settings::ENV_SANDBOX, 'name' => $this->trans('Sandbox')],
                            ['id' => Settings::ENV_PRODUCTION, 'name' => $this->trans('Production')],
                        ],
                        'id' => 'id',
                        'name' => 'name',
                    ],
                ],
                $this->secretField(
                    Settings::SANDBOX_KEY,
                    $this->trans('Sandbox secret key'),
                    $settings->secretKey(Settings::ENV_SANDBOX),
                    'sk_test_'
                ),
                $this->secretField(
                    Settings::PRODUCTION_KEY,
                    $this->trans('Production secret key'),
                    $settings->secretKey(Settings::ENV_PRODUCTION),
                    'sk_live_'
                ),
                [
                    'type' => 'text',
                    'label' => $this->trans('Publishable key'),
                    'name' => Settings::PUBLISHABLE_KEY,
                    'desc' => $this->trans('Used only by the on-site widget. Must belong to the selected environment.'),
                ],
                [
                    'type' => 'html',
                    'label' => $this->trans('Webhook URL'),
                    'name' => 'qasimha_webhook_url',
                    'html_content' => '<code>' . htmlspecialchars($webhookUrl, ENT_QUOTES, 'UTF-8') . '</code>',
                    'desc' => $this->trans(
                        // phpcs:ignore Generic.Files.LineLength
                        '"Register webhook" creates the endpoint for the selected environment and saves its secret. You can also paste a secret from the Merchant Portal below.'
                    ),
                ],
                $this->secretField(
                    Settings::SANDBOX_WEBHOOK_SECRET,
                    $this->trans('Sandbox webhook secret'),
                    $settings->webhookSecret(Settings::ENV_SANDBOX),
                    'whsec_',
                    $settings->webhookEndpointId(Settings::ENV_SANDBOX)
                ),
                $this->secretField(
                    Settings::PRODUCTION_WEBHOOK_SECRET,
                    $this->trans('Production webhook secret'),
                    $settings->webhookSecret(Settings::ENV_PRODUCTION),
                    'whsec_',
                    $settings->webhookEndpointId(Settings::ENV_PRODUCTION)
                ),
                [
                    'type' => 'text',
                    'label' => $this->trans('Minimum order amount'),
                    'name' => Settings::MIN_AMOUNT,
                    'class' => 'fixed-width-md',
                    'desc' => $this->trans('Leave blank for no limit.'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->trans('Maximum order amount'),
                    'name' => Settings::MAX_AMOUNT,
                    'class' => 'fixed-width-md',
                    'desc' => $this->trans('Leave blank for no limit.'),
                ],
                $this->switch(Settings::WIDGET_PRODUCT, $this->trans('Show the instalment widget on product pages')),
                $this->switch(Settings::WIDGET_CART, $this->trans('Show the instalment widget on the cart page')),
                $this->switch(
                    Settings::DEBUG,
                    $this->trans('Debug log'),
                    $this->trans(
                        // phpcs:ignore Generic.Files.LineLength
                        'Adds info lines to Advanced Parameters > Logs. Errors are always logged. Keys and customer data are never written.'
                    )
                ),
            ],
            'submit' => ['title' => $this->trans('Save'), 'class' => 'btn btn-default pull-right'],
            'buttons' => [
                [
                    'title' => $this->trans('Test connection'),
                    'name' => self::SUBMIT_TEST,
                    'type' => 'submit',
                    'class' => 'btn btn-default pull-right',
                    'icon' => 'process-icon-refresh',
                ],
                [
                    'title' => $this->trans('Register webhook'),
                    'name' => self::SUBMIT_WEBHOOK,
                    'type' => 'submit',
                    'class' => 'btn btn-default pull-right',
                    'icon' => 'process-icon-new',
                ],
            ],
        ]];
    }

    /** @return array<string, mixed> */
    private function switch(string $name, string $label, ?string $desc = null): array
    {
        $field = [
            'type' => 'switch',
            'label' => $label,
            'name' => $name,
            'is_bool' => true,
            'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->trans('Yes')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->trans('No')],
            ],
        ];
        if ($desc !== null) {
            $field['desc'] = $desc;
        }

        return $field;
    }

    /** @return array<string, mixed> */
    private function secretField(
        string $name,
        string $label,
        ?string $current,
        string $prefix,
        ?string $endpointId = null
    ): array {
        $desc = $current === null
            ? $this->trans('Starts with %prefix%.', ['%prefix%' => $prefix])
            : $this->trans('Saved: %masked%. Leave blank to keep it.', ['%masked%' => SecretStore::mask($current)]);
        if ($endpointId !== null) {
            $desc .= ' ' . $this->trans('Endpoint %id%.', ['%id%' => $endpointId]);
        }

        return [
            'type' => 'password',
            'label' => $label,
            'name' => $name,
            'desc' => $desc,
            'autocomplete' => false,
        ];
    }

    private function noKey(string $environment): string
    {
        return $this->trans('No secret key is saved for %environment%.', ['%environment%' => $environment]);
    }

    /** @param array<string, string> $parameters */
    private function trans(string $id, array $parameters = []): string
    {
        return Services::translate($this->module, $id, $parameters, Services::DOMAIN_ADMIN);
    }
}
