window.Mitup = window.Mitup || {};
Mitup.UI = Mitup.UI || {};

const MITUP_POPUP_MIN_WIDTH = 926;
const MITUP_POPUP_MIN_HEIGHT = 390;
const MITUP_POPUP_DEFAULT_HEIGHT = 786;
/** Равный отступ модалки от верхнего и нижнего края окна браузера */
const MITUP_POPUP_VIEWPORT_MARGIN = 20;

/**
 * Предпочтительные (желаемые) размеры попапов модуля — до ограничения окном браузера.
 * Реальный размер попапа всегда = min(желаемый, размер вкладки).
 */
const MITUP_POPUP_PREFERRED_SIZES = {
    generate: { width: 926, height: 786 },
    unique: { width: 750, height: 511 },
};

Mitup.UI.resolvePopupType = function (popupNode) {
    let popupType = 'generate';

    if (popupNode.id) {
        if (popupNode.id.indexOf('popup_unique') !== -1 || popupNode.id.indexOf('unique') !== -1) {
            popupType = 'unique';
        } else if (popupNode.id.indexOf('popup_generate') !== -1 || popupNode.id.indexOf('generate') !== -1) {
            popupType = 'generate';
        }
    }

    if (popupType === 'generate' && popupNode.querySelector) {
        if (popupNode.querySelector('#popup-window-content-popup_unique')
            || popupNode.querySelector('[id*="popup_unique"]')
            || popupNode.querySelector('[id*="unique"]')) {
            popupType = 'unique';
        } else if (popupNode.querySelector('#popup-window-content-popup_generate')
            || popupNode.querySelector('[id*="popup_generate"]')
            || popupNode.querySelector('[id*="generate"]')) {
            popupType = 'generate';
        }
    }

    if (popupType === 'generate' && BX && BX.PopupWindowManager) {
        const uniquePopup = BX.PopupWindowManager.getPopupById('popup_unique');
        if (uniquePopup && (uniquePopup.popupContainer === popupNode
            || (uniquePopup.getPopupContainer && uniquePopup.getPopupContainer() === popupNode))) {
            popupType = 'unique';
        }
    }

    return popupType;
};

Mitup.UI.getPopupNodeByType = function (popupType) {
    popupType = popupType || 'generate';
    const popupId = popupType === 'unique' ? 'popup_unique' : 'popup_generate';
    const popup = BX && BX.PopupWindowManager ? BX.PopupWindowManager.getPopupById(popupId) : null;

    return (popup && popup.popupContainer) || document.getElementById(popupId);
};

Mitup.UI.isPopupFullscreen = function (popupNode, popupType) {
    return popupNode && popupNode.classList.contains('fullscreen-mode');
};

Mitup.UI.hasSavedPopupLayout = function (popupType) {
    return Mitup.UI.getSavedPopupDimensions(popupType || 'generate') !== null;
};

Mitup.UI.getSavedPopupDimensions = function (popupType) {
    popupType = popupType || 'generate';
    const width = parseInt(localStorage.getItem(`mitup_popup_${popupType}_width`), 10);
    const height = parseInt(localStorage.getItem(`mitup_popup_${popupType}_height`), 10);

    if (!Number.isFinite(width) || !Number.isFinite(height)) {
        return null;
    }
    if (width < MITUP_POPUP_MIN_WIDTH || height < MITUP_POPUP_MIN_HEIGHT) {
        return null;
    }

    return { width, height };
};

Mitup.UI.seedPopupDimensions = function (popupNode, popupType) {
    if (!popupNode || !popupNode.isConnected) {
        return false;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);

    if (Mitup.UI.getSavedPopupDimensions(popupType)) {
        return false;
    }
    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return false;
    }

    const width = Math.max(MITUP_POPUP_MIN_WIDTH, Math.round(popupNode.offsetWidth || MITUP_POPUP_MIN_WIDTH));
    const height = Math.max(MITUP_POPUP_MIN_HEIGHT, Math.round(popupNode.offsetHeight || MITUP_POPUP_DEFAULT_HEIGHT));

    localStorage.setItem(`mitup_popup_${popupType}_width`, width.toString());
    localStorage.setItem(`mitup_popup_${popupType}_height`, height.toString());
    return true;
};

Mitup.UI.persistPopupDimensions = function (popupNode, popupType) {
    if (!popupNode || !popupNode.isConnected) {
        return false;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);

    if (popupNode.dataset.mitupGridFitHeight === '1' || popupNode.dataset.mitupContentFit === '1') {
        return false;
    }
    if (popupNode.dataset.mitupUserResized !== '1') {
        return false;
    }
    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return false;
    }

    const rect = popupNode.getBoundingClientRect();
    const width = Math.round(rect.width);
    const height = Math.round(rect.height);

    if (width < MITUP_POPUP_MIN_WIDTH || height < MITUP_POPUP_MIN_HEIGHT) {
        return false;
    }

    localStorage.setItem(`mitup_popup_${popupType}_width`, width.toString());
    localStorage.setItem(`mitup_popup_${popupType}_height`, height.toString());
    return true;
};

