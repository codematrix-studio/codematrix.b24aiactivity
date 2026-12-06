window.Mitup = window.Mitup || {};
Mitup.UI = Mitup.UI || {};

function escapeHtmlAttr(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function escapeHtmlText(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function buildSelectOptionHtml(value, label, selected) {
    const selectedAttr = selected ? ' selected' : '';
    return `<option value="${escapeHtmlAttr(value)}"${selectedAttr}>${escapeHtmlText(label)}</option>`;
}

function isAllowedMitupUploadPath(path) {
    const normalized = String(path ?? '').trim();
    if (!normalized) {
        return false;
    }
    const relative = normalized.startsWith('/') ? normalized : '/' + normalized;
    return /^\/bitrix\/modules\/mitup\.ai\/uploads\/[^"'<>\s]+$/.test(relative);
}

function filterAllowedUploadPaths(paths) {
    return (paths || []).map((p) => String(p).trim()).filter(isAllowedMitupUploadPath);
}

function buildImageSelectionHtml(imagePaths, inputName) {
    const safePaths = filterAllowedUploadPaths(imagePaths);
    if (safePaths.length <= 1) {
        return '';
    }
    const safeInputName = escapeHtmlAttr(inputName);
    const itemsHtml = safePaths.map((path, index) => {
        const safePath = escapeHtmlAttr(path.startsWith('/') ? path : '/' + path);
        const alt = escapeHtmlAttr('Image ' + (index + 1));
        return `
                        <label style="cursor: pointer; position: relative;">
                            <input type="checkbox" name="${safeInputName}" value="${safePath}" style="position: absolute; top: 5px; left: 5px;">
                            <img src="${safePath}" alt="${alt}" style="max-width: 100px; max-height: 100px; border: 2px solid #ccc; border-radius: 4px; display: block;">
                        </label>`;
    }).join('');

    return `
            <div class="ui-form-row" style="padding: 15px; border-top: 1px solid #eee;">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text">Выберите изображение для установки:</div>
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                    ${itemsHtml}
                </div>
                <div style="margin-top: 10px; color: #666; font-size: 12px;">
                    Выберите одно или несколько изображений. Если поле не поддерживает множественность, будет установлено первое выбранное.
                </div>
            </div>
        `;
}

function formatStoredAiOptionStatus(value) {
    if (value === 'Y' || value === 'y' || value === '1' || value === true) {
        return 'Включено';
    }
    if (value === 'N' || value === 'n' || value === '0' || value === false) {
        return 'Выключено';
    }
    return null;
}

function buildTaskGenerationHint(task, options) {
    const opts = options || {};
    const sourceLabel = opts.sourceLabel || 'Источник(и)';
    const sourceEmpty = opts.sourceEmpty ?? 'Не выбраны';
    const sourceValue = task.SOURCE_HUMAN ? escapeHtmlAttr(task.SOURCE_HUMAN) : escapeHtmlAttr(sourceEmpty);
    const formatPart = task.RESULT_TYPE == 'image'
        ? ''
        : 'Формат результата: '
            + ((task.RESULT_FORMAT == 'html' || task.HTML == '1' || task.HTML === true || task.HTML == 'true') ? 'HTML' : 'Текст')
            + '<br><br>';
    const thinkingStatus = formatStoredAiOptionStatus(task.THINKING);
    const thinkingPart = thinkingStatus ? 'Рассуждение: ' + thinkingStatus + '<br><br>' : '';
    const webSearchStatus = formatStoredAiOptionStatus(task.WEB_SEARCH);
    const webSearchPart = webSearchStatus ? 'Веб-поиск: ' + webSearchStatus + '<br><br>' : '';
    const autoSetPart = task.AUTO_SET == '1'
        ? escapeHtmlAttr(task.AUTO_SET_HUMAN)
        : 'Не выбрано';
    const promptRaw = String(task.PROMPT ?? '');
    const promptCut = promptRaw.slice(0, 150);
    const promptPreview = escapeHtmlAttr(promptCut + (promptRaw.length > 150 ? '...' : ''));

    return 'Информация о генерации:<br><br>Тип генерации: '
        + (task.RESULT_TYPE == 'image' ? 'Изображение' : 'Текст')
        + ' <br><br> Модель: ' + escapeHtmlAttr(task.MODEL)
        + '<br><br>' + sourceLabel + ': ' + sourceValue
        + '<br><br>' + formatPart
        + thinkingPart
        + webSearchPart
        + 'Запрос (prompt): ' + promptPreview
        + '<br><br>Автоматическая установка (поле): ' + autoSetPart;
}

Mitup.UI = Mitup.UI || {};
Mitup.UI.buildTaskGenerationHint = buildTaskGenerationHint;

function getFieldsFromPrompt(promptText) {
    // Новый формат тегов: {{FIELD_CODE}}
    const tagRegex = /\{\{([A-Za-z0-9_]+)\}\}/gi;
    const foundTags = [];
    let match;

    while ((match = tagRegex.exec(promptText)) !== null) {
        const tagName = match[1].trim();
        if (tagName.toUpperCase() !== 'FIELD') {
            foundTags.push(tagName);
        }
    }

    const cleanTags = [...new Set(foundTags)].filter(
        (t) => !/[<>\s]/.test(t)
    );

    return cleanTags;
}

Mitup.UI.getPopupButtons = function (data, models) {
    return [
        new BX.PopupWindowButton({
            text: "Посмотреть запрос",
            className: "bx-btn bx-btn-primary mitup-popup-button",
            events: {
                click: function () {
                    BX.showWait();

                    const responseText = document.getElementById('mitup-response-text');
                    const responseTitle = document.querySelector('.mitup-response-title');
                    let popupButtons = document.querySelectorAll('.mitup-popup-button');

                    const prompt = document.getElementById('prompt').value;

                    if (!prompt) {
                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: 'Не заполнен prompt(Запрос)!',
                                autoHideDelay: 3000
                            });
                        });
                        return;
                    }

                    const urlParams = new URLSearchParams(window.location.search);

                    let idElem = data.ids ? data.ids : data.id;
                    
                    const fieldsInPrompt = getFieldsFromPrompt(prompt);
                    
                    const requestData = {
                        source: (Array.isArray(fieldsInPrompt) && fieldsInPrompt.length > 0) ? fieldsInPrompt : '',
                        id: idElem,
                        type: data.type,
                        iblockId: urlParams.get('IBLOCK_ID'),
                        selectedType: '',
                        prompt: prompt
                    };

                    Mitup.Services.fetchResponse(requestData)
                        .then(function (response) {
                            BX.closeWait();
                            const data = response && response.data !== undefined ? response.data : null;
                            let isError = false;
                            let message = '';

                            // Нормализуем ответ
                            if (typeof data === 'string') {
                                message = data;
                            } else if (data && typeof data === 'object') {
                                // Новая схема: { status: 'error', code?, field?, message? }
                                if (data.status === 'error' || data.error) {
                                    isError = true;
                                    message = data.message || data.error || '';
                                } else {
                                    message = JSON.stringify(data);
                                }
                            } else {
                                message = '';
                            }

                            // Обрабатываем ошибки поля
                            if (!isError && typeof message === 'string' && message.indexOf("Couldn't get data for the field") !== -1) {
                                isError = true;
                            }

                            if (isError) {
                                // Блокируем запуск генерации
                                if (popupButtons[1]) popupButtons[1].classList.add('ui-btn-disabled');
                                responseTitle.textContent = 'Ошибка:';
                                responseTitle.style.display = 'block';

                                // Локализуем сообщение про пустое поле
                                if (data && data.code === 'EMPTY_FIELD' && data.field) {
                                    responseText.textContent = 'Следующее поле пустое: ' + data.field;
                                } else if (typeof message === 'string' && message.indexOf("Couldn't get data for the field") !== -1) {
                                    var fld = message.split(' ').pop();
                                    responseText.textContent = 'Следующее поле пустое: ' + fld;
                                } else if (typeof message === 'string' && message) {
                                    responseText.textContent = message;
                                } else if (data && data.errors) {
                                    responseText.textContent = Array.isArray(data.errors) ? data.errors.join(', ') : String(data.errors);
                                } else {
                                    responseText.textContent = 'Неизвестная ошибка';
                                }
                            } else {
                                if (typeof updateGenerateButtonState === 'function') {
                                    updateGenerateButtonState();
                                } else if (popupButtons[1]) {
                                    popupButtons[1].classList.remove('ui-btn-disabled');
                                }
                                responseTitle.textContent = 'Запрос к нейросети:';
                                responseTitle.style.display = 'block';
                                responseText.textContent = String(message);
                            }
                        })
                        .catch(function (error) {
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Возникла ошибка: ' + error.errors[0].message,
                                });
                            });
                            BX.closeWait();
                        });
                }
            }
        }),
        new BX.PopupWindowButton({
            text: "Запустить генерацию",
            className: "ui-btn ui-btn-success mitup-popup-button",
            events: {
                click: function () {
                    const model = document.getElementById('model_select').value;

                    // Модель проверяем до проверки disabled-класса: клик по «неактивной» кнопке
                    // должен подсказать пользователю, чего не хватает для запуска
                    if (!model || !String(model).trim()) {
                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: 'Выберите модель для запуска генерации!',
                                autoHideDelay: 3000
                            });
                        });
                        return;
                    }

                    let popupButtons = document.querySelectorAll('.mitup-popup-button');

                    if (popupButtons[1] && popupButtons[1].classList.contains('ui-btn-disabled')) {
                        return;
                    }

                    const prompt = document.getElementById('prompt').value;

                    const resultFormatSelect = document.getElementById('resultFormat');
                    const resultFormat = resultFormatSelect ? resultFormatSelect.value : 'text';

                    if (!prompt) {
                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: 'Не заполнен prompt (Запрос)!',
                                autoHideDelay: 3000
                            });
                        });
                        return;
                    }

                    const urlParams = new URLSearchParams(window.location.search);

                    let idElem = data.ids ? data.ids : data.id;

                    let installValue = "";

                    const checkbox = document.querySelector('.install-result');

                    if (checkbox && checkbox.checked) {
                        const select = document.querySelector('#target_select');
                        installValue = select?.value;
                    }

                    const fieldsInPrompt = getFieldsFromPrompt(prompt);

                    // detect selected generation type from switch
                    const genType = (document.getElementById('generation_type_image')?.checked) ? 'image' : 'text';
                    
                    const generateEmptyOnly = document.getElementById('generateEmptyOnly')?.checked || false;
                    const fillAltTitle = document.getElementById('fillAltTitle')?.checked || false;
                    const modelAiOptions = typeof getModelAiOptionsFromForm === 'function'
                        ? getModelAiOptionsFromForm()
                        : {};
                    
                    const requestData = {
                    	 source: (Array.isArray(fieldsInPrompt) && fieldsInPrompt.length > 0) ? fieldsInPrompt : '',
                        id: idElem,
                        model: model,
                        type: data.type,
                        iblockId: urlParams.get('IBLOCK_ID'),
                        selectedType: genType,
                        autoSet: installValue,
                        prompt: prompt,
                        resultFormat: resultFormat,
                        generateEmptyOnly: generateEmptyOnly,
                        fillAltTitle: fillAltTitle,
                        thinking: modelAiOptions.thinking,
                        webSearch: modelAiOptions.web_search
                    };

                    Mitup.Services.fetchStartGeneration(requestData)
                        .then(function () {
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Генерация успешно запущена!<br>Данные во вкладке будут обновляться автоматически каждые 10 секунд.',
                                    autoHideDelay: 5000
                                });
                            });
                            Mitup.Services.getNewTasks()
                                .then(function (response) {
                                    const tabButtonsContainer = document.querySelector('.mitup-tab-buttons');
                                    const taskButtons = tabButtonsContainer.querySelectorAll('[data-tab^="tab-task-"]');
                                    const mainContainer = document.getElementById('tab-main');
                                    const tabContainers = document.querySelectorAll('[id^="tab-task-"]');
                                    const newTask = response.data[0];

                                    window.MitupGlobalData['tasks'] = response.data;

                                    BX.loadExt('ui.hint').then(function() {
                                        BX.UI.Hint.init();
                                    });

                                    if (taskButtons.length >= 3) {
                                        const lastButton = taskButtons[taskButtons.length - 1];
                                        const lastContainer = tabContainers[tabContainers.length - 1];

                                        lastButton.remove();
                                        lastContainer.remove();
                                    }

                                    if (newTask) {
                                        const newButtonHTML = `
                                            <button class="mitup-tab-btn" data-tab="tab-task-${newTask.ID}">
                                                Запрос №${newTask.ID}
                                                <span 
                                                data-hint="${buildTaskGenerationHint(newTask)}"
                                                data-hint-html
                                                class="ui-hint">
                                                </span>
                                                <span class="tab-close" data-close-tab="${newTask.ID}">&times;</span>
                                            </button>
                                        `;

                                        const newContentHTML = `
                                        <div class="mitup-tab-content mitup-tab-response" id="tab-task-${newTask.ID}"></div>
                                        `;

                                        const mainButton = tabButtonsContainer.querySelector('[data-tab="tab-main"]');
                                        mainButton.insertAdjacentHTML('afterend', newButtonHTML);
                                        mainContainer.insertAdjacentHTML('afterend', newContentHTML);

                                        window.MitupGlobalData['tasks'] = response.data;

                                        const newTabBtn = tabButtonsContainer.querySelector(`[data-tab=\"tab-task-${newTask.ID}\"]`);
                                        if (newTabBtn) {
                                            newTabBtn.click();
                                        }
                                    }
                                });
                            BX.closeWait();
                        })
                        .catch(function (error) {
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Возникла ошибка: ' + error.errors[0].message,
                                });
                            });
                            BX.closeWait();
                        });
                }
            },
        }),
    ];
};

