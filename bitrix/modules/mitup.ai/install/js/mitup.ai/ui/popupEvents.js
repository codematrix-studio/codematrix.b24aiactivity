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

let mitupPollingInterval = null;
let mitupPollingTabId = null;
let mitupPrevStatusMap = {};
const mitupBoundGridEvents = {};
const mitupTaskTabLoading = {};
const mitupTaskTabLoadToken = {};
const mitupTaskGridHeightObservers = {};
let mitupGridExtPromise = null;

function bumpTaskTabLoadToken(tabNameId) {
    mitupTaskTabLoadToken[tabNameId] = (mitupTaskTabLoadToken[tabNameId] || 0) + 1;
    return mitupTaskTabLoadToken[tabNameId];
}

function isTaskTabLoadCurrent(tabNameId, loadToken) {
    return mitupTaskTabLoadToken[tabNameId] === loadToken;
}

function cancelTaskTabLoad(tabNameId) {
    if (!tabNameId) {
        return;
    }

    bumpTaskTabLoadToken(tabNameId);
    delete mitupTaskTabLoading[tabNameId];
}
// Текущий редактируемый шаблон промпта (ID из БД)
let currentPromptTemplateId = null;

function formatSourceFieldLabel(label) {
    return String(label ?? '').replace(/\s*\([^)]+\)\s*$/, '').trim();
}

/**
 * Все доступные поля-источники (без изображений) в виде { code: label }.
 * Кешируется по ссылке на исходные данные, чтобы не парсить JSON на каждый ввод.
 */
let mitupAllSourceFieldsRaw = null;
let mitupAllSourceFieldsCache = null;

/** Текущий поисковый запрос по списку переменных (сохраняется между перерисовками таблицы). */
let mitupFieldsSearchQuery = '';

function getAllSourceFields() {
    const raw = window.MitupGlobalData && window.MitupGlobalData.fields;

    if (raw === mitupAllSourceFieldsRaw && mitupAllSourceFieldsCache) {
        return mitupAllSourceFieldsCache;
    }

    let fields = {};
    if (raw && raw !== 'undefined') {
        try {
            fields = typeof raw === 'string' ? JSON.parse(raw) : raw;
        } catch (e) {
            fields = {};
        }
    }

    if (!fields || typeof fields !== 'object' || Array.isArray(fields)) {
        fields = {};
    }

    mitupAllSourceFieldsRaw = raw;
    mitupAllSourceFieldsCache = fields;

    return mitupAllSourceFieldsCache;
}

function isModelSelected() {
    const modelSelect = document.getElementById('model_select');
    return !!(modelSelect && String(modelSelect.value || '').trim() !== '');
}

function getGeneratePopupButton() {
    const buttons = document.querySelectorAll('.mitup-popup-button');
    return buttons.length > 1 ? buttons[1] : null;
}

/** Блокирует визуально «Запустить генерацию», если модель не выбрана. */
function updateGenerateButtonState() {
    const generateBtn = getGeneratePopupButton();
    if (!generateBtn) {
        return;
    }

    // Кнопка остаётся кликабельной: при отсутствии модели клик показывает нотификацию,
    // поэтому нативный disabled не выставляем — только визуальный класс.
    generateBtn.disabled = false;

    if (isModelSelected()) {
        generateBtn.classList.remove('ui-btn-disabled');
    } else {
        generateBtn.classList.add('ui-btn-disabled');
    }
}

function validateTemplate() {
    const promptTextarea = document.getElementById('prompt');
    const promptText = promptTextarea ? promptTextarea.value : '';

    // Очищаем предыдущие ошибки
    if (promptTextarea) {
        promptTextarea.classList.remove('mitup-template-error');
    }
    const existingError = document.querySelector('.mitup-template-error-message');
    if (existingError) {
        existingError.remove();
    }

    const popupButtons = document.querySelectorAll('.mitup-popup-button');

    // Сбрасываем состояние кнопок (кроме «Запустить генерацию» — её состояние задаёт updateGenerateButtonState)
    popupButtons.forEach((button, index) => {
        if (index === 1) {
            return;
        }
        button.classList.remove('ui-btn-disabled');
        button.disabled = false;
    });

    // Все поля-источники доступны всегда: UI выбора источников удалён
    const availableCodes = new Map();
    Object.keys(getAllSourceFields()).forEach((code) => {
        availableCodes.set(code.toUpperCase(), code);
    });

    // Ищем все фрагменты вида {{...}}
    const rawTagRegex = /\{\{([^{}]+)\}\}/g;
    const unknownTags = [];
    let match;

    while ((match = rawTagRegex.exec(promptText)) !== null) {
        const tagNameRaw = match[1].trim();

        // служебный тег {{FIELD}} пропускаем
        if (tagNameRaw.toUpperCase() === 'FIELD') {
            continue;
        }

        // Неизвестным считаем тег, которого нет среди полей инфоблока,
        // либо тег с недопустимым форматом кода (кириллица, пробелы, спецсимволы и т.п.)
        if (!/^[A-Za-z0-9_]+$/.test(tagNameRaw) || !availableCodes.has(tagNameRaw.toUpperCase())) {
            unknownTags.push(tagNameRaw);
        }
    }

    const uniqueUnknownTags = [...new Set(unknownTags)];

    updateAvailableFields();

    const hasTagIssues = uniqueUnknownTags.length > 0;

    // Отсутствие модели здесь намеренно не считается ошибкой: состояние кнопки обновляет
    // updateGenerateButtonState, а сообщение показывается по клику на «Запустить генерацию».
    if (hasTagIssues) {
        if (promptTextarea) {
            promptTextarea.classList.add('mitup-template-error');
        }

        popupButtons.forEach(button => {
            button.classList.add('ui-btn-disabled');
            button.disabled = true;
        });

        const formattedTags = uniqueUnknownTags.map((tag) => escapeHtmlText(tag)).join('}}, {{');

        if (promptTextarea && promptTextarea.parentNode) {
            const errorMessage = document.createElement('div');
            errorMessage.className = 'mitup-template-error-message';
            errorMessage.style.cssText = 'color:#d32f2f;font-size:12px;margin-top:5px;padding:8px;background:#ffebee;border:1px solid #ffcdd2;border-radius:4px;';
            errorMessage.innerHTML = `Неизвестные переменные в запросе: <strong>{{${formattedTags}}}</strong>`;
            promptTextarea.parentNode.insertBefore(errorMessage, promptTextarea.nextSibling);
        }

        return false;
    }

    updateGenerateButtonState();
    return true;
}

/**
 * Штатные коды полей (элемент/раздел) — зеркало STANDARD_*_SOURCE_CODES из
 * lib/Helper/SourceFieldHelper.php. Нужны, чтобы отличать кастомные поля от штатных:
 * и свойства инфоблока, и SEO-поля приходят с кодом в скобках.
 */
const MITUP_STANDARD_SOURCE_CODES = new Set([
    'NAME', 'CODE', 'XML_ID', 'TAGS', 'SORT', 'ACTIVE',
    'PREVIEW_TEXT', 'PREVIEW_TEXT_TYPE', 'DETAIL_TEXT', 'DETAIL_TEXT_TYPE',
    'PREVIEW_PICTURE', 'DETAIL_PICTURE',
    'DATE_ACTIVE_FROM', 'DATE_ACTIVE_TO', 'DATE_CREATE', 'TIMESTAMP_X',
    'IBLOCK_ID', 'IBLOCK_SECTION_ID', 'SECTION_ID',
    'ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION',
    'DESCRIPTION', 'DESCRIPTION_TYPE', 'PICTURE',
    'DEPTH_LEVEL', 'LEFT_MARGIN', 'RIGHT_MARGIN',
    'SECTION_META_TITLE', 'SECTION_META_DESCRIPTION',
]);

/**
 * Кастомное ли поле: свойства инфоблока и пользовательские поля размечены
 * в лейбле как «Название (КОД)», штатные поля приходят без кода в скобках.
 */
function isCustomSourceField(code, rawLabel) {
    const fieldCode = String(code || '');
    if (!fieldCode || MITUP_STANDARD_SOURCE_CODES.has(fieldCode)) {
        return false;
    }

    const raw = String(rawLabel ?? '').trim();
    if (formatSourceFieldLabel(raw) !== raw) {
        return true;
    }

    return fieldCode.indexOf('UF_') === 0 || fieldCode.indexOf('PROPERTY_') === 0;
}

function updateAvailableFields() {
    const fieldsHint = document.getElementById('available-fields-hint');
    const promptHint = document.getElementById('prompt-hint');

    if (!fieldsHint) return;

    const allFields = getAllSourceFields();
    const entries = Object.entries(allFields);

    let fieldsHtml = '';

    if (entries.length > 0) {
        const rows = entries.map(([code, rawLabel]) => {
            const sourceLabel = formatSourceFieldLabel(rawLabel) || code;
            const fieldTag = `{{${code}}}`;
            const customMarker = isCustomSourceField(code, rawLabel)
                ? '<span class="mitup-field-custom ui-hint" data-hint="Кастомное поле" data-hint-html></span>'
                : '';
            const searchIndex = escapeHtmlAttr((code + ' ' + sourceLabel).toLowerCase());

            return '<tr data-field-code="' + escapeHtmlAttr(code) + '" data-search="' + searchIndex + '">'
                + `<td class="mitup-fields-table-code"><span class="mitup-insert-field" data-insert="${escapeHtmlAttr(fieldTag)}">${escapeHtmlText(fieldTag)}</span></td>`
                + `<td class="mitup-fields-table-desc">${escapeHtmlText(sourceLabel)}${customMarker}</td>`
                + '</tr>';
        }).join('');

        fieldsHtml += '<div class="mitup-fields-table-wrap">'
            + '<table class="mitup-fields-table">'
            + '<thead><tr><th>Код</th><th>Описание поля</th></tr></thead>'
            + `<tbody>${rows}</tbody>`
            + '</table>'
            + '</div>';
    } else {
        fieldsHtml += '<div class="mitup-fields-table-empty">Поля-источники не найдены.</div>';
    }

    if (promptHint) {
        promptHint.setAttribute('data-hint', 'В поле запроса можно использовать переменные источников данных.');
    }

    // Перерисовываем таблицу только при реальном изменении набора полей: иначе клик по
    // переменной терялся бы, т.к. на blur textarea (change → validateTemplate) узел
    // под курсором уничтожался до события click.
    if (fieldsHint.mitupRenderedHtml !== fieldsHtml) {
        fieldsHint.mitupRenderedHtml = fieldsHtml;
        fieldsHint.innerHTML = fieldsHtml;

        // Применяем текущий поисковый запрос к только что перестроенной таблице
        filterAvailableFields(mitupFieldsSearchQuery);

        if (typeof BX !== 'undefined' && BX.UI && BX.UI.Hint) {
            BX.UI.Hint.init();
        }
    }
}

