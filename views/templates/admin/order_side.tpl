{**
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
 *}
<div class="card mt-2 qasimha-order-side">
  <div class="card-header"><h3 class="card-header-title">Qasimha</h3></div>
  <div class="card-body">
    <dl class="mb-0">
      <dt>{l s='Qasimha order' d='Modules.Qasimha.Admin'}</dt>
      <dd dir="ltr">{if $qasimha_record.qasimha_order_id}{$qasimha_record.qasimha_order_id|escape:'htmlall':'UTF-8'}{else}—{/if}</dd>
      <dt>{l s='Reference sent' d='Modules.Qasimha.Admin'}</dt>
      <dd dir="ltr">{$qasimha_record.reference|escape:'htmlall':'UTF-8'}</dd>
      <dt>{l s='Environment' d='Modules.Qasimha.Admin'}</dt>
      <dd>{$qasimha_record.environment|escape:'htmlall':'UTF-8'}</dd>
      <dt>{l s='Status' d='Modules.Qasimha.Admin'}</dt>
      <dd>{$qasimha_record.status|escape:'htmlall':'UTF-8'}{if $qasimha_record.fulfilled} · {l s='fulfilment reported' d='Modules.Qasimha.Admin'}{/if}</dd>
    </dl>
  </div>
</div>