// Проверяет, содержит ли результат URL изображения
function isImageResult(result) {
    if (!result || typeof result !== 'string') return false;
    return /\/bitrix\/modules\/mitup\.ai\/uploads\//.test(result);
}

// Фильтрует поля по типу результата
function filterFieldsByResultType(fields, result) {
    if (!fields || typeof fields !== 'object') return fields;
    
    const isImage = isImageResult(result);
    const filteredFields = {};
    
    Object.entries(fields).forEach(([key, value]) => {
        // Если результат - изображение, показываем только поля изображений
        if (isImage) {
            if (isImageField(key)) {
                filteredFields[key] = value;
            }
        } else {
            // Если результат - текст, показываем только текстовые поля
            if (!isImageField(key)) {
                filteredFields[key] = value;
            }
        }
    });
    
    return filteredFields;
}

// Проверяет, является ли поле полем изображения
function isImageField(fieldCode) {
    const imageFieldPatterns = [
        'PICTURE',
        'PREVIEW_PICTURE', 
        'DETAIL_PICTURE',
        'IMAGE',
        'PHOTO',
        'GALLERY',
        'FILES'
    ];

    return imageFieldPatterns.some(pattern => 
        fieldCode.toUpperCase().includes(pattern)
    );
}

async function loadFields(elementInfo) {
    let fields = {};
    let type = "";

    if (elementInfo['TYPE'] == "E") {
        type = "E";
        const response = await Mitup.Services.fetchElementInfo(elementInfo['ID_ELEMENT'], type);
        fields = JSON.parse(response.data.fields);
    } else {
        type = "S";
        const response = await Mitup.Services.fetchElementInfo(elementInfo['ID_ELEMENT'], type);
        fields = JSON.parse(response.data.fields);
    }

    return fields;
}

