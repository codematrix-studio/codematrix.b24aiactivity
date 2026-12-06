<?php

use Bitrix\Main\Web\Json;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
/** @var \Bitrix\Bizproc\Activity\PropertiesDialog $dialog */

foreach ($dialog->getMap() as $fieldId => $field): ?>
<tr
        id="prop-field-<?= $field['FieldName']; ?>-wrapper"
    <?= $field['JsHide'] ? 'style="display:none"' : '' ?>
>
    <td style="text-align: right; width: 40%">
        <?= ($field["Required"])
            ? "<span class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
            : htmlspecialcharsbx($field["Name"]) ?>:
    </td>
    <td style="width: 60%">
        <?= $dialog->renderFieldControl(
            $field,
            $dialog->getCurrentValue($field),
            (bool)($field['AllowSelection'] ?? true),
            \Bitrix\Bizproc\FieldType::RENDER_MODE_DESIGNER,
        ) ?>
    </td>
</tr>
<?php
endforeach; ?>


