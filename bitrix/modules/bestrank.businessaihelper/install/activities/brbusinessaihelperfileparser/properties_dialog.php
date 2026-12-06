<?php

use Bitrix\Main\Web\Json;

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
/** @var \Bitrix\Bizproc\Activity\PropertiesDialog $dialog */

?>
<?php
foreach ($dialog->getMap() as $fieldId => $field): ?>
    <tr
        id="prop-field-<?= $field['FieldName']; ?>-wrapper"
        <?= $field['JsHide'] ? 'style="display:none"' : '' ?>
        >
        <td style="text-align: right; width: 40%">
            <?= htmlspecialcharsbx($field["Name"]) ?>:
        </td>
        <td style="width: 60%">
            <?= $dialog->renderFieldControl(
                $field,
                $dialog->getCurrentValue($field),
                (bool)($field['AllowSelection'] ?? false),
                \Bitrix\Bizproc\FieldType::RENDER_MODE_DESIGNER,
            ) ?>
        </td>
    </tr>
<?php
endforeach; ?>


<script type="application/javascript">
    BX.ready(function () {
        const elements = {
            useCloudConverter: document.getElementById('id_useCloudConverter'),
            sourceType: document.getElementById('id_sourceType'),
            wrappers: {
                sourceType: document.getElementById('prop-field-sourceType-wrapper'),
                sourceLink: document.getElementById('prop-field-sourceLink-wrapper'),
                sourceText: document.getElementById('prop-field-sourceText-wrapper'),
                parseTables: document.getElementById('prop-field-parseTablesFromLink-wrapper'),
                sourceFile: document.getElementById('prop-field-SOURCE_FILE-wrapper'),
                fileType: document.getElementById('prop-field-SOURCE_FILE_TYPE-wrapper'),
                requestExecutionType: document.getElementById('prop-field-requestExecutionType-wrapper'),
                resultFormat: document.getElementById('prop-field-resultFormat-wrapper'),
            }
        };

        elements.useCloudConverter?.addEventListener('change', toggleVisibility);
        elements.sourceType?.addEventListener('change', toggleVisibility);

        toggleVisibility();

        function toggleVisibility() {
            const { useCloudConverter, sourceType } = elements;
            const {
                sourceType: sourceTypeWrapper,
                sourceLink,
                sourceText,
                sourceFile,
                parseTables,
                fileType,
                requestExecutionType,
                resultFormat,
            } = elements.wrappers;

            sourceTypeWrapper.style.display = useCloudConverter?.value === 'Y' ? '' : 'none';

            [sourceLink, sourceText, sourceFile, parseTables, fileType, requestExecutionType, resultFormat].forEach(wrapper => {
                wrapper.style.display = 'none';
            });

            if (useCloudConverter?.value === 'Y') {
                requestExecutionType.style.display = '';

                if (sourceType?.value === 'link') {
                    parseTables.style.display = '';
                    sourceLink.style.display = '';
                    resultFormat.style.display = '';
                } else if (sourceType?.value === 'text') {
                    sourceText.style.display = '';
                    resultFormat.style.display = '';
                } else if (sourceType?.value === 'file') {
                    parseTables.style.display = '';
                    sourceFile.style.display = '';
                    fileType.style.display = '';
                }
            } else {
                sourceFile.style.display = '';
                fileType.style.display = '';
            }
        }
    });
</script>