async function loadAllFields(elementInfo) {
    let fields = {};
    let type = "";

    if (elementInfo['TYPE'] == "E") {
        type = "E";
        const response = await Mitup.Services.fetchAllElementInfo(elementInfo['ID_ELEMENT'], type);
        fields = JSON.parse(response.data.fields);
    } else {
        type = "S";
        const response = await Mitup.Services.fetchAllElementInfo(elementInfo['ID_ELEMENT'], type);
        fields = JSON.parse(response.data.fields);
    }

    return fields;
}

async function setObject(id) {
    BX.showWait();
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;

    const grid = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
    if (!grid) return;
    const elementInfo = window.MitupGlobalData.elements.find(el => el.ID == id);

    const taskInfo = window.MitupGlobalData.tasks.find(el => el.ID == elementInfo.ID_TASK);

    let fields = {};

    await loadAllFields(elementInfo).then(resultFields => {
        // Фильтруем поля в зависимости от типа результата
        fields = filterFieldsByResultType(resultFields, elementInfo.RESULT);
    });

    BX.loadExt('ui.hint').then(function() {
        BX.UI.Hint.init();
    });

    // Проверяем, является ли результат изображениями
    const isImageRes = isImageResult(elementInfo.RESULT);
    let imagePaths = [];
    if (isImageRes && elementInfo.RESULT) {
        imagePaths = elementInfo.RESULT.split(',').map(p => p.trim()).filter(p => p);
    }

    const imageSelectionHtml = buildImageSelectionHtml(imagePaths, `selected_image_${id}`);
    
    // Добавляем чекбокс для ALT/TITLE если это изображения
    let altTitleCheckboxHtml = '';
    if (isImageRes) {
        altTitleCheckboxHtml = `
            <div class="ui-form-row" style="padding: 15px;">
                <label class="ui-ctl ui-ctl-checkbox ui-ctl-w100">
                    <input type="checkbox" class="ui-ctl-element" id="fillAltTitle_${id}" checked>
                    <div class="ui-ctl-label-text">Установить alt и title для изображения из названия элемента/раздела</div>
                </label>
            </div>
        `;
    }
    
    let resultFormatHtml = '';
    if (!isImageRes) {
        const defaultFormat = (taskInfo['HTML'] === '1' || taskInfo['HTML'] === 'true' || taskInfo['HTML'] === true) ? 'html' : 'text';
        resultFormatHtml = `
            <div class="ui-form-row" style="padding: 15px;">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text">Формат вставки</div>
                </div>
                <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                    <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                    <select id="resultFormat_${id}" class="ui-ctl-element">
                        <option value="text" ${defaultFormat === 'text' ? 'selected' : ''}>Текст</option>
                        <option value="html" ${defaultFormat === 'html' ? 'selected' : ''}>HTML</option>
                    </select>
                </div>
            </div>
        `;
    }

    let popup = BX.PopupWindowManager.getPopupById('setObjectPopup');

    if (popup) {
        popup.destroy();
    }

    popup = new BX.PopupWindow('setObjectPopup', null, Mitup.UI.getChildPopupOptions({
        content: `
            <div class="ui-form-row" style="padding: 15px 15px 0; margin: 0;">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text">Выберите поле для установки значения:</div>
                </div>
                <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                    <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                    <select id="install_select_${id}" class="ui-ctl-element">
                        ${fields ? Object.entries(fields)
                .map(([key, value]) => buildSelectOptionHtml(key, value))
                .join('') : ""}
                    </select>
                </div>
            </div>
            ${imageSelectionHtml}
            ${altTitleCheckboxHtml}
            ${resultFormatHtml}
        `,
        closeIcon: true,
        titleBar: 'Установка значения',
        buttons: [
            new BX.PopupWindowButton({
                text: "Установить",
                className: "ui-btn ui-btn-success mitup-popup-button",
                events: {
                    click: function () {
                        BX.showWait();
                        const installValue = document.getElementById(`install_select_${id}`).value;
                        const urlParams = new URLSearchParams(window.location.search);

                        // Получаем выбранные изображения
                        let resultToSet = elementInfo['RESULT'];
                        if (imagePaths.length > 1) {
                            const selectedCheckboxes = document.querySelectorAll(`input[name="selected_image_${id}"]:checked`);
                            if (selectedCheckboxes.length > 0) {
                                const selectedPaths = Array.from(selectedCheckboxes).map(cb => cb.value);
                                resultToSet = selectedPaths.join(',');
                            } else {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Выберите хотя бы одно изображение!',
                                        autoHideDelay: 3000
                                    });
                                });
                                BX.closeWait();
                                return;
                            }
                        }

                        const fillAltTitle = document.getElementById(`fillAltTitle_${id}`)?.checked || false;
                        const resultFormatSelect = document.getElementById(`resultFormat_${id}`);
                        const resultFormat = resultFormatSelect ? resultFormatSelect.value : ((taskInfo['HTML'] === '1' || taskInfo['HTML'] === 'true' || taskInfo['HTML'] === true) ? 'html' : 'text');
                        
                        const requestData = {
                            id: elementInfo['ID'],
                            type: elementInfo['TYPE'],
                            iblockId: urlParams.get('IBLOCK_ID'),
                            elementId: elementInfo['ID_ELEMENT'],
                            installValue: installValue,
                            result: resultToSet,
                            resultFormat: resultFormat,
                            fillAltTitle: fillAltTitle
                        };

                        const activeBtn = document.querySelector('.mitup-tab-btn.active');
                        const activeTab = activeBtn?.dataset.tab;
                        const tabNameMatch = activeTab?.match(/(\d+)$/);
                        const tabNameId = tabNameMatch ? tabNameMatch[1] : null;

                        Mitup.Services.fetchSetValue(requestData)
                            .then(function (response) {
                                if (response.status == "success") {
                                    const grid = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
                                    if (grid) {
                                        grid.reloadTable();
                                    }
                                    BX.loadExt('ui.notification').then(() => {
                                        BX.UI.Notification.Center.notify({
                                            content: 'Значение успешно установлено!',
                                            autoHideDelay: 3000
                                        });
                                    });

                                    popup.destroy();
                                    Mitup.UI.initResizePanels(tabNameId);
                                    BX.closeWait();
                                } else {
                                    BX.loadExt('ui.notification').then(() => {
                                        BX.UI.Notification.Center.notify({
                                            content: 'Произошла ошибка!',
                                            autoHideDelay: 3000
                                        });
                                    });
                                    popup.destroy();
                                    Mitup.UI.initResizePanels(tabNameId);
                                    BX.closeWait();
                                }
                            })
                    }
                }
            })
        ],
    }));

    BX.closeWait();

    popup.show();
}

