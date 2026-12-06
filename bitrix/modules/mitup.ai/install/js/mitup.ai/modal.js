window.Mitup = window.Mitup || {};
Mitup.Actions = Mitup.Actions || {};
Mitup.Grid = Mitup.Grid || {};

/** Чекбокс «для всех» в панели грида, не чекбокс в шапке. */
Mitup.Grid.isForAllRecordsSelected = function(gridId) {
    if (!gridId) {
        return false;
    }
    try {
        var checkbox = null;
        var root = document.getElementById(gridId);
        if (root) {
            checkbox = root.querySelector('.main-grid-for-all-checkbox');
        }
        if (!checkbox && BX && BX.Main && BX.Main.gridManager) {
            var grid = BX.Main.gridManager.getInstanceById(gridId);
            if (grid && typeof grid.getContainer === 'function') {
                var container = grid.getContainer();
                if (container && container.querySelector) {
                    checkbox = container.querySelector('.main-grid-for-all-checkbox');
                }
            }
        }
        if (!checkbox) {
            checkbox = document.getElementById('actallrows_' + gridId);
        }
        if (!checkbox) {
            checkbox = document.querySelector('input[name="action_all_rows_' + gridId + '"]');
        }
        return !!(checkbox && checkbox.checked);
    } catch (e) {
        return false;
    }
};