Mitup.UI.cleanupResizeHandlers = function (popupNode) {
    if (!popupNode || !popupNode._mitupResizeSaveHandler) {
        return;
    }

    const handler = popupNode._mitupResizeSaveHandler;

    window.removeEventListener('resize', handler);

    if (window.visualViewport) {
        window.visualViewport.removeEventListener('resize', handler);
        window.visualViewport.removeEventListener('scroll', handler);
    }

    if (popupNode._mitupViewportRaf) {
        cancelAnimationFrame(popupNode._mitupViewportRaf);
        popupNode._mitupViewportRaf = null;
    }

    delete popupNode._mitupResizeSaveHandler;
};

Mitup.UI.shouldPopupDefaultFitContent = function (popupType) {
    return !Mitup.UI.hasSavedPopupLayout(popupType || 'generate');
};

Mitup.UI.fitPopupToContent = function (popupNode, popupType) {
    popupNode = popupNode || Mitup.UI.getPopupNodeByType(popupType);
    if (!popupNode) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);
    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return;
    }

    const popupContentId = popupType === 'unique'
        ? 'popup-window-content-popup_unique'
        : 'popup-window-content-popup_generate';
    const popupContent = document.getElementById(popupContentId);
    if (!popupContent) {
        return;
    }

    const activeTab = popupContent.querySelector('.mitup-tab-content.active');
    if (!activeTab) {
        return;
    }

    const titlebar = popupNode.querySelector('.popup-window-titlebar');
    const tabButtons = popupContent.querySelector('.mitup-tab-buttons');
    const buttonsPanel = popupNode.querySelector('.popup-window-buttons');
    const tabsRoot = popupContent.querySelector('.mitup-tabs');
    const mitupResponse = popupContent.querySelector('.mitup-response');

    const prevContentOverflow = popupContent.style.overflow;
    const prevContentHeight = popupContent.style.height;
    const prevTabsHeight = tabsRoot ? tabsRoot.style.height : '';
    const prevTabHeight = activeTab.style.height;
    const prevTabOverflow = activeTab.style.overflow;
    const prevTabMinHeight = activeTab.style.minHeight;

    popupContent.style.overflow = 'visible';
    popupContent.style.height = 'auto';
    if (tabsRoot) {
        tabsRoot.style.height = 'auto';
    }
    activeTab.style.height = 'auto';
    activeTab.style.overflow = 'visible';
    activeTab.style.minHeight = '0';

    let chromeHeight = 0;

    if (titlebar) {
        chromeHeight += titlebar.offsetHeight;
    }
    if (buttonsPanel) {
        chromeHeight += buttonsPanel.offsetHeight;
    }

    const contentStyle = window.getComputedStyle(popupContent);
    chromeHeight += (parseFloat(contentStyle.paddingTop) || 0) + (parseFloat(contentStyle.paddingBottom) || 0);

    const tabStyle = window.getComputedStyle(activeTab);
    chromeHeight += (parseFloat(tabStyle.paddingTop) || 0) + (parseFloat(tabStyle.paddingBottom) || 0);

    const popupStyle = window.getComputedStyle(popupNode);
    chromeHeight += (parseFloat(popupStyle.borderTopWidth) || 0) + (parseFloat(popupStyle.borderBottomWidth) || 0);

    const tabBarBottom = tabButtons ? tabButtons.offsetTop + tabButtons.offsetHeight : 0;
    const tabContentHeight = Math.max(activeTab.scrollHeight, activeTab.offsetHeight);
    let tabsBlockHeight = Math.max(tabBarBottom, tabContentHeight);

    if (mitupResponse && mitupResponse.offsetHeight > 0) {
        tabsBlockHeight += mitupResponse.offsetHeight;
    }

    const contentHeight = tabsBlockHeight;

    popupContent.style.overflow = prevContentOverflow;
    popupContent.style.height = prevContentHeight;
    if (tabsRoot) {
        tabsRoot.style.height = prevTabsHeight;
    }
    activeTab.style.height = prevTabHeight;
    activeTab.style.overflow = prevTabOverflow;
    activeTab.style.minHeight = prevTabMinHeight;

    const max = Mitup.UI.getPopupMaxSize();
    const maxWidth = max.width;
    const maxHeight = max.height;
    const naturalHeight = chromeHeight + contentHeight;

    const targetWidth = Math.min(MITUP_POPUP_MIN_WIDTH, maxWidth);
    const targetHeight = Math.min(Math.max(MITUP_POPUP_MIN_HEIGHT, naturalHeight), maxHeight);

    Mitup.UI.setPopupSize(popupNode, targetWidth, targetHeight);
    popupNode.dataset.mitupContentFit = '1';

    // Подгонка по контенту — это и есть желаемый размер: при изменении окна
    // браузера попап должен возвращаться к нему, а не к исходным 926x786.
    Mitup.UI.rememberPopupSize(popupNode, targetWidth, targetHeight);

    if (naturalHeight <= maxHeight) {
        popupContent.style.height = 'auto';
        popupContent.style.overflow = 'hidden';
        if (tabsRoot) {
            tabsRoot.style.height = 'auto';
        }
        activeTab.style.height = 'auto';
        activeTab.style.overflow = 'visible';
        Mitup.UI.centerPopupVertically(popupNode);
    } else {
        activeTab.style.overflowY = 'auto';
        popupContent.style.overflow = 'hidden';
    }
};