async function deleteObject(ids) {
    BX.showWait();
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;

    const grid = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
    if (!grid) return;

    await Mitup.Services.deleteElements(ids);
    const info = await Mitup.Services.getInfoByTask(tabNameId);
    window.MitupGlobalData['elements'] = info.data;
    const columnsResponse = await Mitup.Services.fetchColumns(window.MitupGlobalData);
    window.MitupGrids = columnsResponse.data.grids;

    const elements = info.data || [];
    if (elements.length === 0) {
        if (activeBtn) activeBtn.remove();
        const activeContent = document.getElementById(activeTab);
        if (activeContent) activeContent.remove();

        const mainBtn = document.querySelector('.mitup-tab-btn[data-tab="tab-main"]');
        const mainContent = document.getElementById('tab-main');
        if (mainBtn) mainBtn.classList.add('active');
        if (mainContent) mainContent.classList.add('active');

        Mitup.Services.getNewTasks()
            .then(function (response) {
                const tabButtonsContainer = document.querySelector('.mitup-tab-buttons');
                const existingTaskIds = Array.from(tabButtonsContainer.querySelectorAll('[data-tab^="tab-task-"]'))
                    .map(btn => btn.dataset.tab.replace('tab-task-', ''));

                const tabContainers = document.querySelectorAll('[id^="tab-task-"]');
                const existingContainerIds = Array.from(tabContainers)
                    .map(container => container.id.replace('tab-task-', ''));

                if (response.data && response.data.length > 0) {
                    response.data.forEach(task => {
                        if (!existingTaskIds.includes(String(task.ID))) {
                            BX.loadExt('ui.hint').then(function() {
                                BX.UI.Hint.init();
                            });

                            const newButtonHTML = `
                                <button class="mitup-tab-btn" data-tab="tab-task-${task.ID}">
                                    Запрос №${task.ID}
                                    <span 
                                    data-hint="${buildTaskGenerationHint(task, { sourceLabel: 'Источник генерации', sourceEmpty: 'Не выбран' })}"
                                    data-hint-html
                                    class="ui-hint">
                                    </span>
                                    <span class="tab-close" data-close-tab="${task.ID}">&times;</span>
                                </button>
                            `;
                            const taskButtons = tabButtonsContainer.querySelectorAll('[data-tab^="tab-task-"]');
                            if (taskButtons.length > 0) {
                                taskButtons[taskButtons.length - 1].insertAdjacentHTML('afterend', newButtonHTML);
                            } else {
                                const mainButton = tabButtonsContainer.querySelector('[data-tab="tab-main"]');
                                mainButton.insertAdjacentHTML('afterend', newButtonHTML);
                            }
                        }
                        if (!existingContainerIds.includes(String(task.ID))) {
                            const newContentHTML = `
                                <div class="mitup-tab-content mitup-tab-response" id="tab-task-${task.ID}"></div>
                            `;
                            // Вставляем после последнего task-контейнера, если есть, иначе после main
                            const tabContainers = document.querySelectorAll('[id^="tab-task-"]');
                            if (tabContainers.length > 0) {
                                tabContainers[tabContainers.length - 1].insertAdjacentHTML('afterend', newContentHTML);
                            } else {
                                const mainContainer = document.getElementById('tab-main');
                                mainContainer.insertAdjacentHTML('afterend', newContentHTML);
                            }
                        }
                    });
                }
                BX.closeWait();
            });

        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Все элементы удалены, вкладка закрыта',
                autoHideDelay: 3000
            });
        });
        return;
    }

    grid.reloadTable();

    BX.loadExt('ui.notification').then(() => {
        BX.UI.Notification.Center.notify({
            content: 'Удаление успешно выполнено!',
            autoHideDelay: 3000
        });
    });
    BX.closeWait();
}

