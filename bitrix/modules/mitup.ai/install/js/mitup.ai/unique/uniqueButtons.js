window.Mitup = window.Mitup || {};
Mitup.Unique = Mitup.Unique || {};

(function(){
    function getSelectedSourceValues() {
        const checkboxes = document.querySelectorAll('.mitup-uniq-source-checkbox:checked');
        return Array.from(checkboxes).map(cb => cb.value);
    }

    Mitup.Unique.getPopupButtons = function (data, type, iblockId) {
        return [
            new BX.PopupWindowButton({
                text: "Проверить уникальность",
                className: "ui-btn ui-btn-primary mitup-popup-button",
                events: {
                    click: function () {
                        const src = getSelectedSourceValues();
                        if (!src.length) {
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Выберите источники данных',
                                    autoHideDelay: 3000
                                });
                            });
                            return;
                        }
                        localStorage.setItem('SELECTED_SOURCES', JSON.stringify(src));
                        BX.showWait();
                        BX.ajax.runAction('mitup:ai.modal.ModalActions.uniquenessCheck', {
                            data: { id: data.ids || [data.id], type: type, iblockId: iblockId, source: src }
                        }).then(function(r){
                            BX.closeWait();
                            
                            if (!r.data || !r.data.results || r.data.results.length === 0) {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Ошибка при отправке на проверку',
                                        autoHideDelay: 3000
                                    });
                                });
                                return;
                            }

                            const results = r.data.results || [];
                            const firstRecord = results[0];
                            if (!firstRecord || !firstRecord.ID_TASK) {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Не удалось получить ID задачи',
                                        autoHideDelay: 3000
                                    });
                                });
                                return;
                            }

                            const taskId = firstRecord.ID_TASK;

                            const existingTabBtn = document.querySelector(`[data-uniq-tab="tab-uniq-${taskId}"]`);
                            if (existingTabBtn) {
                                existingTabBtn.click();
                                return;
                            }

                            const tabButtonsContainer = document.querySelector('.mitup-uniq-tab-buttons');
                            const existingTabButtons = Array.from(tabButtonsContainer.querySelectorAll('[data-uniq-tab^="tab-uniq-"]'))
                                .filter(btn => btn.dataset.uniqTab !== 'tab-uniq-main');
                            
                            if (existingTabButtons.length >= 3) {
                                const lastButton = existingTabButtons[existingTabButtons.length - 1];
                                const lastButtonId = lastButton.dataset.uniqTab.match(/tab-uniq-(\d+)/)?.[1];
                                const lastContainer = document.getElementById(`tab-uniq-${lastButtonId}`);
                                if (lastButton) lastButton.remove();
                                if (lastContainer) lastContainer.remove();
                            }

                            // Соберём человеко-понятные названия выбранных полей для подсказки
                            const dropdown = document.getElementById('uniq_source_dropdown');
                            let sourcesHuman = [];
                            try {
                                (src || []).forEach(code => {
                                    const cb = dropdown?.querySelector('.mitup-uniq-source-checkbox[value="' + code + '"]');
                                    const label = cb?.closest('label')?.querySelector('.mitup-uniq-multiselect-option-text')?.textContent || code;
                                    sourcesHuman.push(label);
                                });
                            } catch(e) {}
                            const hintText = sourcesHuman.length
                                ? `Информация о проверке уникальности:<br><br>Выбранные поля для проверки уникальности: ${sourcesHuman.join(', ')}`
                                : 'Информация о проверке недоступна';

                            const newButtonHTML = `
                                <button class="mitup-uniq-tab-btn active" data-uniq-tab="tab-uniq-${taskId}">
                                    Проверка №${taskId}
                                    <span 
                                        data-hint="${hintText.replace(/"/g, '&quot;')}"
                                        data-hint-html
                                        class="ui-hint">
                                    </span>
                                    <span class="mitup-uniq-tab-close" data-uniq-close-tab="${taskId}">&times;</span>
                                </button>
                            `;

                            const mainButton = tabButtonsContainer.querySelector('[data-uniq-tab="tab-uniq-main"]');
                            if (mainButton) {
                                mainButton.insertAdjacentHTML('afterend', newButtonHTML);
                            } else {
                                tabButtonsContainer.insertAdjacentHTML('afterbegin', newButtonHTML);
                            }
                            
                            // Инициализируем подсказки
                            BX.loadExt('ui.hint').then(function() {
                                BX.UI.Hint.init();
                            });

                            const newContentHTML = `
                                <div class="mitup-uniq-tab-content mitup-uniq-tab-response active" id="tab-uniq-${taskId}">
                                    <svg style="width:40px;height:40px;position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                                        <circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle>
                                        <circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                                    </svg>
                                </div>
                            `;

                            const mainTabContent = document.getElementById('tab-uniq-main');
                            if (mainTabContent) {
                                mainTabContent.insertAdjacentHTML('afterend', newContentHTML);
                            } else {
                                const tabsContainer = document.querySelector('.mitup-uniq-tabs');
                                if (tabsContainer) {
                                    tabsContainer.insertAdjacentHTML('beforeend', newContentHTML);
                                }
                            }

                            document.querySelectorAll('.mitup-uniq-tab-content').forEach(c => c.classList.remove('active'));
                            document.querySelectorAll('.mitup-uniq-tab-btn').forEach(b => b.classList.remove('active'));

                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Проверка уникальности успешно запущена!<br>Данные во вкладке будут обновляться автоматически каждые 10 секунд.',
                                    autoHideDelay: 5000
                                });
                            });

                            const resultsWrap = document.getElementById('mitup-uniq-results');
                            if (resultsWrap) {
                                resultsWrap.innerHTML = '';
                            }

                            Mitup.Unique.Events.initTabs();

                            const formattedResults = results.map(r => ({
                                ID: r.ID,
                                ELEMENT: r.ELEMENT,
                                RECORD_ID: r.RECORD_ID,
                                STATUS_ID: r.STATUS_ID,
                                UNIQUE_PERCENT: r.UNIQUE_PERCENT,
                                URLS: r.URLS,
                                URLS_JSON: r.URLS ? JSON.stringify(r.URLS) : null,
                                ERROR: r.ERROR || '',
                                TYPE: r.TYPE || type,
                                ID_IBLOCK: r.ID_IBLOCK || iblockId
                            }));

                            setTimeout(() => {
                                const newTabBtn = document.querySelector(`[data-uniq-tab="tab-uniq-${taskId}"]`);
                                if (newTabBtn) {
                                    newTabBtn.click();
                                } else {
                                    if (typeof Mitup.Unique.Events.loadUniqTabContent === 'function') {
                                        Mitup.Unique.Events.loadUniqTabContent(taskId, false, formattedResults, false);
                                    }
                                }
                            }, 100);
                        }).catch(function(err){
                            BX.closeWait();
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: 'Возникла ошибка: ' + (err.errors?.[0]?.message || err.message || 'Неизвестная ошибка'),
                                    autoHideDelay: 3000
                                });
                            });
                        });
                    }
                }
            }),
        ];
    };
})();

