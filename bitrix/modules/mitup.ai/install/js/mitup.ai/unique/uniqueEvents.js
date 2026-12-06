window.Mitup = window.Mitup || {};
Mitup.Unique = Mitup.Unique || {};
Mitup.Unique.Events = Mitup.Unique.Events || {};

let uniqPollingInterval = null;
let uniqPollingTabId = null;
let uniqPrevStatusMap = {};

(function(){
    // Универсально закрыть попап уникальности с остановкой поллинга и уничтожением гридов
    Mitup.Unique.Events.closeUniqPopup = function(){
        try {
            if (Mitup && Mitup.Unique && Mitup.Unique.Events) {
                Mitup.Unique.Events.stopPolling?.();
                Mitup.Unique.Events.destroyAllGrids?.();
            }
        } catch (e) { /* noop */ }
        const uniqPopup = BX.PopupWindowManager.getPopupById('popup_unique');
        if (uniqPopup) { 
            uniqPopup.destroy(); 
        }
        // Восстанавливаем скролл body
        const body = document.querySelector('body');
        if (body) {
            body.style.overflow = 'auto';
        }
    };
    function getSelectedSourceValues(){
        const checkboxes = document.querySelectorAll('.mitup-uniq-source-checkbox:checked');
        return Array.from(checkboxes).map(cb => cb.value);
    }

    Mitup.Unique.Events.initMultiselect = function(){
        const trigger = document.getElementById('uniq_source_trigger');
        const dropdown = document.getElementById('uniq_source_dropdown');
        const wrapper = document.getElementById('uniq_source_wrapper');

        function updateDisplay(){
            const selected = getSelectedSourceValues();
            const placeholderNode = trigger?.querySelector('.mitup-uniq-multiselect-placeholder, .mitup-uniq-multiselect-selected');
            if (!placeholderNode) return;
            if (selected.length === 0) {
                placeholderNode.textContent = 'Выберите источники данных...';
                placeholderNode.className = 'mitup-uniq-multiselect-placeholder';
            } else if (selected.length === 1) {
                const cb = dropdown?.querySelector('.mitup-uniq-source-checkbox[value="' + selected[0] + '"]');
                const label = cb?.closest('label')?.querySelector('.mitup-uniq-multiselect-option-text')?.textContent || selected[0];
                placeholderNode.textContent = label;
                placeholderNode.className = 'mitup-uniq-multiselect-selected';
            } else {
                placeholderNode.textContent = 'Выбрано: ' + selected.length;
                placeholderNode.className = 'mitup-uniq-multiselect-selected';
            }
        }

        if (trigger && dropdown && wrapper) {
            trigger.addEventListener('click', function(e){
                e.stopPropagation();
                e.preventDefault();
                const isOpen = dropdown.classList.contains('open');
                dropdown.classList.toggle('open', !isOpen);
                wrapper.classList.toggle('open', !isOpen);
            });
            document.addEventListener('click', function(e){
                if (!trigger.contains(e.target) && !dropdown.contains(e.target)) {
                    dropdown.classList.remove('open');
                    wrapper.classList.remove('open');
                }
            });
            document.addEventListener('keydown', function(e){
                if (e.key === 'Escape') {
                    dropdown.classList.remove('open');
                    wrapper.classList.remove('open');
                }
            });
        }

        const savedSources = localStorage.getItem('SELECTED_SOURCES');
        if (savedSources) {
            try {
                JSON.parse(savedSources).forEach(code => {
                    const cb = dropdown?.querySelector('.mitup-uniq-source-checkbox[value="' + code + '"]');
                    if (cb) cb.checked = true;
                });
            } catch(e) {}
        }

        dropdown?.querySelectorAll('.mitup-uniq-source-checkbox').forEach(cb => {
            cb.addEventListener('change', function(){
                const selected = getSelectedSourceValues();
                localStorage.setItem('SELECTED_SOURCES', JSON.stringify(selected));
                updateDisplay();
            });
        });

        updateDisplay();
    };

    function startUniqPolling(tabId){
        if (uniqPollingInterval) clearInterval(uniqPollingInterval);
        uniqPollingTabId = tabId;
        uniqPollingInterval = setInterval(function(){
            if (uniqPollingTabId === tabId) {
                Mitup.Services.getUniquenessByTask(tabId).then(function(response){
                    const responseData = response.data || {};
                    const results = responseData.results || response.data || [];
                    let needUpdate = false;

                    results.forEach(obj => {
                        const prev = uniqPrevStatusMap[obj.ID];
                        if (prev) {
                            const statusChanged = (prev.STATUS_ID !== obj.STATUS_ID);
                            const percentChanged = (prev.UNIQUE_PERCENT !== obj.UNIQUE_PERCENT);
                            const errorChanged = (prev.ERROR !== obj.ERROR);
                            const urlsChanged = (JSON.stringify(prev.URLS || []) !== JSON.stringify(obj.URLS || []));
                            
                            if (statusChanged && (prev.STATUS_ID == "0" || prev.STATUS_ID == "1") && (obj.STATUS_ID == "2" || obj.STATUS_ID == "3")) {
                                needUpdate = true;
                            } else if (percentChanged || errorChanged || urlsChanged) {
                                needUpdate = true;
                            }
                        } else {
                            needUpdate = true;
                        }
                        
                        uniqPrevStatusMap[obj.ID] = {
                            STATUS_ID: obj.STATUS_ID,
                            UNIQUE_PERCENT: obj.UNIQUE_PERCENT,
                            ERROR: obj.ERROR,
                            URLS: obj.URLS ? JSON.parse(JSON.stringify(obj.URLS)) : null
                        };
                    });

                    if (needUpdate) {
                        loadUniqTabContent(tabId, true, results, true);
                    }

                    const inProgress = results.some(task => task.STATUS_ID == "0" || task.STATUS_ID == "1");
                    if (!inProgress) {
                        stopUniqPolling();
                    }
                }).catch(function(err){
                    console.error('Error in polling:', err);
                });
            }
        }, 10000);
    }

    function stopUniqPolling(){
        if (uniqPollingInterval) {
            clearInterval(uniqPollingInterval);
            uniqPollingInterval = null;
            uniqPollingTabId = null;
        }
        uniqPrevStatusMap = {};
    }
    
    Mitup.Unique.Events.stopPolling = stopUniqPolling;

    function loadUniqTabContent(taskId, silent, infoByTaskData, isAction){
        const tabContainer = document.getElementById('tab-uniq-' + taskId);
        if (!tabContainer) return;

        const infoPromise = infoByTaskData
            ? Promise.resolve({ data: infoByTaskData })
            : Mitup.Services.getUniquenessByTask(taskId);

        infoPromise.then(function(response){
            const responseData = response.data || {};
            const results = responseData.results || response.data || [];
            
            // Update hint for this tab if sources_human is available
            if (responseData.sources_human) {
                const tabButton = document.querySelector(`.mitup-uniq-tab-btn[data-uniq-tab="tab-uniq-${taskId}"]`);
                if (tabButton) {
                    const hintElement = tabButton.querySelector('.ui-hint');
                    if (hintElement) {
                        const hintText = `Информация о проверке уникальности:<br><br>Выбранные поля для проверки уникальности: ${responseData.sources_human}`;
                        hintElement.setAttribute('data-hint', hintText);
                        hintElement.setAttribute('data-hint-html', '');
                        // Reinitialize hint
                        BX.loadExt('ui.hint').then(function() {
                            BX.UI.Hint.init();
                        });
                    }
                }
            }
            const type = results[0]?.TYPE || 'E';
            const iblockId = results[0]?.ID_IBLOCK || '';
            
            results.forEach(obj => {
                uniqPrevStatusMap[obj.ID] = {
                    STATUS_ID: obj.STATUS_ID,
                    UNIQUE_PERCENT: obj.UNIQUE_PERCENT,
                    ERROR: obj.ERROR,
                    URLS: obj.URLS ? JSON.parse(JSON.stringify(obj.URLS)) : null
                };
            });
            
            const hasLoading = results.some(r => (r.STATUS_ID == 0 || r.STATUS_ID == 1));
            if (!silent || (isAction && hasLoading)) {
                if (hasLoading) {
                    startUniqPolling(taskId);
                } else {
                    stopUniqPolling();
                }
            }

            const globalData = {
                elements: results,
                taskId: taskId,
                type: type,
                iblockId: iblockId
            };

            Mitup.Services.fetchUniquenessColumns(globalData)
            .then(function(columnsResponse){
                window.MitupUniquenessGrids = columnsResponse.data.grids;
                
                Mitup.Services.getUniquenessGrid(columnsResponse.data.grids)
                .then(function(gridResponse) {
                    if (tabContainer && gridResponse.data.html) {
                        const gridId = `UNIQUENESS_GRID_${taskId}`;
                        const existingGrid = BX.Main.gridManager.getById(gridId)?.instance;
                        
                        if (BX.Type.isObject(existingGrid) && isAction) {
                            existingGrid.reloadTable();
                            // После перезагрузки таблицы инициализируем resize panels и обновляем состояние кнопок
                            if (window.Mitup && Mitup.UI && typeof Mitup.UI.initResizePanels === 'function') {
                                setTimeout(() => {
                                    Mitup.UI.initResizePanels(taskId, 'unique', 'UNIQUENESS_GRID');
                                }, 200);
                            }
                            // Обновляем состояние кнопок после перезагрузки
                            setTimeout(() => {
                                Mitup.Unique.Events.updateMassButtonsState(taskId);
                            }, 300);
                        } else if (!BX.Type.isObject(existingGrid)) {
                            BX.Runtime.html(tabContainer, gridResponse.data.html);
                        }

                        BX.loadExt('main.core').then(() => {
                            BX.loadExt('main.core.events').then(() => {
                                Mitup.Unique.Events.initGridAjaxHook(
                                    taskId,
                                    gridResponse.data.additionalParams?.BACKEND_URL || window.location.href,
                                    () => window.MitupUniquenessGrids || []
                                );
                            // Привязываем обработчик клика по проценту уникальности
                            Mitup.Unique.Events.bindUniqPercentClicks();
                            // Привязываем кнопки действий в строках
                            Mitup.Unique.Events.bindGenerateButtons(type, iblockId);
                            Mitup.Unique.Events.bindRegenerateButtons(type, iblockId);
                            
                            // Инициализируем блокировку кнопок массовых действий
                            Mitup.Unique.Events.initMassButtonsState(taskId);
                            
                            if (window.Mitup && Mitup.UI && typeof Mitup.UI.initResizePanels === 'function') {
                                setTimeout(() => {
                                    Mitup.UI.initResizePanels(taskId, 'unique', 'UNIQUENESS_GRID');
                                }, 100);
                            }
                            });
                        });
                        
                    }
                }).catch(function(err){
                    console.error('Error loading uniqueness grid:', err);
                });
            }).catch(function(err){
                console.error('Error loading uniqueness columns:', err);
            });
        }).catch(function(err){
            console.error('Error loading uniqueness task:', err);
        });
    }

    // Вспомогательная функция для безопасного уничтожения одного грида
    function safeDestroyGrid(gridId) {
        if (!gridId) return;
        
        try {
            // Сначала уничтожаем все связанные попапы
            const settingsPopupId = `${gridId}-grid-settings-window`;
            if (BX && BX.Main && BX.Main.PopupManager) {
                try {
                    const existingSettingsPopup = BX.Main.PopupManager.getPopupById(settingsPopupId);
                    if (existingSettingsPopup) {
                        // Проверяем, что попап еще существует в DOM перед уничтожением
                        const popupContainer = existingSettingsPopup.popupContainer || existingSettingsPopup.contentContainer;
                        if (popupContainer && document.body.contains(popupContainer)) {
                            existingSettingsPopup.destroy();
                        } else {
                            // Если контейнер уже удален, просто удаляем из менеджера
                            try {
                                const popupIndex = BX.Main.PopupManager.getDataIndex(settingsPopupId);
                                if (popupIndex !== null && BX.Main.PopupManager.data) {
                                    BX.Main.PopupManager.data.splice(popupIndex, 1);
                                }
                            } catch (e) {
                                // Игнорируем ошибки
                            }
                        }
                    }
                } catch (e) {
                    // Игнорируем ошибки при уничтожении попапов
                }
            }
            
            // Уничтожаем грид
            const gridManager = BX.Main.gridManager;
            if (!gridManager) return;
            
            const grid = gridManager.getInstanceById(gridId);
            if (grid) {
                try {
                    // Проверяем, что элемент грида еще существует в DOM
                    const gridElem = document.getElementById(gridId);
                    if (!gridElem || !document.body.contains(gridElem)) {
                        // Если элемент уже удален, просто удаляем из менеджера
                        try {
                            const index = gridManager.getDataIndex(gridId);
                            if (index !== null) {
                                gridManager.data.splice(index, 1);
                            }
                        } catch (e) {
                            // Игнорируем ошибки
                        }
                        return;
                    }
                    
                    if (typeof grid.getPinHeader === 'function' && grid.getPinHeader) {
                        const pinHeader = grid.getPinHeader();
                        if (pinHeader && typeof pinHeader.unfix === 'function') {
                            pinHeader.unfix();
                        }
                    }
                } catch (e) {
                    // Игнорируем ошибки при откреплении заголовка
                }
                
                try {
                    if (typeof grid.destroy === 'function') {
                        // Обертываем в try-catch для перехвата ошибок внутри destroy
                        grid.destroy();
                    }
                } catch (e) {
                    // Игнорируем ошибки при уничтожении грида
                    console.warn('Error destroying grid:', e);
                }
            }
            
            // Удаляем элемент из DOM
            const gridElem = document.getElementById(gridId);
            if (gridElem && document.body.contains(gridElem)) {
                try {
                    gridElem.remove();
                } catch (e) {
                    // Игнорируем ошибки при удалении элемента
                }
            }
            
            // Удаляем из менеджера гридов
            try {
                const index = gridManager.getDataIndex(gridId);
                if (index !== null) {
                    gridManager.data.splice(index, 1);
                }
            } catch (e) {
                // Игнорируем ошибки при удалении из менеджера
            }
        } catch (e) {
            // Общая обработка ошибок
            console.warn('Error in safeDestroyGrid:', e);
        }
    }

    Mitup.Unique.Events.destroyAllGrids = function(){
        const gridManager = BX.Main.gridManager;
        if (!gridManager || !gridManager.data) return;
        
        const gridsToDestroy = [];
        gridManager.data.forEach(function(gridData) {
            if (gridData.id && gridData.id.indexOf('UNIQUENESS_GRID_') === 0) {
                gridsToDestroy.push(gridData.id);
            }
        });
        
        gridsToDestroy.forEach(function(gridId) {
            safeDestroyGrid(gridId);
        });
    };

    Mitup.Unique.Events.initTabs = function(){
        const tabButtonsContainer = document.querySelector('.mitup-uniq-tab-buttons');
        if (!tabButtonsContainer) return;
        
        if (tabButtonsContainer._uniqTabHandler) {
            tabButtonsContainer.removeEventListener('click', tabButtonsContainer._uniqTabHandler);
        }
        
        tabButtonsContainer._uniqTabHandler = function(e){
            const btn = e.target.closest('.mitup-uniq-tab-btn[data-uniq-tab]');
            if (!btn) return;
            
            if (e.target.closest('.mitup-uniq-tab-close')) return;
                
            const tabName = btn.dataset.uniqTab;
            
            let activeBtn = document.querySelector('.mitup-uniq-tab-btn.active');
            const activeTab = activeBtn?.dataset.uniqTab;

            if (activeTab && activeTab !== 'tab-uniq-main' && activeBtn !== btn) {
                const activeTabId = activeTab.match(/tab-uniq-(\d+)/)?.[1];
                
                if (activeTabId) {
                    const gridId = `UNIQUENESS_GRID_${activeTabId}`;
                    safeDestroyGrid(gridId);
                }
            }
            
            if (tabName === 'tab-uniq-main') {
                stopUniqPolling();
                document.querySelectorAll('.mitup-uniq-tab-content').forEach(c => c.classList.remove('active'));
                document.querySelectorAll('.mitup-uniq-tab-btn').forEach(b => b.classList.remove('active'));
                document.getElementById(tabName).classList.add('active');
                btn.classList.add('active');
                
                // Показываем кнопки попапа на основной вкладке
                const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
                popupButtons.forEach(el => el.style.display = 'inline-flex');
                
                return;
            }

            const match = tabName.match(/tab-uniq-(\d+)/);
            if (!match) return;
            const taskId = match[1];

            document.querySelectorAll('.mitup-uniq-tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.mitup-uniq-tab-btn').forEach(b => b.classList.remove('active'));
            
            // Скрываем кнопки попапа на вкладках с результатами
            const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
            popupButtons.forEach(el => el.style.display = 'none');
            
            const tabContainer = document.getElementById(tabName);
            if (tabContainer) {
                tabContainer.classList.add('active');
                btn.classList.add('active');
                tabContainer.innerHTML = '<svg style="width:40px;height:40px;position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg>';
                loadUniqTabContent(taskId, false);
            }
        };
        
        tabButtonsContainer.addEventListener('click', tabButtonsContainer._uniqTabHandler);

        if (tabButtonsContainer._uniqCloseHandler) {
            tabButtonsContainer.removeEventListener('click', tabButtonsContainer._uniqCloseHandler);
        }
        
        tabButtonsContainer._uniqCloseHandler = function(e){
            const closeBtn = e.target.closest('.mitup-uniq-tab-close');
            if (!closeBtn) return;
            
            e.stopPropagation();
            const taskId = closeBtn.dataset.uniqCloseTab;
                
            if (!taskId) return;

            BX.loadExt('ui.dialogs.messagebox').then(() => {
                BX.UI.Dialogs.MessageBox.show({
                    title: 'Удалить проверку?',
                    message: 'Все записи этой проверки будут удалены без возможности восстановления.',
                    modal: true,
                    buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                    okCaption: 'Удалить',
                    cancelCaption: 'Отмена',
                    onOk: function() {
                        deleteUniquenessTaskAndTab(taskId);
                        return true;
                    },
                    onCancel: function() { return true; }
                });
            });
        };
        
        tabButtonsContainer.addEventListener('click', tabButtonsContainer._uniqCloseHandler);

        const activeTab = document.querySelector('.mitup-uniq-tab-btn.active[data-uniq-tab^="tab-uniq-"]');
        if (activeTab && activeTab.dataset.uniqTab !== 'tab-uniq-main') {
            const match = activeTab.dataset.uniqTab.match(/tab-uniq-(\d+)/);
            if (match) {
                loadUniqTabContent(match[1], false);
            }
            
            // Скрываем кнопки попапа на вкладках с результатами
            const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
            popupButtons.forEach(el => el.style.display = 'none');
        } else {
            // Показываем кнопки попапа на основной вкладке
            const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
            popupButtons.forEach(el => el.style.display = 'inline-flex');
        }
    };

    Mitup.Unique.Events.bindCheckButton = function(ids, type, iblockId){
        const btn = document.getElementById('mitup-uniq-check');
        if (!btn) return;
        btn.addEventListener('click', function(){
            const src = getSelectedSourceValues();
            if (!src.length) {
                alert('Выберите источники данных');
                return;
            }
            localStorage.setItem('SELECTED_SOURCES', JSON.stringify(src));
            BX.showWait();
            BX.ajax.runAction('mitup:ai.modal.ModalActions.uniquenessCheck', {
                data: { id: ids, type: type, iblockId: iblockId, source: src }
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
                // Считаем только вкладки с номерами проверок (исключая главную tab-uniq-main)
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
                (function initNewTabButtonWithHint(){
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
                    BX.loadExt('ui.hint').then(function() { BX.UI.Hint.init(); });
                })();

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

                // Используем данные из ответа вместо запроса к БД
                // Преобразуем результаты в формат, который ожидает loadUniqTabContent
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
                        // Передаем данные из ответа напрямую, чтобы не делать запрос к БД
                        loadUniqTabContent(taskId, false, formattedResults, false);
                    }
                }, 100);
            }).catch(function(){ BX.closeWait(); });
        });
    };

    // Делегированный обработчик для кнопок перепроверки (работает даже после перезагрузки таблицы)
    Mitup.Unique.Events.bindRegenerateButtons = function(type, iblockId){
        // Удаляем старый обработчик, если он есть
        if (document._mitupUniqRegenerateBound) {
            document.removeEventListener('click', document._mitupUniqRegenerateHandler);
        }
        
        // Создаем новый обработчик с делегированием
        document._mitupUniqRegenerateHandler = function(e){
            const btn = e.target.closest('.mitup-uniq-regenerate');
            if (!btn) return;
            
            e.stopPropagation();
            const recordId = btn.dataset.recordId;
            if (!recordId) return;
            
            BX.showWait();
            BX.ajax.runAction('mitup:ai.modal.ModalActions.regenerationUniqueness', {
                data: { data: [{ id: recordId }] }
            }).then(function(r){
                BX.closeWait();
                if (r.data.status === 'success') {
                    const activeTab = document.querySelector('.mitup-uniq-tab-content.active');
                    const isMainTab = activeTab && activeTab.id === 'tab-uniq-main';
                    
                    if (!isMainTab) {
                        const tabMatch = activeTab?.id.match(/tab-uniq-(\d+)/);
                        if (tabMatch) {
                            const taskId = tabMatch[1];
                            
                            setTimeout(() => {
                                Mitup.Services.getUniquenessByTask(taskId).then(function(response){
                                    const responseData = response.data || {};
                                    const results = responseData.results || response.data || [];
                                    const gridId = `UNIQUENESS_GRID_${taskId}`;
                                    const existingGrid = BX.Main.gridManager.getById(gridId)?.instance;
                                    
                                    if (BX.Type.isObject(existingGrid)) {
                                        window.MitupUniquenessGrids = null;
                                        loadUniqTabContent(taskId, true, responseData, true);
                                        // Обновляем состояние кнопок после перезагрузки
                                        setTimeout(() => {
                                            Mitup.Unique.Events.updateMassButtonsState(taskId);
                                        }, 500);
                                    } else {
                                        loadUniqTabContent(taskId, false, responseData, false);
                                    }
                                }).catch(function(err){
                                    console.error('Error reloading uniqueness task:', err);
                                    const gridId = `UNIQUENESS_GRID_${taskId}`;
                                    const existingGrid = BX.Main.gridManager.getById(gridId)?.instance;
                                    if (BX.Type.isObject(existingGrid)) {
                                        existingGrid.reloadTable();
                                        // Обновляем состояние кнопок после перезагрузки
                                        setTimeout(() => {
                                            Mitup.Unique.Events.updateMassButtonsState(taskId);
                                        }, 400);
                                    }
                                });
                            }, 500);
                        }
                    }
                }
            }).catch(function(){ BX.closeWait(); });
        };
        
        document.addEventListener('click', document._mitupUniqRegenerateHandler);
        document._mitupUniqRegenerateBound = true;
    };

    // Массовая перепроверка выбранных записей уникальности
    Mitup.Unique.Events.handleMassRecheck = function(grid, taskId){
        if (!grid) return;
        const selectedRows = grid.getRows().getSelected();
        const selectedElementIds = selectedRows.map(r => String(r.getId())).filter(Boolean);
        if (selectedElementIds.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({ content: 'Выберите хотя бы одну строку для перепроверки', autoHideDelay: 3000 });
            });
            return;
        }
        // Получаем соответствие elementId -> recordId
        Mitup.Services.getUniquenessByTask(taskId).then(function(response){
            const responseData = response.data || {};
            const list = responseData.results || response.data || [];
            const mapElToRec = {};
            list.forEach(item => { mapElToRec[String(item.ID)] = item.RECORD_ID; });
            const recordIds = selectedElementIds.map(id => mapElToRec[id]).filter(Boolean);
            if (recordIds.length === 0) {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({ content: 'Не удалось сопоставить записи для перепроверки', autoHideDelay: 3000 });
                });
                return;
            }
            BX.showWait();
            BX.ajax.runAction('mitup:ai.modal.ModalActions.regenerationUniqueness', {
                data: { data: recordIds.map(id => ({ id })) }
            }).then(function(r){
                BX.closeWait();
                if (r.data && r.data.status === 'success') {
                    setTimeout(() => {
                        const gridId = `UNIQUENESS_GRID_${taskId}`;
                        const existingGrid = BX.Main.gridManager.getById(gridId)?.instance;
                        if (BX.Type.isObject(existingGrid)) {
                            existingGrid.reloadTable();
                            // Обновляем состояние кнопок после перезагрузки
                            setTimeout(() => {
                                Mitup.Unique.Events.updateMassButtonsState(taskId);
                            }, 400);
                        }
                    }, 300);
                }
            }).catch(function(){ BX.closeWait(); });
        });
    };

    // Делегированный обработчик для кнопок перегенерации (работает даже после перезагрузки таблицы)
    Mitup.Unique.Events.bindGenerateButtons = function(type, iblockId){
        // Удаляем старый обработчик, если он есть
        if (document._mitupUniqGenerateBound) {
            document.removeEventListener('click', document._mitupUniqGenerateHandler);
        }
        
        // Создаем новый обработчик с делегированием
        document._mitupUniqGenerateHandler = function(e){
            const btn = e.target.closest('.mitup-uniq-generate');
            if (!btn) return;
            
            e.stopPropagation();
            const elementId = btn.dataset.elementId;
            if (!elementId) return;

            let selectedSources = (function(){
                const src = localStorage.getItem('SELECTED_SOURCES');
                if (!src) return [];
                try { return JSON.parse(src); } catch(e){ return []; }
            })();
            if (selectedSources.length === 0) {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({ content: 'Выберите источники данных для генерации', autoHideDelay: 3000 });
                });
                return;
            }

            // Закрываем попап уникальности (с остановкой поллинга и очисткой гридов) и открываем окно генерации
            Mitup.Unique.Events.closeUniqPopup?.();
            if (window.Mitup && Mitup.Actions && typeof Mitup.Actions.openMitupListPopup === 'function') {
                const prefixedId = (type === 'S' ? 'S' : 'E') + String(elementId);
                Mitup.Actions.openMitupListPopup({ ids: [prefixedId], isSection: (type === 'S'), preselectSources: selectedSources });
            }
        };
        
        document.addEventListener('click', document._mitupUniqGenerateHandler);
        document._mitupUniqGenerateBound = true;
    };

    // Делегированный обработчик клика по проценту уникальности для показа попапа с URL
    Mitup.Unique.Events.bindUniqPercentClicks = function(){
        if (document._mitupUniqPercentBound) return;
        document._mitupUniqPercentBound = true;

        document.addEventListener('click', function(e){
            const link = e.target.closest('.mitup-uniq-percent-link');
            if (!link) return;
            e.preventDefault();
            try {
                const raw = link.getAttribute('data-urls') || '[]';
                const urls = JSON.parse(raw);
                const html = (window.Mitup && Mitup.Unique && Mitup.Unique.UI && typeof Mitup.Unique.UI.renderUrls === 'function')
                    ? Mitup.Unique.UI.renderUrls({ urls: urls })
                    : '<div style="padding: 12px;">Нет данных</div>';
                const contentHtml = '<div style="max-height:60vh;overflow:auto;padding:12px 16px;">' + html + '</div>';

                const popupId = 'mitup-uniq-urls-popup';
                let popup = BX.PopupWindowManager.getPopupById(popupId);
                if (popup) { popup.destroy(); }

                popup = new BX.PopupWindow(popupId, null, {
                    content: contentHtml,
                    titleBar: 'Найденные совпадения',
                    width: 700,
                    closeIcon: { right: '10px', top: '10px' },
                    lightShadow: true,
                    overlay: { backgroundColor: 'rgba(0,0,0,0.3)', opacity: 50 },
                    autoHide: true,
                    zIndex: 10050
                });
                popup.show();
            } catch(err) {
                console.error('Failed to open uniqueness URLs popup:', err);
            }
        });
    };

    Mitup.Unique.Events.initGridAjaxHook = function(taskId, backendUrl, getActualGridData) {
        let EventEmitter = BX.Event.EventEmitter;
        let sortUrl = null;

        try {
            const gridId = `UNIQUENESS_GRID_${taskId}`;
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

        const handlerName = `_onUniquenessGridBeforeRequest_${taskId}`;
        if (typeof Mitup.Unique.Events[handlerName] === 'function') {
            EventEmitter.unsubscribe('Grid::beforeRequest', Mitup.Unique.Events[handlerName]);
        }

        Mitup.Unique.Events[handlerName] = function(event) {
            const [, requestOptions] = event.getData();
            if (requestOptions.gridId === `UNIQUENESS_GRID_${taskId}`) {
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
                    // Сохраняем все параметры, особенно параметры пагинации (могут быть в формате UNIQUENESS_GRID_2=page-2)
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

        EventEmitter.subscribe('Grid::beforeRequest', Mitup.Unique.Events[handlerName]);
    };

    Mitup.Unique.Events.handleMassRegeneration = function(grid, type, iblockId){
        if (!grid) return;
        
        const selectedRows = grid.getRows().getSelected();
        const selectedRowsIds = selectedRows.map(row => {
            const rowId = row.getId();
            return rowId ? String(rowId) : '';
        }).filter(id => id !== '');

        if (selectedRowsIds.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Выберите хотя бы один элемент для перегенерации!',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        let selectedSources = getSelectedSourceValues();
        if (selectedSources.length === 0) {
            const savedSources = localStorage.getItem('SELECTED_SOURCES');
            if (savedSources) {
                try {
                    selectedSources = JSON.parse(savedSources);
                } catch(e) {}
            }
        }
        
        if (selectedSources.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Выберите источники данных для генерации',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        const elementIds = selectedRowsIds
            .map(elementId => {
                return elementId ? (type === 'S' ? 'S' : 'E') + elementId : null;
            })
            .filter(id => id !== null);

        if (elementIds.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Нет элементов для перегенерации',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        localStorage.setItem('SELECTED_SOURCES', JSON.stringify(selectedSources));

        Mitup.Unique.Events.closeUniqPopup?.();

        if (window.Mitup && Mitup.Actions && typeof Mitup.Actions.openMitupListPopup === 'function') {
            Mitup.Actions.openMitupListPopup({ 
                ids: elementIds, 
                isSection: (type === 'S'),
                preselectSources: selectedSources
            });
        }
    };

    // Вспомогательная функция для удаления задачи (используется при закрытии вкладки и при удалении последнего элемента)
    function deleteUniquenessTaskAndTab(taskId) {
        const gridId = `UNIQUENESS_GRID_${taskId}`;
        safeDestroyGrid(gridId);

        // Проверяем, была ли удалена активная вкладка (до удаления из DOM)
        const tabBtn = document.querySelector(`[data-uniq-tab="tab-uniq-${taskId}"]`);
        const wasActive = tabBtn && tabBtn.classList.contains('active');
        
        // Перед удалением находим все вкладки с номерами для определения следующей активной
        const allTabButtons = Array.from(document.querySelectorAll('.mitup-uniq-tab-btn[data-uniq-tab^="tab-uniq-"]'))
            .filter(btn => btn.dataset.uniqTab !== 'tab-uniq-main')
            .map(btn => {
                const match = btn.dataset.uniqTab.match(/tab-uniq-(\d+)/);
                return match ? { btn: btn, taskId: parseInt(match[1], 10) } : null;
            })
            .filter(item => item !== null)
            .sort((a, b) => b.taskId - a.taskId); // Сортируем по убыванию ID_TASK
        
        // Находим следующую вкладку (с меньшим ID_TASK) для переключения
        let nextActiveTabId = null;
        if (wasActive && allTabButtons.length > 0) {
            const deletedTaskIdNum = parseInt(taskId, 10);
            // Ищем вкладку с ID_TASK меньше удаляемой (следующую по порядку)
            const nextTab = allTabButtons.find(item => item.taskId < deletedTaskIdNum);
            if (nextTab) {
                nextActiveTabId = nextTab.taskId;
            }
        }
        
        // Удаляем вкладку из DOM
        const tabContent = document.getElementById(`tab-uniq-${taskId}`);
        if (tabBtn) tabBtn.remove();
        if (tabContent) tabContent.remove();

        // Если удалена активная вкладка — переключаемся на предыдущую или главную
        if (wasActive) {
            stopUniqPolling();
            document.querySelectorAll('.mitup-uniq-tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.mitup-uniq-tab-btn').forEach(b => b.classList.remove('active'));
            
            if (nextActiveTabId) {
                // Переключаемся на предыдущую вкладку
                const nextTabBtn = document.querySelector(`[data-uniq-tab="tab-uniq-${nextActiveTabId}"]`);
                const nextTabContent = document.getElementById(`tab-uniq-${nextActiveTabId}`);
                if (nextTabBtn) nextTabBtn.classList.add('active');
                if (nextTabContent) {
                    nextTabContent.classList.add('active');
                    // Загружаем контент вкладки, если он пустой
                    if (!nextTabContent.querySelector('.main-grid')) {
                        loadUniqTabContent(nextActiveTabId, false);
                    }
                }
                
                // Скрываем кнопки попапа на вкладках с результатами
                const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
                popupButtons.forEach(el => el.style.display = 'none');
            } else {
                // Переключаемся на главную
                const mainTab = document.getElementById('tab-uniq-main');
                const mainBtn = document.querySelector('[data-uniq-tab="tab-uniq-main"]');
                if (mainTab) mainTab.classList.add('active');
                if (mainBtn) mainBtn.classList.add('active');
                
                // Показываем кнопки попапа на основной вкладке
                const popupButtons = document.querySelectorAll('.popup-window-buttons .mitup-popup-button');
                popupButtons.forEach(el => el.style.display = 'inline-flex');
            }
        }

        // Удаляем записи задачи в БД
        Mitup.Services.deleteUniquenessTask(taskId).then(function(){
            
            // Восстанавливаем количество вкладок до 3, если их стало меньше
            const existingTabButtons = Array.from(document.querySelectorAll('.mitup-uniq-tab-btn[data-uniq-tab^="tab-uniq-"]'))
                .filter(btn => btn.dataset.uniqTab !== 'tab-uniq-main');
            
            if (existingTabButtons.length < 3) {
                Mitup.Services.getUniquenessTasks().then(function(tasksRes){
                    const tasks = tasksRes.data || [];
                    const openTaskIds = existingTabButtons
                        .map(btn => {
                            const match = btn.dataset.uniqTab.match(/tab-uniq-(\d+)/);
                            return match ? parseInt(match[1], 10) : null;
                        })
                        .filter(id => id !== null);
                    const candidate = tasks.find(t => openTaskIds.indexOf(t.ID_TASK) === -1);
                    
                    if (candidate) {
                        const newTaskId = candidate.ID_TASK;
                        const tabButtonsContainer2 = document.querySelector('.mitup-uniq-tab-buttons');
                        
                        const hintText = candidate.SOURCES_HUMAN 
                            ? `Информация о проверке уникальности:<br><br>Выбранные поля для проверки уникальности: ${candidate.SOURCES_HUMAN}`
                            : 'Информация о проверке недоступна';
                        
                        const newButtonHTML = `
                            <button class="mitup-uniq-tab-btn" data-uniq-tab="tab-uniq-${newTaskId}">
                                Проверка №${newTaskId}
                                <span 
                                    data-hint="${hintText.replace(/"/g, '&quot;')}"
                                    data-hint-html
                                    class="ui-hint">
                                </span>
                                <span class="mitup-uniq-tab-close" data-uniq-close-tab="${newTaskId}">&times;</span>
                            </button>
                        `;
                        
                        // Находим последнюю вкладку по позиции в DOM (не по ID_TASK)
                        if (existingTabButtons.length > 0) {
                            // Берём последний элемент из массива (он уже в порядке DOM)
                            const lastTabBtn = existingTabButtons[existingTabButtons.length - 1];
                            lastTabBtn.insertAdjacentHTML('afterend', newButtonHTML);
                            
                            // Initialize hint for new button
                            BX.loadExt('ui.hint').then(function() {
                                BX.UI.Hint.init();
                            });
                            
                            // Находим ID последней вкладки для вставки контента
                            const lastTabMatch = lastTabBtn.dataset.uniqTab.match(/tab-uniq-(\d+)/);
                            if (lastTabMatch) {
                                const lastTabId = lastTabMatch[1];
                                const lastTabContent = document.getElementById(`tab-uniq-${lastTabId}`);
                                if (lastTabContent) {
                                    const newContentHTML = `
                                        <div class="mitup-uniq-tab-content mitup-uniq-tab-response" id="tab-uniq-${newTaskId}"></div>
                                    `;
                                    lastTabContent.insertAdjacentHTML('afterend', newContentHTML);
                                }
                            }
                        } else {
                            // Если нет других вкладок, добавляем после главной
                            const mainButton = tabButtonsContainer2.querySelector('[data-uniq-tab="tab-uniq-main"]');
                            if (mainButton) {
                                mainButton.insertAdjacentHTML('afterend', newButtonHTML);
                            } else {
                                tabButtonsContainer2.insertAdjacentHTML('afterbegin', newButtonHTML);
                            }
                            
                            const newContentHTML = `
                                <div class="mitup-uniq-tab-content mitup-uniq-tab-response" id="tab-uniq-${newTaskId}"></div>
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
                            
                            // Initialize hint for new button
                            BX.loadExt('ui.hint').then(function() {
                                BX.UI.Hint.init();
                            });
                        }
                        
                        // Переинициализируем обработчики вкладок
                        Mitup.Unique.Events.initTabs();
                    }
                }).catch(function(err){ console.error('Error fetching tasks after delete:', err); });
            }
        }).catch(function(err){ console.error('Error deleting uniqueness task:', err); });
    }

    // Функция для удаления одной записи уникальности
    window.deleteUniquenessRecord = function(ids) {
        if (!Array.isArray(ids) || ids.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Не указаны записи для удаления',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        BX.loadExt('ui.dialogs.messagebox').then(() => {
            BX.UI.Dialogs.MessageBox.show({
                title: 'Удалить запись?',
                message: 'Запись будет удалена без возможности восстановления.',
                modal: true,
                buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                okCaption: 'Удалить',
                cancelCaption: 'Отмена',
                onOk: async function() {
                    BX.showWait();
                    try {
                        const activeTab = document.querySelector('.mitup-uniq-tab-content.active');
                        const tabMatch = activeTab?.id.match(/tab-uniq-(\d+)/);
                        const taskId = tabMatch ? tabMatch[1] : null;
                        
                        const response = await Mitup.Services.deleteUniquenessRecords(ids);
                        BX.closeWait();
                        
                        if (response.data && response.data.status === 'success') {
                            // Проверяем, остались ли еще записи в задаче
                            if (taskId) {
                                try {
                                    const taskResponse = await Mitup.Services.getUniquenessByTask(taskId);
                                    const taskData = taskResponse.data || {};
                                    const remainingResults = taskData.results || taskData || [];
                                    
                                    if (remainingResults.length === 0) {
                                        // Если записей не осталось, удаляем задачу полностью
                                        BX.loadExt('ui.notification').then(() => {
                                            BX.UI.Notification.Center.notify({
                                                content: 'Запись удалена. Задача удалена, так как в ней не осталось записей.',
                                                autoHideDelay: 3000
                                            });
                                        });
                                        deleteUniquenessTaskAndTab(taskId);
                                    } else {
                                        // Если записи остались, перезагружаем таблицу
                                        BX.loadExt('ui.notification').then(() => {
                                            BX.UI.Notification.Center.notify({
                                                content: 'Запись успешно удалена',
                                                autoHideDelay: 3000
                                            });
                                        });
                                        
                                        const gridId = `UNIQUENESS_GRID_${taskId}`;
                                        const grid = BX.Main.gridManager.getInstanceById(gridId);
                                        if (grid) {
                                            grid.reloadTable();
                                            // Обновляем состояние кнопок после перезагрузки
                                            setTimeout(() => {
                                                Mitup.Unique.Events.updateMassButtonsState(taskId);
                                            }, 400);
                                        }
                                    }
                                } catch (err) {
                                    // В случае ошибки просто перезагружаем таблицу
                                    console.error('Error checking remaining records:', err);
                                    const gridId = `UNIQUENESS_GRID_${taskId}`;
                                    const grid = BX.Main.gridManager.getInstanceById(gridId);
                                    if (grid) {
                                        grid.reloadTable();
                                        // Обновляем состояние кнопок после перезагрузки
                                        setTimeout(() => {
                                            Mitup.Unique.Events.updateMassButtonsState(taskId);
                                        }, 400);
                                    }
                                }
                            } else {
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: 'Запись успешно удалена',
                                        autoHideDelay: 3000
                                    });
                                });
                            }
                        } else {
                            const errorMsg = response.data && response.data.message ? response.data.message : 'Ошибка при удалении';
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: errorMsg,
                                    autoHideDelay: 5000
                                });
                            });
                        }
                    } catch (error) {
                        BX.closeWait();
                        const errorMsg = error.errors && error.errors[0] && error.errors[0].message ? error.errors[0].message : 'Ошибка при удалении';
                        BX.loadExt('ui.notification').then(() => {
                            BX.UI.Notification.Center.notify({
                                content: errorMsg,
                                autoHideDelay: 5000
                            });
                        });
                    }
                },
                onCancel: function() { return true; }
            });
        });
    };

    // Массовое удаление записей уникальности
    Mitup.Unique.Events.handleMassDelete = async function(grid, taskId) {
        if (!grid) return;
        
        const selectedRows = grid.getRows().getSelected();
        const selectedElementIds = selectedRows.map(r => String(r.getId())).filter(Boolean);
        if (selectedElementIds.length === 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Выберите хотя бы одну запись для удаления!',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        // Получаем соответствие elementId -> recordId
        try {
            const taskResponse = await Mitup.Services.getUniquenessByTask(taskId);
            const taskData = taskResponse.data || {};
            const list = taskData.results || taskData || [];
            const mapElToRec = {};
            list.forEach(item => { mapElToRec[String(item.ID)] = item.RECORD_ID; });
            const selectedRecordIds = selectedElementIds.map(id => mapElToRec[id]).filter(Boolean);
            
            if (selectedRecordIds.length === 0) {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({
                        content: 'Не удалось сопоставить записи для удаления',
                        autoHideDelay: 3000
                    });
                });
                return;
            }

            BX.loadExt('ui.dialogs.messagebox').then(() => {
                BX.UI.Dialogs.MessageBox.show({
                    title: 'Удалить записи?',
                    message: 'Выбранные записи будут удалены без возможности восстановления.',
                    modal: true,
                    buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                    okCaption: 'Удалить',
                    cancelCaption: 'Отмена',
                    onOk: async function() {
                        BX.showWait();
                        try {
                            const response = await Mitup.Services.deleteUniquenessRecords(selectedRecordIds);
                            BX.closeWait();
                            
                            if (response.data && response.data.status === 'success') {
                                // Проверяем, остались ли еще записи в задаче
                                try {
                                    const taskResponse = await Mitup.Services.getUniquenessByTask(taskId);
                                    const taskData = taskResponse.data || {};
                                    const remainingResults = taskData.results || taskData || [];
                                    
                                    if (remainingResults.length === 0) {
                                        // Если записей не осталось, удаляем задачу полностью
                                        BX.loadExt('ui.notification').then(() => {
                                            BX.UI.Notification.Center.notify({
                                                content: 'Записи удалены. Задача удалена, так как в ней не осталось записей.',
                                                autoHideDelay: 3000
                                            });
                                        });
                                        deleteUniquenessTaskAndTab(taskId);
                                    } else {
                                        // Если записи остались, перезагружаем таблицу
                                        BX.loadExt('ui.notification').then(() => {
                                            BX.UI.Notification.Center.notify({
                                                content: 'Записи успешно удалены',
                                                autoHideDelay: 3000
                                            });
                                        });
                                        
                                        const gridId = `UNIQUENESS_GRID_${taskId}`;
                                        const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
                                        if (gridInstance) {
                                            gridInstance.reloadTable();
                                            // Обновляем состояние кнопок после перезагрузки
                                            setTimeout(() => {
                                                Mitup.Unique.Events.updateMassButtonsState(taskId);
                                            }, 400);
                                        }
                                    }
                                } catch (err) {
                                    // В случае ошибки просто перезагружаем таблицу
                                    console.error('Error checking remaining records:', err);
                                    const gridId = `UNIQUENESS_GRID_${taskId}`;
                                    const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
                                    if (gridInstance) {
                                        gridInstance.reloadTable();
                                        // Обновляем состояние кнопок после перезагрузки
                                        setTimeout(() => {
                                            Mitup.Unique.Events.updateMassButtonsState(taskId);
                                        }, 400);
                                    }
                                }
                            } else {
                                const errorMsg = response.data && response.data.message ? response.data.message : 'Ошибка при удалении';
                                BX.loadExt('ui.notification').then(() => {
                                    BX.UI.Notification.Center.notify({
                                        content: errorMsg,
                                        autoHideDelay: 5000
                                    });
                                });
                            }
                        } catch (error) {
                            BX.closeWait();
                            const errorMsg = error.errors && error.errors[0] && error.errors[0].message ? error.errors[0].message : 'Ошибка при удалении';
                            BX.loadExt('ui.notification').then(() => {
                                BX.UI.Notification.Center.notify({
                                    content: errorMsg,
                                    autoHideDelay: 5000
                                });
                            });
                        }
                    },
                    onCancel: function() { return true; }
                });
            });
        } catch (err) {
            console.error('Error getting task data for mass delete:', err);
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Ошибка при получении данных задачи',
                    autoHideDelay: 3000
                });
            });
        }
    };

    // Функция для получения кнопок массовых действий в окне уникальности
    function getUniquenessMassActionButtons() {
        const ids = [
            'uniqueness_grid_mass_recheck',
            'uniqueness_grid_regenerate',
            'uniqueness_grid_delete'
        ];
        const found = ids
            .map(id => document.getElementById(id))
            .filter(Boolean);
        return found;
    }

    // Функция для установки состояния кнопок
    function setUniquenessButtonState(buttons, disabled) {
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

    // Функция для обновления состояния кнопок массовых действий на основе выбранных строк
    Mitup.Unique.Events.updateMassButtonsStateBySelection = function(taskId) {
        const gridId = `UNIQUENESS_GRID_${taskId}`;
        const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
        if (!gridInstance) return;

        const selectedRows = gridInstance.getRows().getSelected();
        
        // Если строки не выбраны, разблокируем все кнопки
        if (selectedRows.length === 0) {
            setUniquenessButtonState(getUniquenessMassActionButtons(), false);
            return;
        }

        // Получаем ID выбранных строк
        const selectedIds = selectedRows.map(row => String(row.getId())).filter(Boolean);
        
        // Получаем данные задачи для проверки статусов
        Mitup.Services.getUniquenessByTask(taskId).then(function(response) {
            const responseData = response.data || {};
            const results = responseData.results || response.data || [];
            
            if (!Array.isArray(results) || results.length === 0) {
                setUniquenessButtonState(getUniquenessMassActionButtons(), false);
                return;
            }
            
            // Фильтруем выбранные записи
            const selectedTasks = results.filter(task => 
                selectedIds.includes(String(task.ID))
            );
            
            // Проверяем, есть ли записи со статусом 0 или 1 (в процессе) - блокируем все кнопки
            const hasBlockingStatus = selectedTasks.some(task => 
                task.STATUS_ID == "0" || task.STATUS_ID == "1"
            );
            
            // Блокируем/разблокируем кнопки массовых действий
            if (hasBlockingStatus) {
                // Блокируем все кнопки для статусов 0 и 1
                setUniquenessButtonState(getUniquenessMassActionButtons(), true);
            } else {
                // Разблокируем все кнопки
                setUniquenessButtonState(getUniquenessMassActionButtons(), false);
            }
        }).catch(function(err) {
            console.error('Error updating uniqueness mass buttons state:', err);
            // В случае ошибки разблокируем кнопки
            setUniquenessButtonState(getUniquenessMassActionButtons(), false);
        });
    };

    // Функция для обновления состояния кнопок массовых действий (асинхронная версия)
    Mitup.Unique.Events.updateMassButtonsState = async function(taskId) {
        const gridId = `UNIQUENESS_GRID_${taskId}`;
        const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
        if (!gridInstance) return;

        const selectedRows = gridInstance.getRows().getSelected();
        const selectedIds = selectedRows.map(row => String(row.getId())).filter(Boolean);
        
        if (selectedIds.length === 0) {
            setUniquenessButtonState(getUniquenessMassActionButtons(), false);
            return;
        }

        try {
            const response = await Mitup.Services.getUniquenessByTask(taskId);
            const responseData = response.data || {};
            const results = responseData.results || response.data || [];
            
            if (!Array.isArray(results) || results.length === 0) {
                setUniquenessButtonState(getUniquenessMassActionButtons(), false);
                return;
            }

            // Проверяем, есть ли выбранные записи со статусом 0 или 1 (в процессе)
            const hasBlockingStatus = results.some(task =>
                selectedIds.includes(String(task.ID)) && (task.STATUS_ID == "0" || task.STATUS_ID == "1")
            );

            if (hasBlockingStatus) {
                // Блокируем все кнопки для статусов 0 и 1
                setUniquenessButtonState(getUniquenessMassActionButtons(), true);
            } else {
                // Разблокируем все кнопки
                setUniquenessButtonState(getUniquenessMassActionButtons(), false);
            }
        } catch (e) {
            console.error('Error updating uniqueness mass buttons state:', e);
            // В случае ошибки разблокируем кнопки
            setUniquenessButtonState(getUniquenessMassActionButtons(), false);
        }
    };

    // Инициализация блокировки кнопок массовых действий
    Mitup.Unique.Events.initMassButtonsState = function(taskId) {
        const gridId = `UNIQUENESS_GRID_${taskId}`;
        const EventEmitter = BX.Event.EventEmitter;
        
        // Подписываемся на события выбора/снятия выбора строк
        const handlerName = `_onUniquenessMassButtonsSelect_${taskId}`;
        if (typeof Mitup.Unique.Events[handlerName] === 'function') {
            EventEmitter.unsubscribe('Grid::selectRow', Mitup.Unique.Events[handlerName]);
            EventEmitter.unsubscribe('Grid::unselectRow', Mitup.Unique.Events[handlerName]);
            EventEmitter.unsubscribe('Grid::allRowsSelected', Mitup.Unique.Events[handlerName]);
            EventEmitter.unsubscribe('Grid::allRowsUnselected', Mitup.Unique.Events[handlerName]);
            EventEmitter.unsubscribe('Grid::updated', Mitup.Unique.Events[handlerName]);
        }

        // Обработчик выбора строк
        Mitup.Unique.Events[handlerName] = function(event) {
            const eventData = event.getData();
            if (eventData && eventData[0]) {
                const containerId = eventData[0].containerId || eventData[0].parent?.containerId;
                if (containerId === gridId) {
                    Mitup.Unique.Events.updateMassButtonsStateBySelection(taskId);
                }
            }
        };

        // Обработчик обновления грида
        const updateHandlerName = `_onUniquenessMassButtonsUpdate_${taskId}`;
        Mitup.Unique.Events[updateHandlerName] = function() {
            Mitup.Unique.Events.updateMassButtonsState(taskId);
        };

        EventEmitter.subscribe('Grid::selectRow', Mitup.Unique.Events[handlerName]);
        EventEmitter.subscribe('Grid::unselectRow', Mitup.Unique.Events[handlerName]);
        EventEmitter.subscribe('Grid::allRowsSelected', Mitup.Unique.Events[handlerName]);
        EventEmitter.subscribe('Grid::allRowsUnselected', Mitup.Unique.Events[handlerName]);
        EventEmitter.subscribe('Grid::updated', Mitup.Unique.Events[updateHandlerName]);

        // Инициализируем состояние кнопок при загрузке
        setTimeout(() => {
            Mitup.Unique.Events.updateMassButtonsState(taskId);
        }, 100);
    };
})();