Mitup.UI.scheduleFitPopupToContent = function (popupNode, popupType) {
    const run = () => Mitup.UI.fitPopupToContent(popupNode, popupType);

    if (typeof requestAnimationFrame === 'function') {
        requestAnimationFrame(run);
    }
    setTimeout(run, 0);
    setTimeout(run, 100);
    setTimeout(run, 300);
    setTimeout(run, 500);
    setTimeout(run, 800);
};

Mitup.UI.applyPopupFullscreen = function (popupNode) {
    if (!popupNode) {
        return;
    }

    // Исходные стили запоминаем только один раз: повторный вызов (например,
    // при изменении размера окна браузера) уже не должен их перезаписывать,
    // иначе выход из полноэкранного режима вернёт полноэкранные размеры.
    if (!popupNode.classList.contains('fullscreen-mode')) {
        popupNode.classList.add('fullscreen-mode');
        popupNode.dataset.origStyle = popupNode.getAttribute('style') || '';
        popupNode.dataset.origOverflow = popupNode.style.overflow || '';
    }

    const viewport = Mitup.UI.getViewportMetrics();

    Object.assign(popupNode.style, {
        position: 'fixed',
        top: viewport.top + 'px',
        left: viewport.left + 'px',
        width: Math.round(viewport.width) + 'px',
        height: Math.round(viewport.height) + 'px',
        margin: '0',
        zIndex: 10000,
        boxSizing: 'border-box',
        overflow: 'hidden',
    });
};

/**
 * Выход из полноэкранного режима: возвращаем исходные стили, размер из желаемого
 * (не больше окна браузера) и центрируем попап во вкладке.
 */
Mitup.UI.restorePopupFromFullscreen = function (popupNode, popupType) {
    if (!popupNode) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);

    popupNode.classList.remove('fullscreen-mode');
    popupNode.setAttribute('style', popupNode.dataset.origStyle || '');

    if (window.getComputedStyle(popupNode).position !== 'fixed') {
        popupNode.style.position = 'fixed';
    }

    Mitup.UI.centerPopupInViewport(popupNode, popupType);
};

Mitup.UI.getChildPopupOptions = function (options) {
    return Object.assign({
        autoHide: false,
        overlay: false,
        closeByEsc: true,
        draggable: { restrict: false, cursor: 'move' },
        zIndex: 10050,
    }, options || {});
};

/**
 * Метрики видимой области вкладки: панель инструментов Chrome, зум и т.п.
 * уменьшают их, поэтому размер попапа считаем именно от этих значений.
 */
Mitup.UI.getViewportMetrics = function () {
    const viewport = window.visualViewport;

    return {
        left: viewport ? viewport.offsetLeft : 0,
        top: viewport ? viewport.offsetTop : 0,
        width: viewport ? viewport.width : window.innerWidth,
        height: viewport ? viewport.height : window.innerHeight,
    };
};

/**
 * Максимально допустимый размер попапа: не больше окна браузера (вкладки)
 * с одинаковым отступом по краям.
 */
Mitup.UI.getPopupMaxSize = function () {
    const viewport = Mitup.UI.getViewportMetrics();
    const margin = MITUP_POPUP_VIEWPORT_MARGIN;

    return {
        width: Math.max(1, Math.round(viewport.width) - 2 * margin),
        height: Math.max(1, Math.round(viewport.height) - 2 * margin),
    };
};

/**
 * Размер для создания окна: предпочтительный, но не больше окна браузера.
 * @returns {{width: number, height: number}}
 */
Mitup.UI.getInitialPopupSize = function (popupType) {
    popupType = popupType || 'generate';

    const preferred = MITUP_POPUP_PREFERRED_SIZES[popupType] || MITUP_POPUP_PREFERRED_SIZES.generate;
    const max = Mitup.UI.getPopupMaxSize();

    return {
        width: Math.round(Math.min(preferred.width, max.width)),
        height: Math.round(Math.min(preferred.height, max.height)),
    };
};

/**
 * Желаемый размер попапа: то, к чему попап возвращается, когда окно браузера
 * снова становится большим. Приоритет: размер пользователя → сохранённый → предпочтительный.
 */
