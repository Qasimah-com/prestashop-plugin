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
{extends file='page.tpl'}

{block name='page_title'}
  {l s='Payment not completed' d='Modules.Qasimha.Shop'}
{/block}

{block name='page_content'}
  <section class="qasimha-return">
    <p>{l s='Your Qasimha payment was not completed. Please try again or choose another payment method.' d='Modules.Qasimha.Shop'}</p>
    <p>{l s='Order reference:' d='Modules.Qasimha.Shop'} <strong>{$qasimha_reference|escape:'htmlall':'UTF-8'}</strong></p>
    <p>
      {if $qasimha_retry_url}
        <a class="btn btn-primary" href="{$qasimha_retry_url|escape:'htmlall':'UTF-8'}">{l s='Return to Qasimha' d='Modules.Qasimha.Shop'}</a>
      {/if}
      <a class="btn btn-secondary" href="{$qasimha_shop_url|escape:'htmlall':'UTF-8'}">{l s='Back to the shop' d='Modules.Qasimha.Shop'}</a>
    </p>
  </section>
{/block}
