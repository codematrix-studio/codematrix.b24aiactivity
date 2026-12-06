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

function buildSelectOptionHtml(value, label) {
    return `<option value="${escapeHtmlAttr(value)}">${escapeHtmlText(label)}</option>`;
}

// Формируем строку с выбранными элементами, ограничивая вывод и добавляя кнопку "Ещё"
function buildSelectedItemsHtml(data, cleanedIds) {
    const ids = data && data.id
        ? [data.id]
        : (Array.isArray(cleanedIds) ? cleanedIds.slice() : []);

    if (!ids.length) {
        return '';
    }

    const prefix = data && data.id ? 'Выбранный элемент: ' : 'Выбранные элементы: ';
    const ITEMS_PER_CHUNK = 20;

    const initialCount = Math.min(ITEMS_PER_CHUNK, ids.length);
    const initialIds = ids.slice(0, initialCount);
    const allIds = ids.join(', ');

    const hasMore = ids.length > initialCount;

    return '' +
        '<span class="mitup-selected-prefix">' + prefix + '</span>' +
        '<span class="mitup-selected-values"' +
            ' data-all-ids="' + escapeHtmlAttr(allIds) + '"' +
            ' data-visible-count="' + initialCount + '"' +
            ' data-chunk-size="' + ITEMS_PER_CHUNK + '"' +
        '>' +
            initialIds.join(', ') +
        '</span>' +
        (hasMore
            ? '<button type="button" class="mitup-selected-more-link">ещё</button>'
            : '');
}

// Делегированный обработчик для кнопки "Ещё" / "Скрыть"
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.mitup-selected-more-link');
    if (!btn) {
        return;
    }

    const container = btn.parentNode;
    if (!container) {
        return;
    }

    const valuesSpan = container.querySelector('.mitup-selected-values');
    if (!valuesSpan) {
        return;
    }

    const allIdsAttr = valuesSpan.getAttribute('data-all-ids') || '';
    if (!allIdsAttr) {
        btn.style.display = 'none';
        return;
    }

    const allIds = allIdsAttr.split(',').map(function(s) { return s.trim(); }).filter(Boolean);
    const chunkSize = parseInt(valuesSpan.getAttribute('data-chunk-size'), 10) || 20;
    let visibleCount = parseInt(valuesSpan.getAttribute('data-visible-count'), 10) || 0;
    const isExpanded = btn.getAttribute('data-expanded') === 'true';

    // Если уже раскрыто полностью и нажали "Скрыть" — возвращаемся к начальному виду
    if (isExpanded) {
        const initialCount = Math.min(chunkSize, allIds.length);
        const initialSlice = allIds.slice(0, initialCount);
        valuesSpan.textContent = initialSlice.join(', ');
        valuesSpan.setAttribute('data-visible-count', String(initialCount));
        btn.textContent = 'ещё';
        btn.setAttribute('data-expanded', 'false');
        return;
    }

    // Ещё не раскрыто полностью — добавляем следующую порцию
    if (visibleCount >= allIds.length) {
        // На всякий случай, если состояние рассинхронизировалось, считаем как "Скрыть"
        const initialCount = Math.min(chunkSize, allIds.length);
        const initialSlice = allIds.slice(0, initialCount);
        valuesSpan.textContent = initialSlice.join(', ');
        valuesSpan.setAttribute('data-visible-count', String(initialCount));
        btn.textContent = 'Ещё';
        btn.setAttribute('data-expanded', 'false');
        return;
    }

    visibleCount = Math.min(visibleCount + chunkSize, allIds.length);
    const nextSlice = allIds.slice(0, visibleCount);

    valuesSpan.textContent = nextSlice.join(', ');
    valuesSpan.setAttribute('data-visible-count', String(visibleCount));

    // Если теперь показаны все элементы — меняем кнопку на "Скрыть"
    if (visibleCount >= allIds.length) {
        btn.textContent = 'Скрыть';
        btn.setAttribute('data-expanded', 'true');
    }
});