function mitupUiMsg(key, replacements) {
    const messages = (window.MitupGlobalData && window.MitupGlobalData.uiMessages) || {};
    let text = messages[key] || '';
    if (replacements) {
        Object.keys(replacements).forEach(function (placeholder) {
            text = text.split(placeholder).join(String(replacements[placeholder]));
        });
    }
    return text;
}

async function stopObject(ids) {
    if (!Array.isArray(ids) || ids.length === 0) return;

    BX.showWait();
    try {
        const response = await Mitup.Services.stopElements(ids);
        const stopped = (response && response.data && typeof response.data.stopped === 'number')
            ? response.data.stopped
            : 0;

        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: stopped > 0
                    ? mitupUiMsg('stopSuccessCount', {'#COUNT#': stopped})
                    : mitupUiMsg('stopNothingToStop'),
                autoHideDelay: 3000
            });
        });

        if (stopped > 0) {
            const activeBtn = document.querySelector('.mitup-tab-btn.active');
            if (activeBtn) {
                Mitup.UI.refreshActiveTaskTab(activeBtn);
            }
        }
    } catch (error) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: mitupUiMsg('stopError'),
                autoHideDelay: 3000
            });
        });
    }
    BX.closeWait();
}

function genObject(ids) {
    if (!Array.isArray(ids) || ids.length === 0) return;

    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;

    const grid = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
    if (!grid) return;

    // Получаем информацию о задаче и элементе
    const firstElement = window.MitupGlobalData.elements.find(el => el.ID == ids[0]);
    if (!firstElement) return;
    
    const taskInfo = window.MitupGlobalData.tasks.find(t => t.ID == firstElement.ID_TASK);
    if (!taskInfo) return;

    const currentModel = taskInfo.MODEL;
    
    // Парсим allModels если это строка
    let allModels = window.MitupGlobalData.allModels || [];
    if (typeof allModels === 'string') {
        try {
            allModels = JSON.parse(allModels);
        } catch (e) {
            allModels = [];
        }
    }

    // Фильтрация моделей по RESULT_TYPE элемента
    const resultType = (firstElement.RESULT_TYPE === 'image') ? 'image' : 'text';
    let filteredModels = allModels.filter(m => resultType === 'image' ? m.out_image : m.out_text);

    // Создаем HTML для выбора модели
    const modelSelectHtml = `
        <div class="ui-form-row" style="padding: 15px;">
            <div class="ui-form-label">
                <div class="ui-ctl-label-text">Выберите модель для перегенерации:</div>
            </div>
            <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                <select id="regeneration_model_select" class="ui-ctl-element">
                    ${filteredModels.map(model => buildSelectOptionHtml(
                        model.output_name,
                        model.output_name,
                        model.output_name === currentModel
                    )).join('')}
                </select>
            </div>
        </div>
    `;

    let popup = BX.PopupWindowManager.getPopupById('regenerationModelPopup');
    if (popup) {
        popup.destroy();
    }

    popup = new BX.PopupWindow('regenerationModelPopup', null, Mitup.UI.getChildPopupOptions({
        content: modelSelectHtml,
        closeIcon: true,
        titleBar: 'Перегенерация',
        buttons: [
            new BX.PopupWindowButton({
                text: "Запустить",
                className: "ui-btn ui-btn-success",
                events: {
                    click: function () {
                        const selectedModel = document.getElementById('regeneration_model_select').value;
                        
                        const requestData = ids.map(id => {
                            const elementInfo = window.MitupGlobalData.elements.find(el => el.ID == id);
                            if (!elementInfo) return null;
                            return {
                                id: id,
                                idTask: elementInfo['ID_TASK'],
                                elementId: elementInfo['ID_ELEMENT'],
                                model: selectedModel
                            };
                        }).filter(item => item !== null);

                        if (requestData.length === 0) return;

                        Mitup.Services.fetchRegeneration(requestData)
                            .then(() => {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Перегенерация успешно запущена!<br>Данные во вкладке будут обновляться автоматически каждые 10 секунд.',
                                        autoHideDelay: 3000,
                                    });
                                });
                                const activeBtn = document.querySelector('.mitup-tab-btn.active');
                                if (activeBtn) {
                                    Mitup.UI.refreshActiveTaskTab(activeBtn);
                                }
                                popup.destroy();
                            })
                            .catch(error => {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Возникла ошибка: ' + (error.errors?.[0]?.message || error.message || 'Неизвестная ошибка'),
                                    });
                                });
                                popup.destroy();
                            });
                    }
                }
            }),
            new BX.PopupWindowButtonLink({
                text: "Отмена",
                className: "ui-btn ui-btn-link",
                events: {
                    click: function () {
                        popup.destroy();
                    }
                }
            })
        ],
    }));

    popup.show();
}