/**
 * Фильтрует строки таблицы переменных по коду и описанию поля.
 * @param {string} query Поисковая строка
 */
function filterAvailableFields(query) {
    mitupFieldsSearchQuery = String(query ?? '').trim();

    const container = document.getElementById('available-fields-hint');
    if (!container) return;

    const table = container.querySelector('.mitup-fields-table');
    const wrap = container.querySelector('.mitup-fields-table-wrap');
    if (!table || !wrap) return;

    const needle = mitupFieldsSearchQuery.toLowerCase();
    let visibleCount = 0;

    table.querySelectorAll('tbody tr[data-field-code]').forEach((row) => {
        const haystack = row.getAttribute('data-search') || '';
        const isMatch = !needle || haystack.indexOf(needle) !== -1;
        row.style.display = isMatch ? '' : 'none';
        if (isMatch) {
            visibleCount += 1;
        }
    });

    let emptyState = wrap.querySelector('.mitup-fields-search-empty');
    if (visibleCount === 0) {
        if (!emptyState) {
            emptyState = document.createElement('div');
            emptyState.className = 'mitup-fields-search-empty';
            wrap.appendChild(emptyState);
        }
        emptyState.textContent = 'Ничего не найдено по запросу «' + mitupFieldsSearchQuery + '»';
    } else if (emptyState) {
        emptyState.remove();
    }
}

function syncMitupPrevStatusMap(tabNameId, data) {
    if (!mitupPrevStatusMap[tabNameId]) {
        mitupPrevStatusMap[tabNameId] = {};
    }

    data.forEach(function (obj) {
        mitupPrevStatusMap[tabNameId][obj.ID] = String(obj.STATUS_ID);
    });
}

function isMitupTerminalStatus(statusId) {
    const status = String(statusId);
    return status === '2' || status === '3' || status === '4';
}

function isMitupPendingStatus(statusId) {
    const status = String(statusId);
    return status === '0' || status === '1';
}

function hasMitupTaskStatusChanges(tabNameId, data) {
    const prevStatusMap = mitupPrevStatusMap[tabNameId] || {};

    return data.some(function (obj) {
        const prev = prevStatusMap[obj.ID];
        const status = String(obj.STATUS_ID);

        if (prev === undefined) {
            return isMitupTerminalStatus(status);
        }

        return prev !== status;
    });
}

function isMitupTaskGridStale(tabNameId, data) {
    const tabContainer = document.getElementById('tab-task-' + tabNameId);
    const gridContainer = document.getElementById('TASK_GRID_' + tabNameId);
    if (!tabContainer) {
        return false;
    }

    if (!gridContainer) {
        return data.some(function (item) {
            return isMitupTerminalStatus(item.STATUS_ID);
        });
    }

    const cachedItems = window.InfoByTask || window.MitupGlobalData?.elements || [];
    return data.some(function (item) {
        const cached = cachedItems.find(function (row) {
            return String(row.ID) === String(item.ID);
        });
        return cached && String(cached.STATUS_ID) !== String(item.STATUS_ID);
    });
}

function syncMitupPollingState(tabNameId, tabBtn, data) {
    if (!Array.isArray(data)) {
        return;
    }

    const inProgress = data.some(function (task) {
        return isMitupPendingStatus(task.STATUS_ID);
    });

    if (inProgress) {
        startMitupPolling(tabNameId, tabBtn);
    } else {
        stopMitupPolling();
    }
}

function processMitupTaskPoll(tabNameId, tabBtn, data) {
    if (!Array.isArray(data)) {
        return;
    }

    syncMitupPollingState(tabNameId, tabBtn, data);

    const inProgress = data.some(function (task) {
        return isMitupPendingStatus(task.STATUS_ID);
    });
    const tabActive = isMitupTaskTabActive(tabNameId);
    const statusChanged = hasMitupTaskStatusChanges(tabNameId, data);
    const shouldRefreshGrid = tabActive && (
        statusChanged
        || inProgress
        || isMitupTaskGridStale(tabNameId, data)
    );

    if (!shouldRefreshGrid) {
        return;
    }

    const activeTabBtn = document.querySelector('.mitup-tab-btn[data-tab="tab-task-' + tabNameId + '"]') || tabBtn;
    if (!activeTabBtn) {
        return;
    }

    const gridId = `TASK_GRID_${tabNameId}`;
    const grid = BX.Main.gridManager.getInstanceById(gridId);

    if (grid) {
        Mitup.UI.reloadTaskGrid(tabNameId, data);
        return;
    }

    if (mitupTaskTabLoading[tabNameId]) {
        return;
    }

    loadTabContent(activeTabBtn, true, data, true);
}

function isMitupTaskTabActive(tabNameId) {
    const activeBtn = document.querySelector('.mitup-tab-btn.active');
    return activeBtn?.dataset.tab === 'tab-task-' + tabNameId;
}

function pollMitupTaskStatus(tabNameId, tabBtn) {
    return Mitup.Services.getInfoByTask(tabNameId)
        .then(function (response) {
            processMitupTaskPoll(tabNameId, tabBtn, response.data);
        });
}

function startMitupPolling(tabNameId, tabBtn) {
    if (mitupPollingInterval && mitupPollingTabId === String(tabNameId)) {
        return;
    }

    stopMitupPolling();
    mitupPollingTabId = String(tabNameId);

    if (!mitupPrevStatusMap[tabNameId]) {
        mitupPrevStatusMap[tabNameId] = {};
    }

    mitupPollingInterval = setInterval(function () {
        pollMitupTaskStatus(tabNameId, tabBtn);
    }, 10000);
}

function stopMitupPolling() {
    if (mitupPollingInterval) {
        clearInterval(mitupPollingInterval);
        mitupPollingInterval = null;
        mitupPollingTabId = null;
    }
    // Не очищаем mitupPrevStatusMap, чтобы сохранить историю статусов
}

/**
 * Находит шаблон в списке по его содержимому, а при неудаче — по data-template-id опции.
 * @param {string} templateValue Содержимое шаблона (значение option)
 * @param {HTMLOptionElement|null} optionEl Выбранная опция селекта шаблонов
 * @returns {Object|null}
 */
function findPromptTemplate(templateValue, optionEl) {
    const templates = (window.MitupGlobalData && Array.isArray(window.MitupGlobalData.promptTemplates))
        ? window.MitupGlobalData.promptTemplates
        : [];

    let tpl = templates.find(t => t.TEMPLATE === templateValue) || null;

    if (!tpl && optionEl) {
        const tplId = optionEl.getAttribute('data-template-id');
        if (tplId) {
            tpl = templates.find(t => String(t.ID) === String(tplId)) || null;
        }
    }

    return tpl;
}

/**
 * Применяет шаблон: подставляет текст в поле запроса и модель из шаблона (если она доступна).
 * @param {Object|null} template Шаблон ({ ID, TEMPLATE, MODEL })
 * @param {Object} [options] { trackTemplateId?: boolean, showUnavailableError?: boolean }
 *   showUnavailableError: true — явный выбор шаблона: сбросить модель и показать ошибку,
 *   false (по умолчанию) — тихое восстановление: недоступную модель просто игнорируем,
 *   текущую выбранную модель не трогаем.
 * @returns {'applied'|'unavailable'|'none'} Результат применения модели из шаблона
 */
function applyPromptTemplate(template, options) {
    const opts = options || {};
    const prompt = document.getElementById('prompt');
    const modelSelect = document.getElementById('model_select');
    const templateText = template && template.TEMPLATE ? String(template.TEMPLATE) : '';
    const templateModel = template && template.MODEL ? String(template.MODEL) : '';

    if (prompt && templateText) {
        prompt.value = templateText;
    }

    if (template && template.ID && opts.trackTemplateId !== false) {
        currentPromptTemplateId = String(template.ID);
    }

    if (!templateModel || !modelSelect) {
        // Модель в шаблоне не задана — не трогаем текущую модель
        return 'none';
    }

    const hasOption = Array.from(modelSelect.options).some(o => o.value === templateModel);

    if (!hasOption) {
        // Модели шаблона нет в списке: оставляем селект в статусе «не выбрано»
        modelSelect.value = '';
        refreshMitupSingleSelect('model_select');
        updateModelAiOptionsVisibility();

        // Явный выбор шаблона пользователем — показываем причину; тихое восстановление — без ошибки
        if (opts.showUnavailableError) {
            const existingErr = document.querySelector('.mitup-template-error-message');
            if (existingErr) {
                existingErr.remove();
            }
            if (prompt && prompt.parentNode) {
                const msg = document.createElement('div');
                msg.className = 'mitup-template-error-message';
                msg.style.cssText = 'color:#d32f2f;font-size:12px;margin-top:5px;padding:8px;background:#ffebee;border:1px solid #ffcdd2;border-radius:4px;';
                msg.textContent = `Данная модель ${templateModel} недоступна, выберите другую`;
                prompt.parentNode.insertBefore(msg, prompt.nextSibling);
            }
        }
        return 'unavailable';
    }

    modelSelect.value = templateModel;
    refreshMitupSingleSelect('model_select');
    if (window.Mitup && Mitup.Services && typeof Mitup.Services.setModel === 'function') {
        Mitup.Services.setModel(templateModel);
    }

    // Сохраняем модель из шаблона для текущего типа генерации
    const currentType = (document.getElementById('generation_type_image')?.checked) ? 'image' : 'text';
    localStorage.setItem(`SELECTED_MODEL_${currentType.toUpperCase()}`, templateModel);
    // Также сохраняем общую модель для обратной совместимости
    localStorage.setItem('SELECTED_MODEL', templateModel);

    updateModelAiOptionsVisibility();
    return 'applied';
}