Mitup.UI.getDesiredPopupSize = function (popupNode, popupType) {
    popupType = popupType || (popupNode ? Mitup.UI.resolvePopupType(popupNode) : 'generate');

    if (popupNode) {
        const storedWidth = parseFloat(popupNode.dataset.mitupDesiredWidth);
        const storedHeight = parseFloat(popupNode.dataset.mitupDesiredHeight);

        if (storedWidth > 0 && storedHeight > 0) {
            return { width: storedWidth, height: storedHeight };
        }
    }

    const saved = Mitup.UI.getSavedPopupDimensions(popupType);
    if (saved) {
        return { width: saved.width, height: saved.height };
    }

    const preferred = MITUP_POPUP_PREFERRED_SIZES[popupType] || MITUP_POPUP_PREFERRED_SIZES.generate;
    return { width: preferred.width, height: preferred.height };
};

/** Запоминает желаемый размер попапа (пользовательский ресайз, подгонка по контенту) */
Mitup.UI.rememberPopupSize = function (popupNode, width, height) {
    if (!popupNode) {
        return;
    }

    if (Number.isFinite(width) && width > 0) {
        popupNode.dataset.mitupDesiredWidth = String(Math.round(width));
    }
    if (Number.isFinite(height) && height > 0) {
        popupNode.dataset.mitupDesiredHeight = String(Math.round(height));
    }
};

/**
 * Проставляет размер попапа в px. Считаем размер рамкой (border-box), иначе
 * border/padding добавляются сверху и попап вылезает за пределы вкладки.
 */
Mitup.UI.setPopupSize = function (popupNode, width, height) {
    if (!popupNode) {
        return;
    }

    if (window.getComputedStyle(popupNode).boxSizing !== 'border-box') {
        popupNode.style.boxSizing = 'border-box';
    }

    popupNode.style.width = Math.round(width) + 'px';
    popupNode.style.height = Math.round(height) + 'px';
};

Mitup.UI.setPopupViewportLeft = function (popupNode, viewportLeft) {
    if (!popupNode) {
        return;
    }

    const rect = popupNode.getBoundingClientRect();
    const computedStyle = window.getComputedStyle(popupNode);
    const currentLeft = parseFloat(computedStyle.left) || 0;

    popupNode.style.left = (currentLeft + (viewportLeft - rect.left)) + 'px';
};

/**
 * Держит попап целиком внутри вкладки: при изменении размера сохраняем центр
 * (чтобы окно не «уезжало»), затем ограничиваем координаты отступами.
 */
Mitup.UI.movePopupInsideViewport = function (popupNode, prevRect) {
    if (!popupNode) {
        return;
    }

    const viewport = Mitup.UI.getViewportMetrics();
    const margin = MITUP_POPUP_VIEWPORT_MARGIN;
    const rect = popupNode.getBoundingClientRect();

    let targetLeft = rect.left;
    let targetTop = rect.top;

    if (prevRect && prevRect.width > 0 && prevRect.height > 0) {
        targetLeft = rect.left + (prevRect.width - rect.width) / 2;
        targetTop = rect.top + (prevRect.height - rect.height) / 2;
    }

    const minLeft = viewport.left + margin;
    const maxLeft = Math.max(minLeft, viewport.left + viewport.width - rect.width - margin);
    const minTop = viewport.top + margin;
    const maxTop = Math.max(minTop, viewport.top + viewport.height - rect.height - margin);

    Mitup.UI.setPopupViewportLeft(popupNode, Math.min(Math.max(targetLeft, minLeft), maxLeft));
    Mitup.UI.setPopupViewportTop(popupNode, Math.min(Math.max(targetTop, minTop), maxTop));
};

/**
 * Главная функция подгонки: попап никогда не больше окна браузера (вкладки).
 * Если окно уменьшилось (открылась панель инструментов Chrome, сузилось окно) —
 * попап сжимается; если окно снова выросло — возвращается к желаемому размеру.
 * В полноэкранном режиме попап всегда занимает всю видимую область вкладки.
 */
Mitup.UI.clampPopupToViewport = function (popupNode, popupType) {
    if (!popupNode || !popupNode.isConnected) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);

    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        Mitup.UI.applyPopupFullscreen(popupNode);
        return;
    }

    const desired = Mitup.UI.getDesiredPopupSize(popupNode, popupType);
    const max = Mitup.UI.getPopupMaxSize();
    const targetWidth = Math.round(Math.min(desired.width, max.width));
    const targetHeight = Math.round(Math.min(desired.height, max.height));

    const prevRect = popupNode.getBoundingClientRect();

    if (Math.abs(prevRect.width - targetWidth) > 1 || Math.abs(prevRect.height - targetHeight) > 1) {
        Mitup.UI.setPopupSize(popupNode, targetWidth, targetHeight);
    }

    Mitup.UI.movePopupInsideViewport(popupNode, prevRect);
};

/**
 * Подписывает попап на изменение видимой области вкладки (ресайз окна браузера,
 * открытие/закрытие панели инструментов Chrome, зум).
 */