// Handler for mass set value action
Mitup.UI.handleMassSetValue = async function(grid) {
    if (!grid) return;
    
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;
    
    const selectedRows = grid.getRows().getSelected();
    const selectedRowsIds = selectedRows.map(row => String(row.node.dataset.id));
    
    if (selectedRowsIds.length === 0) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Выберите хотя бы один элемент!',
                autoHideDelay: 3000
            });
        });
        return;
    }

    BX.loadExt('ui.hint').then(function() {
        BX.UI.Hint.init();
    });
    
    const urlParams = new URLSearchParams(window.location.search);
    const firstElement = window.MitupGlobalData.elements.find(el => el.ID == selectedRowsIds[0]);
    const allFields = await loadAllFields(firstElement);
    const fields = filterFieldsByResultType(allFields, firstElement.RESULT);
    
    const isImageRes = isImageResult(firstElement.RESULT);
    let imagePaths = [];
    if (isImageRes && firstElement.RESULT) {
        imagePaths = firstElement.RESULT.split(',').map(p => p.trim()).filter(p => p);
    }

    const imageSelectionHtml = buildImageSelectionHtml(imagePaths, 'selected_image_mass');
    
    // Добавляем чекбокс для ALT/TITLE если это изображения
    let altTitleCheckboxHtml = '';
    if (isImageRes) {
        altTitleCheckboxHtml = `
            <div class="ui-form-row" style="padding: 15px;">
                <label class="ui-ctl ui-ctl-checkbox ui-ctl-w100">
                    <input type="checkbox" class="ui-ctl-element" id="fillAltTitle_mass" checked>
                    <div class="ui-ctl-label-text">Установить alt и title для изображения из названия элемента/раздела</div>
                </label>
            </div>
        `;
    }
    
    let resultFormatHtml = '';
    if (!isImageRes) {
        const firstTaskInfo = window.MitupGlobalData.tasks.find(t => t.ID == firstElement.ID_TASK);
        const defaultFormat = (firstTaskInfo && (firstTaskInfo['HTML'] === '1' || firstTaskInfo['HTML'] === 'true' || firstTaskInfo['HTML'] === true)) ? 'html' : 'text';
        resultFormatHtml = `
            <div class="ui-form-row" style="padding: 15px;">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text">Формат вставки</div>
                </div>
                <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                    <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                    <select id="resultFormat_mass" class="ui-ctl-element">
                        <option value="text" ${defaultFormat === 'text' ? 'selected' : ''}>Текст</option>
                        <option value="html" ${defaultFormat === 'html' ? 'selected' : ''}>HTML</option>
                    </select>
                </div>
            </div>
        `;
    }
    
    let popup = BX.PopupWindowManager.getPopupById('setObjectPopup');
    if (popup) popup.destroy();

    popup = new BX.PopupWindow('setObjectPopup', null, Mitup.UI.getChildPopupOptions({
        content: `
            <div class="ui-form-row" style="padding: 15px 15px 0;margin:0;">
              <div class="ui-form-label">
                <div class="ui-ctl-label-text">Выберите поле для установки значения для выбранных ID: ${selectedRowsIds.join(', ')}</div>
              </div>
              <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                <select id="install_select_mass" class="ui-ctl-element">
                  ${Object.entries(fields).map(([k, v]) => buildSelectOptionHtml(k, v)).join('')}
                </select>
              </div>
            </div>
            ${imageSelectionHtml}
            ${altTitleCheckboxHtml}
            ${resultFormatHtml}`,
        closeIcon: true,
        titleBar: 'Массовая установка значений',
        buttons: [
            new BX.PopupWindowButton({
                text: "Установить",
                className: "ui-btn ui-btn-success mitup-popup-button",
                events: {
                    click: async function () {
                        BX.showWait();
                        const installValue = document.getElementById('install_select_mass').value;
                        const urlParams = new URLSearchParams(window.location.search);

                        let resultToSet = null;
                        if (imagePaths.length > 1) {
                            const selectedCheckboxes = document.querySelectorAll('input[name="selected_image_mass"]:checked');
                            if (selectedCheckboxes.length > 0) {
                                const selectedPaths = Array.from(selectedCheckboxes).map(cb => cb.value);
                                resultToSet = selectedPaths.join(',');
                            } else {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Выберите хотя бы одно изображение!',
                                        autoHideDelay: 3000
                                    });
                                });
                                BX.closeWait();
                                return;
                            }
                        }

                        const fillAltTitle = document.getElementById('fillAltTitle_mass')?.checked || false;
                        const resultFormatSelect = document.getElementById('resultFormat_mass');
                        const resultFormat = resultFormatSelect ? resultFormatSelect.value : 'text';

                        const items = selectedRowsIds.map(id => {
                            const elementInfo = window.MitupGlobalData.elements.find(el => el.ID == id);
                            return {
                                id: elementInfo.ID,
                                iblockId: urlParams.get('IBLOCK_ID'),
                                type: elementInfo.TYPE,
                                elementId: elementInfo.ID_ELEMENT,
                                installValue: installValue,
                                result: resultToSet !== null ? resultToSet : elementInfo.RESULT,
                                resultFormat: resultFormat,
                                fillAltTitle: fillAltTitle
                            };
                        });

                        await Mitup.Services.fetchSetValues(items);
                        if (grid) {
                            grid.reloadTable();
                        }

                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: 'Значение успешно установлено для всех выбранных!',
                                autoHideDelay: 3000
                            });
                        });

                        popup.destroy();
                        Mitup.UI.initResizePanels(tabNameId);
                        BX.closeWait();
                    }
                }
            })
        ],
    }));

    BX.closeWait();
    popup.show();
};

