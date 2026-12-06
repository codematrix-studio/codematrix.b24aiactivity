<?php

use Bitrix\Main\Web\Json;
use Bitrix\Main\Localization\Loc;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
/** @var \Bitrix\Bizproc\Activity\PropertiesDialog $dialog */

foreach ($dialog->getMap() as $fieldId => $field):
?>
<tr <?=($fieldId=='Data')? 'id=id_Data_wrapp':''?>>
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
        ], $dialog->getCurrentValue($field['FieldName']), $field['AllowSelection'], \Bitrix\Bizproc\FieldType::RENDER_MODE_DESIGNER);
        ?>
    </td>
</tr>
<? if ($fieldId == 'Action') { ?>
    <tbody id="action_params">
    <?
    if ($dialog->getCurrentValue($fieldId) == 'jmeshpath_parse') {
        $url = '<a target="_blank"
                       href="https://jmespath.org/tutorial.html">' . Loc::getMessage('BAH_ARAC_JMES_TUTORIAL') . '</a>';
        ?>
        <tr>
            <td style="text-align: right; width: 40%">
            </td>
            <td style="width: 60%;">
                <?= $url ?>
            </td>
        </tr>
        <?
    }
} ?>
<?php
endforeach; ?>
</tbody>

<script type="application/javascript">
    function updateDataFieldTitle(actionId) {
        const dataTitle = BX('id_Data_wrapp').querySelector('.adm-required-field');
        if (actionId === 'jmeshpath_parse') {
            dataTitle.innerHTML = '<?=Loc::getMessage('BAH_ARAC_FIELD_DATA_JMESH')?>';
        } else if (actionId === 'parse_file_extension') {
            dataTitle.innerHTML = '<?=Loc::getMessage('BAH_ARAC_FIELD_DATA_FILENAME')?>';
        } else {
            dataTitle.innerHTML = '<?=Loc::getMessage('BAH_ARAC_FIELD_DATA')?>';
        }
    }

    BX.ready(function () {
        const actionSelector = BX('id_Action');
        updateDataFieldTitle(actionSelector.value);
        BX.bind(actionSelector, 'change', BX.delegate(getActionParams, this));

    });


    function getActionParams(event) {
        const actionId = event.target.value;
        const actionParamsContainer = BX('action_params');

        actionParamsContainer.innerHTML = "";

        BX.ajax.post('/bitrix/tools/bizproc_activity_ajax.php', {
            'site_id': BX.message('SITE_ID'),
            'sessid': BX.bitrix_sessid(),
            'document_type': <?=Json::encode($dialog->getDocumentType())?>,
            'activity': 'BrBusinessAiHelperArrayActions',
            'content_type': 'html',
            'workflowTemplate': <?=Json::encode($dialog->getWorkflowTemplate())?>,
            'formName': "<?=$dialog->getFormName()?>",
            'ajaxAction': 'getActionParams',
            'actionId': actionId,
        }, function (response) {
            actionParamsContainer.innerHTML = response;
            updateDataFieldTitle(actionId);
        });

    }

</script>