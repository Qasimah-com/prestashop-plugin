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
<section class="qasimha-payment-return">
  {if $qasimha_paid}
    <p>{l s='Your Qasimha payment is confirmed. Your instalment schedule is in the Qasimha app.' d='Modules.Qasimha.Shop'}</p>
  {else}
    <p>{l s='Your Qasimha payment is being confirmed. You will receive a confirmation as soon as it is complete.' d='Modules.Qasimha.Shop'}</p>
  {/if}
  <p>
    {l s='Order reference:' d='Modules.Qasimha.Shop'} <strong>{$qasimha_reference|escape:'htmlall':'UTF-8'}</strong>
    {if $qasimha_order_id}
      <br>{l s='Qasimha order:' d='Modules.Qasimha.Shop'} <span dir="ltr">{$qasimha_order_id|escape:'htmlall':'UTF-8'}</span>
    {/if}
  </p>
</section>