// Handler for mass regeneration action
Mitup.UI.handleMassRegeneration = async function(grid) {
    if (!grid) return;
    
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;
    
    const selectedRows = grid.getRows().getSelected();
    const selectedRowsIds = selectedRows.map(row => String(row.node.dataset.id));
    
    if (selectedRowsIds.length === 0) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Выберите хотя бы один элемент для перегенерации!',
                autoHideDelay: 3000
            });
        });
        return;
    }

    const firstElement = window.MitupGlobalData.elements.find(el => el.ID == selectedRowsIds[0]);
    if (!firstElement) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Не удалось найти информацию о выбранном элементе!',
                autoHideDelay: 3000
            });
        });
        return;
    }
    
    const taskInfo = window.MitupGlobalData.tasks.find(t => t.ID == firstElement.ID_TASK);
    if (!taskInfo) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Не удалось найти информацию о задаче!',
                autoHideDelay: 3000
            });
        });
        return;
    }

    const currentModel = taskInfo.MODEL;
    let allModels = window.MitupGlobalData.allModels || [];
    if (typeof allModels === 'string') {
        try {
            allModels = JSON.parse(allModels);
        } catch (e) {
            allModels = [];
        }
    }

    const resultType = (firstElement.RESULT_TYPE === 'image') ? 'image' : 'text';
    let filteredModels = allModels.filter(m => resultType === 'image' ? m.out_image : m.out_text);

    if (!filteredModels || filteredModels.length === 0) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Не найдено доступных моделей для данного типа генерации!',
                autoHideDelay: 3000
            });
        });
        return;
    }

    const modelSelectHtml = `
        <div class="ui-form-row" style="padding: 15px;">
            <div class="ui-form-label">
                <div class="ui-ctl-label-text">Выберите модель для перегенерации (ID: ${selectedRowsIds.join(', ')}):</div>
            </div>
            <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                <select id="regeneration_model_select_mass" class="ui-ctl-element">
                    ${filteredModels.map(model => buildSelectOptionHtml(
                        model.output_name,
                        model.output_name,
                        model.output_name === currentModel
                    )).join('')}
                </select>
            </div>
        </div>
    `;

    let popup = BX.PopupWindowManager.getPopupById('regenerationModelPopupMass');
    if (popup) {
        popup.destroy();
    }

    popup = new BX.PopupWindow('regenerationModelPopupMass', null, Mitup.UI.getChildPopupOptions({
        content: modelSelectHtml,
        closeIcon: true,
        titleBar: 'Перегенерация',
        buttons: [
            new BX.PopupWindowButton({
                text: "Запустить",
                className: "ui-btn ui-btn-success",
                events: {
                    click: async function () {
                        const selectedModel = document.getElementById('regeneration_model_select_mass').value;
                        
                        const items = selectedRowsIds.map(id => {
                            const el = window.MitupGlobalData.elements.find(e => e.ID == id);
                            return el ? {
                                id: id,
                                idTask: el.ID_TASK,
                                elementId: el.ID_ELEMENT,
                                model: selectedModel
                            } : null;
                        }).filter(Boolean);

                        const requestData = items.length === 1 ? items[0] : items;
                        await Mitup.Services.fetchRegeneration(requestData);
                        
                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: 'Перегенерация успешно запущена!<br>Данные во вкладке будут обновляться автоматически каждые 10 секунд.',
                                autoHideDelay: 3000
                            });
                        });
                        
                        const activeBtn = document.querySelector('.mitup-tab-btn.active');
                        if (activeBtn) {
                            Mitup.UI.refreshActiveTaskTab(activeBtn);
                        }
                        popup.destroy();
                    }
                }
            }),
            new BX.PopupWindowButtonLink({
                text: "Отмена",
                className: "ui-btn ui-btn-link",
                events: {
                    click: function () {
                        popup.destroy();
                    }
                }
            })
        ],
    }));

    popup.show();
};