Mitup.UI.initTabs = function (modelSelected) {
    const modelSelect = document.getElementById('model_select');

    BX.ready(function() {
        new BX.UI.LayoutForm();
        
        // Инициализируем Fancybox для просмотра изображений
        initFancybox();
        
        // Инициализируем аккордеон дополнительных настроек
        initAdvancedSettingsAccordion();
        
        // Инициализируем обработчик чекбокса "Устанавливать автоматически"
        initAutoSetCheckbox();
        
        // Инициализируем видимость поля формата результата
        updateResultFormatVisibility();
    });

    document.querySelector('.mitup-tab-buttons').addEventListener('click', function(event) {
        const btn = event.target.closest('.mitup-tab-btn');
        if (!btn) return;
            
        if (event.target.closest('.tab-close')) {
            return;
        }

        let activeBtn = document.querySelector('.mitup-tab-btn.active');
        const activeTab = activeBtn?.dataset.tab;
        const tabName = btn.dataset.tab;

        if (activeTab && activeTab !== 'tab-main' && activeBtn !== btn) {
            const activeTabId = activeTab.match(/\d+$/)?.[0];

            if (activeTabId) {
                cancelTaskTabLoad(activeTabId);
                Mitup.UI.destroyTaskGrid(activeTabId);
            }
        }

        if (activeTab && activeTab.startsWith('tab-task-') && tabName === 'tab-main') {
            const leavingTabId = activeTab.match(/\d+$/)?.[0];
            if (leavingTabId) {
                cancelTaskTabLoad(leavingTabId);
            }
        }

        document.querySelectorAll('.mitup-tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.mitup-tab-content').forEach(c => c.classList.remove('active'));

        btn.classList.add('active');
        document.getElementById(btn.dataset.tab).classList.add('active');
        
        // Инициализируем Fancybox при переключении на любой таб
        if (tabName.startsWith('tab-task-')) {
            initFancybox();
        }

        if (tabName.startsWith('tab-task-') && activeBtn !== btn) {
            const tabContainer = document.getElementById(tabName);

            tabContainer.innerHTML = `<svg style="width:40px;height:40px;position:absolute;top:50%;left:50%;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg>`;

            loadTabContent(btn, false);
        } else {
            stopMitupPolling();
        }

        const popupButtons = document.querySelectorAll('.mitup-popup-button');
        const mitupResponse = document.querySelector('.mitup-response');

        if (btn.dataset.tab !== 'tab-main') {
            popupButtons.forEach(el => el.style.display = 'none');
            mitupResponse.style.display = 'none';
        } else {
            popupButtons.forEach(el => el.style.display = 'inline-block');
            mitupResponse.style.display = 'block';
            Mitup.UI.restorePopupSavedHeight();
        }
    });

    // Восстановление состояния формы при открытии модального окна
    setTimeout(() => {
        updateAvailableFields();

        // Инициализация данных для переключения типов генерации + восстановление состояния
        if (window.MitupGlobalData) {
            // Парсим JSON строки если они есть
            if (typeof window.MitupGlobalData.allModels === 'string') {
                window.MitupGlobalData.allModels = JSON.parse(window.MitupGlobalData.allModels);
            }
            if (typeof window.MitupGlobalData.fieldsByType === 'string') {
                window.MitupGlobalData.allFields = JSON.parse(window.MitupGlobalData.fieldsByType);
            }

            // Убеждаемся что allFields доступен
            if (!window.MitupGlobalData.allFields) {
                window.MitupGlobalData.allFields = {
                    text: {},
                    image: {}
                };
            }

            // Восстанавливаем тип генерации из localStorage
            const savedGenType = localStorage.getItem('GENERATION_TYPE') || 'text';
            const textRadio = document.getElementById('generation_type_text');
            const imageRadio = document.getElementById('generation_type_image');
            if (savedGenType === 'image' && imageRadio) {
                imageRadio.checked = true;
            } else if (textRadio) {
                textRadio.checked = true;
            }

            // Применяем модели и поля для сохраненного типа
            updateModelsByType(savedGenType);
            updateFieldsByType(savedGenType);

            // Шаблон запроса при открытии окна не подставляем: иначе сохранённый шаблон
            // затирает запрос, который пользователь отредактировал в прошлый раз.
            // Текст шаблона попадает в поле запроса только при явном выборе из списка.
            resetPromptTemplateState();

            // Шаблон не применён — используем модель по умолчанию (опция модуля)
            if (modelSelected && modelSelect) {
                const hasPresetOption = Array.from(modelSelect.options).some(option => option.value === modelSelected);
                if (hasPresetOption) {
                    modelSelect.value = modelSelected;
                    refreshMitupSingleSelect('model_select');
                }
            }

            updateModelAiOptionsVisibility();

            // Обновляем видимость полей в зависимости от сохраненного типа генерации
            updateResultFormatVisibility();
            updateFillAltTitleVisibility();

            // Показываем/скрываем поле HTML-формата в зависимости от сохраненного типа генерации
            const htmlFormatLabel = document.getElementById('htmlFormatLabel');
            if (htmlFormatLabel) {
                if (savedGenType === 'text') {
                    htmlFormatLabel.style.display = 'block';
                } else if (savedGenType === 'image') {
                    htmlFormatLabel.style.display = 'none';
                }
            }

            // Восстанавливаем целевое поле (куда записывать) для текущего типа генерации
            const targetSelect = document.getElementById('target_select');
            if (targetSelect) {
                const currentImageRadio = document.getElementById('generation_type_image');
                const currentType = currentImageRadio && currentImageRadio.checked ? 'image' : 'text';

                const targetKey = `SELECTED_TARGET_FIELD_${currentType.toUpperCase()}`;
                let savedTarget = localStorage.getItem(targetKey);

                // Если поле для текущего типа не найдено, используем общее поле
                if (!savedTarget) {
                    savedTarget = localStorage.getItem('SELECTED_TARGET_FIELD');
                }

                if (savedTarget) {
                    const opt = Array.from(targetSelect.options).find(o => o.value === savedTarget);
                    if (opt) {
                        targetSelect.value = savedTarget;
                    }
                }
            }
        }

        validateTemplate();
        initMitupPopupSingleSelects();
    }, 100);

    const modelSelectedUI = document.getElementById('model_select');
    if (modelSelectedUI) {
        modelSelectedUI.addEventListener('change', function(){
            const selectedModel = document.getElementById('model_select').value;
            
            // Определяем текущий тип генерации
            const textRadio = document.getElementById('generation_type_text');
            const imageRadio = document.getElementById('generation_type_image');
            const currentType = imageRadio && imageRadio.checked ? 'image' : 'text';
            
            // Сохраняем модель для текущего типа генерации
            const modelKey = `SELECTED_MODEL_${currentType.toUpperCase()}`;
            localStorage.setItem(modelKey, selectedModel);
            
            // Также сохраняем общую модель для обратной совместимости
            localStorage.setItem('SELECTED_MODEL', selectedModel);
            
            const models = typeof window.MitupGlobalData.models === 'string'
            ? JSON.parse(window.MitupGlobalData.models)
            : window.MitupGlobalData.models;
            Mitup.Services.setModel(selectedModel);

            prompt.dispatchEvent(new Event('change'));
            validateTemplate();
            updateModelAiOptionsVisibility();
        });
    }

    // Обработка переключения типа генерации
    const generationTypeRadios = document.querySelectorAll('input[name="generation_type"]');
    if (generationTypeRadios.length > 0) {
        generationTypeRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.checked) {
                    // Сохраняем текущую модель перед переключением
                    const currentModel = document.getElementById('model_select').value;
                    
                    updateModelsByType(this.value);
                    updateFieldsByType(this.value);
                    // Шаблон из прошлого выбора не подставляем — сбрасываем его,
                    // чтобы он не затирал запрос пользователя.
                    resetPromptTemplateState();
                    updateFillAltTitleVisibility();
                    updateResultFormatVisibility();
                    localStorage.setItem('GENERATION_TYPE', this.value);
                    
                    // Сохраняем текущую модель, если она доступна для нового типа генерации
                    if (currentModel) {
                        const modelSelect = document.getElementById('model_select');
                        const availableOptions = Array.from(modelSelect.options).map(opt => opt.value);
                        if (availableOptions.includes(currentModel)) {
                            modelSelect.value = currentModel;
                            refreshMitupSingleSelect('model_select');
                            Mitup.Services.setModel(currentModel);
                        }
                    }

                    validateTemplate();
                }
            });
        });
    }


    const prompt = document.getElementById('prompt');
    if (prompt){
        prompt.addEventListener('change', function(){
            localStorage.setItem('PROMPT', prompt.value);
            validateTemplate();
        });
        
        prompt.addEventListener('input', function(){
            validateTemplate();
        });
    }

    // Поиск по списку доступных переменных
    const fieldsSearchInput = document.getElementById('mitup-fields-search');
    if (fieldsSearchInput) {
        // Разметка попапа перерисовывается при каждом открытии — синхронизируем фильтр с полем
        mitupFieldsSearchQuery = fieldsSearchInput.value.trim();
        fieldsSearchInput.oninput = function() {
            filterAvailableFields(this.value);
        };
    }

    const promptTemplateSelect = document.getElementById('prompt_template_select');
    if (promptTemplateSelect) {
        let previousPromptValue = prompt ? prompt.value : '';
        
        promptTemplateSelect.addEventListener('change', function() {
            const selectedTemplate = this.value;
            
            // Обновляем текущий ID шаблона
            const selectedOption = this.options[this.selectedIndex];
            const selectedTemplateIdAttr = selectedOption ? selectedOption.getAttribute('data-template-id') : null;
            currentPromptTemplateId = selectedTemplateIdAttr || null;

            if (selectedTemplate && prompt) {
                previousPromptValue = prompt.value;
                prompt.value = selectedTemplate;
                
                // Запрос сохраняем: при следующем открытии окна в поле будет то же самое
                localStorage.setItem('PROMPT', selectedTemplate);
                
                prompt.dispatchEvent(new Event('change'));

                // Применяем шаблон: текст уже подставлен, теперь модель из шаблона
                const templateStatus = applyPromptTemplate(findPromptTemplate(selectedTemplate, selectedOption), {
                    trackTemplateId: false,
                    showUnavailableError: true
                });

                updateAvailableFields();

                if (templateStatus === 'unavailable') {
                    // Сообщение о недоступной модели уже показано; повторная валидация его удалит
                    updateGenerateButtonState();
                } else {
                    validateTemplate();
                }
            } else if (!selectedTemplate && prompt) {
                prompt.value = previousPromptValue;
                localStorage.setItem('PROMPT', previousPromptValue);
                currentPromptTemplateId = null;
                
                prompt.dispatchEvent(new Event('change'));
            validateTemplate();
            }
        });
    }

    // Блок привязки к result_select удалён как неиспользуемый

    // Сохраняем выбор целевого поля (target_select)
    const targetSelectEl = document.getElementById('target_select');
    if (targetSelectEl) {
        targetSelectEl.addEventListener('change', function(){
            // Определяем текущий тип генерации
            const textRadio = document.getElementById('generation_type_text');
            const imageRadio = document.getElementById('generation_type_image');
            const currentType = imageRadio && imageRadio.checked ? 'image' : 'text';
            
            // Сохраняем поле для текущего типа генерации
            const targetKey = `SELECTED_TARGET_FIELD_${currentType.toUpperCase()}`;
            localStorage.setItem(targetKey, this.value);
            
            // Также сохраняем общее поле для обратной совместимости
            localStorage.setItem('SELECTED_TARGET_FIELD', this.value);
        });
    }

    document.addEventListener('click', function (e) {
        if (e.target.matches('.tab-close')) {
            const tabId = e.target.getAttribute('data-close-tab');
            const button = e.target.closest('.mitup-tab-btn');
            const content = document.getElementById(`tab-task-${tabId}`);

            let popup = BX.PopupWindowManager.getPopupById('deleteTask');

            if(popup){
                popup.destroy();
            }

            popup = new BX.PopupWindow('deleteTask', null, {
                content: `
                    <div class="ui-form-row" style="padding: 15px;">
                        <div class="ui-form-label">
                            <div class="ui-ctl-label-text">
                                Вы уверены, что вы хотите удалить "Запрос №${tabId}"?
                                <br>Удаленные данные не сохранятся.
                            </div>
                        </div>
                    </div>
                `,
                closeIcon: true,
                titleBar: 'Удаление запроса из MitupAI',
                buttons: [
                    new BX.PopupWindowButton({
                        text: "Удалить",
                        className: "ui-btn ui-btn-danger mitup-popup-button",
                        events: {
                            click: function () {
                                BX.showWait();
                                Mitup.Services.deleteTask(tabId)
                                .then(function(response){
                                    if (response.data.status == "success"){

                                        const isActive = button && button.classList.contains('active');
                                        
                                        if (isActive) {
                                            document.querySelector('.mitup-tab-btn[data-tab="tab-main"]')?.classList.add('active');
                                            document.getElementById('tab-main')?.classList.add('active');
                                            document.querySelectorAll('.popup-window-buttons .mitup-popup-button').forEach(function(btn) {
                                                btn.style.display = 'inline-flex';
                                            });
                                            document.querySelector('.mitup-response').style.display = "block";
                                        }

                                        popup.destroy();

                                        Mitup.Services.getNewTasks()
                                        .then(function (response) {
                                            if (button) button.remove();
                                            if (content) content.remove();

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
                                                                data-hint="${typeof Mitup.UI.buildTaskGenerationHint === 'function' ? Mitup.UI.buildTaskGenerationHint(task) : ''}"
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
                                                content: 'Удаление прошло успешно!',
                                                autoHideDelay: 3000
                                            });
                                        });
                                    } else {
                                        
                                        BX.closeWait();

                                        BX.loadExt('ui.notification').then(() => {
                                            const errors = Array.isArray(response.data.errors)
                                                ? response.data.errors.join('<br>')
                                                : String(response.data.errors || 'Неизвестная ошибка');

                                            BX.UI.Notification.Center.notify({
                                                content: `Произошла ошибка удаления:<br>${errors}`,
                                                autoHideDelay: 3000,
                                                position: "top-right"
                                            });
                                        });
                                    }
                                })
                                .catch(error => {
                                    BX.closeWait();
                                    BX.UI.Notification.Center.notify({
                                        content: `Произошла ошибка удаления: ${error}`,
                                        autoHideDelay: 3000,
                                        position: "top-right"
                                    });
                                });
                            }
                        }
                    }),
                    new BX.PopupWindowButton({
                        text: "Отмена",
                        className: "ui-btn mitup-popup-button",
                        events: {
                            click: function () {
                                popup.destroy();
                            }
                        }
                    })
                ],
                autoHide: false,
                draggable: true,
            });

            BX.closeWait();

            popup.show();
        }
    });

    if (!window.mitupEventHandlersInitialized) {
        // Вставку переменной вешаем на mousedown: он срабатывает до blur поля запроса,
        // поэтому первая же попытка вставляет тег, не теряя позицию курсора
        document.addEventListener('mousedown', function(e) {
            const insertTrigger = e.target.closest && e.target.closest('.mitup-insert-field');
            if (insertTrigger) {
                e.preventDefault();

                var promptTextarea = document.getElementById('prompt');
                if (!promptTextarea) return;

                var insertText = insertTrigger.getAttribute('data-insert');
                var start = promptTextarea.selectionStart;
                var end = promptTextarea.selectionEnd;
                var text = promptTextarea.value;
                promptTextarea.value = text.slice(0, start) + insertText + text.slice(end);

                promptTextarea.selectionStart = promptTextarea.selectionEnd = start + insertText.length;
                promptTextarea.focus();
                promptTextarea.dispatchEvent(new Event('change'));
            }
        });

        document.addEventListener('click', function(e) {
            if (e.target.id === 'mitup-update-template-btn' || e.target.id === 'mitup-create-template-btn') {
                if (e.target.disabled) return;
                
                // Проверяем все необходимые поля
                var promptTextarea = document.getElementById('prompt');
                var modelSelect = document.getElementById('model_select');

                // Проверка prompt
                if (!promptTextarea || !promptTextarea.value.trim()) {
                        BX.UI.Notification.Center.notify({
                            content: 'Поле запроса не может быть пустым',
                            position: 'top-right',
                            autoHideDelay: 3000
                        });
                    return;
                }

                // Проверка model
                if (!modelSelect || !modelSelect.value) {
                    BX.UI.Notification.Center.notify({
                        content: 'Выберите модель для генерации',
                        position: 'top-right',
                        autoHideDelay: 3000
                    });
                    return;
                }

                var templateContent = promptTextarea.value.trim();
                var templateSelect = document.getElementById('prompt_template_select');
                var selectedModel = modelSelect.value;
                
                // Для обновления нужен ID существующего шаблона
                var selectedTemplateId = null;
                if (e.target.id === 'mitup-update-template-btn') {
                    // Берем ID из currentPromptTemplateId, а не по значению option
                    selectedTemplateId = currentPromptTemplateId;

                    if (!selectedTemplateId) {
                        BX.UI.Notification.Center.notify({
                            content: 'Выберите шаблон для обновления',
                            position: 'top-right',
                            autoHideDelay: 3000
                        });
                        return;
                    }
                }
 
                var originalText = e.target.textContent;
                e.target.textContent = 'Сохранение...';
                e.target.disabled = true;
                
                // При создании шаблона selectedTemplateId будет null, при обновлении - ID существующего шаблона
                Mitup.Services.saveTemplate(templateContent, e.target.id === 'mitup-create-template-btn' ? null : selectedTemplateId, selectedModel)
                    .then(function(response) {
                        if (response.data && response.data.success) {
                                var actionText = response.data.action === 'updated' ? 'обновлен' : 'создан';
                                BX.UI.Notification.Center.notify({
                                    content: 'Шаблон успешно ' + actionText + ': ' + response.data.templateName,
                                    position: 'top-right',
                                    autoHideDelay: 3000
                                });
                            
                            var templateSelect = document.getElementById('prompt_template_select');
                            if (templateSelect && response.data.templateId) {
                                // Синхронизируем локальный список шаблонов
                                if (window.MitupGlobalData && Array.isArray(window.MitupGlobalData.promptTemplates)) {
                                    if (response.data.action === 'updated') {
                                        var existingTemplate = window.MitupGlobalData.promptTemplates.find(template => 
                                            String(template.ID) === String(response.data.templateId)
                                        );
                                        if (existingTemplate) {
                                            existingTemplate.NAME = response.data.templateName;
                                            existingTemplate.TEMPLATE = templateContent;
                                            existingTemplate.MODEL = selectedModel;
                                        }
                                    } else if (response.data.action === 'created') {
                                        window.MitupGlobalData.promptTemplates.push({
                                            ID: String(response.data.templateId),
                                            NAME: response.data.templateName,
                                            TEMPLATE: templateContent,
                                            MODEL: selectedModel
                                        });
                                    }
                                }

                                // Обновляем/добавляем option в селекте
                                let optionToSelect = Array.from(templateSelect.options).find(option => {
                                    return option.getAttribute('data-template-id') === String(response.data.templateId);
                                });
                                
                                if (!optionToSelect) {
                                    optionToSelect = document.createElement('option');
                                    optionToSelect.setAttribute('data-template-id', response.data.templateId);
                                    templateSelect.appendChild(optionToSelect);
                                }

                                optionToSelect.value = templateContent;
                                optionToSelect.textContent = response.data.templateName;

                                // Явно выбираем текущий option по ID (а не только по value)
                                const index = Array.from(templateSelect.options).indexOf(optionToSelect);
                                if (index >= 0) {
                                    templateSelect.selectedIndex = index;
                                } else {
                                    templateSelect.value = templateContent;
                                }

                                // В поле запроса остаётся сохранённый текст — переносим его в PROMPT,
                                // чтобы при следующем открытии окна запрос не потерялся
                                localStorage.setItem('PROMPT', templateContent);
                                currentPromptTemplateId = String(response.data.templateId);
                            }
                        } else {
                            throw new Error('Ошибка сохранения');
                        }
                    })
                    .catch(function(error) {
                        console.error('Ошибка сохранения шаблона:', error);
                            BX.UI.Notification.Center.notify({
                                content: 'Ошибка при сохранении шаблона',
                                position: 'top-right',
                                autoHideDelay: 3000
                            });
                    });
                    
                    const updateBtn = document.getElementById('mitup-update-template-btn');
                    const createBtn = document.getElementById('mitup-create-template-btn');
                    
                    if (updateBtn) {
                        updateBtn.textContent = updateBtn === e.target ? originalText : 'Обновить шаблон';
                        updateBtn.disabled = false;
                    }
                    if (createBtn) {
                        createBtn.textContent = createBtn === e.target ? originalText : 'Создать шаблон';
                        createBtn.disabled = false;
                    }
            }
        });
        window.mitupEventHandlersInitialized = true;
    }

    const activeTabBtn = document.querySelector('.mitup-tab-btn.active');
    if (activeTabBtn && activeTabBtn.dataset.tab !== 'tab-main') {
        loadTabContent(activeTabBtn, false, window.MitupTabInitData);
        window.MitupTabInitData = null;
    }
};

