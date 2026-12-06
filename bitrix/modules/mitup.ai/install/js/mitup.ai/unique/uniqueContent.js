window.Mitup = window.Mitup || {};
Mitup.Unique = Mitup.Unique || {};
Mitup.Unique.UI = Mitup.Unique.UI || {};

function escapeHtmlAttr(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

// Формируем строку с выбранными элементами, ограничивая вывод и добавляя кнопку "ещё"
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
            ' data-all-ids="' + allIds + '"' +
            ' data-visible-count="' + initialCount + '"' +
            ' data-chunk-size="' + ITEMS_PER_CHUNK + '"' +
        '>' +
            initialIds.join(', ') +
        '</span>' +
        (hasMore
            ? '<button type="button" class="mitup-selected-more-link">ещё</button>'
            : '');
}

(function(){
    Mitup.Unique.UI.renderSources = function(fields){
        BX.loadExt('ui.hint').then(function() {
            BX.UI.Hint.init();
        });
        const entries = fields ? Object.entries(fields) : [];
        return `
            <div class="ui-form-row" style="overflow: visible;">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text">
                    Выберите поля, которые стоит проверить на уникальность:
                    <span id="uniq-fields-hint" data-hint="При выборе нескольких полей их содержимое будет объединено и отправлено на проверку уникальности единым текстом." data-hint-html class="ui-hint"></span>
                    </div>
                </div>
                <div class="mitup-uniq-multiselect-wrapper" id="uniq_source_wrapper">
                    <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                        <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                        <div class="ui-ctl-element mitup-uniq-multiselect-trigger" id="uniq_source_trigger">
                            <span class="mitup-uniq-multiselect-placeholder">Выберите поля, которые стоит проверить на уникальность...</span>
                        </div>
                    </div>
                    <div class="mitup-uniq-multiselect-dropdown" id="uniq_source_dropdown">
                        ${entries.map(([key, value]) => `
                            <label class="mitup-uniq-multiselect-option">
                                <input type="checkbox" class="mitup-uniq-source-checkbox" value="${key}">
                                <span class="mitup-uniq-multiselect-option-text">${value}</span>
                            </label>
                        `).join('')}
                    </div>
                </div>
            </div>
            <div class="adm-info-message-wrap">
                <div class="adm-info-message adm-info-message-mitup-ai">Количество символов в источниках данных должно быть более 100 символов.</div>
            </div>
        `;
    };

    Mitup.Unique.UI.renderUrls = function(urlsData){
        if (!urlsData) return '—';
        try {
            let urls = null;
            
            // Handle different formats
            if (Array.isArray(urlsData)) {
                urls = urlsData;
            } else if (typeof urlsData === 'string') {
                try {
                    const parsed = JSON.parse(urlsData);
                    if (Array.isArray(parsed)) {
                        urls = parsed;
                    } else if (parsed && typeof parsed === 'object' && parsed.urls) {
                        urls = parsed.urls;
                    }
                } catch(e) {
                    return '—';
                }
            } else if (urlsData && typeof urlsData === 'object' && urlsData.urls) {
                urls = urlsData.urls;
            }
            
            if (!Array.isArray(urls) || urls.length === 0) return '—';
            
            return `
                <div class="mitup-uniq-urls-container">
                    ${urls.map((item, idx) => {
                        const url = (typeof item === 'string') ? item : (item.url || '');
                        const plagiatRaw = (item && typeof item === 'object' && 'plagiat' in item) ? item.plagiat : 0;
                        const plagiatNum = Number(plagiatRaw);
                        const isValidPlagiat = Number.isFinite(plagiatNum) && plagiatNum > 0;
                        const plagiatColor = plagiatNum >= 70 ? '#d32f2f' : plagiatNum >= 50 ? '#f57c00' : '#388e3c';
                        return `
                            <div class="mitup-uniq-url-item">
                                <a href="${escapeHtmlAttr(url)}" target="_blank" class="mitup-uniq-url-link">${escapeHtmlAttr(url)}</a>
                                ${isValidPlagiat ? `<span class="mitup-uniq-plagiat" style="color: ${plagiatColor}; font-weight: bold;">${plagiatNum.toFixed(2)}%</span>` : ''}
                            </div>
                        `;
                    }).join('')}
                </div>
            `;
        } catch(e) {
            console.error('Error rendering URLs:', e);
            return '—';
        }
    };

    Mitup.Unique.UI.renderModal = function(ids, fields, cleanedIds, tasks, iblockId, type){
        const canCreate = ids && ids.length > 0;

        const body = document.querySelector('body');
        body.style.overflow = 'hidden';
        
        return `
            <div class="mitup-uniq-tabs">
                <div class="mitup-uniq-tab-buttons">
                    ${canCreate ? `
                        <button class="mitup-uniq-tab-btn active" data-uniq-tab="tab-uniq-main">Создание запроса</button>
                    ` : ''}
                    ${tasks ? tasks.slice(0, 3).map((task, idx) => {
                        const hintText = task.SOURCES_HUMAN 
                            ? `Информация о проверке уникальности:<br><br>Выбранные поля для проверки уникальности: ${escapeHtmlAttr(task.SOURCES_HUMAN)}`
                            : 'Информация о проверке недоступна';
                        return `
                        <button class="mitup-uniq-tab-btn${!canCreate && idx === 0 ? ' active' : ''}" data-uniq-tab="tab-uniq-${task.ID_TASK}">
                            Проверка №${task.ID_TASK}
                            <span 
                                data-hint="${escapeHtmlAttr(hintText)}"
                                data-hint-html
                                class="ui-hint">
                            </span>
                            <span class="mitup-uniq-tab-close" data-uniq-close-tab="${task.ID_TASK}">&times;</span>
                        </button>
                    `;
                    }).join('') : ''}
                </div>
                ${canCreate ? `
                    <div class="mitup-uniq-tab-content active" id="tab-uniq-main">
                        <div class="ui-form" id="mitup-uniq-form">
                            <div class="ui-form-row">
                                <div class="ui-form-label">
                                    <div class="ui-ctl-label-text">
                                        ${buildSelectedItemsHtml(
                                            { id: ids && ids.length === 1 ? (cleanedIds[0] || '') : null },
                                            ids && ids.length > 1 ? cleanedIds : (ids && ids.length === 1 ? [cleanedIds[0]] : [])
                                        )}
                                    </div>
                                </div>
                            </div>
                            ${Mitup.Unique.UI.renderSources(fields)}
                            <div id="mitup-uniq-results"></div>
                        </div>
                    </div>
                ` : ''}
                ${tasks ? tasks.slice(0, 3).map((task, idx) => `
                    <div class="mitup-uniq-tab-content mitup-uniq-tab-response${!canCreate && idx === 0 ? ' active' : ''}" id="tab-uniq-${task.ID_TASK}">
                        <svg style="width:40px;height:40px;position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                            <circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle>
                            <circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                        </svg>
                    </div>
                `).join('') : ''}
            </div>
            <style>
                .mitup-uniq-multiselect-wrapper { position: relative; z-index: 1; width: 100%;}
                .mitup-uniq-multiselect-wrapper.open { z-index: 10001; }
                .mitup-uniq-multiselect-trigger { cursor: pointer; display: flex; align-items: center; min-height: 36px; width: 100%;}
                .mitup-uniq-multiselect-placeholder { color: #999; flex: 1; }
                .mitup-uniq-multiselect-selected { color: #333; flex: 1; }
                .mitup-uniq-multiselect-dropdown { position: absolute; top: calc(100% + 1px); left: 0; right: 0; width: 100%; background: #fff; border: 1px solid #d5d7db; border-radius: 4px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); z-index: 10000; max-height: 150px; overflow-y: auto; display: none; opacity: 0; transform: translateY(-5px); transition: opacity 0.2s ease, transform 0.2s ease; }
                .mitup-uniq-multiselect-dropdown.open { display: block; opacity: 1; transform: translateY(0); }
                .mitup-uniq-multiselect-option { display: flex; align-items: center; padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0; transition: background-color 0.2s; }
                .mitup-uniq-multiselect-option:hover { background-color: #f5f5f5; }
                .mitup-uniq-multiselect-option:last-child { border-bottom: none; }
                .mitup-uniq-multiselect-option input[type="checkbox"] { margin-right: 8px; }
                .mitup-uniq-multiselect-option-text { flex: 1; }
                #mitup-uniq-form .adm-info-message-mitup-ai { margin: 0px 0 16px 0 !important; }
                .mitup-uniq-urls-container { display: flex; flex-direction: column; gap: 8px; }
                .mitup-uniq-url-item { display: flex; align-items: center; gap: 10px; padding: 6px; background: #ffffff; border-radius: 4px; }
                .mitup-uniq-url-link { flex: 1; color: #1976d2; text-decoration: none; word-break: break-all; }
                .mitup-uniq-url-link:hover { text-decoration: underline; }
                .mitup-uniq-plagiat { font-size: 12px; }
                .mitup-uniq-tab-buttons { width: 100%; position: absolute; top: 53px; left: 10px; display: flex; margin-bottom: 15px; }
                .mitup-uniq-tab-btn { display: flex; padding: 12px 15px; border: 0; background: #fff; cursor: pointer; border-radius: 3px 3px 0px 0px; position: relative; }
                .mitup-uniq-tab-btn:not([data-uniq-tab="tab-uniq-main"]) { position: relative; max-width: 152px; width: 100%; }
                .mitup-uniq-tab-btn.active { background: #e1efff!important; border-color: #86b7fe; border-bottom: 2px; }
                .mitup-uniq-tab-btn:hover:not(:first-child) { background: rgb(239, 247, 255); border-color: #86b7fe; border-bottom: 2px; }
                .mitup-uniq-tab-btn .mitup-uniq-tab-close { display: block; opacity: 0; position: absolute; right: 10%; top: 30%; height: 16px; color: #888; cursor: pointer; font-weight: bold; font-size: 16px; user-select: none; }
                .mitup-uniq-tab-btn:hover .mitup-uniq-tab-close, .mitup-uniq-tab-btn.active .mitup-uniq-tab-close { opacity: 1; }
                .mitup-uniq-tab-btn .ui-hint { position: absolute; width: 15px; height: 15px; right: 19%; top: 23%; }
                .mitup-uniq-tab-btn .ui-hint-icon { margin: 0px; }
                .mitup-uniq-tab-content { position: relative; min-height: 284px; display: none; overflow-y: auto; height: 100%; }
                .mitup-uniq-tab-content.active { display: block; }
                #tab-uniq-main { padding-top: 20px; }
                .popup-window-titlebar { height: 92px; }
                #popup-window-content-popup_unique { padding: 0; }
                .mitup-uniq-generate { display: flex; height: 32px; width: 32px; padding: 0; }
                .mitup-uniq-actions { display: flex; }
                #mitup-uniq-urls-popup .popup-window-titlebar { height: 49px; }
                #popup_unique .main-grid-nav-panel{ height: 114px; }
                #popup_unique { border-radius: 10px; }
                .mitup-uniq-percent-link { color: #1976d2; text-decoration: none!important; cursor: pointer; border-bottom: 1px dashed #1976d2; }
                .mitup-selected-more-link { background-color: transparent; border: 0; color: blue; text-decoration: underline; cursor: pointer; }
            </style>
        `;
    };
})();


