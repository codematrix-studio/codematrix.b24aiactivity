<?php

use Bitrix\Main\Web\Json;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
/** @var \Bitrix\Bizproc\Activity\PropertiesDialog $dialog */

foreach ($dialog->getMap() as $fieldId => $field):
    if (strpos($fieldId, 'PromptParam_') === 0) {
        continue;
    }
    ?>
    <tr>
        <td style="text-align: right; width: 40%">
            <?= ($field["Required"])
                ? "<span class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                : htmlspecialcharsbx($field["Name"]) ?>:
        </td>
        <td style="width: 60%">
            <?php
            $filedType = $dialog->getFieldTypeObject($field);

            echo $filedType->renderControl([
                'Form' => $dialog->getFormName(),
                'Field' => $field['FieldName'],
            ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], 0);
            ?>
        </td>
    </tr>
    <? if ($fieldId == 'PromptId') { ?>
    <tbody id="prompt_link">
    <?= $renderPromptLink; ?>
    </tbody>
    <?
} ?>
<?php
endforeach; ?>

<tbody id="prompt_params">
<?php foreach ($dialog->getMap() as $fieldId => $field):
    if (strpos($fieldId, 'PromptParam_') !== 0) {
        continue;
    }
    ?>
    <tr>
        <td style="text-align: right; width: 40%">
            <?= ($field["Required"])
                ? "<span class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                : htmlspecialcharsbx($field["Name"]) ?>:
        </td>
        <td style="width: 60%">
            <?php
            $filedType = $dialog->getFieldTypeObject($field);

            echo $filedType->renderControl([
                'Form' => $dialog->getFormName(),
                'Field' => $field['FieldName'],
            ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], 0);
            ?>
        </td>
    </tr>
<?php
endforeach; ?>
</tbody>

<script type="application/javascript">
    BX.ready(function () {
        const promptSelector = document.getElementById('id_PromptId');
        promptSelector.addEventListener('change', (event) => {
            const promptId = event.target.value,
                promptParamsContainer = document.getElementById('prompt_params');

            promptParamsContainer.innerHTML = "";

            BX.ajax.post('/bitrix/tools/bizproc_activity_ajax.php', {
                'site_id': BX.message('SITE_ID'),
                'sessid': BX.bitrix_sessid(),
                'document_type': <?=Json::encode($dialog->getDocumentType())?>,
                'activity': 'BrBusinessAiHelperSend',
                'content_type': 'html',
                'workflowTemplate': <?=Json::encode($dialog->getWorkflowTemplate())?>,
                'formName': "<?=$dialog->getFormName()?>",
                'ajaxAction': 'getPromptParams',
                'promptId': promptId,
            }, function (response) {
                promptParamsContainer.innerHTML = response;
            });

            const promptLinkWrapper = document.getElementById('prompt_link');
            promptLinkWrapper.innerHTML = "";
            BX.ajax({
                method: 'POST',
                dataType: 'json',
                url: '/bitrix/tools/bizproc_activity_ajax.php',
                data: {
                    'site_id': BX.message('SITE_ID'),
                    'sessid': BX.bitrix_sessid(),
                    'document_type': <?=Cutil::PhpToJSObject($dialog->getDocumentType())?>,
                    'form_name': "<?=$dialog->getFormName()?>",
                    'activity': 'BrBusinessAiHelperSend',
                    'promptId': promptId,
                    'ajaxAction': 'getPromptLink'
                },
                onsuccess: function (response) {
                    if (response) {
                        promptLinkWrapper.style.display = "";
                        BX.Runtime.html(promptLinkWrapper, response, {useAdjacentHTML: true});
                    }
                }
            });
        });
    });
</script>