Mitup.UI.initFullscreenToggle = function (popupContainer) {
    const titleBar = popupContainer.querySelector('#popup-window-titlebar-popup_generate') || popupContainer.querySelector('#popup-window-titlebar-popup_unique');
    if (!titleBar || titleBar.querySelector('.fullscreen-toggle-btn')) return;

    const btn = document.createElement('button');
    btn.className = 'fullscreen-toggle-btn ui-btn ui-btn-light';
    btn.title = 'Во весь экран / Вернуть в исходное состояние';

    Object.assign(btn.style, {
        position: 'absolute',
        top: '12px',
        right: '40px',
        width: '24px',
        height: '24px',
        padding: '0',
        margin: '0',
        background: 'transparent',
        border: 'none',
        cursor: 'pointer',
    });

    const svgExpand = `<svg width="16" height="16" viewBox="0 0 16 16" fill="none"
        xmlns="http://www.w3.org/2000/svg">
        <path d="M3 3H7V5H5V7H3V3Z" fill="#c9c9c9"/>
        <path d="M13 13H9V11H11V9H13V13Z" fill="#c9c9c9"/>
    </svg>`;

    const svgRestore = `<svg width="16" height="16" viewBox="0 0 16 16" fill="none"
        xmlns="http://www.w3.org/2000/svg">
        <path d="M5 5H11V11H5V5Z" stroke="#c9c9c9" stroke-width="1.5"/>
        <path d="M3 7V3H7" stroke="#c9c9c9" stroke-width="1.5"/>
        <path d="M13 9V13H9" stroke="#c9c9c9" stroke-width="1.5"/>
    </svg>`;

    btn.innerHTML = popupContainer.classList.contains('fullscreen-mode') ? svgRestore : svgExpand;

    btn.addEventListener('click', function () {
        const willBeFullscreen = !popupContainer.classList.contains('fullscreen-mode');

        if (willBeFullscreen) {
            // Занимаем всю видимую область вкладки; при изменении окна браузера
            // геометрия пересчитывается обработчиком resize
            Mitup.UI.applyPopupFullscreen(popupContainer);
            btn.innerHTML = svgRestore;
        } else {
            // Возвращаем исходный размер (не больше окна браузера) и центрируем
            Mitup.UI.restorePopupFromFullscreen(popupContainer);
            btn.innerHTML = svgExpand;
        }
    });

    titleBar.appendChild(btn);
};