Mitup.UI.bindPopupViewportHandlers = function (popupNode, popupType) {
    if (!popupNode) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);
    Mitup.UI.cleanupResizeHandlers(popupNode);

    const handler = function () {
        if (popupNode._mitupViewportRaf) {
            return;
        }

        popupNode._mitupViewportRaf = requestAnimationFrame(function () {
            popupNode._mitupViewportRaf = null;
            Mitup.UI.clampPopupToViewport(popupNode, popupType);
        });
    };

    popupNode._mitupResizeSaveHandler = handler;

    window.addEventListener('resize', handler);

    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', handler);
        window.visualViewport.addEventListener('scroll', handler);
    }
};

/**
 * Размер по желаемому + центрирование во вкладке (используется при выходе
 * из полноэкранного режима и после открытия окна).
 */
Mitup.UI.centerPopupInViewport = function (popupNode, popupType) {
    if (!popupNode) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);
    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return;
    }

    Mitup.UI.clampPopupToViewport(popupNode, popupType);

    const viewport = Mitup.UI.getViewportMetrics();
    const rect = popupNode.getBoundingClientRect();
    const targetLeft = viewport.left + Math.max(
        MITUP_POPUP_VIEWPORT_MARGIN,
        Math.round((viewport.width - rect.width) / 2)
    );

    Mitup.UI.setPopupViewportLeft(popupNode, targetLeft);
    Mitup.UI.centerPopupVertically(popupNode);
};

Mitup.UI.setPopupViewportTop = function (popupNode, viewportTop) {
    if (!popupNode) {
        return;
    }

    const rect = popupNode.getBoundingClientRect();
    const computedStyle = window.getComputedStyle(popupNode);
    const currentTop = parseFloat(computedStyle.top) || 0;

    popupNode.style.top = (currentTop + (viewportTop - rect.top)) + 'px';
};

Mitup.UI.constrainPopupPosition = function (popupNode) {
    if (!popupNode) {
        return;
    }

    const rect = popupNode.getBoundingClientRect();
    const viewport = Mitup.UI.getViewportMetrics();
    const minTop = viewport.top + MITUP_POPUP_VIEWPORT_MARGIN;
    const maxTop = viewport.top + viewport.height - rect.height - MITUP_POPUP_VIEWPORT_MARGIN;

    if (rect.top < minTop) {
        Mitup.UI.setPopupViewportTop(popupNode, minTop);
    } else if (rect.top > maxTop) {
        Mitup.UI.setPopupViewportTop(popupNode, maxTop);
    }
};

Mitup.UI.centerPopupVertically = function (popupNode) {
    if (!popupNode) {
        return;
    }

    const rect = popupNode.getBoundingClientRect();
    const viewport = Mitup.UI.getViewportMetrics();
    const targetTop = viewport.top + Math.max(
        MITUP_POPUP_VIEWPORT_MARGIN,
        Math.round((viewport.height - rect.height) / 2)
    );

    Mitup.UI.setPopupViewportTop(popupNode, targetTop);
};

Mitup.UI.restorePopupSavedHeight = function (popupNode, popupType) {
    popupNode = popupNode || Mitup.UI.getPopupNodeByType(popupType);
    if (!popupNode) {
        return;
    }

    popupType = popupType || Mitup.UI.resolvePopupType(popupNode);
    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return;
    }

    const saved = Mitup.UI.getSavedPopupDimensions(popupType);
    if (saved) {
        popupNode.style.height = saved.height + 'px';
    } else if (popupNode.dataset.mitupHeightBeforeGridFit) {
        popupNode.style.height = popupNode.dataset.mitupHeightBeforeGridFit;
    }

    if (popupNode.dataset.mitupTopBeforeGridFit) {
        popupNode.style.top = popupNode.dataset.mitupTopBeforeGridFit;
    }

    delete popupNode.dataset.mitupGridFitHeight;
    delete popupNode.dataset.mitupHeightBeforeGridFit;
    delete popupNode.dataset.mitupTopBeforeGridFit;

    // Восстановленная высота тоже не должна выходить за пределы окна браузера
    Mitup.UI.movePopupInsideViewport(popupNode);
};

