<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

IncludeModuleLangFile(__FILE__);

?>
<div class="ai-module-toolbar">
  <div class="ai-module-toolbar__actions">
    <a
      class="ui-btn ui-btn--danger"
      href="https://crm.hardcode.team/online/aigenerator"
      target="_blank"
      rel="noopener noreferrer"
    ><?= htmlspecialcharsbx(GetMessage('HCAIG_ACTION_ASK')) ?></a>
    <a
      class="ui-btn ui-btn--success"
      href="https://marketplace.1c-bitrix.ru/solutions/hardcode.aicontentgenerator/#tab-rating-link"
      target="_blank"
      rel="noopener noreferrer"
    ><?= htmlspecialcharsbx(GetMessage('HCAIG_ACTION_REVIEW')) ?></a>
  </div>
</div>