function setButtonState(buttons, disabled) {
    buttons.forEach(btn => {
        if (!btn) return;
        // Visual state
        btn.style.opacity = disabled ? '0.5' : '';
        btn.style.pointerEvents = disabled ? 'none' : '';
        // Functional state
        if (disabled) {
            btn.classList.add('ui-btn-disabled');
            btn.setAttribute('disabled', 'true');
        } else {
            btn.classList.remove('ui-btn-disabled');
            btn.removeAttribute('disabled');
        }
    });
}

function getMassActionButtons() {
    const ids = [
        'task_grid_generate_control',
        'task_grid_approve_control',
        'task_grid_stop_control',
        'task_grid_delete_control'
    ];
    const found = ids
        .map(id => document.getElementById(id))
        .filter(Boolean);
    return found;
}

function applyMassActionButtonsState(selectedTasks) {
    const stopBtn = document.getElementById('task_grid_stop_control');
    const approveBtn = document.getElementById('task_grid_approve_control');
    const otherButtons = getMassActionButtons().filter(btn =>
        btn.id !== 'task_grid_stop_control' && btn.id !== 'task_grid_approve_control'
    );

    const hasStoppableStatus = selectedTasks.some(task =>
        task.STATUS_ID == "0" || task.STATUS_ID == "1"
    );
    const hasBlockingStatus = hasStoppableStatus;
    const hasErrorStatus = selectedTasks.some(task => task.STATUS_ID == "3" || task.STATUS_ID == "4");

    if (stopBtn) {
        setButtonState([stopBtn], !hasStoppableStatus);
    }

    if (hasBlockingStatus) {
        if (approveBtn) {
            setButtonState([approveBtn], true);
        }
        setButtonState(otherButtons, true);
        return;
    }

    if (hasErrorStatus) {
        if (approveBtn) {
            setButtonState([approveBtn], true);
        }
        setButtonState(otherButtons, false);
        return;
    }

    if (approveBtn) {
        setButtonState([approveBtn], false);
    }
    setButtonState(otherButtons, false);
}

// Universal function to check and block mass action buttons based on selected rows
function updateMassButtonsStateBySelection(tabNameId) {
    const gridInstance = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
    if (!gridInstance) return;

    const selectedRows = gridInstance.getRows().getSelected();
    
    if (selectedRows.length === 0) {
        setButtonState(getMassActionButtons(), false);
        const stopBtn = document.getElementById('task_grid_stop_control');
        if (stopBtn) {
            setButtonState([stopBtn], true);
        }
        return;
    }

    const selectedIds = selectedRows.map(row => String(row.node.dataset.id));
    
    if (!window.InfoByTask || !Array.isArray(window.InfoByTask)) return;
    
    const selectedTasks = window.InfoByTask.filter(task => 
        selectedIds.includes(String(task.ID))
    );

    applyMassActionButtonsState(selectedTasks);
}

async function updateMassButtonsState(tabNameId) {
    const gridInstance = BX.Main.gridManager.getInstanceById(`TASK_GRID_${tabNameId}`);
    if (!gridInstance) return;

    const selectedRows = gridInstance.getRows().getSelected();
    const selectedIds = selectedRows.map(row => String(row.getId()));
    if (selectedIds.length === 0) {
        setButtonState(getMassActionButtons(), false);
        const stopBtn = document.getElementById('task_grid_stop_control');
        if (stopBtn) {
            setButtonState([stopBtn], true);
        }
        return;
    }

    try {
        const info = await Mitup.Services.getInfoByTask(tabNameId);
        const data = Array.isArray(info.data) ? info.data : [];
        window.InfoByTask = data;

        const selectedTasks = data.filter(task => selectedIds.includes(String(task.ID)));
        applyMassActionButtonsState(selectedTasks);
    } catch (e) {
        console.error('Error updating mass buttons state:', e);
    }
}