Mitup.Actions = {
    elementAction: function(data) {
        BX.showWait();
        let type = JSON.parse(data.info)['IBLOCK_TYPE_ID'] == 'xmlcatalog' &&  JSON.parse(data.info)['SECTION_PAGE_URL'] ? "S" : JSON.parse(data.info)['DETAIL_PAGE_URL'] ? "E" : JSON.parse(data.info)['TYPE'];
        Mitup.Services.fetchElementInfo(data.id, type)
            .then(function(response) {
                if (response.error === 'DEMO_EXPIRED') {
                    BX.closeWait();
                    alert('Демо-версия истекла. Доступ к модальному окну ограничен.');
                    return;
                }

                // Проверяем ошибки получения списка моделей
                if (response.data && response.data.models) {
                    let modelsSafe;
                    try {
                        modelsSafe = JSON.parse(response.data.models);
                    } catch (e) {
                        modelsSafe = null;
                    }

                    const timeoutMsg = 'Истекло время ожидания ответа списка моделей';
                    const apiKeyErrorMsg = 'API key not found';

                    // Формат: ["API key not found"] или ["Истекло время ..."]
                    if (Array.isArray(modelsSafe)) {
                        if (modelsSafe[0] === apiKeyErrorMsg) {
                            BX.closeWait();
                            alert('API ключ не заполнен!');
                            return;
                        }
                        if (modelsSafe[0] === timeoutMsg) {
                            BX.closeWait();
                            alert(timeoutMsg);
                            return;
                        }
                    }

                    // Формат: { error: "..." }
                    if (modelsSafe && typeof modelsSafe === 'object' && modelsSafe.error) {
                        if (modelsSafe.error === apiKeyErrorMsg) {
                            BX.closeWait();
                            alert('API ключ не заполнен!');
                            return;
                        }
                        if (modelsSafe.error === timeoutMsg) {
                            BX.closeWait();
                            alert(timeoutMsg);
                            return;
                        }
                    }
                }

                if (response.data.allModels) {
                    try {
                        var allModelsParsed = JSON.parse(response.data.allModels);
                        if (allModelsParsed && allModelsParsed.error === 'Неверный API-ключ') {
                            BX.closeWait();
                            alert('Неверный API-ключ! Проверьте правильность ключа в настройках модуля.');
                            return;
                        }
                        if (allModelsParsed && allModelsParsed.error === 'Истекло время ожидания ответа списка моделей') {
                            BX.closeWait();
                            alert('Истекло время ожидания ответа списка моделей');
                            return;
                        }
                    } catch (e) {
                        // ignore parse error
                    }
                }

                if (response.data.models && response.data.models == '["API key not found"]') {
                    BX.closeWait();
                    alert('API ключ не заполнен!');
                    return;
                }

                window.MitupGrids = response.data.grids;
                window.MitupGlobalData = response.data;
                window.MitupModelSelected = response.data.modelSelected;
                Mitup.UI.createPopup(response.data, response.data.grids, response.data.modelSelected);
                BX.closeWait();
            })
            .catch(function(error) {
                BX.closeWait();
                console.error(error);
            });
    },
    openMitupListPopup: function(data){
        if (Array.isArray(data.ids) && data.ids.length > 0){
            let hasElements = data.ids.some(id => id.startsWith('E'));
            let hasSections = data.ids.some(id => id.startsWith('S'));

            let isXmlCatalog = false;

            if (!hasElements && !hasSections && data.rows){
                hasSections = data.rows.some(row => row.info.section_id);
                hasElements = data.rows.some(row => !row.info.section_id);
                isXmlCatalog = true;
            } else if(!hasElements && !hasSections) {
                let gridId = BX.Main.gridManager.data[0].id;
                let grid = BX.Main.gridManager.getInstanceById(gridId);

                let selectedData = data.ids.map(id => {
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

            BX.showWait();

            if (hasElements && isXmlCatalog == false){
                Mitup.Services.fetchElementInfo(data.ids[0].substring(1), "E")
                .then(function(response){
                    if (response.error === 'DEMO_EXPIRED') {
                        BX.closeWait();
                        alert('Демо-версия истекла. Доступ к модальному окну ограничен.');
                        return;
                    }

                    // Проверяем ошибки получения списка моделей
                    if (response.data && response.data.models) {
                        let modelsSafe;
                        try {
                            modelsSafe = JSON.parse(response.data.models);
                        } catch (e) {
                            modelsSafe = null;
                        }

                        const timeoutMsg = 'Истекло время ожидания ответа списка моделей';
                        const apiKeyErrorMsg = 'API key not found';

                        if (Array.isArray(modelsSafe)) {
                            if (modelsSafe[0] === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe[0] === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }

                        if (modelsSafe && typeof modelsSafe === 'object' && modelsSafe.error) {
                            if (modelsSafe.error === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe.error === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }
                    }

                    if (response.data.allModels) {
                        try {
                            var allModelsParsed = JSON.parse(response.data.allModels);
                            if (allModelsParsed && allModelsParsed.error === 'Неверный API-ключ') {
                                BX.closeWait();
                                alert('Неверный API-ключ! Проверьте правильность ключа в настройках модуля.');
                                return;
                            }
                            if (allModelsParsed && allModelsParsed.error === 'Истекло время ожидания ответа списка моделей') {
                                BX.closeWait();
                                alert('Истекло время ожидания ответа списка моделей');
                                return;
                            }
                        } catch (e) {
                            // ignore parse error
                        }
                    }

                    delete response.data.id;
                    response.data.ids = data.ids;
                    window.MitupGrids = response.data.grids;
                    window.MitupGlobalData = response.data;
                    window.MitupModelSelected = response.data.modelSelected;
                    response.data.type = "E";
                    Mitup.UI.createPopup(response.data, response.data.grids, response.data.modelSelected);
                    BX.closeWait();
                })
                .catch(function(error) {
                    BX.closeWait();
                    console.error(error);
                });
            } else if (hasSections && isXmlCatalog == false){
                Mitup.Services.fetchElementInfo(data.ids[0].substring(1), "S")
                .then(function(response){
                    if (response.error === 'DEMO_EXPIRED') {
                        BX.closeWait();
                        alert('Демо-версия истекла. Доступ к модальному окну ограничен.');
                        return;
                    }

                    // Проверяем ошибки получения списка моделей
                    if (response.data && response.data.models) {
                        let modelsSafe;
                        try {
                            modelsSafe = JSON.parse(response.data.models);
                        } catch (e) {
                            modelsSafe = null;
                        }

                        const timeoutMsg = 'Истекло время ожидания ответа списка моделей';
                        const apiKeyErrorMsg = 'API key not found';

                        if (Array.isArray(modelsSafe)) {
                            if (modelsSafe[0] === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe[0] === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }

                        if (modelsSafe && typeof modelsSafe === 'object' && modelsSafe.error) {
                            if (modelsSafe.error === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe.error === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }
                    }

                    if (response.data.allModels) {
                        try {
                            var allModelsParsed = JSON.parse(response.data.allModels);
                            if (allModelsParsed && allModelsParsed.error === 'Неверный API-ключ') {
                                BX.closeWait();
                                alert('Неверный API-ключ! Проверьте правильность ключа в настройках модуля.');
                                return;
                            }
                            if (allModelsParsed && allModelsParsed.error === 'Истекло время ожидания ответа списка моделей') {
                                BX.closeWait();
                                alert('Истекло время ожидания ответа списка моделей');
                                return;
                            }
                        } catch (e) {
                            // ignore parse error
                        }
                    }

                    delete response.data.id;
                    response.data.ids = data.ids;
                    window.MitupGrids = response.data.grids;
                    window.MitupGlobalData = response.data;
                    window.MitupModelSelected = response.data.modelSelected;
                    response.data.type = "S";
                    Mitup.UI.createPopup(response.data, response.data.grids, response.data.modelSelected);
                    BX.closeWait();
                })
                .catch(function(error) {
                    BX.closeWait();
                    console.error(error);
                });
            } else {
                Mitup.Services.fetchElementInfo(data.ids[0], hasElements ? "E" : "S")
                .then(function(response){
                    if (response.error === 'DEMO_EXPIRED') {
                        BX.closeWait();
                        alert('Демо-версия истекла. Доступ к модальному окну ограничен.');
                        return;
                    }

                    // Проверяем ошибки получения списка моделей
                    if (response.data && response.data.models) {
                        let modelsSafe;
                        try {
                            modelsSafe = JSON.parse(response.data.models);
                        } catch (e) {
                            modelsSafe = null;
                        }

                        const timeoutMsg = 'Истекло время ожидания ответа списка моделей';
                        const apiKeyErrorMsg = 'API key not found';

                        if (Array.isArray(modelsSafe)) {
                            if (modelsSafe[0] === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe[0] === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }

                        if (modelsSafe && typeof modelsSafe === 'object' && modelsSafe.error) {
                            if (modelsSafe.error === apiKeyErrorMsg) {
                                BX.closeWait();
                                alert('API ключ не заполнен!');
                                return;
                            }
                            if (modelsSafe.error === timeoutMsg) {
                                BX.closeWait();
                                alert(timeoutMsg);
                                return;
                            }
                        }
                    }

                    if (response.data.allModels) {
                        try {
                            var allModelsParsed = JSON.parse(response.data.allModels);
                            if (allModelsParsed && allModelsParsed.error === 'Неверный API-ключ') {
                                BX.closeWait();
                                alert('Неверный API-ключ! Проверьте правильность ключа в настройках модуля.');
                                return;
                            }
                            if (allModelsParsed && allModelsParsed.error === 'Истекло время ожидания ответа списка моделей') {
                                BX.closeWait();
                                alert('Истекло время ожидания ответа списка моделей');
                                return;
                            }
                        } catch (e) {
                            // ignore parse error
                        }
                    }
                    delete response.data.id;
                    response.data.ids = data.ids;
                    window.MitupGrids = response.data.grids;
                    window.MitupGlobalData = response.data;
                    window.MitupModelSelected = response.data.modelSelected;
                    response.data.type = hasElements ? "E" : "S";
                    Mitup.UI.createPopup(response.data, response.data.grids, response.data.modelSelected);
                    BX.closeWait();
                })
                .catch(function(error) {
                    BX.closeWait();
                    console.error(error);
                });
            }
        } else {
            Mitup.Services.fetchElementInfo(1, "E")
            .then(function(response){
                if (response.error === 'DEMO_EXPIRED') {
                    BX.closeWait();
                    alert('Демо-версия истекла. Доступ к модальному окну ограничен.');
                    return;
                }
                if (response.data.models && response.data.models == '["API key not found"]') {
                    BX.closeWait();
                    alert('API ключ не заполнен!');
                    return;
                }
                if (JSON.parse(response.data.allModels).error == 'Неверный API-ключ') {
                    BX.closeWait();
                    alert('Неверный API-ключ! Проверьте правильность ключа в настройках модуля.');
                    return;
                }
                const hasData = response.data && (
                    (Array.isArray(response.data.tasks) && response.data.tasks.length > 0) ||
                    (Array.isArray(response.data.ids) && response.data.ids.length > 0)
                );
                if (!hasData) {
                    BX.closeWait();
                    alert('Не выбраны ID, и отсутствует история запросов!');
                    return;
                }
                delete response.data.id;
                response.data.ids = data.ids;
                window.MitupGrids = response.data.grids;
                window.MitupGlobalData = response.data;
                window.MitupModelSelected = response.data.modelSelected;
                response.data.type = "E";
                Mitup.UI.createPopup(response.data, response.data.grids, response.data.modelSelected);
                BX.closeWait();
            })
            .catch(function(error) {
                BX.closeWait();
                console.error(error);
            });
        }
    },

    _alertIfMixedElementSection: function(ids) {
        var hasE = false;
        var hasS = false;
        (ids || []).forEach(function(id) {
            if (!id || typeof id !== 'string') {
                return;
            }
            if (id.charAt(0) === 'E') {
                hasE = true;
            }
            if (id.charAt(0) === 'S') {
                hasS = true;
            }
        });
        if (hasE && hasS) {
            alert('Нельзя одновременно выбирать разделы и элементы');
            return true;
        }
        return false;
    },

    runListGenerate: function(gridId, selectedIds, isSection) {
        if (!selectedIds || !selectedIds.length) {
            return;
        }
        if (Mitup.Actions._alertIfMixedElementSection(selectedIds)) {
            return;
        }

        if (!Mitup.Grid.isForAllRecordsSelected(gridId)) {
            Mitup.Actions.openMitupListPopup({
                ids: selectedIds,
                isSection: isSection
            });
            return;
        }

        var urlParams = new URLSearchParams(window.location.search);
        var iblockId = urlParams.get('IBLOCK_ID') || '';
        var sectionId = urlParams.get('SECTION_ID') || urlParams.get('find_section_section') || '';
        var listType = isSection ? 'S' : 'E';

        Mitup.Services.getSelection({
            gridId: gridId,
            allSelected: true,
            forAllRecords: true,
            selectedIds: selectedIds,
            iblockId: iblockId,
            sectionId: sectionId,
            type: listType
        }).then(function(response) {
            var data = response.data || {};
            var ids = data.ids || [];
            if (Mitup.Actions._alertIfMixedElementSection(ids)) {
                return;
            }
            Mitup.Actions.openMitupListPopup({
                ids: ids,
                rows: data.rows || []
            });
        }).catch(function() {
            Mitup.Actions.openMitupListPopup({
                ids: selectedIds,
                isSection: isSection
            });
        });
    },

    runListUniqueCheck: function(gridId, selectedIds, isSection) {
        if (!selectedIds || !selectedIds.length) {
            return;
        }
        if (Mitup.Actions._alertIfMixedElementSection(selectedIds)) {
            return;
        }

        var listType = isSection ? 'S' : 'E';

        if (!Mitup.Grid.isForAllRecordsSelected(gridId)) {
            Mitup.Unique.openUniquePopup({
                ids: selectedIds,
                type: listType
            });
            return;
        }

        var urlParams = new URLSearchParams(window.location.search);
        var iblockId = urlParams.get('IBLOCK_ID') || '';
        var sectionId = urlParams.get('SECTION_ID') || urlParams.get('find_section_section') || '';

        Mitup.Services.getSelection({
            gridId: gridId,
            allSelected: true,
            forAllRecords: true,
            selectedIds: selectedIds,
            iblockId: iblockId,
            sectionId: sectionId,
            type: listType
        }).then(function(response) {
            var data = response.data || {};
            var ids = data.ids || [];
            if (Mitup.Actions._alertIfMixedElementSection(ids)) {
                return;
            }
            Mitup.Unique.openUniquePopup({
                ids: ids,
                rows: data.rows || [],
                type: listType
            });
        }).catch(function() {
            Mitup.Unique.openUniquePopup({
                ids: selectedIds,
                type: listType
            });
        });
    }
};