Mitup.UI.fitPopupHeightToTaskGrid = function (tabNameId, popupType, gridIdPrefix) {
    popupType = popupType || 'generate';
    gridIdPrefix = gridIdPrefix || 'TASK_GRID';

    const popupNode = Mitup.UI.getPopupNodeByType(popupType);
    if (!popupNode || !tabNameId) {
        return;
    }

    if (Mitup.UI.isPopupFullscreen(popupNode, popupType)) {
        return;
    }

    if (popupNode.dataset.mitupGridFitHeight !== '1') {
        popupNode.dataset.mitupHeightBeforeGridFit = popupNode.style.height || (popupNode.offsetHeight + 'px');
        popupNode.dataset.mitupTopBeforeGridFit = popupNode.style.top || (popupNode.getBoundingClientRect().top + 'px');
    }

    const popupContentId = popupType === 'unique'
        ? 'popup-window-content-popup_unique'
        : 'popup-window-content-popup_generate';
    const gridId = `${gridIdPrefix}_${tabNameId}`;
    const tabId = `tab-task-${tabNameId}`;

    const gridContainer = document.getElementById(gridId);
    const tabContainer = document.getElementById(tabId);
    const popupContent = document.getElementById(popupContentId);

    if (!gridContainer || !tabContainer || !popupContent) {
        return;
    }

    const titlebar = popupNode.querySelector('.popup-window-titlebar');
    const tabButtons = popupNode.querySelector('.mitup-tab-buttons');

    let chromeHeight = 0;
    if (titlebar) {
        chromeHeight += titlebar.offsetHeight;
    }
    if (tabButtons) {
        chromeHeight += tabButtons.offsetHeight;
    }

    const contentStyle = window.getComputedStyle(popupContent);
    chromeHeight += (parseFloat(contentStyle.paddingTop) || 0) + (parseFloat(contentStyle.paddingBottom) || 0);

    const tabStyle = window.getComputedStyle(tabContainer);
    chromeHeight += (parseFloat(tabStyle.paddingTop) || 0) + (parseFloat(tabStyle.paddingBottom) || 0);

    const prevTabHeight = tabContainer.style.height;
    const prevTabOverflow = tabContainer.style.overflow;
    const prevTabMinHeight = tabContainer.style.minHeight;

    tabContainer.style.height = 'auto';
    tabContainer.style.overflow = 'visible';
    tabContainer.style.minHeight = '0';

    const gridHeight = Math.max(gridContainer.scrollHeight, gridContainer.offsetHeight);

    tabContainer.style.height = prevTabHeight;
    tabContainer.style.overflow = prevTabOverflow;
    tabContainer.style.minHeight = prevTabMinHeight;

    const max = Mitup.UI.getPopupMaxSize();
    const targetHeight = Math.min(
        Math.max(chromeHeight + gridHeight, MITUP_POPUP_MIN_HEIGHT),
        max.height
    );

    const currentWidth = Math.round(popupNode.getBoundingClientRect().width)
        || popupNode.offsetWidth
        || MITUP_POPUP_MIN_WIDTH;

    Mitup.UI.setPopupSize(popupNode, currentWidth, targetHeight);
    popupNode.dataset.mitupGridFitHeight = '1';
    Mitup.UI.movePopupInsideViewport(popupNode);
};

Mitup.UI.scheduleFitPopupHeightToTaskGrid = function (tabNameId, popupType, gridIdPrefix) {
    Mitup.UI.fitPopupHeightToTaskGrid(tabNameId, popupType, gridIdPrefix);
};