function createCustomImageModal(imageSrc, caption) {
    // Удаляем существующее модальное окно если есть
    const existingModal = document.getElementById('mitup-image-modal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Создаем модальное окно
    const modal = document.createElement('div');
    modal.id = 'mitup-image-modal';
    modal.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.8);
        z-index: 999999;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    `;
    
    // Создаем контейнер для изображения
    const imageContainer = document.createElement('div');
    imageContainer.style.cssText = `
        position: relative;
        max-width: 90%;
        max-height: 90%;
        background: white;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
    `;
    
    // Создаем изображение
    const img = document.createElement('img');
    img.src = imageSrc;
    img.style.cssText = `
        display: block;
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
    `;
    
    // Создаем кнопку закрытия
    const closeBtn = document.createElement('button');
    closeBtn.innerHTML = '×';
    closeBtn.style.cssText = `
        position: absolute;
        top: 10px;
        right: 10px;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        border: none;
        border-radius: 50%;
        width: 30px;
        height: 30px;
        font-size: 18px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
    `;
    
    // Создаем подпись
    const captionEl = document.createElement('div');
    captionEl.textContent = caption || '';
    captionEl.style.cssText = `
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        padding: 10px;
        text-align: center;
    `;
    
    // Собираем модальное окно
    imageContainer.appendChild(img);
    imageContainer.appendChild(closeBtn);
    if (caption) {
        imageContainer.appendChild(captionEl);
    }
    modal.appendChild(imageContainer);
    
    // Добавляем обработчики событий
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.remove();
        }
    });
    
    closeBtn.addEventListener('click', function() {
        modal.remove();
    });
    
    // Добавляем клавишу Escape
    const handleKeydown = function(e) {
        if (e.key === 'Escape') {
            modal.remove();
            document.removeEventListener('keydown', handleKeydown);
        }
    };
    document.addEventListener('keydown', handleKeydown);
    
    // Добавляем в body
    document.body.appendChild(modal);
}

function initFancybox() {
    if (typeof Fancybox !== 'undefined') {
        // Инициализируем только один раз
        if (!window.mitupFancyboxInitialized) {
            // Привязываем Fancybox с настройками для работы внутри модального окна
            Fancybox.bind("[data-fancybox]", {
                parentEl: document.body, // Привязываем к body, а не к модальному окну
                backdropClick: "close",
                dragToClose: true,
                Toolbar: {
                    display: {
                        left: ["infobar"],
                        middle: [],
                        right: ["close"]
                    }
                }
            });
            
            window.mitupFancyboxInitialized = true;
        }
    }
}

function normalizeModelCapability(value) {
    if (value === true || value === 'true' || value === 1 || value === '1') {
        return true;
    }
    if (value === false || value === 'false' || value === 0 || value === '0') {
        return false;
    }
    return null;
}

function syncModelAiOptionToggleUi(row, checkbox, capability) {
    const toggle = checkbox?.closest('.mitup-option-toggle');
    const capabilityState = normalizeModelCapability(capability);
    const isUnsupported = capabilityState === null;

    if (toggle) {
        toggle.classList.toggle('mitup-option-toggle--disabled', !!checkbox.disabled);
        if (checkbox.disabled && isUnsupported) {
            toggle.setAttribute('title', 'Не поддерживается моделью');
        } else {
            toggle.removeAttribute('title');
        }
    }
    if (row) {
        row.classList.toggle('mitup-ai-option-row--disabled', !!checkbox.disabled);
    }
}

function applyModelAiOptionToggle(row, checkbox, capability, resetChecked) {
    if (!row || !checkbox) {
        return;
    }

    row.style.display = '';

    const state = normalizeModelCapability(capability);
    if (state === true) {
        checkbox.checked = true;
        checkbox.disabled = true;
        syncModelAiOptionToggleUi(row, checkbox, capability);
        return;
    }

    if (state === false) {
        if (resetChecked) {
            checkbox.checked = false;
        }
        checkbox.disabled = false;
        syncModelAiOptionToggleUi(row, checkbox, capability);
        return;
    }

    checkbox.checked = false;
    checkbox.disabled = true;
    syncModelAiOptionToggleUi(row, checkbox, capability);
}

let mitupLastModelForAiOptions = null;

function getSelectedModelData() {
    const modelSelect = document.getElementById('model_select');
    if (!modelSelect || !modelSelect.value) {
        return null;
    }

    if (!window.MitupGlobalData || !window.MitupGlobalData.allModels) {
        return { output_name: modelSelect.value };
    }

    let allModels = window.MitupGlobalData.allModels;
    if (typeof allModels === 'string') {
        try {
            allModels = JSON.parse(allModels);
        } catch (e) {
            return { output_name: modelSelect.value };
        }
    }

    if (!Array.isArray(allModels)) {
        return { output_name: modelSelect.value };
    }

    return allModels.find(model => model.output_name === modelSelect.value) || { output_name: modelSelect.value };
}

function updateModelAiOptionsVisibility() {
    const thinkingRow = document.getElementById('mitup-thinking-row');
    const webSearchRow = document.getElementById('mitup-web-search-row');
    const thinkingCheckbox = document.getElementById('mitup_thinking');
    const webSearchCheckbox = document.getElementById('mitup_web_search');
    const modelSelect = document.getElementById('model_select');
    const modelData = getSelectedModelData();
    const currentModel = modelSelect?.value || '';
    const resetChecked = currentModel !== mitupLastModelForAiOptions;
    mitupLastModelForAiOptions = currentModel;

    if (!thinkingRow || !webSearchRow) {
        return;
    }

    const thinkingCapability = modelData && Object.prototype.hasOwnProperty.call(modelData, 'thinking')
        ? modelData.thinking
        : null;
    const webSearchCapability = modelData && Object.prototype.hasOwnProperty.call(modelData, 'web_search')
        ? modelData.web_search
        : null;

    applyModelAiOptionToggle(thinkingRow, thinkingCheckbox, thinkingCapability, resetChecked);
    applyModelAiOptionToggle(webSearchRow, webSearchCheckbox, webSearchCapability, resetChecked);

    if (typeof BX !== 'undefined' && BX.UI && BX.UI.Hint) {
        BX.UI.Hint.init();
    }
}

function resolveModelAiOptionValue(capability, checkbox) {
    const state = normalizeModelCapability(capability);
    if (state === null) {
        return undefined;
    }
    if (state === true) {
        return true;
    }
    return !!checkbox?.checked;
}

function getModelAiOptionsFromForm() {
    const modelSelect = document.getElementById('model_select');
    const modelData = getSelectedModelData();
    const result = {};

    if (!modelSelect?.value || !modelData) {
        return result;
    }

    const thinking = resolveModelAiOptionValue(
        modelData.thinking,
        document.getElementById('mitup_thinking')
    );
    if (thinking !== undefined) {
        result.thinking = thinking;
    }

    const webSearch = resolveModelAiOptionValue(
        modelData.web_search,
        document.getElementById('mitup_web_search')
    );
    if (webSearch !== undefined) {
        result.web_search = webSearch;
    }

    return result;
}

function getMitupSingleSelectParts(selectId) {
    return {
        select: document.getElementById(selectId),
        trigger: document.getElementById(selectId + '_trigger'),
        dropdown: document.getElementById(selectId + '_dropdown'),
        wrapper: document.getElementById(selectId + '_wrapper'),
    };
}

function closeMitupSingleSelectDropdown(selectId) {
    const { dropdown, wrapper } = getMitupSingleSelectParts(selectId);
    dropdown?.classList.remove('open');
    wrapper?.classList.remove('open');
}

function closeAllMitupPopupDropdowns(exceptSelectId) {
    ['model_select', 'prompt_template_select'].forEach((selectId) => {
        if (selectId !== exceptSelectId) {
            closeMitupSingleSelectDropdown(selectId);
        }
    });
}

function syncMitupSingleSelectDisplay(selectId) {
    const { select, trigger } = getMitupSingleSelectParts(selectId);
    if (!select || !trigger) {
        return;
    }

    const labelSpan = trigger.querySelector('.mitup-multiselect-placeholder, .mitup-multiselect-selected');
    if (!labelSpan) {
        return;
    }

    const selectedOption = select.options[select.selectedIndex];
    const placeholderOption = select.options[0];
    const placeholderText = placeholderOption?.textContent || 'Выберите значение';

    trigger.classList.toggle('mitup-singleselect-trigger--disabled', !!select.disabled);

    if (!select.value || !selectedOption || !selectedOption.value) {
        labelSpan.textContent = placeholderText;
        labelSpan.className = 'mitup-multiselect-placeholder';
        return;
    }

    labelSpan.textContent = selectedOption.textContent;
    labelSpan.className = 'mitup-multiselect-selected';
}

function rebuildMitupSingleSelectDropdown(selectId) {
    const { select, dropdown } = getMitupSingleSelectParts(selectId);
    if (!select || !dropdown) {
        return;
    }

    dropdown.innerHTML = '';

    Array.from(select.options).forEach((option) => {
        if (!option.value) {
            return;
        }

        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'mitup-singleselect-option';
        if (option.value === select.value) {
            item.classList.add('mitup-singleselect-option--selected');
        }
        item.dataset.value = option.value;
        Array.from(option.attributes).forEach((attr) => {
            if (attr.name.startsWith('data-')) {
                item.setAttribute(attr.name, attr.value);
            }
        });
        item.innerHTML = '<span class="mitup-multiselect-option-text">' + escapeHtmlText(option.textContent) + '</span>';
        item.addEventListener('click', function(e) {
            e.stopPropagation();
            select.value = option.value;
            syncMitupSingleSelectDisplay(selectId);
            rebuildMitupSingleSelectDropdown(selectId);
            closeMitupSingleSelectDropdown(selectId);
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        dropdown.appendChild(item);
    });

    syncMitupSingleSelectDisplay(selectId);
}

function refreshMitupSingleSelect(selectId) {
    rebuildMitupSingleSelectDropdown(selectId);
}

function initMitupSingleSelect(selectId) {
    const { select, trigger, dropdown, wrapper } = getMitupSingleSelectParts(selectId);
    if (!select || !trigger || !dropdown || !wrapper) {
        return;
    }

    if (wrapper.dataset.mitupSingleSelectInit === '1') {
        refreshMitupSingleSelect(selectId);
        return;
    }

    wrapper.dataset.mitupSingleSelectInit = '1';
    refreshMitupSingleSelect(selectId);

    trigger.addEventListener('click', function(e) {
        e.stopPropagation();
        if (select.disabled) {
            return;
        }

        const isOpen = dropdown.classList.contains('open');
        if (isOpen) {
            closeMitupSingleSelectDropdown(selectId);
            return;
        }

        closeAllMitupPopupDropdowns(selectId);
        dropdown.classList.add('open');
        wrapper.classList.add('open');
    });
}

function initMitupPopupSingleSelects() {
    initMitupSingleSelect('model_select');
    initMitupSingleSelect('prompt_template_select');

    if (!window.mitupSingleSelectOutsideClickBound) {
        window.mitupSingleSelectOutsideClickBound = true;
        document.addEventListener('click', function(e) {
            ['model_select', 'prompt_template_select'].forEach((selectId) => {
                const { trigger, dropdown } = getMitupSingleSelectParts(selectId);
                if (!trigger || !dropdown) {
                    return;
                }
                if (!trigger.contains(e.target) && !dropdown.contains(e.target)) {
                    closeMitupSingleSelectDropdown(selectId);
                }
            });
        });
    }
}

function updateModelsByType(generationType) {
    const modelSelect = document.getElementById('model_select');
    if (!modelSelect || !window.MitupGlobalData || !window.MitupGlobalData.allModels) return;
    
    const allModels = window.MitupGlobalData.allModels;
    const filteredModels = allModels.filter(model => {
        if (generationType === 'text') {
            return model.out_text === true;
        } else if (generationType === 'image') {
            return model.out_image === true;
        }
        return false;
    });
    
    // Сохраняем текущую выбранную модель
    const currentModel = modelSelect.value;
    
    // Очищаем и заполняем селект плоским списком (без optgroup)
    modelSelect.innerHTML = '';
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = 'Выберите модель';
    modelSelect.appendChild(placeholder);

    filteredModels.forEach(m => {
        const opt = document.createElement('option');
        opt.value = m.output_name;
        opt.textContent = m.output_name;
        modelSelect.appendChild(opt);
    });
    
    // Пытаемся восстановить сохраненную модель для данного типа генерации
    const savedModelKey = `SELECTED_MODEL_${generationType.toUpperCase()}`;
    const savedModel = localStorage.getItem(savedModelKey);
    
    let modelToSelect = null;
    
    if (savedModel) {
        // Проверяем, есть ли сохраненная модель в отфильтрованном списке
        const savedModelExists = filteredModels.some(model => model.output_name === savedModel);
        if (savedModelExists) {
            modelToSelect = savedModel;
        }
    }
    
    // Если сохраненная модель не найдена, проверяем текущую модель
    if (!modelToSelect && currentModel) {
        const currentModelExists = filteredModels.some(model => model.output_name === currentModel);
        if (currentModelExists) {
            modelToSelect = currentModel;
        }
    }
    
    // Устанавливаем модель
    if (modelToSelect) {
        modelSelect.value = modelToSelect;
        Mitup.Services.setModel(modelToSelect);
        
        // Сохраняем выбранную модель для данного типа генерации
        localStorage.setItem(savedModelKey, modelToSelect);
    }

    updateGenerateButtonState();
    updateModelAiOptionsVisibility();
    refreshMitupSingleSelect('model_select');
}

function updateFieldsByType(generationType) {
    const targetSelect = document.getElementById('target_select');
    
    if (!targetSelect || !window.MitupGlobalData) {
        return;
    }
    
    const allFields = window.MitupGlobalData.allFields;
    if (!allFields) {
        return;
    }
    
    let filteredFields = {};
    
    if (generationType === 'text') {
        // Для текста показываем все текстовые поля
        filteredFields = allFields.text || {};
    } else if (generationType === 'image') {
        // Для изображений показываем только поля изображений
        filteredFields = allFields.image || {};
    }
    
    // Обновляем селект поля для сохранения данных
    targetSelect.innerHTML = '';
    Object.entries(filteredFields).forEach(([key, value]) => {
        const option = document.createElement('option');
        option.value = key;
        option.textContent = value;
        targetSelect.appendChild(option);
    });
    
    // Выбираем первое поле по умолчанию
    if (Object.keys(filteredFields).length > 0) {
        targetSelect.value = Object.keys(filteredFields)[0];
    }
    
    // Сохраняем выбранное поле назначения в localStorage для текущего типа генерации
    const targetKey = `SELECTED_TARGET_FIELD_${generationType.toUpperCase()}`;
    
    if (Object.keys(filteredFields).length > 0) {
        localStorage.setItem(targetKey, Object.keys(filteredFields)[0]);
    }
    
}


/**
 * Сбрасывает выбор шаблона запроса в состояние «не выбрано».
 * Автоматически шаблон не подставляется ни при открытии окна, ни при переключении
 * типа генерации: иначе сохранённый шаблон затирает запрос, который пользователь
 * отредактировал вручную. Текст шаблона попадает в поле запроса только при явном выборе.
 */
function resetPromptTemplateState() {
    const templateSelect = document.getElementById('prompt_template_select');

    if (templateSelect) {
        templateSelect.value = '';
        refreshMitupSingleSelect('prompt_template_select');
    }

    currentPromptTemplateId = null;
}

Mitup.UI.refreshActiveTaskTab = function (tabBtn) {
    if (!tabBtn) {
        return;
    }

    const tabName = tabBtn.dataset.tab;
    if (!tabName || !tabName.startsWith('tab-task-')) {
        return;
    }

    const tabNameId = tabName.match(/(\d+)$/)?.[1];
    if (!tabNameId) {
        return;
    }

    cancelTaskTabLoad(tabNameId);
    loadTabContent(tabBtn, true);
};

function loadTabContent(tabBtn, silent, infoByTaskData, isAction = false) {
    const tabName = tabBtn.dataset.tab;
    if (tabName && tabName.startsWith('tab-task-')) {
        const tabNameMatch = tabName.match(/(\d+)$/);
        const tabNameId = tabNameMatch ? tabNameMatch[1] : null;
        const loadToken = bumpTaskTabLoadToken(tabNameId);

        if (!silent) {
            mitupTaskTabLoading[tabNameId] = true;
        }

        function finishTaskTabLoad() {
            if (isTaskTabLoadCurrent(tabNameId, loadToken)) {
                delete mitupTaskTabLoading[tabNameId];
            }
        }

        const infoPromise = infoByTaskData
            ? Promise.resolve({ data: infoByTaskData })
            : Mitup.Services.getInfoByTask(tabNameId);

        infoPromise.then(function(response){
            if (!isTaskTabLoadCurrent(tabNameId, loadToken)) {
                return;
            }

            window.InfoByTask = response.data;
            syncMitupPrevStatusMap(tabNameId, response.data);
            window.MitupGlobalData['elements'] = response.data;

            syncMitupPollingState(tabNameId, tabBtn, response.data);

            const gridId = `TASK_GRID_${tabNameId}`;
            const grid = BX.Main.gridManager.getById(gridId)?.instance;
            const gridContainer = document.getElementById(gridId);

            if (BX.Type.isObject(grid) && gridContainer) {
                Mitup.UI.reloadTaskGrid(tabNameId, response.data)
                    .then(finishTaskTabLoad)
                    .catch(finishTaskTabLoad);
                return;
            }

            Mitup.Services.fetchColumns(window.MitupGlobalData)
            .then(function(columnsResponse){
                if (!isTaskTabLoadCurrent(tabNameId, loadToken)) {
                    return;
                }

                window.MitupGrids = columnsResponse.data.grids;

                const tabContainer = document.getElementById(tabName);

                if (BX.Type.isObject(grid)) {
                    Mitup.UI.destroyTaskGrid(tabNameId);
                }

                if (tabContainer) {
                    return Mitup.UI.renderTaskGrid(tabNameId, tabContainer, columnsResponse.data.grids);
                }
            })
            .then(finishTaskTabLoad)
            .catch(finishTaskTabLoad);
        }).catch(finishTaskTabLoad);
    }
}

Mitup.UI.loadTaskGridExtensions = function () {
    if (!mitupGridExtPromise && typeof BX !== 'undefined' && BX.loadExt) {
        mitupGridExtPromise = BX.loadExt('main.core')
            .then(function () {
                return BX.loadExt('main.core.events');
            });
    }

    return mitupGridExtPromise || Promise.resolve();
};

Mitup.UI.ensureTaskGridHeightObserver = function (tabNameId) {
    const gridId = `TASK_GRID_${tabNameId}`;
    const gridContainer = document.getElementById(gridId);
    if (!gridContainer) {
        return;
    }

    if (mitupTaskGridHeightObservers[tabNameId]) {
        mitupTaskGridHeightObservers[tabNameId].disconnect();
    }

    let lastHeight = 0;
    let rafId = null;
    const observer = new ResizeObserver(function () {
        if (!isMitupTaskTabActive(tabNameId)) {
            return;
        }

        const height = gridContainer.offsetHeight;
        if (height === lastHeight) {
            return;
        }

        lastHeight = height;
        if (rafId) {
            cancelAnimationFrame(rafId);
        }

        rafId = requestAnimationFrame(function () {
            Mitup.UI.fitPopupHeightToTaskGrid(tabNameId);
        });
    });

    observer.observe(gridContainer);
    mitupTaskGridHeightObservers[tabNameId] = observer;
};

function disconnectTaskGridHeightObserver(tabNameId) {
    if (mitupTaskGridHeightObservers[tabNameId]) {
        mitupTaskGridHeightObservers[tabNameId].disconnect();
        delete mitupTaskGridHeightObservers[tabNameId];
    }
}

Mitup.UI.initTaskGridAfterRender = function (tabNameId, gridResponseData) {
    const run = function () {
        if (!isMitupTaskTabActive(tabNameId)) {
            return;
        }

        if (gridResponseData.additionalParams && gridResponseData.additionalParams.BACKEND_URL) {
            Mitup.UI.initGridAjaxHook(
                tabNameId,
                gridResponseData.additionalParams.BACKEND_URL,
                function () {
                    return Mitup.UI.getGridDataForAjax(tabNameId);
                }
            );
        }

        Mitup.UI.initResizePanels(tabNameId);
        Mitup.UI.fitPopupHeightToTaskGrid(tabNameId);
        Mitup.UI.bindTaskGridEvents(tabNameId);
        initFancybox();
    };

    const gridId = `TASK_GRID_${tabNameId}`;
    const hasGrid = BX.Main
        && BX.Main.gridManager
        && BX.Main.gridManager.getById(gridId)?.instance;

    if (hasGrid) {
        run();
        return Promise.resolve();
    }

    return Mitup.UI.loadTaskGridExtensions().then(run).catch(run);
};

Mitup.UI.destroyTaskGrid = function(tabNameId) {
    const gridId = `TASK_GRID_${tabNameId}`;
    const grid = BX.Main.gridManager.getInstanceById(gridId);

    if (grid) {
        try {
            const pinHeader = typeof grid.getPinHeader === 'function' ? grid.getPinHeader() : null;
            if (pinHeader && typeof pinHeader.unfix === 'function') {
                pinHeader.unfix();
            }
        } catch (e) { /* noop */ }

        try {
            grid.destroy();
        } catch (e) { /* noop */ }
    }

    const gridElem = document.getElementById(gridId);
    if (gridElem) {
        gridElem.remove();
    }

    const index = BX.Main.gridManager.getDataIndex(gridId);
    if (index !== null) {
        BX.Main.gridManager.data.splice(index, 1);
    }

    const settingsPopupId = `${gridId}-grid-settings-window`;
    const existingSettingsPopup = BX.Main.PopupManager.getPopupById(settingsPopupId);
    if (existingSettingsPopup) {
        existingSettingsPopup.destroy();
    }

    delete mitupBoundGridEvents[tabNameId];
    disconnectTaskGridHeightObserver(tabNameId);
};

Mitup.UI.bindTaskGridEvents = function (tabNameId) {
    if (mitupBoundGridEvents[tabNameId]) {
        return;
    }

    mitupBoundGridEvents[tabNameId] = true;

    const gridId = `TASK_GRID_${tabNameId}`;
    const EventEmitter = BX.Event.EventEmitter;

    EventEmitter.subscribe('Grid::thereSelectedRows', function (event) {
        const eventData = event.getData();
        const eventGridId = eventData[0].containerId;
        const actionPanels = document.querySelectorAll('.main-grid-action-panel');
        const shouldHide = eventGridId === gridId;

        actionPanels.forEach(function (panel) {
            if (panel && !panel.querySelector('#task_grid_approve')) {
                panel.style.display = shouldHide ? 'none' : 'block';
            }
        });
    });

    EventEmitter.subscribe('Grid::updated', function () {
        updateMassButtonsState(tabNameId);
    });

    EventEmitter.subscribe('Grid::selectRow', function (event) {
        const obj = event.getData()[0];
        if (obj.parent.containerId === gridId) {
            updateMassButtonsStateBySelection(tabNameId);
        }
    });

    EventEmitter.subscribe('Grid::unselectRow', function (event) {
        const obj = event.getData()[0];
        if (obj.parent.containerId === gridId) {
            updateMassButtonsStateBySelection(tabNameId);
        }
    });

    const hasDisabledStatus = (window.InfoByTask || []).some(function (task) {
        return task.STATUS_ID == '0' || task.STATUS_ID == '1';
    });
    const deleteBtns = document.querySelectorAll('#' + gridId + ' .main-grid-row-action-button');
    setButtonState(deleteBtns, hasDisabledStatus);
    updateMassButtonsState(tabNameId);
};

Mitup.UI.reloadTaskGrid = function (tabNameId, data) {
    const gridId = `TASK_GRID_${tabNameId}`;
    const grid = BX.Main.gridManager.getInstanceById(gridId);

    if (!grid) {
        return Promise.resolve(false);
    }

    window.InfoByTask = data;
    window.MitupGlobalData['elements'] = data;
    syncMitupPrevStatusMap(tabNameId, data);

    return Mitup.Services.fetchColumns(window.MitupGlobalData)
        .then(function (columnsResponse) {
            window.MitupGrids = columnsResponse.data.grids;

            try {
                const pinHeader = typeof grid.getPinHeader === 'function' ? grid.getPinHeader() : null;
                if (pinHeader && typeof pinHeader.unfix === 'function') {
                    pinHeader.unfix();
                }
            } catch (e) { /* noop */ }

            grid.reloadTable();

            const hasDisabledStatus = data.some(function (task) {
                return isMitupPendingStatus(task.STATUS_ID);
            });
            const deleteBtns = document.querySelectorAll('#' + gridId + ' .main-grid-row-action-button');
            setButtonState(deleteBtns, hasDisabledStatus);
            updateMassButtonsState(tabNameId);

            Mitup.UI.initResizePanels(tabNameId);
            Mitup.UI.fitPopupHeightToTaskGrid(tabNameId);
            initFancybox();

            return true;
        })
        .catch(function () {
            return false;
        });
};

Mitup.UI.renderTaskGrid = function(tabNameId, tabContainer, gridsData) {
    return Mitup.Services.getGrid(gridsData)
        .then(function(response) {
            if (!isMitupTaskTabActive(tabNameId) || !tabContainer || !response.data.html) {
                return;
            }

            BX.Runtime.html(tabContainer, response.data.html);
            Mitup.UI.fitPopupHeightToTaskGrid(tabNameId);
            Mitup.UI.ensureTaskGridHeightObserver(tabNameId);
            Mitup.UI.initTaskGridAfterRender(tabNameId, response.data);
        });
};

Mitup.UI.getVisibleGridRowIds = function(gridId) {
    const root = document.getElementById(gridId);
    if (!root) {
        return [];
    }
    const ids = [];
    root.querySelectorAll('tbody tr.main-grid-row[data-id]').forEach(function(tr) {
        const id = tr.getAttribute('data-id');
        if (id) {
            ids.push(String(id));
        }
    });
    return ids;
};

Mitup.UI.sliceGridRowsForCurrentPage = function(data, gridId) {
    const rows = data[0].rows || [];
    if (!rows.length) {
        return data;
    }

    let page = 1;
    let pageSize = parseInt(data[0].defaultPageSize, 10) || 20;
    try {
        const url = new URL(window.location.href);
        const pageParam = url.searchParams.get(gridId);
        const pageMatch = pageParam && pageParam.match(/^page-(\d+)$/i);
        if (pageMatch) {
            page = Math.max(1, parseInt(pageMatch[1], 10) || 1);
        }
        const sizeParam = url.searchParams.get('GRID_' + gridId + '_PAGESIZE')
            || url.searchParams.get(gridId + '_pagesize');
        if (sizeParam) {
            pageSize = parseInt(sizeParam, 10) || pageSize;
        }
    } catch (e) { /* noop */ }

    const offset = (page - 1) * pageSize;
    data[0].rows = rows.slice(offset, offset + pageSize);
    return data;
};

/** Для AJAX грида — только строки текущей страницы, не весь MitupGrids */
Mitup.UI.getGridDataForAjax = function(tabNameId) {
    if (!window.MitupGrids || !window.MitupGrids[0]) {
        return window.MitupGrids;
    }

    let data;
    try {
        data = JSON.parse(JSON.stringify(window.MitupGrids));
    } catch (e) {
        return window.MitupGrids;
    }

    const gridId = 'TASK_GRID_' + tabNameId;
    const visibleIds = Mitup.UI.getVisibleGridRowIds(gridId);

    if (visibleIds.length > 0) {
        const visibleSet = new Set(visibleIds);
        data[0].rows = (data[0].rows || []).filter(function(row) {
            const id = String(row.id != null ? row.id : (row.data && row.data.ID != null ? row.data.ID : ''));
            return visibleSet.has(id);
        });
        return data;
    }

    return Mitup.UI.sliceGridRowsForCurrentPage(data, gridId);
};

Mitup.UI.selectGridVisibleRowsOnly = function(gridId) {
    const grid = BX.Main.gridManager.getInstanceById(gridId);
    const root = document.getElementById(gridId);
    if (!grid || !root) {
        return;
    }

    const forAll = root.querySelector('.main-grid-for-all-checkbox');
    if (forAll && forAll.checked) {
        forAll.checked = false;
    }

    grid.getRows().unselectAll();

    root.querySelectorAll('tbody tr.main-grid-row[data-id]').forEach(function(tr) {
        const id = tr.getAttribute('data-id');
        if (!id) {
            return;
        }
        const row = grid.getRows().getById(id);
        if (row && typeof row.select === 'function') {
            row.select();
        }
    });

    if (typeof grid.adjustCheckAllCheckboxes === 'function') {
        grid.adjustCheckAllCheckboxes();
    }
};

/** Чекбокс в шапке — только текущая страница; «для всех» — отдельный чекбокс в панели */
Mitup.UI.bindGridPageOnlyCheckAll = function(tabNameId) {
    const gridId = 'TASK_GRID_' + tabNameId;
    const gridRoot = document.getElementById(gridId);
    if (!gridRoot) {
        setTimeout(function() {
            Mitup.UI.bindGridPageOnlyCheckAll(tabNameId);
        }, 150);
        return;
    }

    if (gridRoot.dataset.mitupPageCheckBound === 'Y') {
        return;
    }
    gridRoot.dataset.mitupPageCheckBound = 'Y';

    const selectPageOnly = function() {
        Mitup.UI.selectGridVisibleRowsOnly(gridId);
    };

    gridRoot.addEventListener('click', function(e) {
        if (e.target.closest('.main-grid-for-all-checkbox')) {
            return;
        }
        const checkAll = e.target.closest('.main-grid-check-all');
        if (!checkAll) {
            return;
        }
        setTimeout(function() {
            if (checkAll.checked) {
                selectPageOnly();
            }
        }, 0);
    }, true);

    BX.loadExt('main.core.events').then(function() {
        const handlerName = '_mitupPageOnlySelect_' + tabNameId;
        if (typeof Mitup.UI[handlerName] === 'function') {
            BX.Event.EventEmitter.unsubscribe('Grid::allRowsSelected', Mitup.UI[handlerName]);
        }
        Mitup.UI[handlerName] = function(event) {
            const eventData = event.getData();
            const containerId = eventData && eventData[0]
                && (eventData[0].containerId || (eventData[0].parent && eventData[0].parent.containerId));
            if (containerId !== gridId) {
                return;
            }
            const forAll = gridRoot.querySelector('.main-grid-for-all-checkbox');
            if (forAll && forAll.checked) {
                return;
            }
            setTimeout(selectPageOnly, 0);
        };
        BX.Event.EventEmitter.subscribe('Grid::allRowsSelected', Mitup.UI[handlerName]);
    });
};

Mitup.UI.initGridAjaxHook = function(tabNameId, backendUrl, getActualGridData) {
    Mitup.UI.bindGridPageOnlyCheckAll(tabNameId);
    let EventEmitter = BX.Event.EventEmitter;
    let sortUrl = null;

    // Отслеживаем клик по заголовку с сортировкой
    try {
        const gridId = `TASK_GRID_${tabNameId}`;
        const gridRoot = document.getElementById(gridId);
        if (gridRoot) {
            gridRoot.addEventListener('click', function(e) {
                const header = e.target.closest('th[data-sort-url]');
                if (header) {
                    sortUrl = header.getAttribute('data-sort-url');
                }
            });
        }
    } catch (e) { /* noop */ }

    if (typeof Mitup.UI._onGridBeforeRequest === 'function') {
        EventEmitter.unsubscribe('Grid::beforeRequest', Mitup.UI._onGridBeforeRequest);
    }

    Mitup.UI._onGridBeforeRequest = function(event) {
        const [, requestOptions] = event.getData();
        if (requestOptions.gridId === `TASK_GRID_${tabNameId}`) {
            // Сохраняем оригинальные данные запроса (включая параметры пагинации)
            const originalData = requestOptions.data || {};
            
            // Сохраняем оригинальный URL с query параметрами (могут содержать параметры пагинации)
            const originalUrl = requestOptions.url || '';
            let urlObj;
            try {
                urlObj = new URL(originalUrl, window.location.origin);
            } catch (e) {
                urlObj = new URL(originalUrl, window.location.href);
            }
            
            // Если был клик по сортировке, используем URL из data-sort-url
            const targetUrl = sortUrl || backendUrl;
            // Сбрасываем sortUrl после использования
            sortUrl = null;
            
            // Создаем новый URL, сохраняя ВСЕ query параметры из оригинального запроса
            let targetUrlObj;
            try {
                targetUrlObj = new URL(targetUrl, window.location.origin);
            } catch (e) {
                targetUrlObj = new URL(targetUrl, window.location.href);
            }
            
            // Сохраняем ВСЕ query параметры из оригинального URL (включая параметры пагинации в формате GRID_ID=page-N)
            urlObj.searchParams.forEach((value, key) => {
                // Сохраняем все параметры, особенно параметры пагинации (могут быть в формате TASK_GRID_2=page-2)
                targetUrlObj.searchParams.set(key, value);
            });
            
            requestOptions.url = targetUrlObj.toString().replace(window.location.origin, '');
            requestOptions.method = "POST";
            
            // Объединяем оригинальные данные с нашими данными грида
            requestOptions.data = {
                ...originalData,
                grid: getActualGridData()
            };
        }
    };

    EventEmitter.subscribe('Grid::beforeRequest', Mitup.UI._onGridBeforeRequest);
};

// Инициализация аккордеона дополнительных настроек
function initAdvancedSettingsAccordion() {
    const accordionHeader = document.getElementById('mitup-advanced-settings-toggle');
    const accordion = accordionHeader?.closest('.mitup-accordion');
    
    if (accordionHeader && accordion) {
        accordionHeader.addEventListener('click', function() {
            accordion.classList.toggle('open');

            const popupElement = Mitup.UI.getPopupNodeByType('generate');
            if (popupElement
                && popupElement.dataset.mitupContentFit === '1'
                && !Mitup.UI.isPopupFullscreen(popupElement)) {
                setTimeout(() => Mitup.UI.fitPopupToContent(popupElement, 'generate'), 0);
                setTimeout(() => Mitup.UI.fitPopupToContent(popupElement, 'generate'), 150);
            }
        });
    }
}

// Инициализация обработчика чекбокса "Устанавливать автоматически"
function initAutoSetCheckbox() {
    const installCheckbox = document.querySelector('.install-result');
    const autoSetOptions = document.getElementById('auto-set-options');
    const generateEmptyOnlyRow = document.getElementById('generate-empty-only-row');
    const fillAltTitleRow = document.getElementById('fill-alt-title-row');
    
    if (installCheckbox) {
        // Обработчик изменения чекбокса
        installCheckbox.addEventListener('change', function() {
            if (this.checked) {
                if (autoSetOptions) {
                    autoSetOptions.style.display = 'block';
                }
                if (generateEmptyOnlyRow) {
                    generateEmptyOnlyRow.style.display = 'block';
                }
            } else {
                if (autoSetOptions) {
                    autoSetOptions.style.display = 'none';
                }
                if (generateEmptyOnlyRow) {
                    generateEmptyOnlyRow.style.display = 'none';
                }
                if (fillAltTitleRow) {
                    fillAltTitleRow.style.display = 'none';
                }
                // Сбрасываем чекбоксы
                const generateEmptyOnlyCheckbox = document.getElementById('generateEmptyOnly');
                if (generateEmptyOnlyCheckbox) {
                    generateEmptyOnlyCheckbox.checked = false;
                }
                const fillAltTitleCheckbox = document.getElementById('fillAltTitle');
                if (fillAltTitleCheckbox) {
                    fillAltTitleCheckbox.checked = false;
                }
            }
            updateFillAltTitleVisibility();
            updateResultFormatVisibility();
        });
        
        // Проверяем начальное состояние
        if (installCheckbox.checked) {
            if (autoSetOptions) {
                autoSetOptions.style.display = 'block';
            }
            if (generateEmptyOnlyRow) {
                generateEmptyOnlyRow.style.display = 'block';
            }
        }
        updateFillAltTitleVisibility();
        updateResultFormatVisibility();
    }
}

// Обновление видимости чекбокса ALT/TITLE
function updateFillAltTitleVisibility() {
    const installCheckbox = document.querySelector('.install-result');
    const fillAltTitleRow = document.getElementById('fill-alt-title-row');
    const genTypeImage = document.getElementById('generation_type_image');
    
    if (fillAltTitleRow && installCheckbox && genTypeImage) {
        const isAutoSetChecked = installCheckbox.checked;
        const isImageType = genTypeImage.checked;
        fillAltTitleRow.style.display = (isAutoSetChecked && isImageType) ? 'block' : 'none';
    }
}

// Обновление видимости поля формата результата
function updateResultFormatVisibility() {
    const genTypeInput = document.querySelector('input[name="generation_type"]:checked');
    const genType = genTypeInput ? genTypeInput.value : 'text';
    const resultFormatRow = document.getElementById('result-format-row');
    
    if (resultFormatRow) {
        resultFormatRow.style.display = (genType === 'text') ? 'block' : 'none';
    }
}
