window.Mitup = window.Mitup || {};
Mitup.Unique = Mitup.Unique || {};

(function(){
    Mitup.Unique.openUniquePopup = function(options){
        const ids = Array.isArray(options?.ids) ? options.ids : (options?.id ? [options.id] : []);
        let type = '';
        if (options.info) {
            type = JSON.parse(options.info)['IBLOCK_TYPE_ID'] == 'xmlcatalog' &&  JSON.parse(options.info)['SECTION_PAGE_URL'] ? "S" : JSON.parse(options.info)['DETAIL_PAGE_URL'] ? "E" : JSON.parse(options.info)['TYPE'];
        } else {
            if (Array.isArray(ids) && ids.length > 0){
                let hasElements = ids.some(id => String(id).startsWith('E'));
                let hasSections = ids.some(id => String(id).startsWith('S'));

                let isXmlCatalog = false;

                if (!hasElements && !hasSections && options.rows){
                    hasSections = options.rows.some(row => row.info.section_id);
                    hasElements = options.rows.some(row => !row.info.section_id);
                    isXmlCatalog = true;
                } else if(!hasElements && !hasSections) {
                    let gridId = BX.Main.gridManager.data[0].id;
                    let grid = BX.Main.gridManager.getInstanceById(gridId);

                    let selectedData = ids.map(id => {
                        let row = grid.getRows().getById(id);
                        let node = row.getNode();
                
                        let action = node.dataset.defaultAction || '';
                        let info = {};
                
                        let match = action.match(/window\.location\s*=\s*['"]([^'"]+)['"]/);
                        if (match && match[1]) {
                            let url = new URL(match[1], window.location.origin);
                            let params = new URLSearchParams(url.search);
                
                            info = {
                                section_id: params.get('SECTION_ID'),
                                iblock_id: params.get('IBLOCK_ID'),
                                type: params.get('type'),
                                full_url: url.href
                            };
                        }
                
                        return {
                            id: id,
                            info: info
                        };
                    });
                    hasSections = selectedData.some(row => row.info.section_id);
                    hasElements = selectedData.some(row => !row.info.section_id);
                    isXmlCatalog = true;
                }

                if (hasElements && hasSections) {
                    alert('Нельзя одновременно выбирать разделы и элементы');
                    return;
                }

                type = hasElements ? 'E' : (hasSections ? 'S' : (options?.type === 'S' ? 'S' : 'E'));
            }
        }
        const cleanedIds = ids.map(id => String(id).replace(/\D/g, ''));
        const urlParams = new URLSearchParams(window.location.search);
        const iblockId = urlParams.get('IBLOCK_ID') || '';

        BX.showWait();
        BX.ajax.runAction('mitup:ai.modal.ModalActions.uniquenessInfo', {
            data: { id: parseInt(cleanedIds[0] || '0', 10) || 0, type: type }
        }).then(function(res){
            BX.closeWait();

            let fields = {};
            try { fields = JSON.parse(res.data.fields || '{}'); } catch(e) { fields = {}; }

            // Получаем последние 3 запроса на уникальность
            Mitup.Services.getUniquenessTasks().then(function(tasksRes){
                const tasks = tasksRes.data || [];
                
                const content = Mitup.Unique.UI.renderModal(ids, fields, cleanedIds, tasks, iblockId, type);
                const buttons = Mitup.Unique.getPopupButtons({ ids: ids, id: ids[0] }, type, iblockId);

                let popup = BX.PopupWindowManager.getPopupById('popup_unique');
                if (popup) { 
                    // Уничтожаем все гриды перед закрытием старого попапа
                    Mitup.Unique.Events.destroyAllGrids();
                    popup.destroy(); 
                }

                // Размер окна не должен превышать окно браузера
                const popupSize = Mitup.UI.getInitialPopupSize('unique');

                popup = new BX.PopupWindow('popup_unique', null, {
                    titleBar: 'Проверка уникальности MitupAI',
                    width: popupSize.width,
                    height: popupSize.height,
                    autoHide: false,
                    closeByEsc: true,
                    draggable: { restrict: false, cursor: 'move' },
                    overlay: true,
                    closeIcon: { right: '10px', top: '10px' },
                    content: content,
                    buttons: buttons,
                    events: {
                        onPopupFirstShow: function () {
                            if (window.Mitup && Mitup.UI && typeof Mitup.UI.initResizeHandlers === 'function') {
                                Mitup.UI.initResizeHandlers(this.popupContainer);
                            }
                        },
                        onAfterPopupShow: function () {
                            if (Mitup && Mitup.Unique && Mitup.Unique.Events && typeof Mitup.Unique.Events.initTabs === 'function') {
                                Mitup.Unique.Events.initTabs();
                            }

                            Mitup.UI.initFullscreenToggle(this.popupContainer);

                            const popupElement = this.popupContainer;
                            if (popupElement.classList.contains('fullscreen-mode')) {
                                const fullscreenBtn = popupElement.querySelector('.fullscreen-toggle-btn');
                                if (fullscreenBtn) {
                                    const svgRestore = `<svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5 5H11V11H5V5Z" stroke="#c9c9c9" stroke-width="1.5"/><path d="M3 7V3H7" stroke="#c9c9c9" stroke-width="1.5"/><path d="M13 9V13H9" stroke="#c9c9c9" stroke-width="1.5"/></svg>`;
                                    fullscreenBtn.innerHTML = svgRestore;
                                }

                                Mitup.UI.applyPopupFullscreen(popupElement);
                            }
                            
                            // Initialize ui.hint for tabs
                            BX.loadExt('ui.hint').then(function() {
                                BX.UI.Hint.init();
                            });

                            // Clear saved positions (keep only size)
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
                                    overlay.addEventListener('click', (e) => {
                                        if (e.target === overlay) {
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
                            const popupElement = this.popupContainer;
                            if (popupElement) {
                                Mitup.UI.persistPopupDimensions(popupElement, 'unique');
                                Mitup.UI.cleanupResizeHandlers(popupElement);
                            }

                            const body = document.querySelector('body');
                            if (body) {
                                body.style.overflow = 'auto';
                            }
                        }
                    }
                });
                
                // Добавляем обработчик закрытия попапа для очистки гридов
                popup.subscribe('onPopupClose', function() {
                    if (typeof Mitup !== 'undefined' && Mitup.Unique && Mitup.Unique.Events) {
                        // Останавливаем поллинг и уничтожаем гриды
                        Mitup.Unique.Events.stopPolling();
                        Mitup.Unique.Events.destroyAllGrids();
                    }
                    
                    const body = document.querySelector('body');
                    if (body) {
                        body.style.overflow = 'auto';
                    }
                });
                
                // Также подписываемся на onPopupDestroy для гарантированного восстановления скролла
                popup.subscribe('onPopupDestroy', function() {
                    const body = document.querySelector('body');
                    if (body) {
                        body.style.overflow = 'auto';
                    }
                });
                
                popup.show();

                setTimeout(() => {
                    const popupNode = popup.getPopupContainer ? popup.getPopupContainer() : popup.popupContainer;
                    if (popupNode) {
                        // Центрируем в пределах вкладки; размер попапа не больше окна браузера
                        Mitup.UI.centerPopupInViewport(popupNode, 'unique');
                    }
                }, 10);

                Mitup.Unique.Events.initMultiselect();
                Mitup.Unique.Events.initTabs();
            }).catch(function(err){
                console.error('Error loading uniqueness tasks:', err);
            });
        }).catch(function(){ BX.closeWait(); });
    }
})();