// Handler for mass delete action
Mitup.UI.handleMassDelete = async function(grid) {
    if (!grid) return;
    
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    const activeTab = activeBtn?.dataset.tab;
    const tabNameMatch = activeTab?.match(/(\d+)$/);
    const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
    if (!tabNameId) return;
    
    const selectedRows = grid.getRows().getSelected();
    const selectedRowsIds = selectedRows.map(row => String(row.node.dataset.id));
    
    if (selectedRowsIds.length === 0) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Выберите хотя бы один элемент для удаления!',
                autoHideDelay: 3000
            });
        });
        return;
    }

    BX.showWait();
    await Mitup.Services.deleteElements(selectedRowsIds);
    const info = await Mitup.Services.getInfoByTask(tabNameId);
    window.MitupGlobalData['elements'] = info.data;
    const columnsResponse = await Mitup.Services.fetchColumns(window.MitupGlobalData);
    window.MitupGrids = columnsResponse.data.grids;

    const elements = info.data || [];
    if (elements.length === 0) {
        if (activeBtn) activeBtn.remove();
        const activeContent = document.getElementById(activeTab);
        if (activeContent) activeContent.remove();

        const mainBtn = document.querySelector('.mitup-tab-btn[data-tab="tab-main"]');
        const mainContent = document.getElementById('tab-main');
        if (mainBtn) mainBtn.classList.add('active');
        if (mainContent) mainContent.classList.add('active');

        Mitup.Services.getNewTasks()
            .then(function (response) {
                const tabButtonsContainer = document.querySelector('.mitup-tab-buttons');
                const existingTaskIds = Array.from(tabButtonsContainer.querySelectorAll('[data-tab^="tab-task-"]'))
                    .map(btn => btn.dataset.tab.replace('tab-task-', ''));

                const tabContainers = document.querySelectorAll('[id^="tab-task-"]');
                const existingContainerIds = Array.from(tabContainers)
                    .map(container => container.id.replace('tab-task-', ''));

                if (response.data && response.data.length > 0) {
                    BX.loadExt('ui.hint').then(function() {
                        BX.UI.Hint.init();
                    });
                    response.data.forEach(task => {
                        if (!existingTaskIds.includes(String(task.ID))) {
                            const newButtonHTML = `
                                <button class="mitup-tab-btn" data-tab="tab-task-${task.ID}">
                                    Запрос №${task.ID}
                                    <span 
                                    data-hint="${buildTaskGenerationHint(task, { sourceLabel: 'Источник генерации', sourceEmpty: 'Не выбран' })}"
                                    data-hint-html
                                    class="ui-hint">
                                    </span>
                                    <span class="tab-close" data-close-tab="${task.ID}">&times;</span>
                                </button>
                            `;
                            const taskButtons = tabButtonsContainer.querySelectorAll('[data-tab^="tab-task-"]');
                            if (taskButtons.length > 0) {
                                taskButtons[taskButtons.length - 1].insertAdjacentHTML('afterend', newButtonHTML);
                            } else {
                                const mainButton = tabButtonsContainer.querySelector('[data-tab="tab-main"]');
                                mainButton.insertAdjacentHTML('afterend', newButtonHTML);
                            }
                        }
                        if (!existingContainerIds.includes(String(task.ID))) {
                            const newContentHTML = `
                                <div class="mitup-tab-content mitup-tab-response" id="tab-task-${task.ID}"></div>
                            `;
                            const tabContainers = document.querySelectorAll('[id^="tab-task-"]');
                            if (tabContainers.length > 0) {
                                tabContainers[tabContainers.length - 1].insertAdjacentHTML('afterend', newContentHTML);
                            } else {
                                const mainContainer = document.getElementById('tab-main');
                                mainContainer.insertAdjacentHTML('afterend', newContentHTML);
                            }
                        }
                    });
                }
                BX.closeWait();
            });

        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: 'Все элементы удалены, вкладка закрыта',
                autoHideDelay: 3000
            });
        });
        Mitup.UI.initResizePanels(tabNameId);
        return;
    }

    Mitup.UI.initResizePanels(tabNameId);

    if (grid) {
        grid.reloadTable();
    }

    BX.loadExt('ui.notification').then(() => {
        BX.UI.Notification.Center.notify({
            content: 'Удаление успешно выполнено!',
            autoHideDelay: 3000
        });
    });
    BX.closeWait();
};

// Handler for mass stop action
Mitup.UI.handleMassStop = async function(grid) {
    if (!grid) return;

    const selectedRows = grid.getRows().getSelected();
    const selectedRowsIds = selectedRows.map(row => String(row.node.dataset.id));

    if (selectedRowsIds.length === 0) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: mitupUiMsg('selectForStop'),
                autoHideDelay: 3000
            });
        });
        return;
    }

    await stopObject(selectedRowsIds);
};