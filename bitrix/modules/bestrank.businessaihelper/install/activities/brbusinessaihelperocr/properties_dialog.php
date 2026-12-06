<?php

use Bitrix\Bizproc\FieldType;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Localization\Loc;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
/** @var \Bitrix\Bizproc\Activity\PropertiesDialog $dialog */

foreach ($dialog->getMap() as $fieldId => $field):
if (strpos($fieldId, 'PromptParam_') === 0) {
    continue;
}
// ()
?>
    <tr>
        <td style="text-align: right; width: 40%">
            <?= ($field["Required"] ||($field['FieldName'] == 'Language'))
                ? "<span " . (($field['FieldName'] == 'Sources') ? 'id=sourceTitle' : '') . " class=\"adm-required-field\">" . htmlspecialcharsbx($field["Name"]) . "</span>"
                : htmlspecialcharsbx($field["Name"]) ?>:
        </td>
        <td style="width: 60%">
            <?php
            $filedType = $dialog->getFieldTypeObject($field);

            echo $filedType->renderControl([
                'Form' => $dialog->getFormName(),
                'Field' => $field['FieldName'],
            ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], FieldType::RENDER_MODE_DESIGNER);
            ?>
        </td>
    </tr>
<? if ($fieldId == 'PromptId') { ?>
    <tbody id="prompt_link">
    <?= $renderPromptLink; ?>
    </tbody>
    <?
}elseif ($fieldId == 'Provider'){ ?>
<tbody id="provider_params">
<?
} ?>
<?php
endforeach;

if (!$dialog->getCurrentValue('Provider') || !$dialog->getCurrentValue('PromptId')){
?>
    <tbody id="prompt_link">
    </tbody>
<? } ?>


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
            ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], FieldType::RENDER_MODE_DESIGNER);
            ?>
        </td>
    </tr>
<?php
endforeach; ?>
<tbody id="model_params">
</tbody>
</tbody>
<script type="application/javascript">
    BX.ready(function () {
        const providerSelector = BX('id_Provider');
        const promptSelector = BX('id_PromptId');
        const fileTypeSelector = BX('id_FileType');
        const modelIdSelector = BX('id_ModelId');

        BX.bind(providerSelector, 'change', BX.delegate(getProviderParams, this));
        BX.bind(fileTypeSelector, 'change', BX.delegate(changeFileTypeList, this));
        BX.bind(modelIdSelector, 'change', BX.delegate(getModelParams, this));

        if (promptSelector !== undefined) {
            BX.bind(promptSelector, 'change', BX.delegate(getPromptParams, this));
            BX.bind(promptSelector, 'change', BX.delegate(getPromptLink, this));
        }

    });


    function changeFileTypeList(event) {
        const fileTypeSelector = BX('id_FileType');
        const sourceTitle = BX('sourceTitle');
        if (fileTypeSelector.value == 'link') {
            sourceTitle.innerHTML = '<?=Loc::getMessage('BAH_OCR_LINK')?>';
        } else {
            sourceTitle.innerHTML = '<?=Loc::getMessage('BAH_OCR_FILE_ID')?>';
        }

    }

    function getProviderParams(event) {
        const providerId = event.target.value;
        const providerParamsContainer = BX('provider_params');
        const promptLinkWrapper = BX('prompt_link');
        const promptParamsContainer = BX('prompt_params');
        const modelParamsContainer = BX('model_params');
        providerParamsContainer.innerHTML = "";
        if (promptLinkWrapper !== null)
            promptLinkWrapper.innerHTML = "";
        if (promptParamsContainer !== null)
            promptParamsContainer.innerHTML = "";
        if (modelParamsContainer !== null)
            modelParamsContainer.innerHTML = "";

        BX.ajax.post('/bitrix/tools/bizproc_activity_ajax.php', {
            'site_id': BX.message('SITE_ID'),
            'sessid': BX.bitrix_sessid(),
            'document_type': <?=Json::encode($dialog->getDocumentType())?>,
            'activity': 'BrBusinessAiHelperOCR',
            'content_type': 'html',
            'workflowTemplate': <?=Json::encode($dialog->getWorkflowTemplate())?>,
            'formName': "<?=$dialog->getFormName()?>",
            'ajaxAction': 'getProviderParams',
            'providerId': providerId,
        }, function (response) {
            providerParamsContainer.innerHTML = response;
            const promptSelector = BX('id_PromptId');
            const fileTypeSelector = BX('id_FileType');
            const modelIdSelector = BX('id_ModelId');
            getPromptLink();
            BX.bind(promptSelector, 'change', BX.delegate(getPromptParams, this));
            BX.bind(promptSelector, 'change', BX.delegate(getPromptLink, this));
            BX.bind(fileTypeSelector, 'change', BX.delegate(changeFileTypeList, this));
            BX.bind(modelIdSelector, 'change', BX.delegate(getModelParams, this));
        });

    }


    function getPromptParams() {
        const promptId = BX('id_PromptId').value,
            promptParamsContainer = BX('prompt_params');

        promptParamsContainer.innerHTML = "";

        BX.ajax.post('/bitrix/tools/bizproc_activity_ajax.php', {
            'site_id': BX.message('SITE_ID'),
            'sessid': BX.bitrix_sessid(),
            'document_type': <?=Json::encode($dialog->getDocumentType())?>,
            'activity': 'BrBusinessAiHelperOCR',
            'content_type': 'html',
            'workflowTemplate': <?=Json::encode($dialog->getWorkflowTemplate())?>,
            'formName': "<?=$dialog->getFormName()?>",
            'ajaxAction': 'getPromptParams',
            'promptId': promptId,
        }, function (response) {
            promptParamsContainer.innerHTML = response;

        });
    }

    function getModelParams() {
        const modelId = BX('id_ModelId').value,
            modelParamsContainer = BX('model_params');
        const recognizeModel = BX('id_model');
        recognizeModel?.closest('tr').remove();

        modelParamsContainer.innerHTML = "";

        BX.ajax.post('/bitrix/tools/bizproc_activity_ajax.php', {
            'site_id': BX.message('SITE_ID'),
            'sessid': BX.bitrix_sessid(),
            'document_type': <?=Json::encode($dialog->getDocumentType())?>,
            'activity': 'BrBusinessAiHelperOCR',
            'content_type': 'html',
            'workflowTemplate': <?=Json::encode($dialog->getWorkflowTemplate())?>,
            'formName': "<?=$dialog->getFormName()?>",
            'ajaxAction': 'getModelParams',
            'modelId': modelId,
        }, function (response) {
            modelParamsContainer.innerHTML = response;

        });
    }

    function getPromptLink() {
        if (BX('id_PromptId')) {
            const promptId = BX('id_PromptId').value;
            const promptLinkWrapper = BX('prompt_link');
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
                    'activity': 'BrBusinessAiHelperOCR',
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
        }
    }
</script>