BX.ready(function() {
    let btn = document.querySelector('.mitupai-toolbar-btn');
    if (!btn) return;
    btn.onclick = function () {
        let gridId = BX.Main.gridManager.data[0].id;
        let grid = BX.Main.gridManager.getInstanceById(gridId);
        if (!grid) {
            return;
        }

        let rowsApi = grid.getRows();
        let selectedIds = rowsApi.getSelectedIds();
        let forAllRecords = Mitup.Grid.isForAllRecordsSelected(gridId);

        if (!forAllRecords && (!selectedIds || selectedIds.length === 0)) {
            const message = (window.MitupToolbarMessages && window.MitupToolbarMessages.selectForGeneration)
                ? window.MitupToolbarMessages.selectForGeneration
                : 'Выберите элементы или разделы для генерации';
            alert(message);
            return;
        }

        // Запрещаем одновременный выбор разделов и элементов
        let hasElements = false;
        let hasSections = false;
        selectedIds.forEach(function(id) {
            if (!id || typeof id !== 'string') {
                return;
            }
            if (id.charAt(0) === 'E') {
                hasElements = true;
            } else if (id.charAt(0) === 'S') {
                hasSections = true;
            }
        });
        if (hasElements && hasSections) {
            alert('Нельзя одновременно выбирать разделы и элементы');
            return;
        }

        // Без чекбокса «для всех» в панели — только выбранные строки (текущая страница)
        if (!forAllRecords) {
            let selectedData = selectedIds.map(id => {
                let row = rowsApi.getById(id);
                if (!row) {
                    return { id: id, info: {} };
                }

                let node = row.getNode();
                let action = node?.dataset?.defaultAction || '';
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

            Mitup.Actions.openMitupListPopup({
                ids: selectedIds,
                rows: selectedData
            });
            return;
        }

        let iblockId = null;
        let sectionId = null;
        let type = null;

        // Если из строки не получилось — добираем из текущего URL
        if (!iblockId || !type) {
            let locParams = new URLSearchParams(window.location.search);
            iblockId = iblockId || locParams.get('IBLOCK_ID');
            type = type || locParams.get('type');
            sectionId = sectionId || locParams.get('SECTION_ID') || locParams.get('find_section_section');
        }

        Mitup.Services.getSelection({
            gridId: gridId,
            allSelected: true,
            forAllRecords: true,
            selectedIds: selectedIds,
            iblockId: iblockId || '',
            sectionId: sectionId || '',
            type: type || ''
        }).then(function(response) {
            const data = response.data || {};
            Mitup.Actions.openMitupListPopup({
                ids: data.ids || [],
                rows: data.rows || []
            });
        }).catch(function() {
            // В случае ошибки сервера — как fallback используем поведение по текущей странице
            let selectedData = selectedIds.map(id => {
                let row = rowsApi.getById(id);
                if (!row) {
                    return { id: id, info: {} };
                }

                let node = row.getNode();
                let action = node?.dataset?.defaultAction || '';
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

            Mitup.Actions.openMitupListPopup({
                ids: selectedIds,
                rows: selectedData
            });
        });
    };
});