Mitup.UI.initResizeHandlers = function (popupNode) {
    const minWidth = MITUP_POPUP_MIN_WIDTH;
    const minHeight = MITUP_POPUP_MIN_HEIGHT;
    const sides = ['top', 'right', 'bottom', 'left'];
    const popupType = Mitup.UI.resolvePopupType(popupNode);
    
    if (!popupNode.classList.contains('fullscreen-mode')) {
        const saved = Mitup.UI.getSavedPopupDimensions(popupType);
        const max = Mitup.UI.getPopupMaxSize();

        if (saved) {
            // Сохранённый пользователем размер тоже не должен быть больше вкладки
            Mitup.UI.setPopupSize(
                popupNode,
                Math.min(saved.width, max.width),
                Math.min(saved.height, max.height)
            );
        } else {
            Mitup.UI.seedPopupDimensions(popupNode, popupType);
        }
    }

    Mitup.UI.cleanupResizeHandlers(popupNode);
    Mitup.UI.bindPopupViewportHandlers(popupNode, popupType);
    Mitup.UI.clampPopupToViewport(popupNode, popupType);

    sides.forEach(side => {
        const handle = document.createElement("div");

        Object.assign(handle.style, {
            position: "absolute",
            background: "transparent",
            zIndex: 1000,
            cursor: getCursor(side),
        });

        switch (side) {
            case 'top':
                Object.assign(handle.style, { height: "10px", top: "0", left: "0", right: "0", cursor: "ns-resize" });
                break;
            case 'bottom':
                Object.assign(handle.style, { height: "10px", bottom: "0", left: "0", right: "0", cursor: "ns-resize" });
                break;
            case 'left':
                Object.assign(handle.style, { width: "10px", left: "0", top: "0", bottom: "0", cursor: "ew-resize" });
                break;
            case 'right':
                Object.assign(handle.style, { width: "10px", right: "0", top: "0", bottom: "0", cursor: "ew-resize" });
                break;
        }

        popupNode.appendChild(handle);

        handle.addEventListener("mousedown", function (e) {
            e.preventDefault();
            popupNode.dataset.mitupUserResized = '1';
            delete popupNode.dataset.mitupGridFitHeight;
            delete popupNode.dataset.mitupContentFit;

            const startX = e.clientX;
            const startY = e.clientY;
            const startWidth = popupNode.offsetWidth;
            const startHeight = popupNode.offsetHeight;
            const startLeft = popupNode.offsetLeft;
            const startTop = popupNode.offsetTop;

            function onMouseMove(e) {
                const dx = e.clientX - startX;
                const dy = e.clientY - startY;
                const max = Mitup.UI.getPopupMaxSize();
                // Минимум не должен превышать окно браузера, иначе попап нельзя уместить во вкладке
                const minW = Math.min(minWidth, max.width);
                const minH = Math.min(minHeight, max.height);

                if (side === 'right') {
                    popupNode.style.width = Math.max(minW, Math.min(startWidth + dx, max.width)) + "px";
                }
                if (side === 'left') {
                    const newWidth = Math.max(minW, Math.min(startWidth - dx, max.width));
                    popupNode.style.width = newWidth + "px";
                    popupNode.style.left = startLeft + dx + "px";
                }
                if (side === 'bottom') {
                    popupNode.style.height = Math.max(minH, Math.min(startHeight + dy, max.height)) + "px";
                }
                if (side === 'top') {
                    const newHeight = Math.max(minH, Math.min(startHeight - dy, max.height));
                    popupNode.style.height = newHeight + "px";
                    popupNode.style.top = startTop + dy + "px";
                }

                // Запоминаем размер пользователя: к нему попап вернётся,
                // когда окно браузера снова станет большим
                Mitup.UI.rememberPopupSize(popupNode, popupNode.offsetWidth, popupNode.offsetHeight);

                // Сохраняем размеры в реальном времени
                Mitup.UI.persistPopupDimensions(popupNode, popupType);
            }

            function onMouseUp() {
                document.removeEventListener("mousemove", onMouseMove);
                document.removeEventListener("mouseup", onMouseUp);
                Mitup.UI.persistPopupDimensions(popupNode, popupType);
                Mitup.UI.movePopupInsideViewport(popupNode);
            }

            document.addEventListener("mousemove", onMouseMove);
            document.addEventListener("mouseup", onMouseUp);
        });
    });

    function getCursor(side) {
        return (side === 'left' || side === 'right') ? 'ew-resize' : 'ns-resize';
    }
};