Mitup.UI.renderPopupContent = function (data, fields, models, cleanedIds) {
    BX.loadExt('ui.hint').then(function() {
        BX.UI.Hint.init();
    });

    const body = document.querySelector('body');
    body.style.overflow = 'hidden';

    const canCreate = data.id || (cleanedIds && cleanedIds.length);

    return `
        <div class="mitup-tabs">
            <div class="mitup-tab-buttons">
                ${canCreate ? `
                    <button class="mitup-tab-btn active" data-tab="tab-main">Создание запроса</button>
                ` : ''}
                ${data.tasks ? data.tasks.map((task, idx) => `
                    <button class="mitup-tab-btn${!canCreate && idx === 0 ? ' active' : ''}" data-tab="tab-task-${task.ID}">
                        Запрос №${task.ID}
                        <span 
                        data-hint="${escapeHtmlAttr(typeof Mitup.UI.buildTaskGenerationHint === 'function' ? Mitup.UI.buildTaskGenerationHint(task) : ('Информация о генерации: <br><br>Тип генерации: ' + (task.RESULT_TYPE == 'image' ? 'Изображение' : 'Текст') + '<br><br> Модель: ' + escapeHtmlAttr(task.MODEL) + '<br><br>Источник(и): ' + escapeHtmlAttr(task.SOURCE_HUMAN || 'Не выбраны') + '<br><br>' + (task.RESULT_TYPE == 'image' ? '' : 'Формат результата: ' + ((task.RESULT_FORMAT == 'html' || task.HTML == '1' || task.HTML === true || task.HTML == 'true') ? 'HTML' : 'Текст') + '<br><br>') + 'Запрос (prompt): ' + escapeHtmlAttr(String(task.PROMPT || '').slice(0, 150) + (String(task.PROMPT || '').length > 150 ? '...' : '')) + '<br><br>Автоматическая установка (поле): ' + (task.AUTO_SET == '1' ? escapeHtmlAttr(task.AUTO_SET_HUMAN) : 'Не выбрано')))}"
                        data-hint-html
                        class="ui-hint">
                        </span>
                        <span class="tab-close" data-close-tab="${task.ID}">&times;</span>
                    </button>
                `).join('') : ""}
            </div>
            ${canCreate ? `
                <div class="mitup-tab-content active" id="tab-main">
                    <div class="ui-form">
                        <div class="ui-form-row">
                            <div class="ui-form-label">
                                <div class="ui-ctl-label-text">
                                    ${buildSelectedItemsHtml(data, cleanedIds)}
                                </div>
                            </div>  
                        </div>
                        <div class="ui-form-row ui-form-row-flex">
                            <div class="ui-form-row-full">
                                <div>
                                    <div class="ui-form-label">
                                        <div class="ui-ctl-label-text">Выберите тип генерации:</div>
                                    </div>
                                    <div class="mitup-segmented-control" id="generation_type_switch">
                                        <input type="radio" name="generation_type" value="text" id="generation_type_text" class="mitup-segmented-input" checked>
                                        <input type="radio" name="generation_type" value="image" id="generation_type_image" class="mitup-segmented-input">
                                        <label class="mitup-segmented-option" for="generation_type_text">Текст</label>
                                        <label class="mitup-segmented-option" for="generation_type_image">Изображение</label>
                                    </div>
                                </div>
                            </div>
                            <div class="ui-form-row-full">
                                <div>
                                    <div class="ui-form-label">
                                        <div class="ui-ctl-label-text">Выберите шаблон запроса:</div>
                                    </div>
                                    <div class="mitup-multiselect-wrapper" id="prompt_template_select_wrapper">
                                        <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                                            <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                                            <div class="ui-ctl-element mitup-multiselect-trigger" id="prompt_template_select_trigger">
                                                <span class="mitup-multiselect-placeholder">Выберите шаблон</span>
                                            </div>
                                        </div>
                                        <div class="mitup-multiselect-dropdown" id="prompt_template_select_dropdown"></div>
                                        <select id="prompt_template_select" class="mitup-native-select-hidden" ${!data.promptTemplates || data.promptTemplates.length === 0 ? 'disabled' : ''}>
                                            ${data.promptTemplates && data.promptTemplates.length > 0 
                                                ? `<option value="">Выберите шаблон</option>
                                                ${data.promptTemplates.map(template => `<option value="${escapeHtmlAttr(template.TEMPLATE)}" data-template-id="${escapeHtmlAttr(template.ID)}">${escapeHtmlText(template.NAME)}</option>`).join('')}`
                                                : '<option value="">Отсутствуют</option>'
                                            }
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="ui-form-row-full">
                                <div>
                                    <div class="ui-form-label">
                                        <div class="ui-ctl-label-text">Выберите модель нейросети:</div>
                                    </div>
                                    <div class="mitup-multiselect-wrapper" id="model_select_wrapper">
                                        <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                                            <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                                            <div class="ui-ctl-element mitup-multiselect-trigger" id="model_select_trigger">
                                                <span class="mitup-multiselect-placeholder">Выберите модель</span>
                                            </div>
                                        </div>
                                        <div class="mitup-multiselect-dropdown" id="model_select_dropdown"></div>
                                        <select id="model_select" class="mitup-native-select-hidden">
                                            <option value="">Выберите модель</option>
                                            ${(Array.isArray(models) ? models : []).map(model => buildSelectOptionHtml(model, model)).join('')}
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ui-form-row">
                            <div class="ui-form-label">
                                <div class="ui-ctl-label-text">
                                    Запрос (prompt):
                                    <span id="prompt-hint" data-hint="В поле запроса можно использовать переменные." data-hint-html class="ui-hint"></span>
                                </div>
                            </div>
                            <div class="ui-ctl ui-ctl-textarea ui-ctl-w100 mitup-prompt-textarea">
                                <textarea class="ui-ctl-element" id="prompt">${localStorage.getItem('PROMPT') ? localStorage.getItem('PROMPT') : ''}</textarea>
                            </div>
                            <div class="mitup-fields-block">
                                <div class="mitup-fields-hint">
                                    <span class="mitup-available-variables-label">
                                        <span class="mitup-available-variables-title">Доступные переменные для вставки:</span>
                                        <span id="variables-hint" data-hint="Все доступные переменные источников данных для подстановки в запрос. Нажмите на переменную, чтобы вставить её в запрос." data-hint-html class="ui-hint"></span>
                                    </span>
                                    <div class="mitup-fields-search">
                                        <div class="ui-ctl ui-ctl-textbox ui-ctl-w100">
                                            <input type="text" id="mitup-fields-search" class="ui-ctl-element" placeholder="Поиск переменной по коду или описанию..." autocomplete="off">
                                        </div>
                                    </div>
                                    <div id="available-fields-hint"></div>
                                </div>
                                <div class="mitup-save-template-container">
                                    <button type="button" class="ui-btn ui-btn-sm ui-btn-primary" id="mitup-update-template-btn">
                                        Обновить шаблон
                                    </button>
                                    <button type="button" class="ui-btn ui-btn-sm ui-btn-primary" id="mitup-create-template-btn">
                                        Создать шаблон
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="ui-form-row">
                            <div class="mitup-accordion">
                                <div class="mitup-accordion-header" id="mitup-advanced-settings-toggle">
                                    <span class="mitup-accordion-title">Дополнительные настройки</span>
                                    <div class="ui-ctl-after ui-ctl-icon-angle mitup-accordion-angle"></div>
                                </div>
                                <div class="mitup-accordion-content" id="mitup-advanced-settings-content">
                                    <div class="ui-form-row" id="result-format-row" style="display: none;">
                                        <div class="ui-form-label">
                                            <div class="ui-ctl-label-text">
                                            Формат генерации:
                                            <span id="result-format-hint" data-hint="Выберите, как будет выдан результат.<br>Текст — простой текст.<br>HTML — готовый код для вставки на страницу сайта." data-hint-html class="ui-hint"></span>
                                            </div>
                                        </div>
                                        <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                                            <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                                            <select id="resultFormat" class="ui-ctl-element">
                                                <option value="text">Текст</option>
                                                <option value="html">HTML</option>
                                            </select>
                                        </div>
                                    </div>
                                    <label class="ui-form-row mitup-ai-option-row mitup-ai-option-row--interactive" for="mitup_thinking" id="mitup-thinking-row">
                                        <span class="mitup-ai-option-label-wrap">
                                            <span class="ui-ctl-label-text mitup-ai-option-label">Рассуждение</span>
                                            <span class="ui-hint" data-hint="Включает цепочку рассуждений модели для более точных и обоснованных ответов" data-hint-html></span>
                                        </span>
                                        <span class="mitup-option-toggle">
                                            <input type="checkbox" class="mitup-option-toggle-input" id="mitup_thinking">
                                            <span class="mitup-option-toggle-slider" aria-hidden="true"></span>
                                        </span>
                                    </label>
                                    <label class="ui-form-row mitup-ai-option-row mitup-ai-option-row--interactive" for="mitup_web_search" id="mitup-web-search-row">
                                        <span class="mitup-ai-option-label-wrap">
                                            <span class="ui-ctl-label-text mitup-ai-option-label">Веб-поиск</span>
                                            <span class="ui-hint" data-hint="Позволяет модели искать актуальную информацию в интернете" data-hint-html></span>
                                        </span>
                                        <span class="mitup-option-toggle">
                                            <input type="checkbox" class="mitup-option-toggle-input" id="mitup_web_search">
                                            <span class="mitup-option-toggle-slider" aria-hidden="true"></span>
                                        </span>
                                    </label>
                                    <div class="ui-form-row">
                                        <label class="ui-ctl ui-ctl-checkbox ui-ctl-w100">
                                            <input type="checkbox" class="ui-ctl-element install-result">
                                            <div class="ui-ctl-label-text">Устанавливать автоматически сгенерированные значения?</div>
                                        </label>
                                    </div>
                                    <div class="ui-form-row" id="auto-set-options" style="display: none;">
                                        <div class="ui-form-label">
                                            <div class="ui-ctl-label-text">Выберите поле для установки:</div>
                                        </div>
                                        <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                                            <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                                            <select id="target_select" class="ui-ctl-element">
                                                ${data.allFields && data.allFields.text ? Object.entries(data.allFields.text)
                                                    .map(([key, value]) => buildSelectOptionHtml(key, value))
                                                    .join('') : Object.entries(fields)
                                                    .map(([key, value]) => buildSelectOptionHtml(key, value))
                                                    .join('')}
                                            </select>
                                        </div>
                                    </div>
                                    <div class="ui-form-row" id="generate-empty-only-row" style="display: none;">
                                        <label class="ui-ctl ui-ctl-checkbox ui-ctl-w100">
                                            <input type="checkbox" class="ui-ctl-element" id="generateEmptyOnly">
                                            <div class="ui-ctl-label-text">Генерировать только для пустых значений</div>
                                        </label>
                                    </div>
                                    <div class="ui-form-row" id="fill-alt-title-row" style="display: none;">
                                        <label class="ui-ctl ui-ctl-checkbox ui-ctl-w100">
                                            <input type="checkbox" class="ui-ctl-element" id="fillAltTitle">
                                            <div class="ui-ctl-label-text">
                                                Установить alt и title для изображения из названия элемента/раздела
                                                <span id="fill-alt-title-hint" data-hint="Зачастую описание изображения используется для заполнения ALT и TITLE. Это помогает сделать страницу более SEO-friendly." data-hint-html class="ui-hint"></span>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="adm-info-message-wrap">
                            <div class="adm-info-message adm-info-message-mitup-ai">Рекомендуем перед стартом массовой генерации проверить отработку одиночной генерации через <a href="/bitrix/admin/mitup.ai_custom_query.php?lang=ru" target="_blank" rel="noopener noreferrer">произвольный запрос.</a>
                            </div>
                        </div>
                    </div>
                </div>
            ` : ''}
            ${data.tasks ? data.tasks.map((task, idx) => {
                return `
                    <div class="mitup-tab-content mitup-tab-response${!canCreate && idx === 0 ? ' active' : ''}" id="tab-task-${task.ID}"><svg style="width:40px;height:40px;position:absolute;top:50%;left:50%;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg></div>
                `;
            }).join('') : ""}
            <div class="mitup-response ui-form">
                <h3 class="mitup-response-title"></h3>
                <p id="mitup-response-text"></p>
            </div>                
        </div>
        <style>
            .ui-btn-disabled{
                pointer-events: none;
            }
            /* Таблица доступных переменных: код слева, описание поля справа */
            .mitup-fields-table-wrap {
                max-height: 220px;
                overflow-y: auto;
                border: 1px solid #e9ecef;
                border-radius: 4px;
                background: #fff;
            }
            .mitup-fields-table {
                width: 100%;
                border-collapse: collapse;
                table-layout: fixed;
            }
            .mitup-fields-table thead th {
                position: sticky;
                top: 0;
                z-index: 1;
                padding: 6px 10px;
                text-align: left;
                font-size: 11px;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.3px;
                color: #828b95;
                background: #f8f9fa;
                border-bottom: 1px solid #e9ecef;
            }
            .mitup-fields-table th:first-child,
            .mitup-fields-table td:first-child {
                width: 42%;
            }
            .mitup-fields-table tbody td {
                padding: 6px 10px;
                font-size: 13px;
                vertical-align: top;
                border-bottom: 1px solid #f0f0f0;
            }
            .mitup-fields-table tbody tr:nth-child(odd) {
                background-color: #f8f9fa;
            }
            .mitup-fields-table tbody tr:last-child td {
                border-bottom: none;
            }
            .mitup-fields-table-code {
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .mitup-fields-table-desc {
                color: #535c69;
                word-break: break-word;
            }
            .mitup-fields-table-empty {
                padding: 8px 10px;
                color: #828b95;
                font-size: 13px;
            }
            .mitup-insert-field {
                cursor: pointer;
                color: #1976d2;
                font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
                font-size: 12px;
                white-space: nowrap;
            }
            .mitup-insert-field:hover {
                text-decoration: underline;
            }
            .mitup-tab-buttons {
                width: 100%;
                position: absolute;
                top: 53px;
                left: 10px;
                display: flex;
                margin-bottom: 15px;
            }
            .mitup-fields-block {
                display: flex;
                flex-direction: column;
                gap: 12px;
                margin-top: 12px;
                width: 100%;
            }

            .mitup-fields-hint {
                width: 100%;
                min-width: 0;
            }

            .mitup-fields-search {
                margin-top: 8px;
            }
            .mitup-fields-search .ui-ctl {
                height: 32px;
                min-height: 32px;
            }
            .mitup-fields-search .ui-ctl-element {
                height: 100%;
                min-height: 0;
                padding: 0 10px;
                font-size: 13px;
                line-height: 30px;
            }
            .mitup-fields-search-empty {
                padding: 10px;
                color: #828b95;
                font-size: 13px;
                text-align: center;
            }

            .mitup-save-template-container {
                display: flex;
                gap: 10px;
            }
            .adm-info-message-mitup-ai {
                margin: 0!important;
            }
            .ui-form-row-flex{
                display: flex;
                flex-direction: row;
                gap: 20px;
                width: 100%;
                overflow: visible;
            }
            .ui-form-row-full{
                display: flex;
                flex-direction: column;
                gap: 20px;
                flex: 1 1 0;
                min-width: 0;
            }
            .mitup-tab-content .ui-ctl{
                margin-left: 0;
            }
            .mitup-tab-btn {
                display: flex;
                padding: 12px 15px;
                border: 0;
                background: #fff;
                cursor: pointer;
                border-radius: 3px 3px 0px 0px;
            }
            .popup-window-with-titlebar .popup-window-content{
                padding: 0;
            } 
            .mitup-tab-btn:not([data-tab="tab-main"]) {
                position: relative;
                max-width: 152px;
                width: 100%;
            }
            .mitup-log-link{
                position: absolute;
                top: 12px;
                right: 95px;
            }
            #tab-main{
                padding-top: 20px;
            }
            .mitup-tab-btn .tab-close {
                display: flex;
                align-items: center;
                justify-content: center;
                opacity: 0;
                position: absolute;
                right: 10%;
                top: 50%;
                transform: translateY(-50%);
                width: 16px;
                height: 16px;
                line-height: 1;
                color: #888;
                font-weight: bold;
                font-size: 16px;
                cursor: pointer;
                user-select: none;
            }
            .mitup-tab-btn:hover .tab-close,
            .mitup-tab-btn.active .tab-close {
                opacity: 1;
            }
            .mitup-tab-btn.active {
                background: #e1efff!important;
                border-color: #86b7fe;
                border-bottom: 2px;
            }
            .mitup-tab-btn:hover:not(first-child) {
                background:rgb(239, 247, 255);
                border-color: #86b7fe;
                border-bottom: 2px;
            }
            .mitup-tab-content {
                display: none;
                overflow-y: auto;
                height: 100%;
            }
            .mitup-tab-content.active {
                display: block;
            }
            .bx-btn-primary {
                margin-right: 10px;
            }
            .mitup-reponse-title{
                display:none;
            }
            .popup-window-titlebar {
                height: 92px;
            }
            #popup-window-titlebar-deleteTask{
                height: 49px;
            }

            .mitup-fixed-action-panel {
                opacity: 0;
                position: fixed!important;
                transition: opacity 0.2s!important;
                transform: none!important;
            }

            #popup_generate .main-grid-nav-panel{
                height: 114px;
            }

            #popup_generate {
                border-radius: 10px;
            }

            .mitup-demo{
                color: red;
                display: inline-block;
                font-size: 11px;
                font-weight: var(--ui-font-weight-bold);
                max-width: 100%;
                line-height: 49px;
                overflow: hidden;
                -o-text-overflow: ellipsis;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .mitup-tab-btn .ui-hint{
                position: absolute;
                width: 15px;
                height: 15px;
                right: 23%;
                top: 23%;
            }

            .mitup-tab-btn .ui-hint-icon{
                margin: 0px;
            }

            .mitup-multiselect-wrapper {
                position: relative;
                z-index: 1;
            }
            
            .mitup-multiselect-wrapper.open {
                z-index: 10001;
            }

            .mitup-multiselect-trigger {
                cursor: pointer;
                display: flex;
                align-items: center;
                min-width: 0;
            }

            .mitup-multiselect-placeholder {
                color: #999;
                flex: 1;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .mitup-multiselect-selected {
                color: #333;
                flex: 1;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .fancybox__container {
                z-index: 10000;
            }

            .mitup-native-select-hidden {
                position: absolute;
                width: 1px;
                height: 1px;
                opacity: 0;
                pointer-events: none;
                clip: rect(0, 0, 0, 0);
                overflow: hidden;
                border: 0;
                padding: 0;
                margin: 0;
            }

            .mitup-singleselect-trigger--disabled {
                opacity: 0.6;
                cursor: not-allowed;
            }

            .mitup-singleselect-option {
                display: flex;
                align-items: center;
                width: 100%;
                padding: 8px 12px;
                border: none;
                background: transparent;
                text-align: left;
                cursor: pointer;
                border-bottom: 1px solid #f0f0f0;
                transition: background-color 0.2s;
                user-select: none;
            }

            .mitup-singleselect-option:hover {
                background-color: #f5f5f5;
            }

            .mitup-singleselect-option:last-child {
                border-bottom: none;
            }

            .mitup-singleselect-option--selected {
                background-color: #e3f2fd;
                font-weight: 600;
            }

            #mitup-create-template-btn{
                margin-top: 0;
            }
                
            #popup-window-titlebar-regenerationModelPopup, #popup-window-titlebar-regenerationModelPopupMass, #popup-window-titlebar-setObjectPopup{
                height: 50px;
            }

            .mitup-multiselect-dropdown {
                position: absolute;
                top: calc(100% + 1px);
                left: 0;
                right: 0;
                width: 100%;
                background: #fff;
                border: 1px solid #d5d7db;
                border-radius: 4px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                z-index: 10000;
                max-height: 300px;
                min-height: auto;
                overflow-y: auto;
                display: none;
                opacity: 0;
                transform: translateY(-5px);
                transition: opacity 0.2s ease, transform 0.2s ease;
            }

            .mitup-multiselect-dropdown.open {
                display: block;
                opacity: 1;
                transform: translateY(0);
            }

            .mitup-multiselect-option-text {
                flex: 1;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .mitup-available-variables-label {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                flex-wrap: wrap;
            }

            .mitup-available-variables-title {
                font-weight: bold;
            }
            
            .mitup-template-error {
                border-color: #d32f2f !important;
                background-color: #ffebee !important;
            }
            
            .mitup-template-error:focus {
                border-color: #d32f2f !important;
                box-shadow: 0 0 0 2px rgba(211, 47, 47, 0.2) !important;
            }
            
            .mitup-popup-button.ui-btn-disabled {
                opacity: 0.5 !important;
                pointer-events: none !important;
                cursor: not-allowed !important;
            }

            .mitup-ai-option-row {
                display: flex;
                align-items: center;
                flex-direction: row;
                justify-content: space-between;
                gap: 16px;
            }

            .mitup-ai-option-row--interactive:not(.mitup-ai-option-row--disabled) {
                cursor: pointer;
            }

            .mitup-ai-option-row--disabled {
                cursor: not-allowed;
            }

            .mitup-ai-option-label-wrap {
                display: flex;
                align-items: center;
                gap: 4px;
                flex: 1;
                min-width: 0;
            }

            .mitup-ai-option-label {
                margin: 0;
            }

            .mitup-option-toggle {
                position: relative;
                display: inline-flex;
                align-items: center;
                width: 34px;
                height: 18px;
                flex-shrink: 0;
                cursor: pointer;
                user-select: none;
            }

            .mitup-option-toggle-input {
                position: absolute;
                opacity: 0;
                width: 0;
                height: 0;
                margin: 0;
            }

            .mitup-option-toggle-slider {
                position: absolute;
                inset: 0;
                background: #c5cdd8;
                border-radius: 18px;
                transition: background-color 0.2s ease;
            }

            .mitup-option-toggle-slider::before {
                content: "";
                position: absolute;
                width: 14px;
                height: 14px;
                left: 2px;
                top: 2px;
                background: #fff;
                border-radius: 50%;
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
                transition: transform 0.2s ease;
            }

            .mitup-option-toggle-input:checked + .mitup-option-toggle-slider {
                background: #1976d2;
            }

            .mitup-option-toggle-input:checked + .mitup-option-toggle-slider::before {
                transform: translateX(16px);
            }

            .mitup-option-toggle--disabled {
                cursor: not-allowed;
            }

            .mitup-option-toggle--disabled .mitup-option-toggle-slider {
                opacity: 0.55;
            }

            .mitup-ai-option-row--disabled .mitup-ai-option-label {
                color: #828b95;
            }

            /* Переключатель типа генерации: визуально как ui-ctl-селекты, функционально — прямой radio */
            .mitup-segmented-control {
                display: flex;
                width: 100%;
                border: 1px solid #d5d7db;
                border-radius: 4px;
                background: #fff;
                overflow: hidden;
            }

            .mitup-segmented-input {
                position: absolute;
                width: 1px;
                height: 1px;
                opacity: 0;
                pointer-events: none;
                clip: rect(0, 0, 0, 0);
                overflow: hidden;
            }

            .mitup-segmented-option {
                flex: 1 1 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                height: 38px;
                padding: 0 8px;
                font-size: 14px;
                color: #535c69;
                background: #fff;
                cursor: pointer;
                white-space: nowrap;
                user-select: none;
                transition: background-color 0.2s, color 0.2s;
            }

            .mitup-segmented-option + .mitup-segmented-option {
                border-left: 1px solid #e9ecef;
            }

            .mitup-segmented-option:hover {
                background-color: #f5f5f5;
            }

            #generation_type_text:checked ~ label[for="generation_type_text"],
            #generation_type_image:checked ~ label[for="generation_type_image"] {
                background-color: #e1efff;
                color: #1976d2;
                font-weight: 500;
            }

            /* Маркер кастомного поля: та же иконка-подсказка, что и у остальных hint */
            .mitup-field-custom.ui-hint {
                margin-left: 4px;
                vertical-align: middle;
            }
            
            ${!canCreate ? `
                #popup_generate .popup-window-buttons {
                    display: none;
                }
            ` : ''}
            ${!canCreate ? `
                .mitup-response.ui-form{
                    display: none;
                }
            ` : ''}

            .mitup-prompt-textarea {
                overflow: hidden;
                height: auto;
                min-height: auto;
            }

            /* Запрос/ответ выводим с сохранением переносов и отступов из поля запроса */
            #mitup-response-text {
                white-space: pre-wrap;
                word-break: break-word;
                margin: 0;
                border: 1px solid #c9c9c9;
                padding: 11px;
                border-radius: 6px;
            }
            #mitup-response-text:empty {
                display: none;
            }

            #prompt {
                resize: vertical;
                min-height: 65px;
                overflow-y: auto;
                max-height: 265px;
            }

            .mitup-selected-more-link {
                background-color: transparent;
                border: 0;
                color: blue;
                text-decoration: underline;
                cursor: pointer;
            }
            
            /* Стили для аккордеона дополнительных настроек */
            .mitup-accordion {
                border: 1px solid #d5d7db;
                border-radius: 4px;
                background: #fff;
                width: 100%;
                box-sizing: border-box;
                overflow: visible;
            }
            
            .mitup-accordion-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 12px 40px 12px 15px;
                cursor: pointer;
                user-select: none;
                transition: background-color 0.2s;
                position: relative;
                box-sizing: border-box;
            }
            
            .mitup-accordion-header:hover {
                background-color: #f5f9fc;
            }
            
            .mitup-accordion-title {
                font-weight: 600;
                color: #333;
            }
            
            .mitup-accordion-angle {
                position: absolute;
                right: 15px;
                top: 50%;
                transform: translateY(-50%);
                transition: transform 0.3s ease;
            }
            
            .mitup-accordion.open .mitup-accordion-angle {
                transform: rotate(180deg) translateY(50%);
            }
            
            .mitup-accordion-content {
                display: none;
                padding: 0 15px;
                box-sizing: border-box;
                overflow: visible;
            }
            
            .mitup-accordion.open .mitup-accordion-content {
                display: block;
                padding: 15px;
            }
            
            .mitup-accordion-content .ui-form-row:not(.mitup-ai-option-row) {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
                min-height: auto;
                margin-bottom: 15px;
            }

            .mitup-accordion-content .mitup-ai-option-row {
                flex-direction: row;
                align-items: center;
            }

            .mitup-accordion-content .ui-ctl {
                box-sizing: border-box;
                max-width: 100%;
            }

            .mitup-accordion-content .ui-ctl-checkbox {
                display: flex;
                align-items: center;
                width: 100%;
            }
            
            .mitup-accordion-content .ui-form-row:last-child {
                margin-bottom: 0;
            }
        </style>
    `;
}