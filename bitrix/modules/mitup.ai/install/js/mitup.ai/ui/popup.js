window.Mitup = window.Mitup || {};
Mitup.UI = Mitup.UI || {};

Mitup.UI.createPopup = function (data, response = "", modelSelected) {
    
    let fields = [];
    let models = [];
    let cleanedIds = (data.ids || []).map(id => id.replace(/\D/g, ''));

    if (data.fields && data.fields !== "undefined") {
        try { fields = JSON.parse(data.fields); } catch (e) { fields = []; }
    }
    if (data.models && data.models !== "undefined") {
        try { models = JSON.parse(data.models); } catch (e) { models = []; }
    }

    const content = Mitup.UI.renderPopupContent(data, fields, models, cleanedIds);
    const buttons = Mitup.UI.getPopupButtons(data, models);

    // Размер окна не должен превышать окно браузера
    const popupSize = Mitup.UI.getInitialPopupSize('generate');

    let popup = BX.PopupWindowManager.getPopupById('popup_generate');
    
    if (popup) {
        BX.ready(function(){
            if (!data.tasks) return;
            data.tasks.forEach(task => {
                if(response){
                    let gridId = `TASK_GRID_${task.ID}`;
                    let gridManager = BX.Main.gridManager;
                    let grid = gridManager.getInstanceById(gridId);

                    if (grid) {
                        grid.getPinHeader?.unfix?.();

                        grid.destroy?.();
                    }

                    let gridElem = document.getElementById(gridId);
                    if(gridElem) {
                        gridElem.remove();
                    }

                    let index = BX.Main.gridManager.getDataIndex(gridId);
                    if (index !== null) {
                        BX.Main.gridManager.data.splice(index, 1);
                    }
                    let settingsPopupId = `${gridId}-grid-settings-window`;
                    let existingSettingsPopup = BX.Main.PopupManager.getPopupById(settingsPopupId);
                    if (existingSettingsPopup) {
                        existingSettingsPopup.destroy();
                    }
                }
            });
        });
        popup.destroy();
    }

    popup = new BX.PopupWindow("popup_generate", null, {
        titleBar: "Массовая генерация с помощью MitupAI",
        width: popupSize.width,
        height: popupSize.height,
        autoHide: false,
        closeByEsc: true,
        draggable: { restrict: false, cursor: 'move' },
        overlay: true,
        closeIcon: { right: "10px", top: "10px" },
        content: content,
        buttons,
        events: {
            onPopupFirstShow: function () {
                Mitup.UI.initResizeHandlers(this.popupContainer);
            },
            onAfterPopupShow: function () {
                Mitup.UI.loadTaskGridExtensions();
                Mitup.UI.initTabs(modelSelected);
                Mitup.UI.initFullscreenToggle(this.popupContainer);

                const popupElement = this.popupContainer;

                if (popupElement.classList.contains('fullscreen-mode')) {
                    const fullscreenBtn = popupElement.querySelector('.fullscreen-toggle-btn');
                    if (fullscreenBtn) {
                        const svgRestore = `<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5 5H11V11H5V5Z" stroke="#c9c9c9" stroke-width="1.5"/><path d="M3 7V3H7" stroke="#c9c9c9" stroke-width="1.5"/><path d="M13 9V13H9" stroke="#c9c9c9" stroke-width="1.5"/></svg>`;
                        fullscreenBtn.innerHTML = svgRestore;
                    }

                    Mitup.UI.applyPopupFullscreen(popupElement);
                } else {
                    // Страховка: попап должен уместиться во вкладке и после финального
                    // позиционирования Bitrix (например, если окно браузера уже узкое)
                    Mitup.UI.clampPopupToViewport(popupElement, 'generate');
                }
                
                // Очищаем сохраненные позиции из localStorage (оставляем только размеры)
                localStorage.removeItem('mitup_popup_left');
                localStorage.removeItem('mitup_popup_top');

                if (popupElement) {
                    const constrainPosition = () => {
                        const rect = popupElement.getBoundingClientRect();
                        const maxLeft = window.innerWidth - rect.width;
                        const maxTop = window.innerHeight - rect.height;
                        
                        const computedStyle = window.getComputedStyle(popupElement);
                        let currentLeft = parseInt(computedStyle.left) || 0;
                        let currentTop = parseInt(computedStyle.top) || 0;
                        
                        let needUpdate = false;
                        
                        if (rect.left < 0) {
                            currentLeft = currentLeft - rect.left;
                            needUpdate = true;
                        }
                        if (rect.top < 0) {
                            currentTop = currentTop - rect.top;
                            needUpdate = true;
                        }
                        if (rect.left > maxLeft) {
                            currentLeft = currentLeft - (rect.left - maxLeft);
                            needUpdate = true;
                        }
                        if (rect.top > maxTop) {
                            currentTop = currentTop - (rect.top - maxTop);
                            needUpdate = true;
                        }
                        
                        if (needUpdate) {
                            popupElement.style.left = Math.max(0, currentLeft) + 'px';
                            popupElement.style.top = Math.max(0, currentTop) + 'px';
                        }
                    };
                    
                    let dragInterval;
                    
                    const mouseDownHandler = function(e) {
                        if (e.target.closest('.popup-window-titlebar')) {
                            dragInterval = setInterval(constrainPosition, 16);
                        }
                    };
                    
                    const mouseUpHandler = function() {
                        if (dragInterval) {
                            clearInterval(dragInterval);
                            dragInterval = null;
                            constrainPosition();
                        }
                    };
                    
                    popupElement.addEventListener('mousedown', mouseDownHandler);
                    document.addEventListener('mouseup', mouseUpHandler);
                    
                    popupElement._dragHandlers = {
                        mouseDownHandler: mouseDownHandler,
                        mouseUpHandler: mouseUpHandler,
                        dragInterval: dragInterval
                    };
                }
                
                setTimeout(() => {
                const overlay = document.querySelector('.popup-window-overlay');
                    if (overlay) {
                        overlay.addEventListener('click', function(e) {
                            if (e.target === overlay) {
                                // Закрываем все связанные модальные окна
                                const relatedPopupIds = [
                                    'regenerationModelPopup',
                                    'regenerationModelPopupMass',
                                    'setObjectPopup'
                                ];
                                
                                relatedPopupIds.forEach(popupId => {
                                    const relatedPopup = BX.PopupWindowManager.getPopupById(popupId);
                                    if (relatedPopup) {
                                        relatedPopup.destroy();
                                    }
                                });
                                
                                popup.destroy();
                                const body = document.querySelector('body');
                                if (body){
                                    body.style.overflow = 'auto';
                                }
                            }
                        });
                    }
                }, 100);
            },
            onPopupClose: function() {
                // Запоминаем запрос из поля, чтобы при следующем открытии окна
                // пользователь увидел свой текст, а не предыдущее состояние
                const promptElement = document.getElementById('prompt');
                if (promptElement) {
                    localStorage.setItem('PROMPT', promptElement.value);
                }

                // Закрываем все связанные модальные окна
                const relatedPopupIds = [
                    'regenerationModelPopup',
                    'regenerationModelPopupMass',
                    'setObjectPopup'
                ];
                
                relatedPopupIds.forEach(popupId => {
                    const popup = BX.PopupWindowManager.getPopupById(popupId);
                    if (popup) {
                        popup.destroy();
                    }
                });

                const popupElement = this.popupContainer;
                if (popupElement) {
                    Mitup.UI.persistPopupDimensions(popupElement, 'generate');
                    Mitup.UI.cleanupResizeHandlers(popupElement);
                }

                if (popupElement && popupElement._dragHandlers) {
                    const handlers = popupElement._dragHandlers;
                    
                    popupElement.removeEventListener('mousedown', handlers.mouseDownHandler);
                    document.removeEventListener('mouseup', handlers.mouseUpHandler);
                    
                    if (handlers.dragInterval) {
                        clearInterval(handlers.dragInterval);
                    }
                    
                    delete popupElement._dragHandlers;
                }
                
                if (BX && BX.Main && BX.Main.gridManager && Array.isArray(BX.Main.gridManager.data)) {
                    BX.Main.gridManager.data.slice().forEach(function(item) {
                        if (item.id && item.id.startsWith('TASK_GRID_')) {
                            const grid = BX.Main.gridManager.getInstanceById(item.id);
                            if (grid) {
                                try {
                                    grid.destroy();
                                } catch (e) {
                                    console.warn('Ошибка в grid.destroy:', e);
                                }                                
                            }
                            const settingsPopupId = `${item.id}-grid-settings-window`;
                            const existingSettingsPopup = BX.Main.PopupManager.getPopupById(settingsPopupId);
                            
                            if (existingSettingsPopup) {
                                existingSettingsPopup.destroy();
                            }
                            BX.Main.gridManager.data = BX.Main.gridManager.data.filter(function(i) {
                                return i.id !== item.id;
                            });
                        }
                        const body = document.querySelector('body');
                        if (body){
                            body.style.overflow = 'auto';
                        }
                    });
                }
            }
        }
    });

    popup.show();

    const titlebar = document.querySelector('.popup-window-titlebar');

    if (titlebar && data.isDemo) {
        const span = document.createElement('span');
        span.textContent = 'Демо-версия';
        span.className = 'mitup-demo';
        titlebar.appendChild(span);
    }

    if (titlebar && !titlebar.querySelector('.mitup-log-link')) {
        const logLink = document.createElement('a');
        logLink.className = 'ui-btn ui-btn-xs ui-btn-primary mitup-log-link';
        logLink.href = '/bitrix/admin/fileman_file_view.php?path=%2Fbitrix%2Fmodules%2Fmitup.ai%2Flogs%2Fmitup.ai.log.txt';
        logLink.target = '_blank';
        logLink.textContent = 'Посмотреть файл лога';
        titlebar.appendChild(logLink);
    }
};