Mitup.UI.initResizePanels = function(tabNameId, popupType, gridIdPrefix) {
    // Определяем тип попапа и префикс грида
    popupType = popupType || 'generate'; // 'generate' или 'unique'
    gridIdPrefix = gridIdPrefix || 'TASK_GRID'; // 'TASK_GRID' или 'UNIQUENESS_GRID'
    
    // Определяем ID контента попапа
    const popupContentId = popupType === 'unique' 
        ? 'popup-window-content-popup_unique' 
        : 'popup-window-content-popup_generate';
    
    const popupContent = document.getElementById(popupContentId);
    if (!popupContent) return;
    
    const gridId = `${gridIdPrefix}_${tabNameId}`;
    const gridContainer = document.getElementById(gridId);
    if (!gridContainer) return;
    const actionPanel = gridContainer.querySelector('.main-grid-action-panel');
    if (!actionPanel) return;

    actionPanel.classList.add('mitup-fixed-action-panel');
    actionPanel.style.backgroundColor = '#fff';
    actionPanel.style.position = 'fixed';

    function updatePanelPosition() {
        const currentPopupContent = document.getElementById(popupContentId);
        if (!currentPopupContent) return;
        
        const rect = currentPopupContent.getBoundingClientRect();

        const rectGrid = gridContainer.getBoundingClientRect();

        if (rectGrid.top > window.innerHeight - 102) {
            actionPanel.style.opacity = '0';
            actionPanel.style.pointerEvents = 'none';
            return;
        } else {
            const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
            if (gridInstance && gridInstance.getRows().getSelectedIds().length > 0) {
                actionPanel.style.opacity = '1';
                actionPanel.style.pointerEvents = 'auto';
            }
        }

        const hasVerticalScroll = currentPopupContent.scrollHeight > currentPopupContent.clientHeight;

        actionPanel.style.position = 'fixed';

        if (hasVerticalScroll) {
            // Фиксируем относительно окна (как сейчас)
            actionPanel.style.width = (rect.width - 0) + 'px';
            actionPanel.style.left = (rect.left + 0) + 'px';
            actionPanel.style.right = '20px';
            const windowHeight = window.innerHeight;
            const popupBottom = rect.bottom;
            let bottom = windowHeight - popupBottom;
            if (window.innerHeight > document.body.clientHeight) {
                bottom = bottom - 0;
            }
            if (bottom < 0) bottom = 0;
            actionPanel.style.bottom = bottom + 'px';
        } else {
            // Фиксируем относительно .main-grid-bottom-panels, но через fixed
            const bottomPanel = gridContainer.querySelector('.main-grid-bottom-panels');
            if (bottomPanel) {
                const panelRect = bottomPanel.getBoundingClientRect();
                actionPanel.style.width = panelRect.width + 'px';
                actionPanel.style.left = panelRect.left + 'px';
                actionPanel.style.right = '';
                const windowHeight = window.innerHeight;
                const panelBottom = panelRect.bottom;
                let bottom = windowHeight - panelBottom - 21;
                if (bottom < 0) bottom = 0;
                actionPanel.style.bottom = bottom + 'px';
                actionPanel.style.opacity = '1';
            }
        }
    }

    function updatePanelVisibility() {
        const gridInstance = BX.Main.gridManager.getInstanceById(gridId);
        if (!gridInstance) return;

        const selectedRows = gridInstance.getRows().getSelectedIds();

        if (selectedRows.length === 0) {
            actionPanel.style.opacity = '0';
            actionPanel.style.pointerEvents = 'none';
        } else {
            actionPanel.style.opacity = '1';
            actionPanel.style.pointerEvents = 'auto';
        }
        
        updatePanelPosition();
    }

    BX.addCustomEvent(window, 'Grid::selectRow', updatePanelVisibility);
    BX.addCustomEvent(window, 'Grid::unselectRow', updatePanelVisibility);
    BX.addCustomEvent(window, 'Grid::allRowsSelected', updatePanelVisibility);
    BX.addCustomEvent(window, 'Grid::allRowsUnselected', updatePanelVisibility);

    const currentPopupContent = document.getElementById(popupContentId);
    if (currentPopupContent) {
        currentPopupContent.addEventListener('scroll', updatePanelPosition);
    }
    window.addEventListener('scroll', updatePanelPosition);
    window.addEventListener('resize', updatePanelPosition);
    const resizeObserver = new ResizeObserver(updatePanelPosition);
    if (currentPopupContent) {
        resizeObserver.observe(currentPopupContent);
    }

    setTimeout(() => {
        updatePanelVisibility();
    }, 0);
    
    // Дополнительное обновление после небольшой задержки (для корректной работы с изображениями)
    setTimeout(() => {
        updatePanelPosition();
    }, 100);
    
    setTimeout(() => {
        updatePanelPosition();
    }, 300);
    
    // Отслеживаем загрузку изображений в гриде
    const observeImages = () => {
        const images = gridContainer.querySelectorAll('img');
        let loadedCount = 0;
        const totalImages = images.length;
        
        if (totalImages === 0) return;
        
        images.forEach(img => {
            if (img.complete) {
                loadedCount++;
                if (loadedCount === totalImages) {
                    updatePanelPosition();
                }
            } else {
                img.addEventListener('load', () => {
                    loadedCount++;
                    if (loadedCount === totalImages) {
                        updatePanelPosition();
                    }
                });
                img.addEventListener('error', () => {
                    loadedCount++;
                    if (loadedCount === totalImages) {
                        updatePanelPosition();
                    }
                });
            }
        });
    };
    
    // Запускаем наблюдение за изображениями с небольшой задержкой
    setTimeout(observeImages, 50);
    
    // MutationObserver для отслеживания изменений в гриде (добавление новых изображений)
    const gridContentObserver = new MutationObserver((mutationsList) => {
        for (const mutation of mutationsList) {
            if (mutation.type === 'childList' && mutation.addedNodes.length > 0) {
                // Проверяем, добавлены ли изображения
                const hasImages = Array.from(mutation.addedNodes).some(node => {
                    if (node.nodeType === 1) { // Element node
                        return node.tagName === 'IMG' || node.querySelector('img');
                    }
                    return false;
                });
                
                if (hasImages) {
                    // Даем время на загрузку и рендеринг
                    setTimeout(() => {
                        updatePanelPosition();
                        observeImages(); // Переотслеживаем новые изображения
                    }, 50);
                }
            }
        }
    });
    
    // Наблюдаем за изменениями в контейнере грида
    gridContentObserver.observe(gridContainer, { 
        childList: true, 
        subtree: true 
    });

    // MutationObserver для ширины actionPanel
    const widthObserver = new MutationObserver((mutationsList) => {
        for (const mutation of mutationsList) {
            if (mutation.type === 'attributes' && mutation.attributeName === 'style') {
                // Если ширина сброшена или изменена Bitrix'ом — вернуть нужную
                updatePanelPosition();
            }
        }
    });
    widthObserver.observe(actionPanel, { attributes: true, attributeFilter: ['style'] });

    let lastRect = null;
    function rafUpdate() {
        const currentPopupContent = document.getElementById(popupContentId);
        if (currentPopupContent) {
            const rect = currentPopupContent.getBoundingClientRect();
            if (!lastRect || rect.left !== lastRect.left || rect.top !== lastRect.top) {
                updatePanelPosition();
                lastRect = { left: rect.left, top: rect.top };
            }
        }
        requestAnimationFrame(rafUpdate);
    }
    rafUpdate();
};
