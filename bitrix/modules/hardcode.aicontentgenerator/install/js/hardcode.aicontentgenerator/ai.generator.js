/**
 * AI Content Generator — демо-логика для статических макетов Bitrix-модуля.
 * Зависимости: только mock-data.json (опционально fetch).
 */
(function () {
  "use strict";

  var DATA_URL = "../../install/js/ai.generator/mock-data.json";

  /** Встроенный fallback, если fetch к mock-data.json недоступен (file://, CORS). */
  var EMBEDDED_MOCK = {
    dashboard: {
      stats: {
        productsGenerated: 1842,
        previewsGenerated: 320,
        tokensSpent: 2456000,
        timeSavedMinutes: 18720,
        timeSavedHours: 312,
        popularModel: {
          provider: "openrouter",
          providerLabel: "OpenRouter",
          model: "gpt-4.1-mini",
          usageCount: 128
        }
      },
      chart: {
        days: 14,
        dates: ["2026-05-14", "2026-05-15", "2026-05-16", "2026-05-17", "2026-05-18", "2026-05-19", "2026-05-20"],
        hasCost: true,
        providers: [
          { id: "openrouter", label: "OpenRouter", kind: "ai" },
          { id: "deepseek", label: "DeepSeek", kind: "ai" },
          { id: "seo_pro", label: "SEO PRO", kind: "seo_pro" }
        ],
        generationTypes: [
          { id: "description", label: "Описание товара" },
          { id: "seo_title", label: "SEO title" }
        ],
        points: [
          { date: "2026-05-14", provider: "openrouter", generationType: "description", products: 12, tokens: 120000, cost: 0 },
          { date: "2026-05-15", provider: "openrouter", generationType: "description", products: 9, tokens: 98000, cost: 0 },
          { date: "2026-05-16", provider: "deepseek", generationType: "seo_title", products: 15, tokens: 56000, cost: 0 },
          { date: "2026-05-17", provider: "seo_pro", generationType: "description", products: 8, tokens: 3200, cost: 24 },
          { date: "2026-05-18", provider: "openrouter", generationType: "description", products: 20, tokens: 201000, cost: 0 },
          { date: "2026-05-19", provider: "deepseek", generationType: "description", products: 11, tokens: 78000, cost: 0 },
          { date: "2026-05-20", provider: "seo_pro", generationType: "description", products: 6, tokens: 2400, cost: 18 }
        ]
      },
      recent: [
        { product: "Смартфон Galaxy A55", type: "Описание + SEO", status: "ok", model: "gpt-4.1-mini", date: "2026-05-20 11:42" },
        { product: "Куртка SoftShell Pro", type: "Alt изображений", status: "pending", model: "claude-3-5-sonnet", date: "2026-05-20 11:18" },
        { product: "Стеллаж OfficeLine", type: "SEO текст", status: "ok", model: "gemini-1.5-pro", date: "2026-05-20 10:55" },
        { product: "Блендер PowerMix 1200", type: "Характеристики", status: "error", model: "deepseek-chat", date: "2026-05-20 10:12" }
      ]
    },
    providers: [
      { id: "openai", label: "OpenAI", models: ["gpt-4.1-mini", "gpt-4.1", "gpt-4o"] },
      { id: "claude", label: "Claude", models: ["claude-3-5-sonnet", "claude-3-opus"] },
      { id: "gemini", label: "Gemini", models: ["gemini-1.5-flash", "gemini-1.5-pro"] },
      { id: "deepseek", label: "DeepSeek", models: ["deepseek-chat", "deepseek-reasoner"] },
      { id: "gigachat", label: "Giga Chat", models: ["giga-chat-lite", "giga-chat-pro", "giga-chat-max"] },
      { id: "openroute", label: "Openroute", models: ["openrouter/auto", "anthropic/claude-3.5-sonnet", "openai/gpt-4o"] },
      { id: "xai", label: "x.ai", models: ["grok-2", "grok-2-mini", "grok-beta"] },
      { id: "custom", label: "Свой API", models: ["custom-model-a", "custom-model-b"] }
    ],
    iblockSections: {
      electronics: [
        { id: 10, name: "Смартфоны", depth: 0, count: 124 },
        { id: 11, name: "Планшеты", depth: 0, count: 45 },
        { id: 12, name: "Наушники и аудио", depth: 0, count: 88 },
        { id: 13, name: "Аксессуары", depth: 0, count: 210 },
        { id: 14, name: "Чехлы и защитные стёкла", depth: 1, count: 95 },
        { id: 15, name: "Зарядные устройства", depth: 1, count: 67 }
      ],
      clothing: [
        { id: 20, name: "Верхняя одежда", depth: 0, count: 56 },
        { id: 21, name: "Куртки", depth: 1, count: 32 },
        { id: 22, name: "Обувь", depth: 0, count: 78 },
        { id: 23, name: "Аксессуары", depth: 0, count: 41 }
      ],
      furniture: [
        { id: 30, name: "Офисная мебель", depth: 0, count: 34 },
        { id: 31, name: "Стеллажи и полки", depth: 1, count: 18 },
        { id: 32, name: "Кресла и стулья", depth: 0, count: 27 },
        { id: 33, name: "Столы", depth: 0, count: 22 }
      ]
    },
    iblockProperties: [
      { id: "NAME", label: "Название", kind: "field", promptVar: "NAME", description: "Название товара в каталоге" },
      { id: "PREVIEW_TEXT", label: "Анонс", kind: "field", promptVar: "PREVIEW_TEXT", description: "Краткий анонс элемента" },
      { id: "DETAIL_TEXT", label: "Детальное описание", kind: "field", promptVar: "DETAIL_TEXT", description: "Полное описание товара" },
      { id: "PRICE", label: "Цена", kind: "field", promptVar: "PRICE", description: "Базовая цена товара" },
      { id: "CURRENCY_ID", label: "Валюта", kind: "field", promptVar: "CURRENCY_ID", description: "Код валюты цены" },
      { id: "PROPERTY_BRAND", label: "Бренд", kind: "property", promptVar: "BRAND", description: "Производитель / бренд" },
      { id: "PROPERTY_ARTICLE", label: "Артикул", kind: "property", promptVar: "ARTICLE", description: "Артикул производителя" },
      { id: "PROPERTY_COLOR", label: "Цвет", kind: "property", promptVar: "COLOR", description: "Цвет товара" },
      { id: "PROPERTY_MATERIAL", label: "Материал", kind: "property", promptVar: "MATERIAL", description: "Материал изготовления" },
      { id: "PROPERTY_WEIGHT", label: "Вес, кг", kind: "property", promptVar: "WEIGHT", description: "Вес в килограммах" },
      { id: "PROPERTY_SIZE", label: "Размер", kind: "property", promptVar: "SIZE", description: "Размер / габариты" }
    ],
    promptParamsDefault: ["NAME", "PROPERTY_BRAND", "PRICE", "DETAIL_TEXT", "PROPERTY_MATERIAL", "PROPERTY_COLOR"],
    productSearch: [
      { id: 101, name: "Смартфон Galaxy A55 128GB", iblockId: "electronics", sectionId: 10 },
      { id: 102, name: "Наушники TWS SoundAir 3", iblockId: "electronics", sectionId: 12 },
      { id: 103, name: "Чехол Clear Case A55", iblockId: "electronics", sectionId: 14 },
      { id: 104, name: "Смартфон iPhone 15 128GB", iblockId: "electronics", sectionId: 10 },
      { id: 105, name: "Смартфон Xiaomi Redmi Note 13", iblockId: "electronics", sectionId: 10 },
      { id: 106, name: "Смартфон Pixel 8 Pro", iblockId: "electronics", sectionId: 10 },
      { id: 107, name: "Планшет iPad Air 11", iblockId: "electronics", sectionId: 11 },
      { id: 108, name: "Планшет Galaxy Tab S9 FE", iblockId: "electronics", sectionId: 11 },
      { id: 109, name: "Планшет Lenovo Tab P12", iblockId: "electronics", sectionId: 11 },
      { id: 110, name: "Наушники Sony WH-1000XM5", iblockId: "electronics", sectionId: 12 },
      { id: 111, name: "Наушники JBL Tune 770NC", iblockId: "electronics", sectionId: 12 },
      { id: 112, name: "Колонка SoundCore Motion+", iblockId: "electronics", sectionId: 12 },
      { id: 113, name: "Кабель USB-C PowerLine 2 м", iblockId: "electronics", sectionId: 13 },
      { id: 114, name: "Переходник HDMI USB-C Pro", iblockId: "electronics", sectionId: 13 },
      { id: 115, name: "Защитное стекло Galaxy A55", iblockId: "electronics", sectionId: 14 },
      { id: 116, name: "Чехол Leather Case iPhone 15", iblockId: "electronics", sectionId: 14 },
      { id: 117, name: "Зарядное устройство GaN 65W", iblockId: "electronics", sectionId: 15 },
      { id: 118, name: "Беспроводная зарядка MagSafe Stand", iblockId: "electronics", sectionId: 15 },
      { id: 201, name: "Куртка SoftShell Pro", iblockId: "clothing", sectionId: 21 },
      { id: 202, name: "Кроссовки Urban Run", iblockId: "clothing", sectionId: 22 },
      { id: 203, name: "Пальто Wool Classic", iblockId: "clothing", sectionId: 20 },
      { id: 204, name: "Плащ RainGuard Light", iblockId: "clothing", sectionId: 20 },
      { id: 205, name: "Куртка Down Jacket Arctic", iblockId: "clothing", sectionId: 21 },
      { id: 206, name: "Ветровка City Shell", iblockId: "clothing", sectionId: 21 },
      { id: 207, name: "Ботинки Trek Comfort", iblockId: "clothing", sectionId: 22 },
      { id: 208, name: "Кеды Canvas Daily", iblockId: "clothing", sectionId: 22 },
      { id: 209, name: "Рюкзак Travel Pack 28", iblockId: "clothing", sectionId: 23 },
      { id: 210, name: "Шапка Merino Warm", iblockId: "clothing", sectionId: 23 },
      { id: 301, name: "Кресло офисное ErgoLine", iblockId: "furniture", sectionId: 32 },
      { id: 302, name: "Кресло игровое ErgoOne", iblockId: "furniture", sectionId: 32 },
      { id: 303, name: "Стул Stack Chair", iblockId: "furniture", sectionId: 32 },
      { id: 304, name: "Стеллаж Metal Rack 200", iblockId: "furniture", sectionId: 31 },
      { id: 305, name: "Стеллаж OfficeLine 180", iblockId: "furniture", sectionId: 31 },
      { id: 306, name: "Полка настенная Loft 90", iblockId: "furniture", sectionId: 31 },
      { id: 307, name: "Стол письменный Compact 120", iblockId: "furniture", sectionId: 33 },
      { id: 308, name: "Стол рабочий FlexDesk Pro", iblockId: "furniture", sectionId: 33 },
      { id: 309, name: "Тумба мобильная Office Box", iblockId: "furniture", sectionId: 30 }
    ],
    history: [
      { id: 90012, type: "Товар / описание", model: "gpt-4.1-mini", tokens: 1840, status: "ok", user: "admin", date: "2026-05-20 09:40" },
      { id: 90011, type: "SEO meta", model: "claude-3-5-sonnet", tokens: 920, status: "ok", user: "content", date: "2026-05-20 09:12" },
      { id: 90010, type: "Изображение", model: "gemini-1.5-flash", tokens: 0, status: "error", user: "admin", date: "2026-05-19 18:22" }
    ],
    groups: [
      { id: 1, name: "Администраторы" },
      { id: 2, name: "Контент-менеджеры" }
    ],
    settings: {
      openrouter_timeout: "45",
      openrouter_history_days: "90",
      openrouter_tokens_used: "0",
      agent_interval: "300",
      agent_batch_size: "20",
      agent_max_jobs: "5",
      agent_retry_count: "2",
      agent_retry_delay: "60",
      agent_on_error: "stop_item",
      agent_enabled: true,
      openrouter_allowed_groups: [1],
      seo_pro_allowed_groups: [1],
      module_access_groups: [1],
      page_access: {
        dashboard: [1],
        seo: [1],
        queue: [1],
        history: [1],
        settings: [1],
        docs: [1]
      },
      can_use_seo_pro: true,
      can_use_provider: true,
      can_access_settings: true,
      default_product_filters: "name"
    },
    historyDetail: {
      prompt: "Сгенерируй продающее описание для {NAME}. Цена: {PRICE}.",
      response: "Galaxy A55 — сбалансированный смартфон с защитой IP67, ярким AMOLED 120 Гц и камерой 50 Мп...",
      tokens: 1840,
      cost: 0.12,
      logs: "[12:01:02] Запрос отправлен\n[12:01:04] Ответ получен, валидация полей"
    },
    images: [
      { id: "img-1", label: "512×512", model: "dall-e-3", style: "Marketplace" },
      { id: "img-2", label: "1024×1024", model: "gemini", style: "Studio" },
      { id: "img-3", label: "1024×1024", model: "custom", style: "Luxury" }
    ]
  };

  function loadMockData() {
    if (BX.AIGenerator.isModulePageContext && BX.AIGenerator.isModulePageContext()) {
      return Promise.resolve(EMBEDDED_MOCK);
    }
    return fetchJson(DATA_URL).catch(function () {
      console.warn("[AIGenerator] mock-data.json недоступен — встроенный fallback.");
      return EMBEDDED_MOCK;
    });
  }

  if (typeof window.BX === "undefined") {
    window.BX = {};
  }

  BX.ready = BX.ready || function (fn) {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", fn);
    } else {
      fn();
    }
  };

  BX.namespace = BX.namespace || function (name) {
    var parts = name.split(".");
    var root = window;
    for (var i = 0; i < parts.length; i++) {
      if (!root[parts[i]]) {
        root[parts[i]] = {};
      }
      root = root[parts[i]];
    }
    return root;
  };

  BX.namespace("BX.AIGenerator");

  BX.AIGenerator.isModuleMode = function () {
    if (typeof window.HCAIG_resolveConfig === "function") {
      var config = window.HCAIG_resolveConfig();
      return !!(config && config.moduleMode && typeof window.HCAIG_API === "function");
    }
    return !!(window.HCAIG_CONFIG && window.HCAIG_CONFIG.moduleMode && typeof window.HCAIG_API === "function");
  };

  BX.AIGenerator.isModulePageContext = function () {
    if (BX.AIGenerator.isModuleMode()) {
      return true;
    }
    if (document.getElementById("hcaig-app-config")) {
      return true;
    }
    if (document.body && document.body.getAttribute("data-hcaig-config")) {
      return true;
    }
    return !!(window.HCAIG_CONFIG && window.HCAIG_CONFIG.moduleMode);
  };

  BX.AIGenerator.api = function (action, payload) {
    if (window.__aiSharewareLocked && action !== "system.status") {
      return Promise.reject(new Error(window.__aiSharewareLockMessage || "Демо-период истёк"));
    }
    if (typeof window.HCAIG_API === "function") {
      return window.HCAIG_API(action, payload || {});
    }
    return Promise.reject(new Error("HCAIG API unavailable"));
  };

  BX.AIGenerator.getSharewareBuyUrl = function (shareware) {
    return (shareware && shareware.buyUrl)
      || "https://marketplace.1c-bitrix.ru/tobasket.php?ID=hardcode.aicontentgenerator";
  };

  BX.AIGenerator.appendSharewareBuyLink = function (container, shareware) {
    var link = document.createElement("a");
    link.href = BX.AIGenerator.getSharewareBuyUrl(shareware);
    link.target = "_blank";
    link.rel = "noopener noreferrer";
    link.textContent = "Купить модуль";
    link.className = "ai-generator-shareware-buy-link";
    container.appendChild(document.createTextNode(" "));
    container.appendChild(link);
  };

  BX.AIGenerator.removeSharewareBanners = function () {
    document
      .querySelectorAll("[data-ai-shareware-banner], [data-ai-shareware-expired-banner]")
      .forEach(function (banner) {
        banner.remove();
      });
  };

  BX.AIGenerator.applySharewareUi = function (shareware) {
    if (!shareware || shareware.licensed || shareware.statusLabel === "installed") {
      BX.AIGenerator.removeSharewareBanners();
      return;
    }

    if (BX.AIGenerator.isDocsPage()) {
      BX.AIGenerator.removeSharewareBanners();
      return;
    }

    var main = document.querySelector(".ai-generator-module__main");
    if (!main) {
      return;
    }

    var isExpired = shareware.statusLabel === "demo_expired";
    var isProductLimit = !!shareware.demoProductsLimitReached;
    var productLimitMessage =
      "Сгенерировано 50 товаров в демо режиме, для продолжения купите полную версию модуля.";
    var marker = isExpired || isProductLimit ? "data-ai-shareware-expired-banner" : "data-ai-shareware-banner";
    var existingBanner = document.querySelector("[" + marker + "]");
    if (existingBanner) {
      if (!String(existingBanner.textContent || "").trim()) {
        existingBanner.remove();
      } else {
        if (isExpired) {
          BX.AIGenerator.lockModuleUsage(shareware);
        } else if (isProductLimit) {
          BX.AIGenerator.lockModuleUsage(shareware, productLimitMessage);
        }
        return;
      }
    }

    var banner = document.createElement("div");
    banner.className = "ui-alert ai-generator-module__shareware-banner "
      + (isExpired || isProductLimit ? "ui-alert--danger" : "ui-alert--warning");
    banner.setAttribute(marker, "1");
    banner.style.marginBottom = "16px";

    if (isProductLimit) {
      banner.appendChild(document.createTextNode(productLimitMessage));
      BX.AIGenerator.appendSharewareBuyLink(banner, shareware);
      main.insertBefore(banner, main.firstChild);
      BX.AIGenerator.lockModuleUsage(shareware, productLimitMessage);
      return;
    }

    if (isExpired) {
      banner.appendChild(
        document.createTextNode(
          "Демо-период модуля (" + (shareware.demoDays || 5) + " дней) истёк. "
            + "Функции модуля недоступны."
        )
      );
      BX.AIGenerator.appendSharewareBuyLink(banner, shareware);
      main.insertBefore(banner, main.firstChild);
      BX.AIGenerator.lockModuleUsage(shareware);
      return;
    }

    var daysLeft = shareware.demoDaysLeft;
    var demoDays = shareware.demoDays || 5;
    if (typeof daysLeft === "number") {
      daysLeft = Math.min(daysLeft, demoDays);
    }
    var daysText =
      typeof daysLeft === "number" ? " Осталось дней: " + daysLeft + "." : "";
    var demoProductsLeft =
      typeof shareware.demoProductsRemaining === "number" ? shareware.demoProductsRemaining : null;
    var productsText =
      demoProductsLeft != null
        ? " Доступно товаров в демо: " + demoProductsLeft + " из " + (shareware.demoProductLimit || 50) + "."
        : "";
    banner.appendChild(
      document.createTextNode(
        "Демо-режим модуля (" + demoDays + " дней)." + daysText + productsText
          + " Приобретите лицензию для работы без ограничений."
      )
    );
    BX.AIGenerator.appendSharewareBuyLink(banner, shareware);
    main.insertBefore(banner, main.firstChild);
  };

  BX.AIGenerator.lockModuleUsage = function (shareware, lockMessage) {
    window.__aiSharewareLocked = true;
    window.__aiSharewareLockMessage =
      lockMessage || "Демо-период модуля истёк. Купите лицензию для продолжения работы.";
    document.body.classList.add("ai-generator-module--locked");
    if (shareware) {
      window.__aiSharewareInfo = shareware;
    }
  };

  BX.AIGenerator.getSharewareFromPageConfig = function () {
    var config = null;
    if (typeof window.HCAIG_resolveConfig === "function") {
      config = window.HCAIG_resolveConfig();
    } else if (window.HCAIG_CONFIG) {
      config = window.HCAIG_CONFIG;
    }
    if (config && config.shareware) {
      return config.shareware;
    }
    var node = document.getElementById("hcaig-app-config");
    if (node && node.textContent) {
      try {
        var parsed = JSON.parse(node.textContent);
        if (parsed && parsed.shareware) {
          return parsed.shareware;
        }
      } catch (error) {
        /* ignore */
      }
    }
    if (document.body) {
      var raw = document.body.getAttribute("data-hcaig-config");
      if (raw) {
        try {
          var bodyConfig = JSON.parse(raw);
          if (bodyConfig && bodyConfig.shareware) {
            return bodyConfig.shareware;
          }
        } catch (error2) {
          /* ignore */
        }
      }
    }
    return null;
  };

  BX.AIGenerator.initSharewareFromConfig = function () {
    var shareware = BX.AIGenerator.getSharewareFromPageConfig();
    if (shareware) {
      if (window.HCAIG_CONFIG) {
        window.HCAIG_CONFIG.shareware = shareware;
      }
      BX.AIGenerator.applySharewareUi(shareware);
    }
  };

  BX.AIGenerator.refreshSharewareUi = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return Promise.resolve();
    }
    return BX.AIGenerator.api("system.status")
      .then(function (status) {
        if (status && status.shareware) {
          if (window.HCAIG_CONFIG) {
            window.HCAIG_CONFIG.shareware = status.shareware;
          }
          BX.AIGenerator.applySharewareUi(status.shareware);
        }
      })
      .catch(function () {});
  };

  BX.AIGenerator.whenReady = function (fn) {
    window.__aiAppDataPromise.then(fn);
  };

  function loadAppData() {
    if (BX.AIGenerator.isModuleMode()) {
      return Promise.all([
        BX.AIGenerator.api("dashboard.get").catch(function () {
          return { stats: {}, recent: [], chart: [] };
        }),
        BX.AIGenerator.api("iblock.list").catch(function () {
          return [];
        }),
        BX.AIGenerator.api("settings.get").catch(function () {
          return {};
        }),
        BX.AIGenerator.api("groups.list").catch(function () {
          return [];
        })
      ]).then(function (results) {
        return {
          dashboard: {
            stats: results[0].stats || {},
            recent: results[0].recent || [],
            chart: results[0].chart || []
          },
          iblockGroups: results[1],
          settings: results[2],
          groups: results[3],
          history: [],
          iblockSections: {},
          productSearch: [],
          iblockProperties: [],
          promptParamsDefault: ["NAME"],
          providers: [{ id: "openrouter", label: "OpenRouter", models: [] }]
        };
      });
    }
    if (BX.AIGenerator.isModulePageContext()) {
      return Promise.resolve({
        dashboard: { stats: {}, recent: [], chart: {} },
        iblockGroups: [],
        settings: {},
        groups: [],
        history: [],
        iblockSections: {},
        productSearch: [],
        iblockProperties: [],
        promptParamsDefault: ["NAME"],
        providers: []
      });
    }
    return loadMockData();
  }

  var NotificationCenter = {
    notify: function (opts) {
      var host = document.querySelector(".ai-notification-host");
      if (!host) {
        host = document.createElement("div");
        host.className = "ai-notification-host";
        document.body.appendChild(host);
      }
      var el = document.createElement("div");
      var type = (opts && opts.type) || "info";
      el.className = "ai-notification ai-notification--" + type;
      el.textContent = (opts && opts.content) || "";
      host.appendChild(el);
      setTimeout(function () {
        el.remove();
      }, opts && opts.duration ? opts.duration : 4000);
    }
  };

  if (!BX.UI) {
    BX.UI = {};
  }
  if (!BX.UI.Notification) {
    BX.UI.Notification = {};
  }
  if (!BX.UI.Notification.Center) {
    BX.UI.Notification.Center = NotificationCenter;
  }

  function fetchJson(url) {
    return fetch(url, { credentials: "same-origin" }).then(function (r) {
      if (!r.ok) {
        throw new Error("HTTP " + r.status);
      }
      return r.json();
    });
  }

  function formatNumber(n) {
    var value = Number(n);
    if (!isFinite(value)) {
      value = 0;
    }
    return String(Math.round(value)).replace(/\B(?=(\d{3})+(?!\d))/g, " ");
  }

  function formatGenAmount(value) {
    var num = Number(value);
    if (!isFinite(num)) {
      return "—";
    }
    if (Math.abs(num - Math.round(num)) < 0.00001) {
      return formatNumber(Math.round(num));
    }
    return String(num.toFixed(4)).replace(/\.?0+$/, "");
  }

  BX.AIGenerator.formatGenAmount = formatGenAmount;

  BX.AIGenerator.isBitrixAdmin = function () {
    var cfg = window.HCAIG_CONFIG || {};
    return !!cfg.isBitrixAdmin;
  };

  BX.AIGenerator.sanitizePreviewHtml = function (html) {
    html = String(html || "");
    if (!html) {
      return Promise.resolve("");
    }
    if (!BX.AIGenerator.isModuleMode()) {
      return Promise.resolve(html);
    }
    return BX.AIGenerator.api("utility.sanitizeHtml", { html: html }).then(function (data) {
      return data && data.html != null ? String(data.html) : "";
    });
  };

  BX.AIGenerator.sanitizeSeoHtml = function (html) {
    if (!html) {
      return "";
    }
    var allowed = {
      P: true,
      UL: true,
      OL: true,
      LI: true,
      STRONG: true,
      B: true,
      EM: true,
      I: true,
      BR: true,
      SPAN: true
    };
    var template = document.createElement("template");
    template.innerHTML = String(html);

    function clean(node) {
      var child = node.firstChild;
      while (child) {
        var next = child.nextSibling;
        if (child.nodeType === Node.ELEMENT_NODE) {
          if (!allowed[child.tagName]) {
            while (child.firstChild) {
              node.insertBefore(child.firstChild, child);
            }
            node.removeChild(child);
          } else {
            Array.prototype.slice.call(child.attributes).forEach(function (attr) {
              child.removeAttribute(attr.name);
            });
            clean(child);
          }
        }
        child = next;
      }
    }

    clean(template.content);
    var wrap = document.createElement("div");
    wrap.appendChild(template.content.cloneNode(true));
    return wrap.innerHTML;
  };

  BX.AIGenerator.resolveTariffDescriptions = function (tariff) {
    tariff = tariff || {};
    var shortHtml = tariff.short_description || "";
    var longHtml = tariff.long_description || "";
    if (!shortHtml && longHtml) {
      return { shortHtml: "", longHtml: longHtml };
    }
    if (!shortHtml && tariff.description) {
      shortHtml = tariff.description;
    }
    return { shortHtml: shortHtml, longHtml: longHtml };
  };

  BX.AIGenerator.resolveVersionDescriptions = function (version) {
    version = version || {};
    var shortHtml = version.short_description || "";
    var longHtml = version.long_description || "";
    if (!shortHtml && longHtml) {
      return { shortHtml: "", longHtml: longHtml };
    }
    if (!shortHtml && version.description) {
      shortHtml = version.description;
    }
    return { shortHtml: shortHtml, longHtml: longHtml };
  };

  BX.AIGenerator.getSeoCatalogContext = function (fallback) {
    return window.__aiSeoCatalogContext || fallback || {};
  };

  BX.AIGenerator.hasMeaningfulSeoHtml = function (html) {
    if (!html) {
      return false;
    }
    var probe = document.createElement("div");
    probe.innerHTML = String(html);
    return String(probe.textContent || "").replace(/\s+/g, "").length > 0;
  };

  BX.AIGenerator.renderSeoCatalogDescription = function (container, options) {
    if (!container) {
      return;
    }
    options = options || {};
    var shortHtml = options.shortHtml || "";
    var longHtml = options.longHtml || "";
    var plainText = options.plainText || "";

    if (!shortHtml && !longHtml && plainText) {
      shortHtml = plainText;
    }

    shortHtml = shortHtml ? BX.AIGenerator.sanitizeSeoHtml(shortHtml) : "";
    longHtml = longHtml ? BX.AIGenerator.sanitizeSeoHtml(longHtml) : "";

    container.innerHTML = "";
    container.hidden = true;

    if (
      (!shortHtml || !BX.AIGenerator.hasMeaningfulSeoHtml(shortHtml)) &&
      (!longHtml || !BX.AIGenerator.hasMeaningfulSeoHtml(longHtml))
    ) {
      return;
    }

    container.hidden = false;
    container.className = container.className.indexOf("ai-seo-billing-tariff-card__description") >= 0
      ? "ai-seo-billing-tariff-card__description ai-seo-catalog-desc ui-alert ui-alert--info"
      : "ai-seo-catalog-desc ui-alert ui-alert--info";

    if (shortHtml) {
      var shortEl = document.createElement("div");
      shortEl.className = "ai-seo-catalog-desc__short";
      shortEl.innerHTML = shortHtml;
      container.appendChild(shortEl);
    }

    var hasLong = !!longHtml && longHtml !== shortHtml;
    if (hasLong) {
      var longEl = document.createElement("div");
      longEl.className = "ai-seo-catalog-desc__long";
      longEl.hidden = true;
      longEl.innerHTML = longHtml;
      container.appendChild(longEl);

      var toggleBtn = document.createElement("button");
      toggleBtn.type = "button";
      toggleBtn.className = "ai-seo-catalog-desc__toggle";
      toggleBtn.textContent = "Подробнее";
      toggleBtn.addEventListener("click", function () {
        var expanded = !longEl.hidden;
        longEl.hidden = expanded;
        toggleBtn.textContent = expanded ? "Подробнее" : "Свернуть";
      });
      container.appendChild(toggleBtn);
    }
  };

  BX.AIGenerator.formatQueueSeoBilling = function (billing) {
    if (!billing || typeof billing !== "object") {
      return "";
    }
    var parts = [];
    if (billing.gen_cost != null && Number(billing.gen_cost) > 0) {
      parts.push("Стоимость: " + formatGenAmount(billing.gen_cost) + " ГЕН");
    }
    var gen = billing.gen || {};
    if (gen.held != null && Number(gen.held) > 0) {
      parts.push("резерв " + formatGenAmount(gen.held) + " ГЕН");
    }
    if (gen.charged != null && Number(gen.charged) > 0) {
      parts.push("списано " + formatGenAmount(gen.charged) + " ГЕН");
    }
    var bonus = billing.bonus || {};
    if (bonus.held != null && Number(bonus.held) > 0) {
      parts.push("бонус резерв " + formatGenAmount(bonus.held));
    }
    if (bonus.charged != null && Number(bonus.charged) > 0) {
      parts.push("бонус списано " + formatGenAmount(bonus.charged));
    }
    return parts.join(" · ");
  };

  BX.AIGenerator.isSeoWalletFormat = function (data) {
    return !!(
      data &&
      typeof data === "object" &&
      !Array.isArray(data) &&
      (data.gen || data.bonus || data.total_available != null)
    );
  };

  BX.AIGenerator._pageLoadLocks = 0;
  BX.AIGenerator._pageLoadWaiters = [];

  BX.AIGenerator.getCurrentAppPage = function () {
    return (
      document.body.getAttribute("data-ai-page") ||
      (document.querySelector(".ai-generator-module") &&
        document.querySelector(".ai-generator-module").getAttribute("data-ai-page")) ||
      ""
    );
  };

  BX.AIGenerator.isDocsPage = function () {
    if (BX.AIGenerator.getCurrentAppPage() === "docs") {
      return true;
    }
    return !!document.querySelector("[data-ai-docs-tree]");
  };

  BX.AIGenerator.setPageLoading = function (loading) {
    document.querySelectorAll("[data-ai-page-loader]").forEach(function (el) {
      el.hidden = !loading;
      el.setAttribute("aria-busy", loading ? "true" : "false");
    });
  };

  BX.AIGenerator.trackPageLoad = function () {
    BX.AIGenerator._pageLoadLocks += 1;
    BX.AIGenerator.setPageLoading(true);
  };

  BX.AIGenerator.releasePageLoad = function () {
    BX.AIGenerator._pageLoadLocks = Math.max(0, BX.AIGenerator._pageLoadLocks - 1);
    if (BX.AIGenerator._pageLoadLocks <= 0) {
      BX.AIGenerator.setPageLoading(false);
    }
  };

  BX.AIGenerator.completePageLoad = function () {
    BX.AIGenerator._pageLoadLocks = 0;
    BX.AIGenerator.setPageLoading(false);
  };

  BX.AIGenerator._pageLoadFinalized = false;
  BX.AIGenerator._pageLoadFinalizeTimer = null;
  BX.AIGenerator._pageLoadSafetyTimer = null;

  BX.AIGenerator.schedulePageLoadFinalize = function () {
    if (BX.AIGenerator._pageLoadFinalized) {
      return;
    }
    if (BX.AIGenerator._pageLoadFinalizeTimer) {
      clearTimeout(BX.AIGenerator._pageLoadFinalizeTimer);
    }
    BX.AIGenerator._pageLoadFinalizeTimer = setTimeout(function () {
      BX.AIGenerator._pageLoadFinalizeTimer = null;
      BX.AIGenerator.runPageLoadFinalize();
    }, 120);
  };

  BX.AIGenerator.runPageLoadFinalize = function () {
    if (BX.AIGenerator._pageLoadFinalized) {
      return;
    }
    var waiters = BX.AIGenerator._pageLoadWaiters || [];
    var waiterCount = waiters.length;
    if (!waiterCount && BX.AIGenerator._pageLoadLocks <= 0) {
      BX.AIGenerator._pageLoadFinalized = true;
      if (BX.AIGenerator._pageLoadSafetyTimer) {
        clearTimeout(BX.AIGenerator._pageLoadSafetyTimer);
        BX.AIGenerator._pageLoadSafetyTimer = null;
      }
      BX.AIGenerator.completePageLoad();
      return;
    }
    var snapshot = waiters.slice();
    Promise.all(
      snapshot.map(function (promise) {
        return Promise.resolve(promise).catch(function () {});
      })
    ).finally(function () {
      if (BX.AIGenerator._pageLoadFinalized) {
        return;
      }
      if ((BX.AIGenerator._pageLoadWaiters || []).length > waiterCount) {
        BX.AIGenerator.schedulePageLoadFinalize();
        return;
      }
      BX.AIGenerator._pageLoadFinalized = true;
      if (BX.AIGenerator._pageLoadSafetyTimer) {
        clearTimeout(BX.AIGenerator._pageLoadSafetyTimer);
        BX.AIGenerator._pageLoadSafetyTimer = null;
      }
      BX.AIGenerator.completePageLoad();
    });
  };

  BX.AIGenerator.waitForPageLoad = function (promise) {
    if (BX.AIGenerator._pageLoadFinalized) {
      return promise;
    }
    if (promise && typeof promise.then === "function") {
      BX.AIGenerator._pageLoadWaiters.push(promise);
      BX.AIGenerator.schedulePageLoadFinalize();
    }
    return promise;
  };

  BX.AIGenerator.bootstrapPageLoading = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.setPageLoading(false);
      return;
    }
    var page = BX.AIGenerator.getCurrentAppPage();
    var tracked = false;
    if (page === "dashboard") {
      if (
        document.getElementById("ai-stat-products") ||
        document.querySelector("[data-ai-chart-canvas]") ||
        document.querySelector("[data-history-tbody]")
      ) {
        BX.AIGenerator.trackPageLoad();
        tracked = true;
      }
    } else if (
      page === "queue" ||
      page === "seo_billing" ||
      page === "settings" ||
      page === "seo" ||
      page === "history"
    ) {
      BX.AIGenerator.trackPageLoad();
      tracked = true;
    }
    if (!tracked) {
      BX.AIGenerator.setPageLoading(false);
      return;
    }
    BX.AIGenerator._pageLoadSafetyTimer = setTimeout(function () {
      if (!BX.AIGenerator._pageLoadFinalized) {
        BX.AIGenerator._pageLoadFinalized = true;
        BX.AIGenerator.completePageLoad();
      }
    }, 30000);
  };

  BX.AIGenerator.buildQueueUrl = function () {
    var config =
      typeof window.HCAIG_resolveConfig === "function"
        ? window.HCAIG_resolveConfig()
        : window.HCAIG_CONFIG || {};
    var lang = config.lang || "ru";
    var appBase = config.appBaseUrl || "/bitrix/tools/hardcode.aicontentgenerator/app.php";
    return appBase + "?page=queue&lang=" + encodeURIComponent(lang);
  };

  BX.AIGenerator.buildSeoBillingUrl = function (options) {
    options = options || {};
    var config =
      typeof window.HCAIG_resolveConfig === "function"
        ? window.HCAIG_resolveConfig()
        : window.HCAIG_CONFIG || {};
    var lang = config.lang || "ru";
    var appBase = config.appBaseUrl || "/bitrix/tools/hardcode.aicontentgenerator/app.php";
    var defaultBase = appBase + "?page=seo_billing&lang=" + encodeURIComponent(lang);
    var base = options.billingUrl || (window.__aiSeoCatalogContext && window.__aiSeoCatalogContext.billingUrl) || defaultBase;
    if (base.indexOf("/bitrix/admin/hardcode_aicontentgenerator_seo_billing.php") >= 0) {
      base = defaultBase;
    } else if (base.indexOf("page=seo_billing") < 0) {
      base = defaultBase;
    }
    var parts = [];
    ["pipeline", "version", "products", "quantity", "deficit"].forEach(function (key) {
      if (options[key] != null && options[key] !== "") {
        parts.push(key + "=" + encodeURIComponent(String(options[key])));
      }
    });
    if (!parts.length) {
      return base;
    }
    return base + (base.indexOf("?") >= 0 ? "&" : "?") + parts.join("&");
  };

  BX.AIGenerator.applySeoWalletFromApi = function (wallet) {
    if (!BX.AIGenerator.isSeoWalletFormat(wallet)) {
      return;
    }
    if (!window.__aiSeoCatalogContext) {
      window.__aiSeoCatalogContext = {};
    }
    window.__aiSeoCatalogContext.wallet = wallet;
    document.querySelectorAll("[data-ai-seo-billing-balances], [data-ai-settings-seo-balances], [data-ai-seo-access-balances]").forEach(function (el) {
      BX.AIGenerator.renderSeoGenerationBalances(el, wallet, { catalogLoaded: true });
    });
    document.dispatchEvent(new CustomEvent("ai:seo-wallet-updated", { detail: { wallet: wallet } }));
  };

  BX.AIGenerator.bindSeoPipelineSelects = function (container, context, onChange) {
    if (!container) {
      return;
    }
    var pipelineSelect = container.querySelector("[data-ai-seo-pipeline], [data-ai-seo-billing-calc-pipeline]");
    var versionSelect = container.querySelector("[data-ai-seo-pipeline-version], [data-ai-seo-billing-calc-version]");
    if (!pipelineSelect || !versionSelect) {
      return;
    }

    function getContext() {
      return BX.AIGenerator.getSeoCatalogContext(context);
    }

    function fillVersionOptions(pipelineCode, preferredVersion) {
      var pipelines = getContext().pipelines || [];
      var pipeline = pipelines.find(function (item) {
        return item.code === pipelineCode;
      });
      var current = preferredVersion || versionSelect.value;
      versionSelect.innerHTML = "";
      (pipeline && pipeline.versions ? pipeline.versions : []).forEach(function (version) {
        var option = document.createElement("option");
        option.value = String(version.version);
        var label = "v" + version.version;
        if (version.gen_cost != null) {
          label += " (" + formatGenAmount(version.gen_cost) + " ГЕН/карточка)";
        }
        if (version.is_active) {
          label += " • активная";
        }
        option.textContent = label;
        versionSelect.appendChild(option);
      });
      if (current && versionSelect.querySelector('option[value="' + current + '"]')) {
        versionSelect.value = String(current);
      } else if (pipeline && pipeline.versions && pipeline.versions.length) {
        var active = pipeline.versions.find(function (version) {
          return version.is_active;
        });
        versionSelect.value = String((active || pipeline.versions[pipeline.versions.length - 1]).version);
      }
      updateCatalogDescriptions();
    }

    function updateCatalogDescriptions() {
      var catalogContext = getContext();
      var pipelines = catalogContext.pipelines || [];
      var pipeline = pipelines.find(function (item) {
        return item.code === pipelineSelect.value;
      });
      var versionNumber = parseInt(versionSelect.value, 10) || 0;
      var version =
        pipeline && pipeline.versions
          ? pipeline.versions.find(function (item) {
              return String(item.version) === String(versionNumber);
            })
          : null;
      var pipelineDescEl = container.querySelector("[data-ai-seo-pipeline-desc]");
      var versionDescEl = container.querySelector("[data-ai-seo-version-desc]");
      BX.AIGenerator.renderSeoCatalogDescription(pipelineDescEl, {
        plainText: pipeline ? pipeline.description || "" : ""
      });
      BX.AIGenerator.renderSeoCatalogDescription(
        versionDescEl,
        BX.AIGenerator.resolveVersionDescriptions(version)
      );
    }

    function fillPipelineOptions(preferred) {
      preferred = preferred || {};
      var catalogContext = getContext();
      var pipelines = catalogContext.pipelines || [];
      var defaultCode = catalogContext.defaultPipelineCode || "product_description";
      var current = preferred.pipeline || pipelineSelect.value;
      pipelineSelect.innerHTML = "";
      pipelines.forEach(function (pipeline) {
        var option = document.createElement("option");
        option.value = pipeline.code;
        option.textContent = pipeline.name || pipeline.code;
        pipelineSelect.appendChild(option);
      });
      if (current && pipelineSelect.querySelector('option[value="' + current + '"]')) {
        pipelineSelect.value = current;
      } else if (defaultCode) {
        pipelineSelect.value = defaultCode;
      }
      fillVersionOptions(pipelineSelect.value, preferred.version || "");
    }

    function notifyChange() {
      if (typeof onChange === "function") {
        onChange();
      }
    }

    if (!container.__aiSeoPipelineBound) {
      container.__aiSeoPipelineBound = true;
      pipelineSelect.addEventListener("change", function () {
        fillVersionOptions(pipelineSelect.value);
        notifyChange();
      });
      versionSelect.addEventListener("change", function () {
        updateCatalogDescriptions();
        notifyChange();
      });
    }

    fillPipelineOptions({});

    var controls = {
      refresh: fillPipelineOptions,
      updateDescriptions: updateCatalogDescriptions,
      getGenCost: function () {
        var pipelines = getContext().pipelines || [];
        var pipeline = pipelines.find(function (item) {
          return item.code === pipelineSelect.value;
        });
        var versionNumber = parseInt(versionSelect.value, 10) || 0;
        if (!pipeline || !pipeline.versions) {
          return 0;
        }
        var version = pipeline.versions.find(function (item) {
          return String(item.version) === String(versionNumber);
        });
        return version && version.gen_cost != null ? Number(version.gen_cost) : 0;
      },
      getValues: function () {
        return {
          pipeline: pipelineSelect.value,
          version: parseInt(versionSelect.value, 10) || 0
        };
      }
    };

    container.__aiSeoPipelineControls = controls;
    return controls;
  };

  function setText(id, text) {
    var el = document.getElementById(id);
    if (el) {
      el.textContent = text;
    }
  }

  function toggleClass(el, className, on) {
    if (!el) {
      return;
    }
    if (on) {
      el.classList.add(className);
    } else {
      el.classList.remove(className);
    }
  }

  BX.AIGenerator.initHelpTooltips = function (root) {
    root = root || document;
    root.querySelectorAll(".ai-help-tooltip").forEach(function (el) {
      var text = el.getAttribute("data-tooltip") || el.getAttribute("title");
      if (!text) {
        return;
      }
      el.setAttribute("data-tooltip", text);
      el.setAttribute("aria-label", text);
      if (!el.hasAttribute("tabindex")) {
        el.setAttribute("tabindex", "0");
      }
      if (!el.getAttribute("role")) {
        el.setAttribute("role", "note");
      }
      el.removeAttribute("title");
    });
  };

  BX.AIGenerator.escapeHtmlAttr = function (text) {
    return String(text || "")
      .replace(/&/g, "&amp;")
      .replace(/"/g, "&quot;")
      .replace(/</g, "&lt;");
  };

  BX.AIGenerator.escapeHtml = function (text) {
    return String(text || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  };

  BX.AIGenerator.settingsHelpTooltip = function (text) {
    var safe = BX.AIGenerator.escapeHtmlAttr(text);
    return (
      '<span class="ai-help-tooltip" data-tooltip="' +
      safe +
      '" tabindex="0" role="note" aria-label="' +
      safe +
      '">?</span>'
    );
  };

  BX.AIGenerator.formatRuMobilePhoneMask = function (value) {
    var digits = String(value || "").replace(/\D/g, "");
    if (!digits.length) {
      return "";
    }
    if (digits.charAt(0) === "8") {
      digits = "7" + digits.slice(1);
    }
    if (digits.charAt(0) !== "7") {
      digits = "7" + digits;
    }
    digits = digits.slice(0, 11);
    if (digits.length === 1) {
      return "+7";
    }
    var formatted = "+7 (" + digits.slice(1, 4);
    if (digits.length >= 4) {
      formatted += ")";
    }
    if (digits.length > 4) {
      formatted += " " + digits.slice(4, 7);
    }
    if (digits.length > 7) {
      formatted += "-" + digits.slice(7, 9);
    }
    if (digits.length > 9) {
      formatted += "-" + digits.slice(9, 11);
    }
    return formatted;
  };

  BX.AIGenerator.normalizeRuMobilePhoneForApi = function (value) {
    var digits = String(value || "").replace(/\D/g, "");
    if (!digits) {
      return "";
    }
    if (digits.charAt(0) === "8" && digits.length === 11) {
      return "+7" + digits.slice(1);
    }
    if (digits.charAt(0) === "7") {
      return "+" + digits;
    }
    if (digits.length === 10) {
      return "+7" + digits;
    }
    return "+" + digits;
  };

  BX.AIGenerator.isValidRuMobilePhone = function (value, required) {
    var normalized = BX.AIGenerator.normalizeRuMobilePhoneForApi(value);
    if (!normalized) {
      return !required;
    }
    return /^\+7\d{10}$/.test(normalized);
  };

  BX.AIGenerator.bindRuMobilePhoneInput = function (input, onChange) {
    if (!input || input._aiRuPhoneBound) {
      return;
    }
    input._aiRuPhoneBound = true;
    input.addEventListener("input", function () {
      var cursorFromEnd = input.value.length - (input.selectionStart || 0);
      var masked = BX.AIGenerator.formatRuMobilePhoneMask(input.value);
      input.value = masked;
      if (masked) {
        var nextPos = Math.max(0, masked.length - cursorFromEnd);
        try {
          input.setSelectionRange(nextPos, nextPos);
        } catch (e) {
          /* ignore */
        }
      }
      if (typeof onChange === "function") {
        onChange();
      }
    });
    input.addEventListener("focus", function () {
      if (!input.value.trim()) {
        input.value = "+7 (";
        try {
          input.setSelectionRange(input.value.length, input.value.length);
        } catch (e) {
          /* ignore */
        }
      }
    });
    input.addEventListener("blur", function () {
      if (input.value === "+7 (" || input.value === "+7") {
        input.value = "";
      }
      if (typeof onChange === "function") {
        onChange();
      }
    });
  };

  BX.AIGenerator.settingsLabelHtml = function (label, helpText, required) {
    return (
      '<label class="ui-form-label"><span class="ai-label-with-help">' +
      label +
      (required ? '<span class="ui-form-label__required">*</span>' : "") +
      (helpText ? BX.AIGenerator.settingsHelpTooltip(helpText) : "") +
      "</span></label>"
    );
  };

  BX.AIGenerator.initTabs = function (root) {
    root = root || document;
    var tabs = root.querySelectorAll(".ui-tabs[data-ai-tabs]");
    tabs.forEach(function (tabBar) {
      var wrap = tabBar.closest("[data-ai-tab-root]") || tabBar.parentElement;
      var buttons = tabBar.querySelectorAll(".ui-tabs__tab");
      var panels = wrap
        ? Array.prototype.filter.call(wrap.children, function (el) {
            return el.matches && el.matches(".ui-tabs__panel[data-tab-panel]");
          })
        : [];
      buttons.forEach(function (btn) {
        btn.addEventListener("click", function () {
          activateTab(btn.getAttribute("data-tab"));
        });
      });

      function activateTab(id) {
        if (!id) {
          return;
        }
        buttons.forEach(function (b) {
          b.classList.toggle("ui-tabs__tab--active", b.getAttribute("data-tab") === id);
        });
        panels.forEach(function (p) {
          p.classList.toggle("ui-tabs__panel--active", p.getAttribute("data-tab-panel") === id);
        });
      }

      var tabParam = null;
      try {
        tabParam = new URLSearchParams(window.location.search).get("tab");
      } catch (error) {
        tabParam = null;
      }
      if (tabParam) {
        activateTab(tabParam);
      }
    });
  };

  BX.AIGenerator.initSidepanel = function () {
    document.querySelectorAll("[data-ai-sidepanel-open]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-ai-sidepanel-open");
        var overlay = document.querySelector('.ui-sidepanel-overlay[data-sidepanel="' + id + '"]');
        var panel = document.querySelector('.ui-sidepanel[data-sidepanel="' + id + '"]');
        if (overlay) {
          overlay.classList.add("ui-sidepanel-overlay--open");
        }
        if (panel) {
          panel.classList.add("ui-sidepanel--open");
        }
      });
    });
    document.querySelectorAll("[data-ai-sidepanel-close]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-ai-sidepanel-close");
        var overlay = document.querySelector('.ui-sidepanel-overlay[data-sidepanel="' + id + '"]');
        var panel = document.querySelector('.ui-sidepanel[data-sidepanel="' + id + '"]');
        if (overlay) {
          overlay.classList.remove("ui-sidepanel-overlay--open");
        }
        if (panel) {
          panel.classList.remove("ui-sidepanel--open");
        }
      });
    });
    document.querySelectorAll(".ui-sidepanel-overlay").forEach(function (overlay) {
      overlay.addEventListener("click", function () {
        var id = overlay.getAttribute("data-sidepanel");
        document.querySelectorAll('.ui-sidepanel[data-sidepanel="' + id + '"]').forEach(function (p) {
          p.classList.remove("ui-sidepanel--open");
        });
        overlay.classList.remove("ui-sidepanel-overlay--open");
      });
    });
  };

  BX.AIGenerator.fakeLoading = function (containerSelector, ms) {
    var c = document.querySelector(containerSelector);
    if (!c) {
      return Promise.resolve();
    }
    var html = c.innerHTML;
    c.innerHTML =
      '<div class="ai-skeleton-card"></div><div class="mt-md"><div class="ai-skeleton-line"></div><div class="ai-skeleton-line"></div><div class="ai-skeleton-line"></div></div>';
    return new Promise(function (resolve) {
      setTimeout(function () {
        c.innerHTML = html;
        resolve();
      }, ms || 900);
    });
  };

  BX.AIGenerator.setProductPickerLoading = function (loading, message) {
    var blocks = [
      {
        overlay: document.querySelector("[data-ai-product-picker-loading]"),
        list: document.querySelector("[data-ai-product-list]"),
        listClass: "ai-product-picker__list--loading"
      },
      {
        overlay: document.querySelector("[data-ai-catalog-loading]"),
        list: document.querySelector("[data-ai-sections-list]"),
        listClass: "ai-iblock-sections__list--loading"
      }
    ];

    blocks.forEach(function (block) {
      if (!block.overlay) {
        return;
      }
      var textEl = block.overlay.querySelector(".ai-product-picker__loading-text");
      block.overlay.hidden = !loading;
      block.overlay.setAttribute("aria-busy", loading ? "true" : "false");
      if (textEl && message) {
        textEl.textContent = message;
      }
      if (block.list) {
        block.list.classList.toggle(block.listClass, !!loading);
      }
    });
  };

  BX.AIGenerator._catalogLoadPending = 0;

  BX.AIGenerator.beginCatalogLoad = function (message) {
    BX.AIGenerator._catalogLoadPending += 1;
    BX.AIGenerator.setProductPickerLoading(true, message || "Загрузка каталога…");
  };

  BX.AIGenerator.endCatalogLoad = function () {
    BX.AIGenerator._catalogLoadPending = Math.max(0, BX.AIGenerator._catalogLoadPending - 1);
    if (!BX.AIGenerator._catalogLoadPending) {
      BX.AIGenerator.setProductPickerLoading(false);
    }
  };

  BX.AIGenerator.setPreviewProgressVisible = function (visible) {
    var block = document.querySelector("[data-ai-preview-progress]");
    if (block) {
      block.hidden = !visible;
    }
  };

  BX.AIGenerator.startGenerationProgress = function () {
    BX.AIGenerator.stopGenerationProgress(false);
    BX.AIGenerator.setPreviewProgressVisible(true);
    var state = { cancelled: false };
    window.__aiGenProgressState = state;
    var fill = document.querySelector(".ai-progress__fill");
    var percentEl = document.getElementById("ai-gen-percent");
    var startedAt = performance.now();
    var maxDuration = BX.AIGenerator.isSeoProActive && BX.AIGenerator.isSeoProActive() ? 300000 : 120000;

    function tick(now) {
      if (!window.__aiGenProgressState || window.__aiGenProgressState.cancelled) {
        return;
      }
      var elapsed = now - startedAt;
      var t = Math.min(1, elapsed / maxDuration);
      var val = Math.min(92, Math.round(12 + 80 * (1 - Math.exp(-2.8 * t))));
      if (fill) {
        fill.style.width = val + "%";
      }
      if (percentEl) {
        percentEl.textContent = val + "%";
      }
      requestAnimationFrame(tick);
    }

    if (fill) {
      fill.style.width = "12%";
    }
    if (percentEl) {
      percentEl.textContent = "0%";
    }
    requestAnimationFrame(tick);
  };

  BX.AIGenerator.stopGenerationProgress = function (complete) {
    if (window.__aiGenProgressState) {
      window.__aiGenProgressState.cancelled = true;
    }
    var fill = document.querySelector(".ai-progress__fill");
    var percentEl = document.getElementById("ai-gen-percent");
    if (complete) {
      if (fill) {
        fill.style.width = "100%";
      }
      if (percentEl) {
        percentEl.textContent = "100%";
      }
      BX.AIGenerator.setPreviewProgressVisible(false);
      return;
    }
    if (fill && fill.style.width === "12%") {
      fill.style.width = "0%";
    }
    if (percentEl && percentEl.textContent === "0%") {
      percentEl.textContent = "0%";
    }
    BX.AIGenerator.setPreviewProgressVisible(false);
  };

  BX.AIGenerator.clearGenerationApplyLock = function () {
    window.__aiGenerationApplyLocked = false;
    document.querySelectorAll("[data-ai-generation-apply]").forEach(function (btn) {
      btn.removeAttribute("data-ai-apply-locked");
    });
    BX.AIGenerator.syncGenerationActionsState();
  };

  BX.AIGenerator.lockGenerationApply = function () {
    window.__aiGenerationApplyLocked = true;
    document.querySelectorAll("[data-ai-generation-apply]").forEach(function (btn) {
      btn.disabled = true;
      btn.setAttribute("data-ai-apply-locked", "1");
    });
    BX.AIGenerator.syncGenerationActionsState();
  };

  BX.AIGenerator.htmlToPlainText = function (html) {
    html = String(html || "");
    if (!html) {
      return "";
    }
    if (!/<[a-z][\s\S]*>/i.test(html)) {
      return html;
    }
    var div = document.createElement("div");
    div.innerHTML = html;
    return (div.textContent || div.innerText || "").replace(/\s+\n/g, "\n").trim();
  };

  BX.AIGenerator.syncSeoSnippetPreview = function (root, genType, content) {
    root = root || document;
    genType = genType || BX.AIGenerator.getSelectedGenerationType();
    if (BX.AIGenerator.SEO_META_GENERATION_TYPES.indexOf(genType) === -1) {
      return;
    }
    content = BX.AIGenerator.normalizeGeneratedContent(content || "");
    var titleEl =
      root.querySelector("#ai-seo-title") ||
      root.querySelector("[data-ai-queue-preview-title-snippet]");
    var descEl =
      root.querySelector("#ai-seo-desc") ||
      root.querySelector("[data-ai-queue-preview-desc-snippet]");
    if (!content) {
      return;
    }
    if (genType === "seo_title" && titleEl) {
      titleEl.textContent = content;
    } else if (genType === "seo_description" && descEl) {
      descEl.textContent = content;
    } else if (genType === "keywords" && descEl) {
      descEl.textContent = content;
    }
  };

  BX.AIGenerator.syncPreviewViewMode = function (root) {
    root = root || document;
    var mode = window.__aiPreviewViewMode || "text";
    var sourceEl = root.querySelector("[data-ai-preview-text], #ai-result-text");
    var htmlBox = root.querySelector("[data-ai-preview-html]");
    var toggle = root.querySelector("[data-ai-preview-view-toggle]");
    var content = window.__aiGenerationPreviewContent || "";
    var beforeContent = window.__aiGenerationPreviewBefore || "";
    var genType =
      window.__aiGenerationPreviewGenType || BX.AIGenerator.getSelectedGenerationType();
    var isMetaType = BX.AIGenerator.SEO_META_GENERATION_TYPES.indexOf(genType) !== -1;
    var showHtmlToggle =
      !isMetaType &&
      (window.__aiGenerationPreviewHtml === true ||
        /<[a-z][\s\S]*>/i.test(String(content)) ||
        /<[a-z][\s\S]*>/i.test(String(beforeContent)));

    if (isMetaType) {
      BX.AIGenerator.syncSeoSnippetPreview(root, genType, content);
    }

    if (toggle) {
      toggle.hidden = !showHtmlToggle || (!content && !beforeContent);
    }

    var beforePlain = root.querySelector("[data-ai-preview-before], #ai-diff-before");
    var beforeHtml = root.querySelector("[data-ai-preview-before-html]");
    if (beforePlain && beforeHtml) {
      var beforeHasHtml = /<[a-z][\s\S]*>/i.test(String(beforeContent));
      var beforeCanRenderHtml =
        beforeContent && (beforeHasHtml || window.__aiGenerationPreviewHtml === true);
      var beforeHtmlMode = !isMetaType && mode === "html" && beforeCanRenderHtml;
      beforePlain.hidden = !!beforeHtmlMode;
      beforeHtml.hidden = !beforeHtmlMode;
      if (beforeHtmlMode) {
        BX.AIGenerator.sanitizePreviewHtml(beforeContent).then(function (safeBefore) {
          beforeHtml.innerHTML = safeBefore;
        });
      } else {
        beforePlain.textContent = beforeContent || "—";
      }
    }

    if (!sourceEl || !htmlBox) {
      return;
    }

    var htmlMode = mode === "html" && showHtmlToggle && content;
    sourceEl.hidden = !!htmlMode;
    htmlBox.hidden = !htmlMode;
    if (htmlMode) {
      BX.AIGenerator.sanitizePreviewHtml(content).then(function (safeContent) {
        htmlBox.innerHTML = safeContent;
      });
    } else {
      sourceEl.textContent = content;
    }

    if (toggle) {
      toggle.querySelectorAll("[data-ai-preview-view]").forEach(function (btn) {
        var active = btn.getAttribute("data-ai-preview-view") === (htmlMode ? "html" : "text");
        btn.classList.toggle("ai-segment-toggle__btn--active", active);
        btn.setAttribute("aria-pressed", active ? "true" : "false");
      });
    }
  };

  BX.AIGenerator.syncPreviewTextareaHeight = function (textarea) {
    if (!textarea || textarea.hidden || textarea.tagName !== "TEXTAREA") {
      return;
    }
    textarea.style.height = "auto";
    textarea.style.height = Math.max(120, textarea.scrollHeight) + "px";
  };

  BX.AIGenerator.initPreviewViewToggle = function (root) {
    root = root || document;
    var toggle = root.querySelector("[data-ai-preview-view-toggle]");
    if (!toggle || toggle._previewViewReady) {
      return;
    }
    toggle._previewViewReady = true;
    toggle.addEventListener("click", function (event) {
      var btn = event.target.closest("[data-ai-preview-view]");
      if (!btn) {
        return;
      }
      window.__aiPreviewViewMode = btn.getAttribute("data-ai-preview-view") || "text";
      BX.AIGenerator.syncPreviewViewMode(root);
    });
  };

  BX.AIGenerator.runProgressDemo = function (barSelector, labelSelector, options) {
    options = options || {};
    var fill = document.querySelector(barSelector);
    var label = labelSelector ? document.querySelector(labelSelector) : null;
    if (!fill) {
      return;
    }
    var target = options.target != null ? options.target : 100;
    var duration = options.duration || 3200;
    var start = performance.now();
    function frame(now) {
      var t = Math.min(1, (now - start) / duration);
      var eased = t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
      var val = Math.round(target * eased);
      fill.style.width = val + "%";
      if (label && options.textFn) {
        label.textContent = options.textFn(val);
      }
      if (t < 1) {
        requestAnimationFrame(frame);
      } else if (options.onDone) {
        options.onDone();
      }
    }
    requestAnimationFrame(frame);
  };

  BX.AIGenerator.initOpenRouterModelCombobox = function (wrap) {
    if (!wrap || wrap._openRouterComboboxReady) {
      return;
    }
    var input = wrap.querySelector("[data-ai-openrouter-model-input]");
    var hidden = wrap.querySelector("[data-ai-openrouter-model]");
    var dropdown = wrap.querySelector("[data-ai-openrouter-model-dropdown]");
    if (!input || !hidden || !dropdown) {
      return;
    }

    wrap._openRouterModels = wrap._openRouterModels || [];
    wrap._openRouterComboboxReady = true;
    var isOpen = false;
    var modelSearchPlaceholder = "Выберите или найдите модель…";
    var modelLoadingPlaceholder = "Загрузка моделей…";
    var modelUnavailablePlaceholder = "Модели недоступны";

    function getLabel(model) {
      return model.label || model.name || model.id || model;
    }

    function getId(model) {
      return model.id || model;
    }

    function filterModels(query) {
      var q = String(query || "")
        .trim()
        .toLowerCase();
      if (!q) {
        return wrap._openRouterModels.slice();
      }
      return wrap._openRouterModels.filter(function (model) {
        var label = String(getLabel(model)).toLowerCase();
        var id = String(getId(model)).toLowerCase();
        return label.indexOf(q) !== -1 || id.indexOf(q) !== -1;
      });
    }

    function dispatchModelChange() {
      hidden.dispatchEvent(new Event("change", { bubbles: true }));
      if (BX.AIGenerator.syncGenerationActionsState) {
        BX.AIGenerator.syncGenerationActionsState();
      }
    }

    function setValue(modelId, label, silent) {
      hidden.value = modelId || "";
      input.value = label || "";
      if (!silent) {
        dispatchModelChange();
      }
    }

    function syncInputFromHidden() {
      if (!hidden.value) {
        return;
      }
      var found = wrap._openRouterModels.find(function (model) {
        return String(getId(model)) === String(hidden.value);
      });
      if (found) {
        input.value = getLabel(found);
      }
    }

    function renderDropdown(query) {
      var filtered = filterModels(query);
      dropdown.innerHTML = "";
      if (!filtered.length) {
        var empty = document.createElement("div");
        empty.className = "ai-entity-search__option ai-entity-search__option--empty text-muted";
        empty.textContent = wrap._openRouterModels.length ? "Ничего не найдено" : "Модели недоступны";
        dropdown.appendChild(empty);
        return;
      }
      var limit = 80;
      filtered.slice(0, limit).forEach(function (model) {
        var option = document.createElement("button");
        option.type = "button";
        option.className = "ai-entity-search__option";
        option.setAttribute("role", "option");
        option.textContent = getLabel(model);
        option.addEventListener("mousedown", function (event) {
          event.preventDefault();
        });
        option.addEventListener("click", function () {
          setValue(getId(model), getLabel(model));
          closeDropdown();
        });
        dropdown.appendChild(option);
      });
      if (filtered.length > limit) {
        var more = document.createElement("div");
        more.className = "ai-entity-search__option ai-entity-search__option--more text-muted";
        more.textContent = "Показано " + limit + " из " + filtered.length + ". Уточните поиск.";
        dropdown.appendChild(more);
      }
    }

    function openDropdown() {
      if (input.disabled) {
        return;
      }
      isOpen = true;
      dropdown.hidden = false;
      dropdown.classList.add("ai-entity-search__dropdown--open");
      input.setAttribute("aria-expanded", "true");
      renderDropdown(input.value);
    }

    function closeDropdown() {
      isOpen = false;
      dropdown.hidden = true;
      dropdown.classList.remove("ai-entity-search__dropdown--open");
      input.setAttribute("aria-expanded", "false");
    }

    function resolveInputValue() {
      var query = input.value.trim();
      if (!query) {
        hidden.value = "";
        dispatchModelChange();
        return;
      }
      var q = query.toLowerCase();
      var exact = wrap._openRouterModels.find(function (model) {
        var label = String(getLabel(model)).toLowerCase();
        var id = String(getId(model)).toLowerCase();
        return label === q || id === q;
      });
      if (exact) {
        setValue(getId(exact), getLabel(exact));
        return;
      }
      var partial = filterModels(query);
      if (partial.length === 1) {
        setValue(getId(partial[0]), getLabel(partial[0]));
        return;
      }
      if (hidden.value) {
        syncInputFromHidden();
      } else {
        input.value = "";
      }
    }

    input.addEventListener("focus", openDropdown);
    input.addEventListener("click", openDropdown);
    input.addEventListener("input", function () {
      hidden.value = "";
      if (!isOpen) {
        openDropdown();
      } else {
        renderDropdown(input.value);
      }
    });
    input.addEventListener("keydown", function (event) {
      if (event.key === "Escape") {
        closeDropdown();
        syncInputFromHidden();
      }
    });
    input.addEventListener("blur", function () {
      setTimeout(function () {
        closeDropdown();
        resolveInputValue();
      }, 150);
    });

    document.addEventListener("click", function (event) {
      if (!wrap.contains(event.target)) {
        closeDropdown();
      }
    });

    wrap._setOpenRouterModels = function (models, options) {
      options = options || {};
      models = models || [];
      wrap._openRouterModels = models;

      if (options.loading) {
        input.placeholder = modelLoadingPlaceholder;
        setValue("", "", true);
        if (isOpen) {
          renderDropdown("");
        }
        if (!options.silent) {
          dispatchModelChange();
        }
        return;
      }

      var previous = hidden.value;
      if (previous) {
        var found = models.find(function (model) {
          return String(getId(model)) === String(previous);
        });
        if (found) {
          setValue(getId(found), getLabel(found), true);
        } else {
          setValue("", "", true);
        }
      } else {
        setValue("", "", true);
      }

      input.placeholder = models.length ? modelSearchPlaceholder : modelUnavailablePlaceholder;

      if (isOpen) {
        renderDropdown(input.value);
      }
      if (!options.silent) {
        dispatchModelChange();
      }
    };
  };

  BX.AIGenerator.upgradeOpenRouterModelSelect = function (select) {
    if (!select || select.tagName !== "SELECT" || select.closest("[data-ai-openrouter-model-wrap]")) {
      return null;
    }
    var wrap = document.createElement("div");
    wrap.className = "ai-entity-search ai-model-combobox";
    wrap.setAttribute("data-ai-openrouter-model-wrap", "");
    var input = document.createElement("input");
    input.type = "text";
    input.className = "ui-form-input ai-entity-search__input";
    input.setAttribute("data-ai-openrouter-model-input", "");
    input.placeholder = "Выберите или найдите модель…";
    input.autocomplete = "off";
    input.setAttribute("role", "combobox");
    input.setAttribute("aria-expanded", "false");
    if (select.hasAttribute("data-ai-seo-locked-control")) {
      input.setAttribute("data-ai-seo-locked-control", "");
    }
    var hidden = document.createElement("input");
    hidden.type = "hidden";
    hidden.name = select.name || "ai_model";
    hidden.setAttribute("data-ai-openrouter-model", "");
    hidden.value = select.value || "";
    var dropdown = document.createElement("div");
    dropdown.className = "ai-entity-search__dropdown";
    dropdown.setAttribute("data-ai-openrouter-model-dropdown", "");
    dropdown.hidden = true;
    dropdown.setAttribute("role", "listbox");
    wrap.appendChild(input);
    wrap.appendChild(hidden);
    wrap.appendChild(dropdown);
    select.parentNode.insertBefore(wrap, select);
    select.parentNode.removeChild(select);
    BX.AIGenerator.initOpenRouterModelCombobox(wrap);
    return wrap;
  };

  BX.AIGenerator.initOpenRouterModels = function (root) {
    root = root || document;
    if (root.querySelector("[data-ai-generation-provider]")) {
      root.querySelectorAll("[data-ai-openrouter-model-wrap]").forEach(function (wrap) {
        BX.AIGenerator.initOpenRouterModelCombobox(wrap);
      });
      BX.AIGenerator.initGenerationProviders(root);
      return;
    }

    root.querySelectorAll("select[data-ai-openrouter-model]").forEach(function (select) {
      BX.AIGenerator.upgradeOpenRouterModelSelect(select);
    });

    var wraps = root.querySelectorAll("[data-ai-openrouter-model-wrap]");
    if (!wraps.length) {
      return;
    }

    wraps.forEach(function (wrap) {
      BX.AIGenerator.initOpenRouterModelCombobox(wrap);
    });

    function fillModels(models) {
      wraps.forEach(function (wrap) {
        if (wrap._setOpenRouterModels) {
          wrap._setOpenRouterModels(models);
        }
      });
      document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
    }

    if (BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.api("openrouter.models")
        .then(fillModels)
        .catch(function () {
          fillModels([]);
        });
      return;
    }

    window.__aiAppDataPromise.then(function (data) {
      var provider = (data.providers || []).find(function (p) {
        return p.id === "openroute" || p.id === "openrouter";
      });
      fillModels(
        (provider ? provider.models : []).map(function (model) {
          return { id: model, name: model };
        })
      );
    });
  };

  BX.AIGenerator.initIblockList = function () {
    var select = document.querySelector("[data-ai-iblock-select]");
    if (!select) {
      return;
    }

    function fillSelect(groups) {
      var previous = select.value;
      select.innerHTML = "";
      var placeholder = document.createElement("option");
      placeholder.value = "";
      placeholder.textContent = "Выберите инфоблок";
      select.appendChild(placeholder);
      (groups || []).forEach(function (group) {
        var optgroup = document.createElement("optgroup");
        optgroup.label = group.typeName || group.typeId || "Инфоблоки";
        (group.iblocks || []).forEach(function (iblock) {
          var option = document.createElement("option");
          option.value = String(iblock.id);
          option.textContent = iblock.name;
          optgroup.appendChild(option);
        });
        if (optgroup.children.length) {
          select.appendChild(optgroup);
        }
      });
      if (previous) {
        select.value = previous;
      }
    }

    if (BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.beginCatalogLoad("Загрузка списка инфоблоков…");
      var iblockListPromise = BX.AIGenerator.api("iblock.list")
        .then(fillSelect)
        .catch(function () {
          fillSelect([]);
        })
        .finally(function () {
          BX.AIGenerator.endCatalogLoad();
        });
      BX.AIGenerator.waitForPageLoad(iblockListPromise);
      return;
    }

    window.__aiAppDataPromise.then(function () {
      var demoGroups = [
        {
          typeId: "catalog",
          iblocks: [
            { id: "electronics", name: "Электроника" },
            { id: "clothing", name: "Одежда" },
            { id: "furniture", name: "Мебель" }
          ]
        }
      ];
      fillSelect(demoGroups);
    });
  };

  BX.AIGenerator.loadIblockContext = function (iblockId) {
    if (!BX.AIGenerator.isModuleMode() || !iblockId) {
      return Promise.resolve({ fields: [], generationTargets: [], filterProperties: [] });
    }

    BX.AIGenerator.beginCatalogLoad("Загрузка полей инфоблока…");

    return Promise.all([
      BX.AIGenerator.api("iblock.fields", { iblockId: iblockId }),
      BX.AIGenerator.api("iblock.generationTargets", { iblockId: iblockId }),
      BX.AIGenerator.api("iblock.filterProperties", { iblockId: iblockId })
    ]).then(function (results) {
      var fields = results[0] || [];
      var generationTargets = results[1] || [];
      var filterProperties = results[2] || [];
      window.__aiIblockProperties = fields;
      window.__aiIblockGenerationTargets = generationTargets;
      window.__aiIblockFilterProperties = filterProperties;
      if (!window.__aiSelectedPromptParamIds || !window.__aiSelectedPromptParamIds.length) {
        window.__aiSelectedPromptParamIds = fields.some(function (f) {
          return f.id === "NAME";
        })
          ? ["NAME"]
          : fields.slice(0, 1).map(function (f) {
              return f.id;
            });
      }
      document.dispatchEvent(
        new CustomEvent("ai:iblock-context-changed", {
          detail: {
            iblockId: iblockId,
            fields: fields,
            generationTargets: generationTargets,
            filterProperties: filterProperties
          }
        })
      );
      return { fields: fields, generationTargets: generationTargets, filterProperties: filterProperties };
    }).finally(function () {
      BX.AIGenerator.endCatalogLoad();
    });
  };

  BX.AIGenerator.initIblockContext = function () {
    var iblockSelect = document.querySelector("[data-ai-iblock-select]");
    if (!iblockSelect || !BX.AIGenerator.isModuleMode()) {
      return;
    }

    function syncContext() {
      var iblockId = iblockSelect.value;
      if (!iblockId) {
        window.__aiIblockProperties = [];
        window.__aiIblockGenerationTargets = [];
        window.__aiIblockFilterProperties = [];
        document.dispatchEvent(
          new CustomEvent("ai:iblock-context-changed", {
            detail: { iblockId: "", fields: [], generationTargets: [], filterProperties: [] }
          })
        );
        return;
      }
      BX.AIGenerator.loadIblockContext(iblockId).catch(function () {
        document.dispatchEvent(
          new CustomEvent("ai:iblock-context-changed", {
            detail: { iblockId: iblockId, fields: [], filterProperties: [] }
          })
        );
      });
    }

    iblockSelect.addEventListener("change", syncContext);
    if (iblockSelect.value) {
      syncContext();
    }
  };

  BX.AIGenerator.fillGenTypeFieldSelects = function (fields) {
    var defaults = {
      seo_title: "IPROPERTY_TEMPLATES_ELEMENT_META_TITLE",
      seo_description: "IPROPERTY_TEMPLATES_ELEMENT_META_DESCRIPTION",
      keywords: "IPROPERTY_TEMPLATES_ELEMENT_META_KEYWORDS",
      description: "DETAIL_TEXT",
      short_description: "PREVIEW_TEXT"
    };
    document.querySelectorAll("[data-ai-gen-type-field]").forEach(function (select) {
      var row = select.closest(".ai-gen-type-row");
      var toggle = row ? row.querySelector("[data-ai-gen-type-toggle]") : null;
      var genType = toggle ? toggle.value : "";
      var previous = select.value;
      select.innerHTML = "";
      (fields || []).forEach(function (field) {
        var option = document.createElement("option");
        option.value = field.id;
        option.textContent = field.label + " (" + field.id + ")";
        select.appendChild(option);
      });
      var ids = (fields || []).map(function (f) {
        return f.id;
      });
      if (ids.indexOf(previous) !== -1) {
        select.value = previous;
      } else if (genType && defaults[genType] && ids.indexOf(defaults[genType]) !== -1) {
        select.value = defaults[genType];
      } else if (ids.length) {
        select.value = ids[0];
      }
    });
  };

  BX.AIGenerator.pluralizeProducts = function (n) {
    var abs = Math.abs(n) % 100;
    var n1 = abs % 10;
    if (n1 === 1 && (abs < 11 || abs > 19)) {
      return "товар";
    }
    if (n1 >= 2 && n1 <= 4 && (abs < 12 || abs > 14)) {
      return "товара";
    }
    return "товаров";
  };

  BX.AIGenerator.getTargetProductsCount = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (picker && picker._productPickerReady) {
      if (picker._allProductsSelected) {
        return { count: picker._allProductsCount || 0, source: "all-products" };
      }
      var selected = BX.AIGenerator.getSelectedProducts();
      if (selected.length) {
        return { count: selected.length, source: "picked" };
      }
      return { count: 0, source: "none" };
    }

    var picked = BX.AIGenerator.getSelectedProducts();
    if (picked.length) {
      return { count: picked.length, source: "picked" };
    }
    return { count: BX.AIGenerator.getProductsCountBySelectedSections(), source: "sections" };
  };

  BX.AIGenerator.getProductsCountBySelectedSections = function () {
    var iblockSelect = document.querySelector("[data-ai-iblock-select]");
    var iblockId = iblockSelect ? iblockSelect.value : "";
    if (!iblockId) {
      return 0;
    }
    var sectionIds = BX.AIGenerator.getSelectedSectionIds();
    if (!sectionIds.length) {
      var picker = document.querySelector("[data-ai-product-picker]");
      if (picker && picker._productItems) {
        return picker._productItems.length;
      }
      return 0;
    }
    var sectionsByIblock = window.__aiSectionsByIblock || {};
    var sections = sectionsByIblock[iblockId] || [];
    var sum = 0;
    sections.forEach(function (sec) {
      if (sectionIds.indexOf(sec.id) !== -1 && sec.count != null) {
        sum += sec.count;
      }
    });
    return sum;
  };

  BX.AIGenerator.updateTargetProductsCount = function () {
    var el = document.querySelector("[data-ai-target-products-count]");
    if (!el) {
      return;
    }
    var info = BX.AIGenerator.getTargetProductsCount();
    var n = info.count;
    el.textContent = "выбрано " + n + " " + BX.AIGenerator.pluralizeProducts(n);
    if (info.source === "all-products") {
      el.setAttribute("title", "Выбраны все товары выбранного инфоблока и разделов");
    } else if (info.source === "picked") {
      el.setAttribute("title", "Учтены товары, выбранные вручную в поле «Товары»");
    } else if (info.source === "sections") {
      el.setAttribute(
        "title",
        BX.AIGenerator.getSelectedSectionIds().length
          ? "Сумма товаров по выбранным разделам инфоблока"
          : "Все товары инфоблока (разделы не отфильтрованы)"
      );
    } else {
      el.setAttribute("title", "Выберите товары или разделы инфоблока");
    }
  };

  BX.AIGenerator.getSelectedSectionIds = function () {
    var list = document.querySelector("[data-ai-sections-list]");
    if (!list) {
      return [];
    }
    var ids = [];
    list.querySelectorAll('input[type="checkbox"][name="ai_section[]"]:checked').forEach(function (cb) {
      ids.push(parseInt(cb.value, 10));
    });
    return ids;
  };

  BX.AIGenerator.initIblockSections = function () {
    var iblockSelect = document.querySelector("[data-ai-iblock-select]");
    var panel = document.querySelector("[data-ai-iblock-sections]");
    var list = document.querySelector("[data-ai-sections-list]");
    var checkAll = document.querySelector("[data-ai-sections-check-all]");
    var countEl = document.querySelector("[data-ai-sections-count]");
    if (!iblockSelect || !panel || !list) {
      return;
    }

    var sectionsByIblock = {};

    function syncCheckAllState() {
        if (!checkAll) {
          return;
        }
        var boxes = list.querySelectorAll('input[type="checkbox"][name="ai_section[]"]');
        if (!boxes.length) {
          checkAll.checked = false;
          checkAll.indeterminate = false;
          return;
        }
        var checked = list.querySelectorAll('input[type="checkbox"][name="ai_section[]"]:checked').length;
        checkAll.checked = checked === boxes.length;
        checkAll.indeterminate = checked > 0 && checked < boxes.length;
        if (countEl) {
          if (checked === 0) {
            countEl.hidden = true;
          } else {
            countEl.hidden = false;
            countEl.textContent = "Выбрано разделов: " + checked + " из " + boxes.length;
          }
        }
      }

      function buildDescendantIdsMap(sections) {
        var childrenByParent = {};
        sections.forEach(function (sec) {
          var parentId = sec.parentId || 0;
          if (!childrenByParent[parentId]) {
            childrenByParent[parentId] = [];
          }
          childrenByParent[parentId].push(sec.id);
        });

        function collectDescendants(sectionId) {
          var ids = [];
          (childrenByParent[sectionId] || []).forEach(function (childId) {
            ids.push(childId);
            ids = ids.concat(collectDescendants(childId));
          });
          return ids;
        }

        var map = {};
        sections.forEach(function (sec) {
          map[sec.id] = collectDescendants(sec.id);
        });
        return map;
      }

      function renderSections(iblockId) {
        list.innerHTML = "";
        if (!iblockId) {
          panel.classList.add("ai-iblock-sections--hidden");
          syncCheckAllState();
          document.dispatchEvent(new CustomEvent("ai:sections-changed"));
          BX.AIGenerator.updateTargetProductsCount();
          return;
        }
        var sections = sectionsByIblock[iblockId] || [];
        if (!sections.length) {
          panel.classList.add("ai-iblock-sections--hidden");
          syncCheckAllState();
          document.dispatchEvent(new CustomEvent("ai:sections-changed"));
          BX.AIGenerator.updateTargetProductsCount();
          return;
        }
        panel.classList.remove("ai-iblock-sections--hidden");
        var descendantMap = buildDescendantIdsMap(sections);

        function setSectionChecked(sectionId, checked) {
          var target = list.querySelector('input[data-section-id="' + sectionId + '"]');
          if (target) {
            target.checked = checked;
          }
        }

        function createSectionLabel(sec, isChild) {
          var label = document.createElement("label");
          var depth = sec.depth || 0;
          label.className = "ai-iblock-sections__item ui-checkbox";
          if (isChild || depth === 1) {
            label.classList.add("ai-iblock-sections__item--depth-1");
          } else if (depth >= 2) {
            label.classList.add("ai-iblock-sections__item--depth-2");
          }
          var cb = document.createElement("input");
          cb.type = "checkbox";
          cb.name = "ai_section[]";
          cb.value = String(sec.id);
          cb.checked = true;
          cb.setAttribute("data-section-id", String(sec.id));
          var name = document.createElement("span");
          name.textContent = sec.name;
          label.appendChild(cb);
          label.appendChild(name);
          if (sec.count != null) {
            var cnt = document.createElement("span");
            cnt.className = "ai-iblock-sections__item-count";
            cnt.textContent = sec.count + " тов.";
            label.appendChild(cnt);
          }
          cb.addEventListener("change", function () {
            (descendantMap[sec.id] || []).forEach(function (childId) {
              setSectionChecked(childId, cb.checked);
            });
            syncCheckAllState();
            document.dispatchEvent(new CustomEvent("ai:sections-changed"));
          });
          return label;
        }

        var grouped = [];
        sections.forEach(function (sec) {
          if (!sec.depth) {
            grouped.push({ section: sec, children: [] });
          } else if (grouped.length) {
            grouped[grouped.length - 1].children.push(sec);
          } else {
            grouped.push({ section: sec, children: [] });
          }
        });

        grouped.forEach(function (group) {
          var groupEl = document.createElement("div");
          groupEl.className = "ai-iblock-sections__group";
          var parentRow = document.createElement("div");
          parentRow.className = "ai-iblock-sections__parent";
          if (group.children.length) {
            var toggle = document.createElement("button");
            toggle.type = "button";
            toggle.className = "ai-iblock-sections__toggle";
            toggle.setAttribute("aria-expanded", "false");
            toggle.textContent = "▸";
            parentRow.appendChild(toggle);
          } else {
            var spacer = document.createElement("span");
            spacer.className = "ai-iblock-sections__toggle-spacer";
            parentRow.appendChild(spacer);
          }
          parentRow.appendChild(createSectionLabel(group.section, false));
          groupEl.appendChild(parentRow);

          if (group.children.length) {
            var children = document.createElement("div");
            children.className = "ai-iblock-sections__children";
            children.hidden = true;
            group.children.forEach(function (child) {
              children.appendChild(createSectionLabel(child, true));
            });
            parentRow.querySelector(".ai-iblock-sections__toggle").addEventListener("click", function (e) {
              var btn = e.currentTarget;
              var expanded = btn.getAttribute("aria-expanded") === "true";
              btn.setAttribute("aria-expanded", expanded ? "false" : "true");
              btn.textContent = expanded ? "▸" : "▾";
              children.hidden = expanded;
            });
            groupEl.appendChild(children);
          }

          list.appendChild(groupEl);
        });
        if (checkAll) {
          checkAll.checked = true;
          checkAll.indeterminate = false;
        }
        syncCheckAllState();
        document.dispatchEvent(new CustomEvent("ai:sections-changed"));
        BX.AIGenerator.updateTargetProductsCount();
      }

    function groupSectionsTree(flatSections) {
      var roots = [];
      var byParent = {};
      flatSections.forEach(function (sec) {
        var parentId = sec.parentId || 0;
        if (!byParent[parentId]) {
          byParent[parentId] = [];
        }
        byParent[parentId].push(sec);
      });
      function walk(parentId, depth) {
        (byParent[parentId] || []).forEach(function (sec) {
          sec.depth = depth;
          roots.push(sec);
          walk(sec.id, depth + 1);
        });
      }
      walk(0, 0);
      return roots;
    }

    function loadSectionsForIblock(iblockId, callback) {
      if (!iblockId) {
        sectionsByIblock[iblockId] = [];
        window.__aiSectionsByIblock = sectionsByIblock;
        callback();
        return;
      }
      BX.AIGenerator.beginCatalogLoad("Загрузка разделов…");
      if (BX.AIGenerator.isModuleMode()) {
        BX.AIGenerator.api("iblock.sections", { iblockId: iblockId })
          .then(function (sections) {
            sectionsByIblock[iblockId] = groupSectionsTree(sections || []);
            window.__aiSectionsByIblock = sectionsByIblock;
            callback();
          })
          .catch(function () {
            sectionsByIblock[iblockId] = [];
            window.__aiSectionsByIblock = sectionsByIblock;
            callback();
          })
          .finally(function () {
            BX.AIGenerator.endCatalogLoad();
          });
        return;
      }
      window.__aiAppDataPromise.then(function (data) {
        sectionsByIblock = data.iblockSections || {};
        window.__aiSectionsByIblock = sectionsByIblock;
        callback();
        BX.AIGenerator.endCatalogLoad();
      });
    }

      iblockSelect.addEventListener("change", function () {
        if (BX.AIGenerator.clearSelectedProducts) {
          BX.AIGenerator.clearSelectedProducts();
        }
        loadSectionsForIblock(iblockSelect.value, function () {
          renderSections(iblockSelect.value);
          BX.AIGenerator.updateTargetProductsCount();
        });
      });

      if (checkAll) {
        checkAll.addEventListener("change", function () {
          list.querySelectorAll('input[type="checkbox"][name="ai_section[]"]').forEach(function (cb) {
            cb.checked = checkAll.checked;
          });
          checkAll.indeterminate = false;
          syncCheckAllState();
          document.dispatchEvent(new CustomEvent("ai:sections-changed"));
        });
      }

      loadSectionsForIblock(iblockSelect.value, function () {
        renderSections(iblockSelect.value);
      });
  };

  BX.AIGenerator.getSelectedProducts = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (!picker || !picker._selectedProducts) {
      return [];
    }
    return picker._selectedProducts.slice();
  };

  BX.AIGenerator.hasSelectedProducts = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (!picker) {
      return BX.AIGenerator.getProductsCountBySelectedSections() > 0;
    }
    if (picker._allProductsSelected) {
      return (picker._allProductsCount || 0) > 0;
    }
    if (picker._selectedProducts && picker._selectedProducts.length) {
      return true;
    }
    return BX.AIGenerator.getProductsCountBySelectedSections() > 0;
  };

  BX.AIGenerator.resolveGenerationProductScope = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (picker && picker._allProductsSelected) {
      return "all";
    }
    if (picker && picker._selectedProducts && picker._selectedProducts.length) {
      return "selected";
    }
    return "all";
  };

  BX.AIGenerator.clearSelectedProducts = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (!picker) {
      return;
    }
    picker._selectedProducts = [];
    picker._allProductsSelected = false;
    picker._allProductsCount = 0;
    if (picker._renderProducts) {
      picker._renderProducts();
    }
    document.dispatchEvent(new CustomEvent("ai:products-changed"));
  };

  BX.AIGenerator.initProductSearch = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    var list = document.querySelector("[data-ai-product-list]");
    var paginationEl = document.querySelector("[data-ai-products-pagination]");
    var hiddenBox = document.querySelector("[data-ai-products-hidden]");
    var countEl = document.querySelector("[data-ai-products-count]");
    var nameFilter = document.querySelector("[data-ai-product-name-filter]");
    var characteristicFilter = document.querySelector("[data-ai-product-characteristic-filter]");
    var brandFilter = document.querySelector("[data-ai-product-brand-filter]");
    var filtersGearBtn = document.querySelector("[data-ai-product-filters-gear]");
    var filtersOverlay = document.querySelector("[data-ai-product-filters-overlay]");
    var filtersPopupOptions = document.querySelector("[data-ai-product-filters-options]");
    var filtersSearch = document.querySelector("[data-ai-product-filters-search]");
    var filtersApplyBtn = document.querySelector("[data-ai-product-filters-apply]");
    var filtersCancelBtn = document.querySelector("[data-ai-product-filters-cancel]");
    var filtersCloseBtn = document.querySelector("[data-ai-product-filters-close]");
    var filtersSelectAllBtn = document.querySelector("[data-ai-product-filters-select-all]");
    var filtersContainer = document.querySelector("[data-ai-bx-filter-fields]");
    var filtersDynamic = document.querySelector("[data-ai-product-filters-dynamic]");
    var bxFilterRoot = document.querySelector("[data-ai-bx-filter]");
    var bxFilterPanel = document.querySelector("[data-ai-bx-filter-panel]");
    var bxFilterSearch = document.querySelector("[data-ai-bx-filter-search]");
    var bxFilterClear = document.querySelector("[data-ai-bx-filter-clear]");
    var bxFilterToggle = document.querySelector("[data-ai-bx-filter-toggle]");
    var bxFilterAddField = document.querySelector("[data-ai-bx-filter-add-field]");
    var bxFilterResetFields = document.querySelector("[data-ai-bx-filter-reset-fields]");
    var bxFilterPresets = document.querySelector("[data-ai-bx-filter-presets]");
    var bxFilterSavePreset = document.querySelector("[data-ai-bx-filter-save-preset]");
    var iblockSelect = document.querySelector("[data-ai-iblock-select]");
    var FILTER_PRESETS_KEY = "hcaig_product_filter_presets";
    var FILTER_FIELDS = [{ id: "name", label: "Название", kind: "name" }];
    var filterRows = {
      name: document.querySelector('[data-ai-product-filter-row="name"]')
    };
    if (BX.AIGenerator.isModuleMode()) {
      ["characteristic", "brand"].forEach(function (id) {
        var row = document.querySelector('[data-ai-product-filter-row="' + id + '"]');
        if (row) {
          row.parentNode.removeChild(row);
        }
      });
    } else {
      filterRows.characteristic = document.querySelector('[data-ai-product-filter-row="characteristic"]');
      filterRows.brand = document.querySelector('[data-ai-product-filter-row="brand"]');
      FILTER_FIELDS.push(
        { id: "characteristic", label: "Тип товара", kind: "demo" },
        { id: "brand", label: "Бренд / серия", kind: "demo" }
      );
    }
    var pageSize = 10;
    if (!picker || !list) {
      return;
    }

    picker._selectedProducts = [];
    picker._allProductsSelected = false;
    picker._allProductsCount = 0;
    picker._productsPage = 1;
    picker._productPickerReady = true;
    picker._enabledFilterFields = { name: true };
    picker._draftFilterFields = { name: true };
    picker._defaultProductFilters = "name";
    picker._appliedProductFilters = { name: "", properties: {} };
    picker._bxFilterSuppressOpen = false;
    picker._loadProductsAndRender = function () {};

    function updateBxFilterClearVisibility() {
      if (!bxFilterClear || !bxFilterSearch) {
        return;
      }
      bxFilterClear.hidden = !bxFilterSearch.value;
    }

    function clearBxFilterSearchBar(event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
      }
      picker._bxFilterSuppressOpen = true;
      if (bxFilterSearch) {
        bxFilterSearch.value = "";
      }
      if (nameFilter) {
        nameFilter.value = "";
      }
      updateBxFilterClearVisibility();
      clearTimeout(bxSearchDebounceTimer);
      picker._appliedProductFilters = readFilterForm();
      picker._productsPage = 1;
      if (typeof picker._loadProductsAndRender === "function") {
        picker._loadProductsAndRender();
      }
      document.dispatchEvent(new CustomEvent("ai:products-changed"));
      setTimeout(function () {
        picker._bxFilterSuppressOpen = false;
      }, 0);
    }

    function openBxFilterPanelUnlessSuppressed() {
      if (picker._bxFilterSuppressOpen) {
        return;
      }
      openBxFilterPanel();
    }

    function clearPropertyFilterControl(control) {
      if (!control) {
        return;
      }
      if (control.matches("input[type='search'], input[type='text']")) {
        control.value = "";
        return;
      }
      control.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
        checkbox.checked = false;
      });
    }

    function createPropertyFilterControl(prop) {
      var hasOptions =
        (prop.filterKind === "list" || prop.filterKind === "directory") &&
        prop.values &&
        prop.values.length;

      if (hasOptions) {
        var optionsBox = document.createElement("div");
        optionsBox.className = "ai-product-property-filter-options";
        optionsBox.setAttribute("data-ai-product-property-filter", prop.code);
        optionsBox.setAttribute("data-ai-product-property-filter-kind", prop.filterKind);

        prop.values.forEach(function (item) {
          var optionLabel = document.createElement("label");
          optionLabel.className = "ui-checkbox ai-product-property-filter-option";
          var checkbox = document.createElement("input");
          checkbox.type = "checkbox";
          checkbox.value = item.id;
          var text = document.createElement("span");
          text.textContent = item.label;
          optionLabel.appendChild(checkbox);
          optionLabel.appendChild(text);
          optionsBox.appendChild(optionLabel);
        });

        return optionsBox;
      }

      var input = document.createElement("input");
      input.className = "ui-form-input";
      input.type = "search";
      input.setAttribute("data-ai-product-property-filter", prop.code);
      input.setAttribute("data-ai-product-property-filter-kind", "text");
      input.placeholder = "Фильтр: " + prop.label;
      return input;
    }

    function createFilterFieldRow(fieldId, labelText, controlNode) {
      var row = document.createElement("div");
      row.className = "ai-bx-filter-field ai-product-filter-row--hidden";
      row.setAttribute("data-ai-product-filter-row", fieldId);
      row.hidden = true;

      var label = document.createElement("label");
      label.className = "ai-bx-filter-field__label";
      label.textContent = labelText;

      var controlWrap = document.createElement("div");
      controlWrap.className = "ai-bx-filter-field__control";
      controlWrap.appendChild(controlNode);

      var removeBtn = document.createElement("button");
      removeBtn.type = "button";
      removeBtn.className = "ai-bx-filter-field__remove";
      removeBtn.setAttribute("data-ai-bx-filter-remove-field", fieldId);
      removeBtn.title = "Удалить поле";
      removeBtn.setAttribute("aria-label", "Удалить поле");
      removeBtn.textContent = "×";

      row.appendChild(label);
      row.appendChild(controlWrap);
      row.appendChild(removeBtn);
      return row;
    }

    function rebuildDynamicFilterFields(filterProperties) {
      if (!filtersDynamic) {
        return;
      }
      filtersDynamic.innerHTML = "";
      FILTER_FIELDS = FILTER_FIELDS.filter(function (field) {
        return field.kind === "name" || field.kind === "demo";
      });
      Object.keys(filterRows).forEach(function (key) {
        if (key !== "name" && key !== "characteristic" && key !== "brand") {
          delete filterRows[key];
        }
      });
      Object.keys(picker._enabledFilterFields).forEach(function (key) {
        if (key !== "name" && key !== "characteristic" && key !== "brand") {
          delete picker._enabledFilterFields[key];
          delete picker._draftFilterFields[key];
        }
      });

      (filterProperties || []).forEach(function (prop) {
        var fieldId = "property_" + prop.code;
        FILTER_FIELDS.push({
          id: fieldId,
          label: prop.label,
          kind: "property",
          code: prop.code,
          filterKind: prop.filterKind || "text"
        });
        picker._enabledFilterFields[fieldId] = false;
        picker._draftFilterFields[fieldId] = false;

        var row = createFilterFieldRow(fieldId, prop.label, createPropertyFilterControl(prop));
        if (filtersDynamic) {
          filtersDynamic.appendChild(row);
        }
        filterRows[fieldId] = row;
      });
    }

    function parseDefaultFilterFieldIds(raw) {
      return String(raw || "name")
        .split(",")
        .map(function (part) {
          return part.trim();
        })
        .filter(Boolean);
    }

    function applyDefaultFilterFields() {
      var ids = parseDefaultFilterFieldIds(picker._defaultProductFilters);
      var next = {};
      FILTER_FIELDS.forEach(function (field) {
        next[field.id] = false;
      });
      ids.forEach(function (id) {
        if (FILTER_FIELDS.some(function (field) {
          return field.id === id;
        })) {
          next[id] = true;
        }
      });
      if (!FILTER_FIELDS.some(function (field) {
        return next[field.id];
      })) {
        next.name = true;
      }
      picker._enabledFilterFields = next;
      picker._draftFilterFields = Object.assign({}, next);
      applyFilterFieldVisibility();
      renderFilterConfigurator(false);
    }

    function getCurrentIblockIdForPresets() {
      return iblockSelect ? String(iblockSelect.value || "") : "";
    }

    function readFilterPresets() {
      try {
        var raw = localStorage.getItem(FILTER_PRESETS_KEY);
        if (!raw) {
          return [];
        }
        var parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : [];
      } catch (e) {
        return [];
      }
    }

    function writeFilterPresets(presets) {
      try {
        localStorage.setItem(FILTER_PRESETS_KEY, JSON.stringify(presets));
      } catch (e) {
        /* ignore */
      }
    }

    function getEnabledFieldIds() {
      return FILTER_FIELDS.filter(function (field) {
        return isFilterEnabled(field.id);
      }).map(function (field) {
        return field.id;
      });
    }

    function renderFilterPresets(activePresetId) {
      if (!bxFilterPresets) {
        return;
      }
      var iblockId = getCurrentIblockIdForPresets();
      bxFilterPresets.innerHTML = "";
      var presets = readFilterPresets().filter(function (preset) {
        return String(preset.iblockId || "") === iblockId;
      });
      if (!iblockId) {
        var emptyHint = document.createElement("li");
        emptyHint.className = "ai-bx-filter__preset-empty";
        emptyHint.textContent = "Выберите инфоблок";
        bxFilterPresets.appendChild(emptyHint);
        return;
      }
      if (!presets.length) {
        var empty = document.createElement("li");
        empty.className = "ai-bx-filter__preset-empty";
        empty.textContent = "Нет сохранённых фильтров";
        bxFilterPresets.appendChild(empty);
        return;
      }
      presets.forEach(function (preset) {
        var item = document.createElement("li");
        item.className = "ai-bx-filter__preset-item";
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-bx-filter__preset-btn";
        if (preset.id === activePresetId) {
          btn.classList.add("ai-bx-filter__preset-btn--active");
        }
        btn.textContent = preset.name || "Без названия";
        btn.addEventListener("click", function () {
          applyFilterPreset(preset);
        });
        item.appendChild(btn);
        bxFilterPresets.appendChild(item);
      });
    }

    function applyFilterPreset(preset) {
      if (!preset || !preset.fields) {
        return;
      }
      var next = {};
      FILTER_FIELDS.forEach(function (field) {
        next[field.id] = preset.fields.indexOf(field.id) !== -1;
      });
      if (!FILTER_FIELDS.some(function (field) {
        return next[field.id];
      })) {
        next.name = true;
      }
      picker._enabledFilterFields = next;
      picker._draftFilterFields = Object.assign({}, next);
      applyFilterFieldVisibility();
      renderFilterConfigurator(false);
      renderFilterPresets(preset.id);
      openBxFilterPanel();
    }

    function saveFilterPreset() {
      var iblockId = getCurrentIblockIdForPresets();
      if (!iblockId) {
        BX.AIGenerator.notify("Сначала выберите инфоблок", "warning");
        return;
      }
      var name = window.prompt("Название фильтра", "");
      if (name === null) {
        return;
      }
      name = name.trim();
      if (!name) {
        BX.AIGenerator.notify("Укажите название фильтра", "warning");
        return;
      }
      var preset = {
        id: "preset_" + Date.now(),
        name: name,
        iblockId: iblockId,
        fields: getEnabledFieldIds()
      };
      var presets = readFilterPresets().filter(function (item) {
        return !(String(item.iblockId) === iblockId && item.name === name);
      });
      presets.push(preset);
      writeFilterPresets(presets);
      renderFilterPresets(preset.id);
      BX.AIGenerator.notify("Фильтр сохранён", "success");
    }

    function setBxFilterPanelOpen(open) {
      if (!bxFilterRoot || !bxFilterPanel) {
        return;
      }
      bxFilterPanel.hidden = !open;
      bxFilterRoot.classList.toggle("ai-bx-filter--open", open);
      if (bxFilterToggle) {
        bxFilterToggle.setAttribute("aria-expanded", open ? "true" : "false");
      }
    }

    function closeBxFilterPanel() {
      setBxFilterPanelOpen(false);
    }

    function openBxFilterPanel() {
      setBxFilterPanelOpen(true);
      if (bxFilterSearch && nameFilter && !bxFilterSearch.value && nameFilter.value) {
        bxFilterSearch.value = nameFilter.value;
      }
      updateBxFilterClearVisibility();
    }

    function toggleBxFilterPanel() {
      setBxFilterPanelOpen(bxFilterPanel && bxFilterPanel.hidden);
    }

    function getProductNameQuery() {
      if (bxFilterSearch && bxFilterSearch.value.trim()) {
        return bxFilterSearch.value.trim();
      }
      if (nameFilter && isFilterEnabled("name")) {
        return nameFilter.value.trim();
      }
      return "";
    }

    var bxSearchDebounceTimer = null;

    function runProductNameSearch() {
      picker._productsPage = 1;
      picker._appliedProductFilters = readFilterForm();
      if (typeof picker._loadProductsAndRender === "function") {
        picker._loadProductsAndRender();
      }
      document.dispatchEvent(new CustomEvent("ai:products-changed"));
    }

    function onBxFilterSearchInput() {
      updateBxFilterClearVisibility();
      if (nameFilter && isFilterEnabled("name")) {
        nameFilter.value = bxFilterSearch ? bxFilterSearch.value : "";
      }
      clearTimeout(bxSearchDebounceTimer);
      bxSearchDebounceTimer = setTimeout(runProductNameSearch, 320);
    }

    function disableFilterField(fieldId) {
      picker._enabledFilterFields[fieldId] = false;
      picker._draftFilterFields[fieldId] = false;
      applyFilterFieldVisibility();
      renderFilterConfigurator(false);
    }

    function collectPropertyFilters() {
      var properties = {};
      FILTER_FIELDS.forEach(function (field) {
        if (field.kind !== "property" || !isFilterEnabled(field.id)) {
          return;
        }
        var row = filterRows[field.id];
        if (!row) {
          return;
        }
        var control = row.querySelector("[data-ai-product-property-filter]");
        if (!control) {
          return;
        }

        if (control.matches("input[type='search'], input[type='text']")) {
          var textValue = control.value.trim();
          if (textValue) {
            properties[field.code] = textValue;
          }
          return;
        }

        var selected = [];
        control.querySelectorAll('input[type="checkbox"]:checked').forEach(function (checkbox) {
          selected.push(checkbox.value);
        });
        if (selected.length) {
          properties[field.code] = selected;
        }
      });
      return properties;
    }

    function readFilterForm() {
      return {
        name: getProductNameQuery(),
        properties: collectPropertyFilters()
      };
    }

    function clearAllProductFilterValues() {
      if (bxFilterSearch) {
        bxFilterSearch.value = "";
      }
      updateBxFilterClearVisibility();
      if (nameFilter) {
        nameFilter.value = "";
      }
      if (characteristicFilter) {
        characteristicFilter.value = "";
      }
      if (brandFilter) {
        brandFilter.value = "";
      }
      FILTER_FIELDS.forEach(function (field) {
        if (field.kind !== "property" || !isFilterEnabled(field.id)) {
          return;
        }
        var row = filterRows[field.id];
        clearPropertyFilterControl(row && row.querySelector("[data-ai-product-property-filter]"));
      });
    }

    function applyProductFilters() {
      picker._appliedProductFilters = readFilterForm();
      picker._productsPage = 1;
      picker._loadProductsAndRender();
      document.dispatchEvent(new CustomEvent("ai:products-changed"));
      closeBxFilterPanel();
    }

    function resetProductFilters() {
      clearAllProductFilterValues();
      picker._appliedProductFilters = { name: "", properties: {} };
      picker._productsPage = 1;
      picker._loadProductsAndRender();
      document.dispatchEvent(new CustomEvent("ai:products-changed"));
      closeBxFilterPanel();
    }

    function isFilterEnabled(id) {
      return picker._enabledFilterFields[id] !== false;
    }

    function applyFilterFieldVisibility() {
      FILTER_FIELDS.forEach(function (field) {
        var row = filterRows[field.id];
        if (!row) {
          return;
        }
        var enabled = isFilterEnabled(field.id);
        row.hidden = !enabled;
        row.classList.toggle("ai-product-filter-row--hidden", !enabled);
        if (!enabled) {
          if (field.id === "name" && nameFilter) {
            nameFilter.value = "";
          }
          if (field.id === "characteristic" && characteristicFilter) {
            characteristicFilter.value = "";
          }
          if (field.id === "brand" && brandFilter) {
            brandFilter.value = "";
          }
          var propControl = row.querySelector("[data-ai-product-property-filter]");
          clearPropertyFilterControl(propControl);
        }
      });
    }

    function renderFilterConfigurator(useDraft) {
      if (!filtersPopupOptions) {
        return;
      }
      var query = filtersSearch ? filtersSearch.value.trim().toLowerCase() : "";
      filtersPopupOptions.innerHTML = "";
      FILTER_FIELDS.forEach(function (field) {
        if (query && field.label.toLowerCase().indexOf(query) === -1) {
          return;
        }
        var label = document.createElement("label");
        label.className = "ui-checkbox";
        var input = document.createElement("input");
        input.type = "checkbox";
        input.value = field.id;
        input.checked = useDraft ? picker._draftFilterFields[field.id] !== false : isFilterEnabled(field.id);
        input.addEventListener("change", function () {
          if (useDraft) {
            picker._draftFilterFields[field.id] = input.checked;
            return;
          }
          picker._enabledFilterFields[field.id] = input.checked;
        });
        var text = document.createElement("span");
        text.textContent = field.label;
        label.appendChild(input);
        label.appendChild(text);
        filtersPopupOptions.appendChild(label);
      });
      if (!filtersPopupOptions.children.length) {
        var empty = document.createElement("div");
        empty.className = "text-muted";
        empty.textContent = "По вашему запросу поля не найдены";
        filtersPopupOptions.appendChild(empty);
      }
    }

    window.__aiAppDataPromise.then(function (data) {
      picker._productItems = data.productSearch || [];
      var iblockLabels = {
        electronics: "Электроника",
        clothing: "Одежда",
        furniture: "Мебель"
      };
      var sectionLabels = {};
      Object.keys(data.iblockSections || {}).forEach(function (iblockId) {
        (data.iblockSections[iblockId] || []).forEach(function (section) {
          sectionLabels[section.id] = section.name;
        });
      });

      function getProductBrand(product) {
        var name = product.name.toLowerCase();
        var brands = [
          ["galaxy", "Samsung Galaxy"],
          ["iphone", "Apple"],
          ["ipad", "Apple"],
          ["xiaomi", "Xiaomi"],
          ["pixel", "Google Pixel"],
          ["lenovo", "Lenovo"],
          ["sony", "Sony"],
          ["jbl", "JBL"],
          ["soundcore", "SoundCore"],
          ["softshell", "SoftShell"],
          ["urban", "Urban"],
          ["wool", "Wool Classic"],
          ["rainguard", "RainGuard"],
          ["down jacket", "Down Jacket"],
          ["city shell", "City Shell"],
          ["trek", "Trek"],
          ["canvas", "Canvas"],
          ["travel", "Travel Pack"],
          ["merino", "Merino"],
          ["ergoline", "ErgoLine"],
          ["ergoone", "ErgoOne"],
          ["officeline", "OfficeLine"],
          ["flexdesk", "FlexDesk"],
          ["loft", "Loft"]
        ];
        for (var i = 0; i < brands.length; i++) {
          if (name.indexOf(brands[i][0]) !== -1) {
            return brands[i][1];
          }
        }
        return "Другая серия";
      }

      function getProductSectionLabel(product) {
        var sectionId = product.sectionId;
        if (!sectionId) {
          return "Без раздела";
        }
        var iblockId = iblockSelect ? iblockSelect.value : "";
        var sections = (window.__aiSectionsByIblock && window.__aiSectionsByIblock[iblockId]) || [];
        for (var i = 0; i < sections.length; i++) {
          if (String(sections[i].id) === String(sectionId)) {
            return sections[i].name;
          }
        }
        return sectionLabels[sectionId] || "Без раздела";
      }

      function getProductCharacteristic(product) {
        return getProductSectionLabel(product);
      }

      function getScopedProducts() {
        if (BX.AIGenerator.isModuleMode()) {
          return (picker._productItems || []).slice().sort(function (a, b) {
            return a.name.localeCompare(b.name, "ru");
          });
        }

        var iblockId = iblockSelect ? String(iblockSelect.value) : "";
        var sectionIds = BX.AIGenerator.getSelectedSectionIds();
        if (!iblockId) {
          return [];
        }
        return picker._productItems.filter(function (it) {
          if (String(it.iblockId) !== iblockId) {
            return false;
          }
          if (sectionIds.length && it.sectionId && sectionIds.indexOf(it.sectionId) === -1) {
            return false;
          }
          return true;
        }).sort(function (a, b) {
          return a.name.localeCompare(b.name, "ru");
        });
      }

      function updateFilterOptions(products) {
        function fill(select, values, defaultLabel) {
          if (!select) {
            return;
          }
          var previous = select.value;
          select.innerHTML = "";
          var empty = document.createElement("option");
          empty.value = "";
          empty.textContent = defaultLabel;
          select.appendChild(empty);
          values.forEach(function (value) {
            var option = document.createElement("option");
            option.value = value;
            option.textContent = value;
            select.appendChild(option);
          });
          select.value = values.indexOf(previous) !== -1 ? previous : "";
        }
        var characteristics = [];
        var brands = [];
        products.forEach(function (product) {
          var characteristic = getProductCharacteristic(product);
          var brand = getProductBrand(product);
          if (characteristics.indexOf(characteristic) === -1) {
            characteristics.push(characteristic);
          }
          if (brands.indexOf(brand) === -1) {
            brands.push(brand);
          }
        });
        characteristics.sort(function (a, b) {
          return a.localeCompare(b, "ru");
        });
        brands.sort(function (a, b) {
          return a.localeCompare(b, "ru");
        });
        fill(characteristicFilter, characteristics, "Не указан");
        fill(brandFilter, brands, "Не указан");
      }

      function getAvailableProducts(scopedProducts) {
        if (BX.AIGenerator.isModuleMode()) {
          return scopedProducts;
        }
        var q = getProductNameQuery().toLowerCase();
        var characteristic =
          characteristicFilter && isFilterEnabled("characteristic") ? characteristicFilter.value : "";
        var brand = brandFilter && isFilterEnabled("brand") ? brandFilter.value : "";
        return scopedProducts.filter(function (product) {
          if (q && product.name.toLowerCase().indexOf(q) === -1) {
            return false;
          }
          if (characteristic && getProductCharacteristic(product) !== characteristic) {
            return false;
          }
          if (brand && getProductBrand(product) !== brand) {
            return false;
          }
          return true;
        });
      }

      function isSelected(id) {
        return picker._selectedProducts.some(function (p) {
          return p.id === id;
        });
      }

      function syncSelectedWithAvailable(available) {
        var availableIds = available.map(function (product) {
          return product.id;
        });
        picker._selectedProducts = picker._selectedProducts.filter(function (product) {
          return availableIds.indexOf(product.id) !== -1;
        });
      }

      function appendEmpty(text) {
        var empty = document.createElement("div");
        empty.className = "ai-product-picker__empty text-muted";
        empty.textContent = text;
        list.appendChild(empty);
      }

      function renderHiddenInputs(visibleIds) {
        if (!hiddenBox) {
          return;
        }
        hiddenBox.innerHTML = "";
        if (picker._allProductsSelected) {
          return;
        }
        picker._selectedProducts.forEach(function (product) {
          if (visibleIds.indexOf(product.id) !== -1) {
            return;
          }
          var hidden = document.createElement("input");
          hidden.type = "hidden";
          hidden.name = "product_ids[]";
          hidden.value = String(product.id);
          hiddenBox.appendChild(hidden);
        });
      }

      function renderPagination(available) {
        if (!paginationEl) {
          return;
        }
        paginationEl.innerHTML = "";
        var totalPages = Math.ceil(available.length / pageSize);
        if (totalPages <= 1) {
          paginationEl.hidden = true;
          return;
        }
        if (picker._productsPage > totalPages) {
          picker._productsPage = totalPages;
        }
        if (picker._productsPage < 1) {
          picker._productsPage = 1;
        }

        var from = (picker._productsPage - 1) * pageSize + 1;
        var to = Math.min(picker._productsPage * pageSize, available.length);
        var summary = document.createElement("span");
        summary.className = "ai-product-picker__pagination-summary text-muted";
        summary.textContent = "Показано " + from + "-" + to + " из " + available.length;
        paginationEl.appendChild(summary);

        function appendButton(label, page, disabled, active) {
          var btn = document.createElement("button");
          btn.type = "button";
          btn.className = "ai-product-picker__page";
          btn.textContent = label;
          btn.disabled = disabled;
          if (active) {
            btn.classList.add("ai-product-picker__page--active");
          }
          btn.addEventListener("click", function () {
            picker._productsPage = page;
            renderProducts();
          });
          paginationEl.appendChild(btn);
        }

        function appendDots(fromPage, toPage) {
          if (toPage - fromPage <= 1) {
            return;
          }
          var middlePage = Math.max(1, Math.min(totalPages, Math.round((fromPage + toPage) / 2)));
          var btn = document.createElement("button");
          btn.type = "button";
          btn.className = "ai-product-picker__page ai-product-picker__page--dots";
          btn.textContent = "…";
          btn.title = "Страница " + middlePage;
          btn.addEventListener("click", function () {
            picker._productsPage = middlePage;
            renderProducts();
          });
          paginationEl.appendChild(btn);
        }

        var page = picker._productsPage;
        var startPage;
        var endPage;
        if (page <= 3) {
          startPage = 1;
          endPage = Math.min(5, totalPages);
        } else if (page >= totalPages - 2) {
          endPage = totalPages;
          startPage = Math.max(1, totalPages - 4);
        } else {
          startPage = page - 2;
          endPage = page + 2;
        }

        appendButton("Назад", page - 1, page === 1, false);
        if (startPage > 1) {
          appendButton("1", 1, false, page === 1);
          if (startPage > 2) {
            appendDots(1, startPage);
          }
        }
        for (var p = startPage; p <= endPage; p++) {
          appendButton(String(p), p, false, p === page);
        }
        if (endPage < totalPages) {
          if (endPage < totalPages - 1) {
            appendDots(endPage, totalPages);
          }
          appendButton(String(totalPages), totalPages, false, page === totalPages);
        }
        appendButton("Вперёд", page + 1, page === totalPages, false);
        paginationEl.hidden = false;
      }

      function updateCount(available) {
        if (!countEl) {
          return;
        }
        if (picker._allProductsSelected) {
          var count = picker._allProductsCount || 0;
          countEl.hidden = false;
          countEl.textContent = "Будут выбраны все товары: " + count + " " + BX.AIGenerator.pluralizeProducts(count);
          return;
        }
        if (picker._selectedProducts.length) {
          countEl.hidden = false;
          countEl.textContent = "Выбрано вручную: " + picker._selectedProducts.length + " из " + available.length;
          return;
        }
        countEl.hidden = true;
      }

      function createProductRow(product) {
        var row = document.createElement("label");
        var iblockName = iblockLabels[product.iblockId] || product.iblockId || "";
        row.className = "ai-product-picker__item ui-checkbox";

        var cb = document.createElement("input");
        cb.type = "checkbox";
        cb.name = "product_ids[]";
        cb.value = String(product.id);
        cb.checked = picker._allProductsSelected || isSelected(product.id);
        cb.disabled = picker._allProductsSelected;
        cb.setAttribute("data-product-id", String(product.id));

        var name = document.createElement("span");
        name.textContent = product.name;

        row.appendChild(cb);
        row.appendChild(name);
        if (iblockName || BX.AIGenerator.isModuleMode()) {
          var meta = document.createElement("span");
          meta.className = "ai-product-picker__item-meta";
          meta.textContent = BX.AIGenerator.isModuleMode()
            ? getProductSectionLabel(product)
            : getProductCharacteristic(product) + " · " + getProductBrand(product);
          row.appendChild(meta);
        }
        if (picker._allProductsSelected) {
          row.classList.add("ai-product-picker__item--disabled");
        }

        cb.addEventListener("change", function () {
          if (cb.checked) {
            if (!isSelected(product.id)) {
              picker._selectedProducts.push({ id: product.id, name: product.name });
            }
          } else {
            picker._selectedProducts = picker._selectedProducts.filter(function (p) {
              return p.id !== product.id;
            });
          }
          renderProducts();
          document.dispatchEvent(new CustomEvent("ai:products-changed"));
        });

        return row;
      }

      function renderProducts() {
        list.innerHTML = "";
        var iblockId = iblockSelect ? iblockSelect.value : "";
        var scoped = getScopedProducts();
        updateFilterOptions(scoped);
        var available = getAvailableProducts(scoped);
        picker._allProductsCount = available.length;
        syncSelectedWithAvailable(scoped);

        if (!iblockId) {
          picker._allProductsSelected = false;
          picker._allProductsCount = 0;
          picker._productsPage = 1;
          appendEmpty("Сначала выберите инфоблок");
          renderHiddenInputs([]);
          renderPagination([]);
          updateCount(available);
          return;
        }

        if (!available.length) {
          picker._allProductsSelected = false;
          picker._allProductsCount = 0;
          appendEmpty("Товары не найдены. Измените поиск или фильтры");
          renderHiddenInputs([]);
          renderPagination(available);
          updateCount(available);
          return;
        }

        var allRow = document.createElement("label");
        allRow.className = "ai-product-picker__item ai-product-picker__item--all ui-checkbox";

        var allCb = document.createElement("input");
        allCb.type = "checkbox";
        allCb.name = "product_scope";
        allCb.value = "all";
        allCb.checked = picker._allProductsSelected;
        allCb.setAttribute("data-ai-products-all", "");

        var allLabel = document.createElement("span");
        allLabel.textContent = "Все товары";

        var allMeta = document.createElement("span");
        allMeta.className = "ai-product-picker__item-meta";
        allMeta.textContent = "в текущей выборке";

        allCb.addEventListener("change", function () {
          picker._allProductsSelected = allCb.checked;
          if (picker._allProductsSelected) {
            picker._selectedProducts = [];
          }
          renderProducts();
          document.dispatchEvent(new CustomEvent("ai:products-changed"));
        });

        allRow.appendChild(allCb);
        allRow.appendChild(allLabel);
        allRow.appendChild(allMeta);
        list.appendChild(allRow);

        var firstIndex = (picker._productsPage - 1) * pageSize;
        var pageProducts = available.slice(firstIndex, firstIndex + pageSize);
        var visibleIds = pageProducts.map(function (product) {
          return product.id;
        });

        pageProducts.forEach(function (product) {
          list.appendChild(createProductRow(product));
        });
        renderHiddenInputs(visibleIds);
        renderPagination(available);
        updateCount(available);
      }

      picker._renderProducts = renderProducts;

      function loadProductsAndRender() {
        if (!BX.AIGenerator.isModuleMode()) {
          renderProducts();
          return;
        }
        var iblockId = iblockSelect ? iblockSelect.value : "";
        var sectionIds = BX.AIGenerator.getSelectedSectionIds();
        if (!iblockId) {
          picker._productItems = [];
          renderProducts();
          return;
        }
        var applied = picker._appliedProductFilters || { name: "", properties: {} };
        BX.AIGenerator.beginCatalogLoad("Загрузка товаров…");
        BX.AIGenerator.api("iblock.products", {
          iblockId: iblockId,
          sectionIds: sectionIds,
          name: applied.name,
          properties: applied.properties
        })
          .then(function (products) {
            picker._productItems = products || [];
            renderProducts();
            document.dispatchEvent(new CustomEvent("ai:products-changed"));
            if (BX.AIGenerator.updateTargetProductsCount) {
              BX.AIGenerator.updateTargetProductsCount();
            }
          })
          .catch(function () {
            picker._productItems = [];
            renderProducts();
            document.dispatchEvent(new CustomEvent("ai:products-changed"));
            if (BX.AIGenerator.updateTargetProductsCount) {
              BX.AIGenerator.updateTargetProductsCount();
            }
          })
          .finally(function () {
            BX.AIGenerator.endCatalogLoad();
          });
      }

      picker._loadProductsAndRender = loadProductsAndRender;

      if (iblockSelect) {
        iblockSelect.addEventListener("change", function () {
          picker._selectedProducts = [];
          picker._allProductsSelected = false;
          picker._productsPage = 1;
          picker._appliedProductFilters = { name: "", properties: {} };
          clearAllProductFilterValues();
          renderFilterPresets();
          loadProductsAndRender();
          document.dispatchEvent(new CustomEvent("ai:products-changed"));
        });
      }
      document.addEventListener("ai:sections-changed", function () {
        picker._productsPage = 1;
        loadProductsAndRender();
        document.dispatchEvent(new CustomEvent("ai:products-changed"));
      });

      var filtersFindBtn = document.querySelector("[data-ai-product-filters-find]");
      var filtersResetBtn = document.querySelector("[data-ai-product-filters-reset]");
      if (filtersResetBtn) {
        filtersResetBtn.addEventListener("click", resetProductFilters);
      }

      function openFiltersModal() {
        picker._draftFilterFields = Object.assign({}, picker._enabledFilterFields);
        if (filtersSearch) {
          filtersSearch.value = "";
        }
        renderFilterConfigurator(true);
        if (filtersOverlay) {
          filtersOverlay.classList.add("ai-prop-map-overlay--open");
          filtersOverlay.setAttribute("aria-hidden", "false");
        }
      }

      function closeFiltersModal() {
        if (filtersOverlay) {
          filtersOverlay.classList.remove("ai-prop-map-overlay--open");
          filtersOverlay.setAttribute("aria-hidden", "true");
        }
      }

      if (bxFilterToggle) {
        bxFilterToggle.addEventListener("click", toggleBxFilterPanel);
      }
      if (bxFilterSearch) {
        bxFilterSearch.addEventListener("focus", openBxFilterPanelUnlessSuppressed);
        bxFilterSearch.addEventListener("click", openBxFilterPanelUnlessSuppressed);
        bxFilterSearch.addEventListener("input", onBxFilterSearchInput);
        bxFilterSearch.addEventListener("keydown", function (event) {
          if (event.key === "Enter") {
            event.preventDefault();
            clearTimeout(bxSearchDebounceTimer);
            applyProductFilters();
          }
        });
        updateBxFilterClearVisibility();
      }
      if (bxFilterClear) {
        bxFilterClear.addEventListener("mousedown", function (event) {
          event.preventDefault();
          picker._bxFilterSuppressOpen = true;
        });
        bxFilterClear.addEventListener("click", clearBxFilterSearchBar);
      }

      document.addEventListener("mousedown", function (event) {
        if (!bxFilterRoot || !bxFilterPanel || bxFilterPanel.hidden) {
          return;
        }
        if (bxFilterRoot.contains(event.target)) {
          return;
        }
        if (filtersOverlay && filtersOverlay.classList.contains("ai-prop-map-overlay--open")) {
          return;
        }
        closeBxFilterPanel();
      });
      if (bxFilterAddField) {
        bxFilterAddField.addEventListener("click", openFiltersModal);
      }
      if (bxFilterResetFields) {
        bxFilterResetFields.addEventListener("click", function () {
          applyDefaultFilterFields();
          renderFilterPresets();
          BX.AIGenerator.notify("Поля фильтра восстановлены", "success");
        });
      }
      if (bxFilterSavePreset) {
        bxFilterSavePreset.addEventListener("click", saveFilterPreset);
      }
      if (filtersContainer) {
        filtersContainer.addEventListener("click", function (event) {
          var removeBtn = event.target.closest("[data-ai-bx-filter-remove-field]");
          if (!removeBtn) {
            return;
          }
          var fieldId = removeBtn.getAttribute("data-ai-bx-filter-remove-field");
          if (!fieldId) {
            return;
          }
          var enabledCount = getEnabledFieldIds().length;
          if (enabledCount <= 1 && isFilterEnabled(fieldId)) {
            BX.AIGenerator.notify("Должно остаться хотя бы одно поле фильтра", "warning");
            return;
          }
          disableFilterField(fieldId);
        });
      }
      if (filtersFindBtn) {
        filtersFindBtn.addEventListener("click", function () {
          clearTimeout(bxSearchDebounceTimer);
          if (nameFilter && isFilterEnabled("name") && bxFilterSearch) {
            nameFilter.value = bxFilterSearch.value;
          }
          applyProductFilters();
        });
      }

      if (nameFilter) {
        nameFilter.addEventListener("input", function () {
          if (bxFilterSearch) {
            bxFilterSearch.value = nameFilter.value;
          }
          updateBxFilterClearVisibility();
        });
        nameFilter.addEventListener("keydown", function (event) {
          if (event.key === "Enter") {
            event.preventDefault();
            applyProductFilters();
          }
        });
      }
      if (!BX.AIGenerator.isModuleMode()) {
        [nameFilter, characteristicFilter, brandFilter].forEach(function (control) {
          if (!control) {
            return;
          }
          control.addEventListener("input", function () {
            picker._productsPage = 1;
            loadProductsAndRender();
            document.dispatchEvent(new CustomEvent("ai:products-changed"));
          });
          control.addEventListener("change", function () {
            picker._productsPage = 1;
            loadProductsAndRender();
            document.dispatchEvent(new CustomEvent("ai:products-changed"));
          });
        });
      }

      if (filtersGearBtn && filtersOverlay) {
        filtersGearBtn.addEventListener("click", openFiltersModal);

        if (filtersSearch) {
          filtersSearch.addEventListener("input", function () {
            renderFilterConfigurator(true);
          });
        }

        if (filtersSelectAllBtn) {
          filtersSelectAllBtn.addEventListener("click", function () {
            FILTER_FIELDS.forEach(function (field) {
              picker._draftFilterFields[field.id] = true;
            });
            renderFilterConfigurator(true);
          });
        }

        if (filtersApplyBtn) {
          filtersApplyBtn.addEventListener("click", function () {
            picker._enabledFilterFields = Object.assign({}, picker._draftFilterFields);
            if (!getEnabledFieldIds().length) {
              picker._enabledFilterFields.name = true;
            }
            applyFilterFieldVisibility();
            renderFilterConfigurator(false);
            closeFiltersModal();
            openBxFilterPanel();
          });
        }

        [filtersCancelBtn, filtersCloseBtn].forEach(function (btn) {
          if (!btn) {
            return;
          }
          btn.addEventListener("click", closeFiltersModal);
        });

        filtersOverlay.addEventListener("click", function (event) {
          if (event.target === filtersOverlay) {
            closeFiltersModal();
          }
        });
      }

      if (BX.AIGenerator.isModuleMode()) {
        BX.AIGenerator.api("settings.get")
          .then(function (settings) {
            picker._defaultProductFilters = (settings && settings.default_product_filters) || "name";
            applyDefaultFilterFields();
            renderFilterPresets();
          })
          .catch(function () {
            applyDefaultFilterFields();
            renderFilterPresets();
          });
      } else {
        applyDefaultFilterFields();
        renderFilterPresets();
      }

      renderFilterConfigurator(false);
      applyFilterFieldVisibility();

      loadProductsAndRender();

      if (BX.AIGenerator.isModuleMode()) {
        document.addEventListener("ai:iblock-context-changed", function (event) {
          rebuildDynamicFilterFields(event.detail.filterProperties || []);
          applyDefaultFilterFields();
          renderFilterPresets();
          loadProductsAndRender();
        });
        if (window.__aiIblockFilterProperties && window.__aiIblockFilterProperties.length) {
          rebuildDynamicFilterFields(window.__aiIblockFilterProperties);
          applyDefaultFilterFields();
          renderFilterPresets();
        }
      }
    });
  };

  BX.AIGenerator.getPromptVarForProp = function (prop) {
    if (prop.promptVar) {
      return prop.promptVar;
    }
    if (prop.id.indexOf("PROPERTY_") === 0) {
      return prop.id.replace("PROPERTY_", "");
    }
    return prop.id;
  };

  BX.AIGenerator.getPromptInsertTextForProp = function (prop) {
    var varCode = BX.AIGenerator.getPromptVarForProp(prop);
    var label = (prop.label || varCode).trim();
    return label + ": {" + varCode + "}";
  };

  BX.AIGenerator.insertPromptAtCursor = function (text) {
    var textarea = document.querySelector("[data-ai-prompt-autosave]");
    if (!textarea || textarea.disabled || textarea.readOnly) {
      return false;
    }
    var start = textarea.selectionStart;
    var end = textarea.selectionEnd;
    var value = textarea.value;
    textarea.value = value.substring(0, start) + text + value.substring(end);
    var pos = start + text.length;
    textarea.selectionStart = pos;
    textarea.selectionEnd = pos;
    textarea.focus();
    textarea.dispatchEvent(new Event("input", { bubbles: true }));
    return true;
  };

  BX.AIGenerator.renderPromptVariables = function () {
    var listEl = document.querySelector("[data-ai-prompt-vars-list]");
    if (!listEl) {
      return;
    }
    var props = window.__aiIblockProperties || [];
    var selectedIds = window.__aiSelectedPromptParamIds || [];
    if (!selectedIds.length) {
      listEl.innerHTML =
        '<span class="text-muted">Нажмите «Добавить параметры товара», чтобы выбрать поля инфоблока</span>';
      return;
    }
    listEl.innerHTML = "";
    selectedIds.forEach(function (id) {
      var prop = props.find(function (p) {
        return p.id === id;
      });
      if (!prop) {
        return;
      }
      var varCode = BX.AIGenerator.getPromptVarForProp(prop);
      var token = "{" + varCode + "}";
      var insertText = BX.AIGenerator.getPromptInsertTextForProp(prop);
      var row = document.createElement("div");
      row.className = "ai-generation-form__prompt-vars-item";
      var codeBtn = document.createElement("button");
      codeBtn.type = "button";
      codeBtn.className = "ai-generation-form__prompt-vars-code";
      codeBtn.textContent = token;
      codeBtn.title = "Вставить «" + insertText + "» в позицию курсора в промпте";
      codeBtn.addEventListener("click", function () {
        BX.AIGenerator.insertPromptAtCursor(insertText);
      });
      var desc = document.createElement("span");
      desc.textContent = "— " + (prop.description || prop.label);
      row.appendChild(codeBtn);
      row.appendChild(desc);
      listEl.appendChild(row);
    });
  };

  BX.AIGenerator.initPromptParams = function (root) {
    root = root || document;
    var openBtn = root.querySelector("[data-ai-prompt-params-open]");
    var overlay = document.querySelector("[data-ai-prompt-params-overlay]");
    var listEl = document.querySelector("[data-ai-prompt-params-list]");
    var checkAll = document.querySelector("[data-ai-prompt-params-check-all]");
    if (!openBtn || !overlay || !listEl) {
      return;
    }

    var properties = [];

    function getModalCheckedIds() {
      var ids = [];
      listEl.querySelectorAll('input[type="checkbox"][name="prompt_param[]"]:checked').forEach(function (cb) {
        ids.push(cb.value);
      });
      return ids;
    }

    function syncCheckAll() {
      if (!checkAll) {
        return;
      }
      var boxes = listEl.querySelectorAll('input[type="checkbox"][name="prompt_param[]"]');
      var checked = listEl.querySelectorAll('input[type="checkbox"][name="prompt_param[]"]:checked').length;
      checkAll.checked = boxes.length > 0 && checked === boxes.length;
      checkAll.indeterminate = checked > 0 && checked < boxes.length;
    }

    function renderModalList(selectedIds) {
      listEl.innerHTML = "";
      if (!properties.length) {
        var empty = document.createElement("div");
        empty.className = "text-muted";
        empty.textContent = "Выберите инфоблок, чтобы загрузить поля и свойства";
        listEl.appendChild(empty);
        syncCheckAll();
        return;
      }
      properties.forEach(function (prop) {
        var varCode = BX.AIGenerator.getPromptVarForProp(prop);
        var label = document.createElement("label");
        label.className = "ai-prompt-params-modal__row ui-checkbox";
        var cb = document.createElement("input");
        cb.type = "checkbox";
        cb.name = "prompt_param[]";
        cb.value = prop.id;
        cb.checked = selectedIds.indexOf(prop.id) !== -1;
        var meta = document.createElement("div");
        meta.className = "ai-prompt-params-modal__row-meta";
        meta.innerHTML =
          '<span class="ai-prompt-params-modal__row-var">{' +
          varCode +
          "}</span>" +
          '<span class="ai-prompt-params-modal__row-desc">' +
          prop.label +
          (prop.description ? " — " + prop.description : "") +
          "</span>";
        label.appendChild(cb);
        label.appendChild(meta);
        cb.addEventListener("change", syncCheckAll);
        listEl.appendChild(label);
      });
      syncCheckAll();
    }

    function openModal() {
      renderModalList(window.__aiSelectedPromptParamIds || []);
      overlay.classList.add("ai-prop-map-overlay--open");
      overlay.setAttribute("aria-hidden", "false");
      document.body.style.overflow = "hidden";
    }

    function closeModal() {
      overlay.classList.remove("ai-prop-map-overlay--open");
      overlay.setAttribute("aria-hidden", "true");
      document.body.style.overflow = "";
    }

    function applyProperties(newProperties) {
      properties = newProperties || [];
      window.__aiIblockProperties = properties;
      BX.AIGenerator.renderPromptVariables();
    }

    openBtn.addEventListener("click", openModal);
    document.querySelectorAll("[data-ai-prompt-params-close]").forEach(function (btn) {
      btn.addEventListener("click", closeModal);
    });
    overlay.addEventListener("click", function (e) {
      if (e.target === overlay) {
        closeModal();
      }
    });

    if (checkAll) {
      checkAll.addEventListener("change", function () {
        listEl.querySelectorAll('input[type="checkbox"][name="prompt_param[]"]').forEach(function (cb) {
          cb.checked = checkAll.checked;
        });
        checkAll.indeterminate = false;
        syncCheckAll();
      });
    }

    var applyBtn = document.querySelector("[data-ai-prompt-params-apply]");
    if (applyBtn) {
      applyBtn.addEventListener("click", function () {
        window.__aiSelectedPromptParamIds = getModalCheckedIds();
        BX.AIGenerator.renderPromptVariables();
        closeModal();
        BX.UI.Notification.Center.notify({
          content: "Переменные промпта обновлены",
          type: "success",
          duration: 2500
        });
      });
    }

    var resetBtn = document.querySelector("[data-ai-prompt-params-reset]");
    if (resetBtn) {
      resetBtn.addEventListener("click", function () {
        renderModalList([]);
      });
    }

    if (BX.AIGenerator.isModuleMode()) {
      document.addEventListener("ai:iblock-context-changed", function (event) {
        applyProperties(event.detail.fields || []);
      });
      if (window.__aiIblockProperties && window.__aiIblockProperties.length) {
        applyProperties(window.__aiIblockProperties);
      } else {
        applyProperties([]);
      }
      return;
    }

    window.__aiAppDataPromise.then(function (data) {
      window.__aiSelectedPromptParamIds = (data.promptParamsDefault || []).slice();
      applyProperties(data.iblockProperties || []);
    });
  };

  BX.AIGenerator.SEO_META_GENERATION_TYPES = ["seo_title", "seo_description", "keywords"];
  BX.AIGenerator.TEXT_GENERATION_TYPES = ["description", "short_description"];

  BX.AIGenerator.isSeoMetaGenerationType = function (genType) {
    genType = genType || BX.AIGenerator.getSelectedGenerationType();
    return BX.AIGenerator.SEO_META_GENERATION_TYPES.indexOf(genType) !== -1;
  };

  BX.AIGenerator.isTextGenerationType = function (genType) {
    genType = genType || BX.AIGenerator.getSelectedGenerationType();
    return BX.AIGenerator.TEXT_GENERATION_TYPES.indexOf(genType) !== -1;
  };

  BX.AIGenerator.syncTextVolumeVisibility = function (root) {
    root = root || document;
    var textType = BX.AIGenerator.isTextGenerationType();
    var seoActive = BX.AIGenerator.isSeoProActive && BX.AIGenerator.isSeoProActive();
    root.querySelectorAll("[data-ai-text-volume-ai]").forEach(function (row) {
      row.hidden = !(textType && !seoActive);
    });
    root.querySelectorAll("[data-ai-text-volume-seo-pro]").forEach(function (row) {
      row.hidden = !textType;
    });
  };

  BX.AIGenerator.initTextVolumeVisibility = function (root) {
    root = root || document;
    if (!root.querySelector("[data-ai-text-volume-ai], [data-ai-text-volume-seo-pro]")) {
      return;
    }
    BX.AIGenerator.syncTextVolumeVisibility(root);
    document.addEventListener("ai:gen-type-changed", function () {
      BX.AIGenerator.syncTextVolumeVisibility(root);
    });
    document.addEventListener("ai:seo-mode-changed", function () {
      BX.AIGenerator.syncTextVolumeVisibility(root);
    });
  };

  BX.AIGenerator.syncResultPreviewBlocks = function (root) {
    root = root || document;
    var generatedBlock = root.querySelector("[data-ai-preview-generated-block]");
    var snippetBlock = root.querySelector("[data-ai-preview-snippet-block]");
    if (!generatedBlock && !snippetBlock) {
      return;
    }
    var showSnippet = BX.AIGenerator.isSeoMetaGenerationType();
    var showGenerated = BX.AIGenerator.isTextGenerationType();
    if (generatedBlock) {
      generatedBlock.hidden = !showGenerated;
    }
    if (snippetBlock) {
      snippetBlock.hidden = !showSnippet;
    }
  };

  BX.AIGenerator.initResultPreviewBlocks = function (root) {
    root = root || document;
    if (!root.querySelector("[data-ai-preview-generated-block]")) {
      return;
    }
    BX.AIGenerator.initPreviewViewToggle(root);
    BX.AIGenerator.syncResultPreviewBlocks(root);
    document.addEventListener("ai:gen-type-changed", function () {
      BX.AIGenerator.syncResultPreviewBlocks(root);
    });
  };

  BX.AIGenerator.isSeoProTypeAllowed = function () {
    var genTypeEl = document.querySelector('[name="generation_type"]:checked');
    if (!genTypeEl) {
      return false;
    }
    var genType = genTypeEl.value;
    return genType === "description" || genType === "short_description";
  };

  /**
   * Если SEO PRO подключён/активен и выбран тип «описание» / «краткое описание» —
   * включаем режим Pro по умолчанию (можно выключить вручную).
   */
  BX.AIGenerator.applySeoProDefaultMode = function (root) {
    root = root || document;
    var seoBtn = root.querySelector("[data-seo-pro-toggle]");
    if (!seoBtn || seoBtn.disabled) {
      return false;
    }
    if (!window.__aiSeoProConfigured || !BX.AIGenerator.canUserUseSeoPro()) {
      return false;
    }
    if (!BX.AIGenerator.isSeoProTypeAllowed()) {
      return false;
    }
    if (seoBtn.classList.contains("ui-toggle--on")) {
      return false;
    }
    if (seoBtn.getAttribute("data-ai-seo-user-toggled") === "1") {
      return false;
    }
    seoBtn.classList.add("ui-toggle--on");
    if (BX.AIGenerator.applySeoProDefaultMaxWords) {
      BX.AIGenerator.applySeoProDefaultMaxWords();
    }
    document.dispatchEvent(new CustomEvent("ai:seo-mode-changed"));
    if (BX.AIGenerator.reloadPropertyMapping) {
      BX.AIGenerator.reloadPropertyMapping();
    }
    return true;
  };

  BX.AIGenerator.canUserUseSeoPro = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return true;
    }
    return window.__aiUserCanUseSeoPro !== false;
  };

  BX.AIGenerator.canUserUseProvider = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return true;
    }
    return window.__aiUserCanUseProvider !== false;
  };

  BX.AIGenerator.canUserAccessSettings = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return true;
    }
    return window.__aiUserCanAccessSettings !== false;
  };

  BX.AIGenerator.canUserAccessSeoBilling = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return true;
    }
    return window.__aiUserCanAccessSeoBilling !== false;
  };

  BX.AIGenerator.applyGenerationStatus = function (status) {
    status = status || {};
    if (Array.isArray(status.ai_providers)) {
      window.__aiAvailableProviders = status.ai_providers;
    }
    if (
      typeof status.openrouter_api_key_configured === "boolean" ||
      status.openrouter_api_key === "***" ||
      Array.isArray(status.ai_providers)
    ) {
      window.__aiOpenRouterKeyConfigured =
        BX.AIGenerator.isOpenRouterKeyConfigured(status) ||
        (window.__aiAvailableProviders || []).some(function (p) {
          return p.id === "openrouter";
        });
    }
    if (
      typeof status.seo_pro_configured === "boolean" ||
      typeof status.seo_pro_active === "boolean" ||
      typeof status.seo_api_key_configured === "boolean" ||
      status.registration_pending_verification === true ||
      status.registration_status ||
      (status.registration && status.registration.status)
    ) {
      window.__aiSeoProConfigured = BX.AIGenerator.isSeoProConfigured(status);
      window.__aiSeoRegistrationPending = BX.AIGenerator.isSeoProRegistrationPending(status);
    }
    if (typeof status.seo_api_key_configured === "boolean") {
      window.__aiSeoApiKeyConfigured = status.seo_api_key_configured;
    }
    if (typeof status.can_use_seo_pro === "boolean") {
      window.__aiUserCanUseSeoPro = status.can_use_seo_pro;
    }
    if (typeof status.can_use_provider === "boolean") {
      window.__aiUserCanUseProvider = status.can_use_provider;
    }
    if (typeof status.can_access_settings === "boolean") {
      window.__aiUserCanAccessSettings = status.can_access_settings;
    }
    if (typeof status.can_access_seo_billing === "boolean") {
      window.__aiUserCanAccessSeoBilling = status.can_access_seo_billing;
    }
    if (status.seo_pipelines || status.seo_wallet || status.default_pipeline_code) {
      window.__aiSeoCatalogContext = {
        pipelines: status.seo_pipelines || [],
        wallet: status.seo_wallet || status.seo_generation_balances || null,
        defaultPipelineCode: status.default_pipeline_code || "product_description",
        defaultPipelineVersion: status.default_pipeline_version || status.seo_pipeline_version || 1,
        offers: status.seo_offers || [],
        billingUrl: status.billingUrl || ""
      };
      document.dispatchEvent(new CustomEvent("ai:seo-catalog-updated"));
    }
    if (BX.AIGenerator.syncSeoProStep3Workspace) {
      BX.AIGenerator.syncSeoProStep3Workspace();
    }
    if (BX.AIGenerator.syncSeoProEligibility) {
      BX.AIGenerator.syncSeoProEligibility();
    }
    if (BX.AIGenerator.applySeoProDefaultMode) {
      BX.AIGenerator.applySeoProDefaultMode();
    }
    if (BX.AIGenerator.refreshGenerationProviderSelect && status.ai_providers) {
      BX.AIGenerator.refreshGenerationProviderSelect(status.ai_providers);
    }
  };

  BX.AIGenerator.getGenerationBlockMessage = function () {
    var seoActive = BX.AIGenerator.isSeoProActive();
    if (seoActive) {
      if (!BX.AIGenerator.canUserUseSeoPro()) {
        return "Нет доступа к SEO PRO";
      }
      return "Настройте SEO PRO в настройках модуля";
    }
    if (!BX.AIGenerator.canUserUseProvider()) {
      return "Нет доступа к AI-провайдерам";
    }
    var providerId = BX.AIGenerator.getSelectedGenerationProvider();
    var providerLabel = BX.AIGenerator.getProviderLabel(providerId);
    if (!providerId || !BX.AIGenerator.isGenerationProviderAvailable(providerId)) {
      return "Подключите API-ключ " + (providerLabel !== "—" ? providerLabel : "провайдера") + " в настройках модуля";
    }
    return "Выберите модель для генерации";
  };

  BX.AIGenerator.isSeoProAllowed = function () {
    return BX.AIGenerator.isSeoProTypeAllowed() && BX.AIGenerator.canUserUseSeoPro();
  };

  BX.AIGenerator.getSeoProDefaultMaxWords = function () {
    var genType = BX.AIGenerator.getSelectedGenerationType();
    if (genType === "short_description") {
      return 150;
    }
    if (genType === "description") {
      return 300;
    }
    return 400;
  };

  BX.AIGenerator.applySeoProDefaultMaxWords = function () {
    var input = document.querySelector("[data-ai-seo-max-words]");
    if (!input) {
      return;
    }
    input.value = String(BX.AIGenerator.getSeoProDefaultMaxWords());
  };

  BX.AIGenerator.hideSeoEstimateDeficit = function (root) {
    root = root || document;
    var deficitEl = root.querySelector("[data-ai-seo-estimate-deficit]");
    if (!deficitEl) {
      return;
    }
    deficitEl.hidden = true;
    deficitEl.innerHTML = "";
    deficitEl.className = "text-muted ai-seo-estimate-deficit";
  };

  BX.AIGenerator.isSeoProActive = function () {
    var seoBtn = document.querySelector("[data-seo-pro-toggle]");
    return !!(seoBtn && seoBtn.classList.contains("ui-toggle--on") && BX.AIGenerator.isSeoProAllowed());
  };

  BX.AIGenerator.syncSeoProEligibility = function (root) {
    root = root || document;
    var seoBtn = root.querySelector("[data-seo-pro-toggle]");
    var hint = root.querySelector("[data-ai-seo-pro-disabled-hint]");
    var groupHint = root.querySelector("[data-ai-seo-pro-group-hint]");
    var proOptions = root.querySelector("[data-ai-seo-pro-options]");
    if (!seoBtn) {
      return;
    }
    var typeAllowed = BX.AIGenerator.isSeoProTypeAllowed();
    var groupAllowed = BX.AIGenerator.canUserUseSeoPro();
    var allowed = typeAllowed && groupAllowed;
    seoBtn.disabled = !allowed;
    seoBtn.classList.toggle("ui-toggle--disabled", !allowed);
    if (!allowed && seoBtn.classList.contains("ui-toggle--on")) {
      seoBtn.classList.remove("ui-toggle--on");
      document.dispatchEvent(new CustomEvent("ai:seo-mode-changed"));
    }
    if (hint) {
      hint.hidden = typeAllowed;
    }
    if (groupHint) {
      groupHint.hidden = !typeAllowed || groupAllowed;
    }
    if (proOptions) {
      proOptions.hidden = !(allowed && seoBtn.classList.contains("ui-toggle--on"));
    }
    if (BX.AIGenerator.syncSeoProStepHint) {
      BX.AIGenerator.syncSeoProStepHint();
    }
    if (BX.AIGenerator.syncSeoProStep3Workspace) {
      BX.AIGenerator.syncSeoProStep3Workspace();
    }
    var activeRow = document.querySelector('[name="generation_type"]:checked');
    if (
      activeRow &&
      (activeRow.value === "description" || activeRow.value === "short_description")
    ) {
      var row = activeRow.closest(".ai-gen-type-row");
      var htmlEl = row ? row.querySelector("[data-ai-html-format]") : null;
      if (htmlEl && seoBtn.classList.contains("ui-toggle--on") && allowed) {
        htmlEl.checked = true;
        htmlEl.disabled = true;
      } else if (htmlEl && allowed) {
        htmlEl.disabled = false;
      }
    }
  };

  BX.AIGenerator.initSeoMode = function (root) {
    root = root || document;
    var seoBtn = root.querySelector("[data-seo-pro-toggle]");
    var lockHint = root.querySelector("[data-ai-seo-lock-hint]");
    var mapPropsWrap = root.querySelector("[data-ai-map-props-wrap]");
    var propMapInline = root.querySelector("[data-ai-prop-map-inline]");
    var providerPanel = root.querySelector("[data-ai-provider-panel]");
    var promptBlock = root.querySelector("[data-ai-prompt-block]");
    var promptParamsBtn = root.querySelector("[data-ai-prompt-params-open]");
    if (!seoBtn) {
      return;
    }

    function sync() {
      var locked = seoBtn.classList.contains("ui-toggle--on");
      if (mapPropsWrap) {
        mapPropsWrap.hidden = true;
      }
      if (propMapInline) {
        propMapInline.hidden = !locked;
      }
      if (providerPanel) {
        providerPanel.hidden = locked;
        providerPanel.style.display = locked ? "none" : "";
      }
      if (promptBlock) {
        promptBlock.hidden = locked;
        promptBlock.style.display = locked ? "none" : "";
      }
      if (promptParamsBtn) {
        promptParamsBtn.hidden = locked;
      }
      root.querySelectorAll("[data-ai-seo-locked-block]").forEach(function (block) {
        block.classList.toggle("ai-seo-locked-block--locked", locked);
        if (block.classList.contains("ai-provider-select")) {
          block.classList.toggle("ai-provider-select--locked", locked);
        }
      });
      root.querySelectorAll("[data-ai-seo-locked-control]").forEach(function (el) {
        el.disabled = locked;
        if (el.tagName === "TEXTAREA") {
          el.readOnly = locked;
        }
      });
      if (lockHint) {
        lockHint.hidden = !locked;
      }
      var deficitEl = root.querySelector("[data-ai-seo-estimate-deficit]");
      if (deficitEl && !locked) {
        BX.AIGenerator.hideSeoEstimateDeficit(root);
      }
      BX.AIGenerator.syncSeoProEligibility(root);
    }

    seoBtn.addEventListener("click", function () {
      if (seoBtn.disabled) {
        return;
      }
      var turningOn = !seoBtn.classList.contains("ui-toggle--on");
      seoBtn.classList.toggle("ui-toggle--on");
      seoBtn.setAttribute("data-ai-seo-user-toggled", "1");
      if (turningOn && BX.AIGenerator.isSeoProAllowed() && BX.AIGenerator.applySeoProDefaultMaxWords) {
        BX.AIGenerator.applySeoProDefaultMaxWords();
      }
      sync();
      document.dispatchEvent(new CustomEvent("ai:seo-mode-changed"));
      if (seoBtn.classList.contains("ui-toggle--on") && BX.AIGenerator.reloadPropertyMapping) {
        BX.AIGenerator.reloadPropertyMapping();
      }
    });
    sync();
    document.addEventListener("ai:gen-type-changed", function () {
      BX.AIGenerator.syncSeoProEligibility(root);
      if (BX.AIGenerator.applySeoProDefaultMode) {
        BX.AIGenerator.applySeoProDefaultMode(root);
      }
      sync();
    });
  };

  BX.AIGenerator.initSeoPipelineSelectors = function (root) {
    root = root || document;
    var wrap = root.querySelector(".ai-seo-pro-options") || root;
    if (!wrap.querySelector("[data-ai-seo-pipeline]")) {
      return;
    }
    if (!wrap.__aiSeoPipelineControls) {
      wrap.__aiSeoPipelineControls = BX.AIGenerator.bindSeoPipelineSelects(wrap, window.__aiSeoCatalogContext, function () {
        document.dispatchEvent(new CustomEvent("ai:seo-pipeline-changed"));
      });
    }
    if (!wrap.__aiSeoPipelineCatalogListener) {
      wrap.__aiSeoPipelineCatalogListener = true;
      document.addEventListener("ai:seo-catalog-updated", function () {
        if (wrap.__aiSeoPipelineControls) {
          wrap.__aiSeoPipelineControls.refresh({});
        }
      });
    }
  };

  BX.AIGenerator.truncatePropCode = function (code, maxLen) {
    code = String(code || "");
    maxLen = maxLen || 28;
    return code.length > maxLen ? code.slice(0, maxLen) + "..." : code;
  };

  BX.AIGenerator.copyToClipboard = function (text) {
    text = String(text || "");
    if (!text) {
      return Promise.reject(new Error("Нечего копировать"));
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var textarea = document.createElement("textarea");
      textarea.value = text;
      textarea.setAttribute("readonly", "");
      textarea.style.position = "fixed";
      textarea.style.opacity = "0";
      document.body.appendChild(textarea);
      textarea.select();
      try {
        if (document.execCommand("copy")) {
          resolve();
        } else {
          reject(new Error("Не удалось скопировать"));
        }
      } catch (error) {
        reject(error);
      } finally {
        document.body.removeChild(textarea);
      }
    });
  };

  BX.AIGenerator.setupSecretCopyField = function (input, options) {
    if (!input) {
      return;
    }
    if (typeof options === "string") {
      options = { masked: options };
    }
    options = options || {};
    var masked = String(options.masked || "");
    var revealAction = String(options.revealAction || "");
    var revealType = String(options.revealType || "");
    var wrap = input.closest(".ai-secret-field");
    if (!wrap) {
      wrap = document.createElement("div");
      wrap.className = "ai-secret-field";
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
    }
    delete wrap.dataset.secretValue;
    wrap.dataset.secretConfigured = masked || revealType ? "1" : "0";
    wrap.dataset.secretRevealAction = revealAction;
    wrap.dataset.secretRevealType = revealType;
    input.type = masked || revealType ? "text" : "password";
    input.readOnly = true;
    input.autocomplete = "off";
    input.value = masked || (revealType ? "••••••••••••••••" : "");
    if (!masked && !revealType) {
      input.placeholder = input.getAttribute("data-placeholder-default") || input.placeholder || "";
    }

    var copyBtn = wrap.querySelector("[data-ai-secret-copy]");
    if (!copyBtn) {
      copyBtn = document.createElement("button");
      copyBtn.type = "button";
      copyBtn.className = "ai-secret-field__copy";
      copyBtn.setAttribute("data-ai-secret-copy", "");
      copyBtn.setAttribute("aria-label", "Копировать");
      copyBtn.setAttribute("title", "Копировать");
      copyBtn.textContent = "⧉";
      wrap.appendChild(copyBtn);
      copyBtn.addEventListener("click", function (event) {
        event.preventDefault();
        event.stopPropagation();
        var action = wrap.dataset.secretRevealAction || "";
        var type = wrap.dataset.secretRevealType || "";
        var copyPromise;
        if (action && type) {
          copyBtn.disabled = true;
          copyPromise = BX.AIGenerator.api(action, { type: type })
            .then(function (data) {
              var value = data && data.value ? String(data.value) : "";
              if (!value) {
                throw new Error("Секрет недоступен");
              }
              return BX.AIGenerator.copyToClipboard(value);
            })
            .finally(function () {
              copyBtn.disabled = false;
            });
        } else {
          copyPromise = Promise.reject(new Error("Секрет недоступен"));
        }
        copyPromise
          .then(function () {
            if (BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
              BX.UI.Notification.Center.notify({ content: "Скопировано в буфер обмена", type: "success" });
            }
          })
          .catch(function (error) {
            if (BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
              BX.UI.Notification.Center.notify({
                content: (error && error.message) || "Не удалось скопировать",
                type: "error"
              });
            }
          });
      });
    }
  };

  BX.AIGenerator.initPropertyMapping = function (root) {
    root = root || document;
    var overlay = root.querySelector("[data-ai-prop-map-overlay]");
    var inline = root.querySelector("[data-ai-prop-map-inline]");
    var mapRoot = inline || overlay || root;
    var openBtn = root.querySelector("[data-ai-map-props-open]");
    var sourcesEl = mapRoot.querySelector("[data-ai-prop-map-sources]");
    var previewEl = mapRoot.querySelector("[data-ai-prop-map-preview]");
    var iblockSelect = root.querySelector("[data-ai-iblock-select]");
    var assignBtn = mapRoot.querySelector("[data-ai-prop-map-assign]");
    var statusEl = mapRoot.querySelector("[data-ai-prop-map-status]");
    if (!sourcesEl || !previewEl) {
      return;
    }

    var TYPE_LABELS = {
      name: "Название продукта",
      description: "Описание продукта",
      price: "Цена продукта",
      characteristics: "Характеристики продукта"
    };
    var TYPE_KEYS = ["name", "description", "price", "characteristics"];
    var properties = [];
    var selectedPropId = null;
    var activeType = null;
    var mappings = { name: [], description: [], price: [], characteristics: [] };
    var loadGeneration = 0;
    var mappingsDirty = false;
    var directoryProperties = [];
    var directoryLabels = {};
    var propMapExpandedOverride = null;
    var propMapToggleBtn = inline ? inline.querySelector("[data-ai-prop-map-toggle]") : null;
    var propMapBodyEl = inline ? inline.querySelector("[data-ai-prop-map-body]") : null;
    var SOURCES_PAGE_SIZE = 10;
    var sourcesSearchQuery = "";
    var sourcesPage = 1;
    var sourcesSearchEl = null;
    var sourcesPaginationEl = null;

    function isInlineSeoProMapping() {
      return !!(inline && mapRoot === inline);
    }

    function getVisibleTypeKeys() {
      if (isInlineSeoProMapping()) {
        return ["name", "characteristics"];
      }
      return TYPE_KEYS;
    }

    function getMappedDirectoryProperties() {
      if (!isInlineSeoProMapping()) {
        return directoryProperties;
      }
      var charIds = mappings.characteristics || [];
      return directoryProperties.filter(function (item) {
        return charIds.indexOf(item.id) !== -1;
      });
    }

    function getFilteredSourceProperties() {
      var q = sourcesSearchQuery.trim().toLowerCase();
      var list = properties.slice();
      if (!q) {
        return list;
      }
      return list.filter(function (prop) {
        return (
          String(prop.label || "")
            .toLowerCase()
            .indexOf(q) !== -1 ||
          String(prop.id || "")
            .toLowerCase()
            .indexOf(q) !== -1
        );
      });
    }

    function isMappingEmpty(map) {
      map = map || mappings;
      return TYPE_KEYS.every(function (key) {
        return !(map[key] && map[key].length);
      });
    }

    function applySeoProDefaultMapping() {
      if (!isInlineSeoProMapping() || mappingsDirty) {
        return;
      }
      if (mappings.name && mappings.name.length) {
        return;
      }
      if (!isMappingEmpty(mappings)) {
        return;
      }
      var hasNameField = properties.some(function (prop) {
        return prop.id === "NAME";
      });
      if (hasNameField) {
        mappings.name = ["NAME"];
      }
    }

    function shouldPropMapExpandByDefault() {
      return !(mappings.characteristics && mappings.characteristics.length);
    }

    function syncPropMapCollapse() {
      if (!inline || !propMapBodyEl || !propMapToggleBtn) {
        return;
      }
      var expanded =
        propMapExpandedOverride === null ? shouldPropMapExpandByDefault() : !!propMapExpandedOverride;
      propMapBodyEl.hidden = !expanded;
      propMapToggleBtn.textContent = expanded ? "Скрыть" : "Раскрыть";
      propMapToggleBtn.setAttribute("aria-expanded", expanded ? "true" : "false");
      inline.classList.toggle("ai-prop-map-inline--collapsed", !expanded);
    }

    function ensureSourcesControls() {
      if (!sourcesEl || !sourcesEl.parentNode) {
        return;
      }
      if (!sourcesSearchEl) {
        var toolbar = document.createElement("div");
        toolbar.className = "ai-prop-map-sources-toolbar";
        sourcesSearchEl = document.createElement("input");
        sourcesSearchEl.type = "search";
        sourcesSearchEl.className = "ui-form-input ai-prop-map-sources-search";
        sourcesSearchEl.placeholder = "Поиск по названию…";
        sourcesSearchEl.autocomplete = "off";
        sourcesSearchEl.addEventListener("input", function () {
          sourcesSearchQuery = sourcesSearchEl.value;
          sourcesPage = 1;
          renderSources();
        });
        toolbar.appendChild(sourcesSearchEl);
        sourcesEl.parentNode.insertBefore(toolbar, sourcesEl);
      }
      if (!sourcesPaginationEl) {
        sourcesPaginationEl = document.createElement("div");
        sourcesPaginationEl.className = "ai-prop-map-sources-pagination";
        sourcesPaginationEl.hidden = true;
        sourcesEl.parentNode.insertBefore(sourcesPaginationEl, sourcesEl.nextSibling);
      }
    }

    function renderSourcesPagination(totalItems) {
      ensureSourcesControls();
      if (!sourcesPaginationEl) {
        return;
      }
      sourcesPaginationEl.innerHTML = "";
      var totalPages = Math.max(1, Math.ceil(totalItems / SOURCES_PAGE_SIZE));
      if (totalPages <= 1) {
        sourcesPaginationEl.hidden = true;
        return;
      }
      if (sourcesPage > totalPages) {
        sourcesPage = totalPages;
      }
      if (sourcesPage < 1) {
        sourcesPage = 1;
      }
      sourcesPaginationEl.hidden = false;

      var from = (sourcesPage - 1) * SOURCES_PAGE_SIZE + 1;
      var to = Math.min(sourcesPage * SOURCES_PAGE_SIZE, totalItems);
      var summary = document.createElement("span");
      summary.className = "ai-prop-map-sources-pagination__summary text-muted";
      summary.textContent = "Показано " + from + "–" + to + " из " + totalItems;
      sourcesPaginationEl.appendChild(summary);

      function appendPageButton(label, page, disabled, active) {
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-prop-map-sources-pagination__btn";
        btn.textContent = label;
        btn.disabled = disabled;
        if (active) {
          btn.classList.add("ai-prop-map-sources-pagination__btn--active");
        }
        btn.addEventListener("click", function () {
          sourcesPage = page;
          renderSources();
        });
        sourcesPaginationEl.appendChild(btn);
      }

      appendPageButton("‹", sourcesPage - 1, sourcesPage <= 1, false);
      appendPageButton(String(sourcesPage), sourcesPage, false, true);
      appendPageButton("›", sourcesPage + 1, sourcesPage >= totalPages, false);
    }

    function syncVisibleTypeBlocks() {
      var visibleKeys = getVisibleTypeKeys();
      mapRoot.querySelectorAll("[data-map-type]").forEach(function (el) {
        var typeKey = el.getAttribute("data-map-type");
        var visible = visibleKeys.indexOf(typeKey) !== -1;
        el.hidden = !visible;
        el.setAttribute("aria-hidden", visible ? "false" : "true");
        if (!visible && activeType === typeKey) {
          activeType = null;
        }
      });
    }

    function parsePropertyMapResponse(response) {
      if (response && response.map) {
        return {
          map: response.map,
          directoryLabels: response.directoryLabels || {},
          directoryProperties: response.directoryProperties || []
        };
      }

      return {
        map: response,
        directoryLabels: {},
        directoryProperties: []
      };
    }

    function normalizeMappings(map) {
      map = map || {};
      return {
        name: [].concat(map.name || map.title || []),
        description: [].concat(map.description || []),
        price: [].concat(map.price || []),
        characteristics: [].concat(map.characteristics || [])
      };
    }

    function findProp(id) {
      return properties.find(function (p) {
        return p.id === id;
      });
    }

    function getTypeForProp(propId) {
      for (var i = 0; i < TYPE_KEYS.length; i++) {
        var key = TYPE_KEYS[i];
        if (mappings[key].indexOf(propId) !== -1) {
          return key;
        }
      }
      return null;
    }

    function removePropFromAll(propId) {
      TYPE_KEYS.forEach(function (key) {
        mappings[key] = mappings[key].filter(function (id) {
          return id !== propId;
        });
      });
    }

    function appendPropMapLabelCode(parent, prop) {
      var labelEl = document.createElement("span");
      labelEl.className = "ai-prop-map-prop__label";
      labelEl.textContent = prop.label;
      labelEl.title = prop.label;
      var codeEl = document.createElement("span");
      codeEl.className = "ai-prop-map-prop__code";
      codeEl.textContent = BX.AIGenerator.truncatePropCode(prop.id);
      codeEl.title = prop.id;
      parent.appendChild(labelEl);
      parent.appendChild(codeEl);
    }

    function renderTypeLists() {
      syncVisibleTypeBlocks();
      getVisibleTypeKeys().forEach(function (typeKey) {
        var list = mapRoot.querySelector('[data-map-list="' + typeKey + '"]');
        if (!list) {
          return;
        }
        list.innerHTML = "";
        if (!mappings[typeKey].length) {
          var empty = document.createElement("li");
          empty.className = "ai-prop-map-type__empty";
          if (typeKey === "characteristics" && isInlineSeoProMapping()) {
            empty.textContent =
              "Если характеристики не заданы, парсинг данных товара будет по его URL.";
          } else {
            empty.textContent = "Не назначено";
          }
          list.appendChild(empty);
          return;
        }
        mappings[typeKey].forEach(function (propId) {
          var prop = findProp(propId);
          if (!prop) {
            return;
          }
          var li = document.createElement("li");
          li.className = "ai-prop-map-type__item";
          var textSpan = document.createElement("span");
          textSpan.className = "ai-prop-map-type__item-text";
          textSpan.title = prop.label + "\n" + prop.id;
          appendPropMapLabelCode(textSpan, prop);
          var removeBtn = document.createElement("button");
          removeBtn.type = "button";
          removeBtn.className = "ai-prop-map-type__item-remove";
          removeBtn.setAttribute("aria-label", "Удалить");
          removeBtn.textContent = "×";
          removeBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            removePropFromAll(propId);
            mappingsDirty = true;
            renderAll();
          });
          li.appendChild(textSpan);
          li.appendChild(removeBtn);
          list.appendChild(li);
        });
      });
      mapRoot.querySelectorAll("[data-map-type]").forEach(function (el) {
        el.classList.toggle("ai-prop-map-type--active", el.getAttribute("data-map-type") === activeType);
      });
    }

    function renderSources() {
      ensureSourcesControls();
      sourcesEl.innerHTML = "";
      if (!properties.length) {
        if (sourcesPaginationEl) {
          sourcesPaginationEl.hidden = true;
        }
        var emptyHint = document.createElement("p");
        emptyHint.className = "text-muted";
        emptyHint.textContent = iblockSelect && iblockSelect.value
          ? "Нет доступных полей и свойств для выбранного инфоблока"
          : "Сначала выберите инфоблок на шаге 1";
        sourcesEl.appendChild(emptyHint);
        return;
      }

      var filtered = getFilteredSourceProperties();
      if (!filtered.length) {
        if (sourcesPaginationEl) {
          sourcesPaginationEl.hidden = true;
        }
        var noMatch = document.createElement("p");
        noMatch.className = "text-muted";
        noMatch.textContent = "Свойства не найдены. Измените поисковый запрос.";
        sourcesEl.appendChild(noMatch);
        return;
      }

      var totalPages = Math.max(1, Math.ceil(filtered.length / SOURCES_PAGE_SIZE));
      if (sourcesPage > totalPages) {
        sourcesPage = totalPages;
      }
      if (sourcesPage < 1) {
        sourcesPage = 1;
      }
      var startIndex = (sourcesPage - 1) * SOURCES_PAGE_SIZE;
      var pageItems = filtered.slice(startIndex, startIndex + SOURCES_PAGE_SIZE);

      pageItems.forEach(function (prop) {
        var mappedType = getTypeForProp(prop.id);
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-prop-map-prop";
        if (selectedPropId === prop.id) {
          btn.classList.add("ai-prop-map-prop--selected");
        }
        if (mappedType) {
          btn.classList.add("ai-prop-map-prop--mapped");
        }
        var content = document.createElement("span");
        content.className = "ai-prop-map-prop__content";
        appendPropMapLabelCode(content, prop);
        btn.appendChild(content);
        if (mappedType) {
          var mappedTo = document.createElement("span");
          mappedTo.className = "ai-prop-map-prop__mapped-to";
          mappedTo.textContent = "→ " + TYPE_LABELS[mappedType];
          btn.appendChild(mappedTo);
        }
        btn.addEventListener("click", function () {
          selectedPropId = selectedPropId === prop.id ? null : prop.id;
          renderAll();
        });
        sourcesEl.appendChild(btn);
      });

      renderSourcesPagination(filtered.length);
    }

    function syncAssignUI() {
      var canAssign = !!(selectedPropId && activeType);
      if (assignBtn) {
        assignBtn.disabled = !canAssign;
        assignBtn.title = canAssign
          ? "Перенести свойство в выбранный тип"
          : "Сначала выберите тип слева и свойство справа";
      }
      if (statusEl) {
        if (!activeType && !selectedPropId) {
          statusEl.textContent = "Выберите тип слева и свойство справа";
        } else if (activeType && !selectedPropId) {
          statusEl.innerHTML =
            'Куда: <strong>' +
            TYPE_LABELS[activeType] +
            '</strong><br><span class="text-muted">Теперь выберите свойство справа</span>';
        } else if (!activeType && selectedPropId) {
          var p = findProp(selectedPropId);
          statusEl.innerHTML =
            'Откуда: <strong>' +
            (p ? p.label : selectedPropId) +
            '</strong><br><span class="text-muted">Теперь выберите тип слева</span>';
        } else {
          var prop = findProp(selectedPropId);
          statusEl.innerHTML =
            '<span class="text-muted">' +
            (prop ? prop.label : selectedPropId) +
            "</span> → <strong>" +
            TYPE_LABELS[activeType] +
            "</strong>";
        }
      }
    }

    function renderPreview() {
      var rows = [];
      getVisibleTypeKeys().forEach(function (typeKey) {
        mappings[typeKey].forEach(function (propId) {
          var prop = findProp(propId);
          if (prop) {
            rows.push(
              '<div class="ai-prop-map-preview__row"><span class="ai-prop-map-prop__code">' +
                prop.label +
                '</span><span class="ai-prop-map-preview__arrow">→</span><span class="ai-prop-map-preview__target">' +
                TYPE_LABELS[typeKey] +
                "</span></div>"
            );
          }
        });
      });
      if (!rows.length) {
        previewEl.innerHTML = '<span class="text-muted">Сопоставления пока не заданы</span>';
      } else {
        previewEl.innerHTML = rows.join("");
      }
    }

    function renderDirectoryLabels() {
      var wrap = mapRoot.querySelector("[data-ai-directory-labels]");
      var list = mapRoot.querySelector("[data-ai-directory-labels-list]");
      if (!wrap || !list) {
        return;
      }
      var visibleDirectoryProps = getMappedDirectoryProperties();
      if (!visibleDirectoryProps.length) {
        wrap.hidden = true;
        list.innerHTML = "";
        return;
      }
      wrap.hidden = false;
      list.innerHTML = "";
      visibleDirectoryProps.forEach(function (item) {
        var row = document.createElement("div");
        row.className = "ai-directory-labels__row";
        var labelWrap = document.createElement("div");
        labelWrap.className = "ai-directory-labels__label-wrap";
        var label = document.createElement("label");
        label.className = "ui-form-label ai-directory-labels__label";
        label.textContent = item.label;
        labelWrap.appendChild(label);
        if (item.tableName) {
          var meta = document.createElement("p");
          meta.className = "text-muted ai-directory-labels__meta";
          meta.textContent =
            "Таблица: " +
            item.tableName +
            (item.physicalColumns && item.physicalColumns.length
              ? " · столбцы: " + item.physicalColumns.join(", ")
              : "");
          labelWrap.appendChild(meta);
        }
        var select = document.createElement("select");
        select.className = "ui-form-input";
        if (!item.fields || !item.fields.length) {
          var emptyOption = document.createElement("option");
          emptyOption.value = "";
          emptyOption.textContent = "Нет доступных UF-полей в таблице";
          select.appendChild(emptyOption);
          select.disabled = true;
        } else {
          item.fields.forEach(function (field) {
            var option = document.createElement("option");
            option.value = field.id;
            option.textContent = field.label;
            select.appendChild(option);
          });
          select.value =
            directoryLabels[item.code] || item.selectedField || item.defaultField || "UF_NAME";
          select.addEventListener("change", function () {
            directoryLabels[item.code] = select.value;
            mappingsDirty = true;
          });
        }
        row.appendChild(labelWrap);
        row.appendChild(select);
        list.appendChild(row);
      });
    }

    function renderAll() {
      renderTypeLists();
      renderSources();
      renderPreview();
      renderDirectoryLabels();
      syncAssignUI();
      syncPropMapCollapse();
    }

    function assignSelectedToType(typeKey) {
      if (!selectedPropId || !typeKey) {
        return;
      }
      if (getVisibleTypeKeys().indexOf(typeKey) === -1) {
        return;
      }
      if (typeKey === "name" && mappings.name.length >= 1 && mappings.name.indexOf(selectedPropId) === -1) {
        BX.UI.Notification.Center.notify({
          content: "В блок «Название продукта» можно добавить только одно свойство",
          type: "warning",
          duration: 3500
        });
        return;
      }
      removePropFromAll(selectedPropId);
      mappings[typeKey].push(selectedPropId);
      selectedPropId = null;
      mappingsDirty = true;
      if (typeKey === "characteristics" && isInlineSeoProMapping()) {
        propMapExpandedOverride = true;
      }
      renderAll();
    }

    function openModal() {
      if (!overlay) {
        renderAll();
        return;
      }
      overlay.classList.add("ai-prop-map-overlay--open");
      overlay.setAttribute("aria-hidden", "false");
      document.body.style.overflow = "hidden";
      renderAll();
    }

    function closeModal() {
      if (!overlay) {
        selectedPropId = null;
        activeType = null;
        renderAll();
        return;
      }
      overlay.classList.remove("ai-prop-map-overlay--open");
      overlay.setAttribute("aria-hidden", "true");
      document.body.style.overflow = "";
      selectedPropId = null;
      activeType = null;
    }

    function loadProperties() {
      var iblockId = iblockSelect ? iblockSelect.value : "";
      var generation = ++loadGeneration;
      if (!iblockId) {
        properties = [];
        mappings = normalizeMappings(null);
        directoryProperties = [];
        directoryLabels = {};
        sourcesSearchQuery = "";
        sourcesPage = 1;
        if (sourcesSearchEl) {
          sourcesSearchEl.value = "";
        }
        mappingsDirty = false;
        renderAll();
        return;
      }
      if (BX.AIGenerator.isModuleMode()) {
        function applyPropertyContext(fields, mapResponse, forceMap) {
          if (generation !== loadGeneration) {
            return;
          }
          var parsed = parsePropertyMapResponse(mapResponse);
          properties = (fields || []).slice();
          directoryProperties = (parsed.directoryProperties || []).slice();
          sourcesSearchQuery = "";
          sourcesPage = 1;
          if (sourcesSearchEl) {
            sourcesSearchEl.value = "";
          }
          if (forceMap || !mappingsDirty) {
            mappings = normalizeMappings(parsed.map);
            directoryLabels = Object.assign({}, parsed.directoryLabels || {});
            mappingsDirty = false;
            applySeoProDefaultMapping();
          }
          if (propMapExpandedOverride === null && isInlineSeoProMapping() && mappings.characteristics.length) {
            propMapExpandedOverride = false;
          }
          renderAll();
        }

        BX.AIGenerator.api("iblock.fields", { iblockId: iblockId })
          .then(function (fields) {
            if (generation !== loadGeneration) {
              return;
            }
            window.__aiIblockProperties = fields || [];
            return BX.AIGenerator.api("propertyMap.get", { iblockId: iblockId }).then(function (mapResponse) {
              applyPropertyContext(fields, mapResponse, false);
            });
          })
          .catch(function () {
            if (generation !== loadGeneration) {
              return;
            }
            properties = [];
            if (!mappingsDirty) {
              mappings = normalizeMappings(null);
            }
            renderAll();
          });
        return;
      }
      window.__aiAppDataPromise.then(function (data) {
        properties = (data.iblockProperties || []).slice();
        applySeoProDefaultMapping();
        renderAll();
      });
    }

    if (openBtn) {
      openBtn.addEventListener("click", openModal);
    }
    if (propMapToggleBtn) {
      propMapToggleBtn.addEventListener("click", function () {
        var expanded =
          propMapExpandedOverride === null ? shouldPropMapExpandByDefault() : !!propMapExpandedOverride;
        propMapExpandedOverride = !expanded;
        syncPropMapCollapse();
      });
    }
    root.querySelectorAll("[data-ai-prop-map-close]").forEach(function (btn) {
      btn.addEventListener("click", closeModal);
    });
    if (overlay) {
      overlay.addEventListener("click", function (e) {
        if (e.target === overlay) {
          closeModal();
        }
      });
    }

    mapRoot.querySelectorAll("[data-map-type]").forEach(function (typeEl) {
      typeEl.addEventListener("click", function (e) {
        if (e.target.closest(".ai-prop-map-type__item-remove")) {
          return;
        }
        var typeKey = typeEl.getAttribute("data-map-type");
        activeType = activeType === typeKey ? null : typeKey;
        renderAll();
      });
    });

    if (assignBtn) {
      assignBtn.addEventListener("click", function () {
        if (!selectedPropId || !activeType) {
          return;
        }
        assignSelectedToType(activeType);
        BX.UI.Notification.Center.notify({
          content: "Свойство сопоставлено с типом «" + TYPE_LABELS[activeType] + "»",
          type: "success",
          duration: 2500
        });
      });
    }

    var resetBtn = mapRoot.querySelector("[data-ai-prop-map-reset]");
    if (resetBtn) {
      resetBtn.addEventListener("click", function () {
        mappings = { name: [], description: [], price: [], characteristics: [] };
        selectedPropId = null;
        activeType = null;
        mappingsDirty = true;
        propMapExpandedOverride = null;
        applySeoProDefaultMapping();
        renderAll();
      });
    }

    var saveBtn = mapRoot.querySelector("[data-ai-prop-map-save]");
    if (saveBtn) {
      saveBtn.addEventListener("click", function () {
        var iblockId = iblockSelect ? iblockSelect.value : "";
        if (BX.AIGenerator.isModuleMode() && iblockId) {
          var payloadMap = normalizeMappings(mappings);
          var payloadDirectoryLabels = Object.assign({}, directoryLabels);
          getMappedDirectoryProperties().forEach(function (item) {
            if (!payloadDirectoryLabels[item.code]) {
              payloadDirectoryLabels[item.code] =
                item.selectedField || item.defaultField || "UF_NAME";
            }
          });
          loadGeneration++;
          saveBtn.disabled = true;
          BX.AIGenerator.api("propertyMap.save", {
            iblockId: iblockId,
            map: payloadMap,
            directoryLabels: payloadDirectoryLabels
          })
            .then(function (savedResponse) {
              var parsed = parsePropertyMapResponse(savedResponse);
              mappings = normalizeMappings(parsed.map);
              directoryProperties = (parsed.directoryProperties || []).slice();
              directoryLabels = Object.assign({}, parsed.directoryLabels || {});
              mappingsDirty = false;
              propMapExpandedOverride = true;
              renderAll();
              if (overlay && overlay.classList.contains("ai-prop-map-overlay--open")) {
                closeModal();
              }
              BX.UI.Notification.Center.notify({
                content: "Сопоставление свойств сохранено",
                type: "success"
              });
            })
            .catch(function (error) {
              BX.UI.Notification.Center.notify({ content: error.message, type: "error" });
            })
            .finally(function () {
              saveBtn.disabled = false;
            });
          return;
        }
        if (overlay && overlay.classList.contains("ai-prop-map-overlay--open")) {
          closeModal();
        }
        BX.UI.Notification.Center.notify({
          content: "Сопоставление свойств сохранено (демо)",
          type: "success"
        });
      });
    }

    if (iblockSelect) {
      iblockSelect.addEventListener("change", function () {
        mappingsDirty = false;
        propMapExpandedOverride = null;
        loadProperties();
      });
    }

    if (BX.AIGenerator.isModuleMode()) {
      document.addEventListener("ai:iblock-context-changed", function (event) {
        var iblockId = event.detail.iblockId;
        if (!iblockId) {
          loadGeneration++;
          properties = [];
          mappings = normalizeMappings(null);
          directoryProperties = [];
          directoryLabels = {};
          mappingsDirty = false;
          renderAll();
          return;
        }
        var fields = (event.detail.fields || []).slice();
        if (!fields.length) {
          return;
        }
        window.__aiIblockProperties = fields;
        properties = fields;
        applySeoProDefaultMapping();
        renderAll();
      });
      document.addEventListener("ai:seo-mode-changed", function () {
        if (inline && !inline.hidden) {
          loadProperties();
        }
      });
    }

    BX.AIGenerator.reloadPropertyMapping = loadProperties;
    loadProperties();
  };

  BX.AIGenerator.HTML_PROMPT_SUFFIX = "Верни текст в формате HTML.";

  BX.AIGenerator.isHtmlFormatEnabledForPrompt = function () {
    var genType = BX.AIGenerator.getSelectedGenerationType();
    if (genType !== "description" && genType !== "short_description") {
      return false;
    }
    var genTypeEl = document.querySelector('[name="generation_type"]:checked');
    var activeRow = genTypeEl ? genTypeEl.closest(".ai-gen-type-row") : null;
    var htmlFormatEl = activeRow ? activeRow.querySelector("[data-ai-html-format]") : null;
    return !!(htmlFormatEl && htmlFormatEl.checked && !htmlFormatEl.disabled);
  };

  BX.AIGenerator.stripHtmlPromptSuffix = function (text) {
    text = String(text || "").trim();
    var suffix = BX.AIGenerator.HTML_PROMPT_SUFFIX;
    if (text.endsWith(suffix)) {
      return text.slice(0, -suffix.length).replace(/\s+$/, "");
    }
    return text;
  };

  BX.AIGenerator.normalizeGeneratedContent = function (text) {
    text = String(text || "").trim();
    if (!text) {
      return "";
    }

    var fencedMatch = text.match(/^```(?:html)?\s*[\r\n]+([\s\S]*?)[\r\n]+```\s*$/i);
    if (fencedMatch) {
      return fencedMatch[1].trim();
    }

    var quotedMatch = text.match(/^'''(?:html)?\s*[\r\n]+([\s\S]*?)[\r\n]+'''\s*$/i);
    if (quotedMatch) {
      return quotedMatch[1].trim();
    }

    text = text.replace(/^```(?:html)?\s*/i, "");
    text = text.replace(/\s*```$/i, "");
    text = text.replace(/^'''(?:html)?\s*/i, "");
    text = text.replace(/\s*'''$/i, "");

    return text.trim();
  };

  BX.AIGenerator.buildPromptWithHtmlSuffix = function (baseText) {
    baseText = BX.AIGenerator.stripHtmlPromptSuffix(baseText);
    if (BX.AIGenerator.isHtmlFormatEnabledForPrompt()) {
      return baseText + (baseText ? " " : "") + BX.AIGenerator.HTML_PROMPT_SUFFIX;
    }
    return baseText;
  };

  BX.AIGenerator.syncPromptHtmlSuffix = function () {
    var ta = document.querySelector("[data-ai-prompt-autosave]");
    if (!ta) {
      return;
    }
    ta.value = BX.AIGenerator.buildPromptWithHtmlSuffix(ta.value);
  };

  BX.AIGenerator.GENERATION_PROMPT_TEMPLATES = {
    seo_title: "Ты — эксперт по e-commerce. Создай Title для товара {NAME}.",
    seo_description: "Ты — эксперт по e-commerce. Создай description для товара {NAME}.",
    keywords: "Ты — эксперт по e-commerce. Создай Keywords для товара {NAME}.",
    description: "Ты — эксперт по e-commerce. Создай описание товара для {NAME}.",
    short_description: "Ты — эксперт по e-commerce. Создай краткое описание товара для {NAME}."
  };

  BX.AIGenerator.getSelectedGenerationType = function () {
    var el = document.querySelector('[name="generation_type"]:checked');
    return el ? el.value : "seo_title";
  };

  BX.AIGenerator.PROMPT_DRAFT_KEY_PREFIX = "ai_gen_prompt_draft_v2_";

  BX.AIGenerator.getPromptDraftKey = function (genType) {
    genType = genType || window.__aiCurrentPromptGenType || BX.AIGenerator.getSelectedGenerationType();
    return BX.AIGenerator.PROMPT_DRAFT_KEY_PREFIX + genType;
  };

  BX.AIGenerator.getDefaultPromptForGenerationType = function (genType) {
    return (
      BX.AIGenerator.GENERATION_PROMPT_TEMPLATES[genType] ||
      BX.AIGenerator.GENERATION_PROMPT_TEMPLATES.seo_title
    );
  };

  BX.AIGenerator.savePromptDraft = function (genType) {
    var ta = document.querySelector("[data-ai-prompt-autosave]");
    if (!ta) {
      return;
    }
    try {
      localStorage.setItem(
        BX.AIGenerator.getPromptDraftKey(genType),
        BX.AIGenerator.stripHtmlPromptSuffix(ta.value)
      );
    } catch (e) {}
  };

  BX.AIGenerator.loadPromptForGenerationType = function (genType) {
    genType = genType || BX.AIGenerator.getSelectedGenerationType();
    var ta = document.querySelector("[data-ai-prompt-autosave]");
    if (!ta) {
      return;
    }
    var defaultPrompt = BX.AIGenerator.getDefaultPromptForGenerationType(genType);
    var saved = null;
    try {
      saved = localStorage.getItem(BX.AIGenerator.getPromptDraftKey(genType));
    } catch (e) {}
    ta.value = saved && String(saved).trim() !== "" ? saved : defaultPrompt;
    BX.AIGenerator.syncPromptHtmlSuffix();
    window.__aiCurrentPromptGenType = genType;
    if (BX.AIGenerator.clearGenerationPreview) {
      BX.AIGenerator.clearGenerationPreview();
    }
  };

  BX.AIGenerator.initGenerationPromptTemplates = function () {
    document.querySelectorAll('[name="generation_type"]').forEach(function (radio) {
      radio.addEventListener("change", function () {
        var prevType = window.__aiCurrentPromptGenType;
        if (prevType && prevType !== radio.value) {
          BX.AIGenerator.savePromptDraft(prevType);
        }
        BX.AIGenerator.loadPromptForGenerationType(radio.value);
        if (BX.AIGenerator.isSeoProActive && BX.AIGenerator.isSeoProActive()) {
          BX.AIGenerator.applySeoProDefaultMaxWords();
        }
      });
    });
    window.__aiCurrentPromptGenType = BX.AIGenerator.getSelectedGenerationType();
  };

  BX.AIGenerator.initGenTypeFieldMap = function (root) {
    root = root || document;
    var list = root.querySelector("[data-ai-gen-type-list]");
    if (!list) {
      return;
    }
    var rows = list.querySelectorAll(".ai-gen-type-row");
    function syncAll() {
      rows.forEach(function (row) {
        var toggle = row.querySelector("[data-ai-gen-type-toggle]");
        var field = row.querySelector("[data-ai-gen-type-field]");
        var htmlFormat = row.querySelector("[data-ai-html-format]");
        if (!toggle || !field) {
          return;
        }
        var on = toggle.checked;
        field.disabled = !on;
        if (!on) {
          field.setAttribute("aria-disabled", "true");
        } else {
          field.removeAttribute("aria-disabled");
        }
        if (htmlFormat) {
          htmlFormat.disabled = !on;
          if (!on) {
            htmlFormat.setAttribute("aria-disabled", "true");
          } else {
            htmlFormat.removeAttribute("aria-disabled");
          }
        }
      });
      var panel3 = document.querySelector('[data-ai-step-panel="3"]');
      if (panel3 && !panel3.hidden && BX.AIGenerator.syncPromptHtmlSuffix) {
        BX.AIGenerator.syncPromptHtmlSuffix();
      }
      document.dispatchEvent(new CustomEvent("ai:gen-type-changed"));
    }
    rows.forEach(function (row) {
      var toggle = row.querySelector("[data-ai-gen-type-toggle]");
      if (!toggle) {
        return;
      }
      toggle.addEventListener("change", syncAll);
      var field = row.querySelector("[data-ai-gen-type-field]");
      if (field) {
        field.addEventListener("change", syncAll);
      }
      var htmlFormat = row.querySelector("[data-ai-html-format]");
      if (htmlFormat) {
        htmlFormat.addEventListener("change", function () {
          syncAll();
        });
      }
    });
    if (BX.AIGenerator.isModuleMode()) {
      document.addEventListener("ai:iblock-context-changed", function (event) {
        BX.AIGenerator.fillGenTypeFieldSelects(event.detail.generationTargets || []);
        syncAll();
      });
      if (window.__aiIblockGenerationTargets && window.__aiIblockGenerationTargets.length) {
        BX.AIGenerator.fillGenTypeFieldSelects(window.__aiIblockGenerationTargets);
      }
    }
    syncAll();
  };

  BX.AIGenerator.initCostEstimator = function (root) {
    root = root || document;
    var block = root.querySelector("[data-ai-cost-estimator]");
    var preliminaryCost = root.querySelector("[data-ai-preliminary-cost]");
    if (!block && !preliminaryCost) {
      return;
    }

    var estimateTimer = null;
    var estimateSeq = 0;

    function getEstimateHintEl() {
      var hint = root.querySelector("[data-ai-preliminary-cost-hint]");
      if (!hint && preliminaryCost && preliminaryCost.parentNode) {
        hint = document.createElement("p");
        hint.className = "text-muted ai-generation-form__estimate-hint";
        hint.setAttribute("data-ai-preliminary-cost-hint", "");
        hint.hidden = true;
        preliminaryCost.parentNode.insertBefore(hint, preliminaryCost.nextSibling);
      }
      return hint;
    }

    function setEstimateHint(text) {
      var hint = getEstimateHintEl();
      if (!hint) {
        return;
      }
      if (text) {
        hint.textContent = text;
        hint.hidden = false;
      } else {
        hint.textContent = "";
        hint.hidden = true;
      }
    }

    function isSeoProEstimateActive() {
      return BX.AIGenerator.isSeoProActive && BX.AIGenerator.isSeoProActive();
    }

    function syncSeoEstimateUi() {
      if (!isSeoProEstimateActive()) {
        BX.AIGenerator.hideSeoEstimateDeficit(root);
      }
    }

    function getSeoPreviewCreditCount() {
      var preview = window.__aiGenerationPreview;
      if (!preview || !preview.elementId) {
        return 0;
      }
      var selected = BX.AIGenerator.getSelectedProducts
        ? BX.AIGenerator.getSelectedProducts()
        : [];
      var inSelection = selected.some(function (product) {
        return Number(product.id) === Number(preview.elementId);
      });
      if (!inSelection) {
        var first = BX.AIGenerator.getFirstPreviewProduct
          ? BX.AIGenerator.getFirstPreviewProduct()
          : null;
        if (!first || Number(first.id) !== Number(preview.elementId)) {
          return 0;
        }
      }
      return 1;
    }

    function applySeoPreviewCredit(data) {
      if (!data || !data.estimated) {
        return data;
      }
      if (data.preview_credit_products != null) {
        var creditProducts = Number(data.preview_credit_products || 0);
        var genCost = Number(data.gen_cost_per_run || 0);
        data.preview_credit_gen =
          data.preview_credit_gen != null
            ? Number(data.preview_credit_gen)
            : creditProducts * genCost;
        if (data.billable_product_count == null) {
          data.billable_product_count = Math.max(
            0,
            Number(data.productCount || data.product_count || 0) - creditProducts
          );
        }
        return data;
      }
      var credit = getSeoPreviewCreditCount();
      if (credit <= 0) {
        data.preview_credit_products = 0;
        data.preview_credit_gen = 0;
        return data;
      }

      var genCost = Number(data.gen_cost_per_run || 0);
      var productCount = Number(data.productCount || data.product_count || 0);
      var creditProducts = Math.min(credit, productCount);
      var creditGen = creditProducts * genCost;
      var needed = Math.max(0, Number(data.needed_gen || 0) - creditGen);
      var available = Number(data.available_total != null ? data.available_total : 0);
      var deficit = Math.max(0, needed - available);

      data.preview_credit_products = creditProducts;
      data.preview_credit_gen = creditGen;
      data.billable_product_count = Math.max(0, productCount - creditProducts);
      data.needed_gen = needed;
      data.deficit_gen = deficit;
      data.sufficient = deficit <= 0.00001;
      return data;
    }

    function renderSeoEstimate(data) {
      if (!preliminaryCost) {
        return;
      }
      data = applySeoPreviewCredit(data || {});
      window.__aiSeoLastEstimate = data && data.estimated ? data : null;
      BX.AIGenerator.syncGenerationActionsState();

      var productCount = data.productCount || 0;
      var billableCount =
        data.billable_product_count != null ? data.billable_product_count : productCount;
      var needed = data.needed_gen != null ? data.needed_gen : 0;
      var available = data.available_total != null ? data.available_total : 0;
      var deficit = data.deficit_gen != null ? data.deficit_gen : 0;
      var genCost = data.gen_cost_per_run != null ? data.gen_cost_per_run : 0;
      var previewCreditGen = Number(data.preview_credit_gen || 0);
      var sufficient = !!data.sufficient;
      var balanceSuffix =
        available != null
          ? ' <span class="text-muted">· Баланс: <strong>' +
            formatGenAmount(available) +
            " ГЕН</strong></span>"
          : "";
      var formulaSuffix = "";
      if (productCount > 0) {
        if (previewCreditGen > 0) {
          formulaSuffix =
            ' <span class="text-muted">(' +
            formatGenAmount(genCost) +
            " ГЕН × " +
            formatNumber(billableCount) +
            " " +
            BX.AIGenerator.pluralizeProducts(billableCount) +
            ", предпросмотр уже оплачен: −" +
            formatGenAmount(previewCreditGen) +
            " ГЕН)</span>";
        } else {
          formulaSuffix =
            ' <span class="text-muted">(' +
            formatGenAmount(genCost) +
            " ГЕН × " +
            formatNumber(productCount) +
            " " +
            BX.AIGenerator.pluralizeProducts(productCount) +
            ")</span>";
        }
      }

      preliminaryCost.innerHTML =
        "Стоимость генерации: <strong>" +
        formatGenAmount(needed) +
        " ГЕН</strong>" +
        balanceSuffix +
        formulaSuffix;

      var title =
        "Доступно " +
        formatGenAmount(available) +
        " ГЕН (основной + бонус). ";
      if (previewCreditGen > 0) {
        title +=
          "Учтён предпросмотр (−" + formatGenAmount(previewCreditGen) + " ГЕН). ";
      }
      if (sufficient) {
        title += "Баланса достаточно для запуска.";
      } else {
        title += "Не хватает " + formatGenAmount(deficit) + " ГЕН.";
      }
      preliminaryCost.setAttribute("title", title);
      setEstimateHint("");

      var deficitEl = root.querySelector("[data-ai-seo-estimate-deficit]");
      if (!deficitEl) {
        return;
      }
      deficitEl.innerHTML = "";
      if (sufficient || productCount <= 0) {
        BX.AIGenerator.hideSeoEstimateDeficit(root);
        return;
      }

      deficitEl.hidden = false;
      deficitEl.className = "ai-seo-estimate-deficit ui-alert ui-alert--warning";
      deficitEl.appendChild(
        document.createTextNode(
          "Недостаточно ГЕН: нужно " +
            formatGenAmount(needed) +
            ", доступно " +
            formatGenAmount(available) +
            ", не хватает " +
            formatGenAmount(deficit) +
            ". "
        )
      );
      var hint = document.createElement("span");
      hint.className = "ai-seo-estimate-deficit__hint";
      hint.textContent =
        "Пополните баланс или уменьшите количество товаров на шаге 1. ";
      deficitEl.appendChild(hint);

      var buyLink = document.createElement("a");
      buyLink.className = "ui-btn ui-btn--primary";
      buyLink.href = BX.AIGenerator.buildSeoBillingUrl({
        pipeline: data.pipeline_code,
        version: data.pipeline_version,
        products: billableCount,
        deficit: deficit
      });
      buyLink.target = "_blank";
      buyLink.rel = "noopener noreferrer";
      buyLink.textContent = "Купить ГЕН";
      deficitEl.appendChild(buyLink);
    }

    function renderEstimate(data) {
      if (isSeoProEstimateActive() && data && data.provider === "seo_pro") {
        if (data.estimated) {
          renderSeoEstimate(data);
        } else {
          window.__aiSeoLastEstimate = null;
          BX.AIGenerator.syncGenerationActionsState();
          preliminaryCost.innerHTML =
            'Стоимость генерации: <strong class="text-muted">—</strong>';
        }
        return;
      }
      BX.AIGenerator.hideSeoEstimateDeficit(root);
      if (!preliminaryCost) {
        return;
      }
      if (data && data.estimated === false) {
        preliminaryCost.innerHTML =
          'Предварительная стоимость генерации: <strong class="text-muted">—</strong>';
        preliminaryCost.removeAttribute("title");
        setEstimateHint(
          data.message || "Предварительная стоимость недоступна для выбранного провайдера"
        );
        return;
      }
      setEstimateHint("");
      var productCount = data.productCount || 0;

      var tokensPerProduct = data.tokensPerProduct || 0;
      var totalTokens = data.totalTokens || 0;
      var usdTotal = data.costUsdTotal || 0;
      var usdPerProduct = data.costUsdPerProduct || 0;

      preliminaryCost.innerHTML =
        "Предварительная стоимость генерации" +
        (productCount > 0
          ? " за <strong>" +
            formatNumber(productCount) +
            "</strong> " +
            BX.AIGenerator.pluralizeProducts(productCount) +
            ":"
          : ":") +
        " <strong>$" +
        usdTotal.toFixed(4) +
        "</strong>" +
        (totalTokens > 0
          ? ' <span class="text-muted">(~' + formatNumber(totalTokens) + " токенов)</span>"
          : "");

      var title =
        "Примерно " +
        formatNumber(tokensPerProduct) +
        " токенов на товар";
      if (productCount > 0) {
        title +=
          " × " +
          formatNumber(productCount) +
          " " +
          BX.AIGenerator.pluralizeProducts(productCount) +
          " ≈ $" +
          usdTotal.toFixed(4);
      } else {
        title += " (~$" + usdPerProduct.toFixed(4) + " за товар)";
      }
      if (data.sampleElementId) {
        title += ". Расчёт по первому товару из выборки.";
      } else {
        title += ". Выберите товар для точнее оценки промпта.";
      }
      title += " Тарифы " + BX.AIGenerator.getProviderLabel(data.provider || BX.AIGenerator.getSelectedGenerationProvider()) + ".";
      preliminaryCost.setAttribute("title", title);

      setText("ai-est-tokens", formatNumber(productCount > 0 ? totalTokens : tokensPerProduct));
      setText("ai-est-cost", "$" + (data.costUsdTotal || data.costUsdPerProduct || 0).toFixed(4));
      var sec = Math.max(4, Math.round((productCount > 0 ? totalTokens : tokensPerProduct) / 2200));
      setText("ai-est-time", sec + " c");
    }

    function renderLoading() {
      syncSeoEstimateUi();
      if (!preliminaryCost) {
        return;
      }
      if (isSeoProEstimateActive()) {
        preliminaryCost.innerHTML =
          'Стоимость генерации: <strong class="text-muted">расчёт…</strong>';
        return;
      }
      preliminaryCost.innerHTML =
        'Предварительная стоимость генерации: <strong class="text-muted">расчёт…</strong>';
      setEstimateHint("");
    }

    function renderFallback() {
      syncSeoEstimateUi();
      if (!preliminaryCost) {
        return;
      }
      if (isSeoProEstimateActive()) {
        window.__aiSeoLastEstimate = null;
        BX.AIGenerator.syncGenerationActionsState();
        preliminaryCost.innerHTML = 'Стоимость генерации: <strong>—</strong>';
        preliminaryCost.setAttribute(
          "title",
          "Выберите товары, pipeline и тип генерации для расчёта ГЕН"
        );
        var deficitEl = root.querySelector("[data-ai-seo-estimate-deficit]");
        if (deficitEl) {
          BX.AIGenerator.hideSeoEstimateDeficit(root);
        }
        return;
      }
      BX.AIGenerator.hideSeoEstimateDeficit(root);
      preliminaryCost.innerHTML =
        'Предварительная стоимость генерации: <strong>—</strong>';
      preliminaryCost.setAttribute(
        "title",
        "Укажите инфоблок, модель и тип генерации для расчёта"
      );
      setEstimateHint("");
    }

    function recalcLocal() {
      var fields = root.querySelectorAll("[data-cost-weight]");
      var htmlFields = root.querySelectorAll("[data-ai-html-format]");
      var tokens = 400;
      fields.forEach(function (el) {
        if ((el.type === "checkbox" || el.type === "radio") && el.checked) {
          tokens += parseInt(el.getAttribute("data-cost-weight") || "0", 10);
        }
      });
      htmlFields.forEach(function (el) {
        if (el.checked && !el.disabled) {
          tokens = Math.round(tokens * 1.15);
        }
      });
      var seoToggle = root.querySelector("[data-seo-pro-toggle]");
      if (seoToggle && seoToggle.classList.contains("ui-toggle--on")) {
        tokens = Math.round(tokens * 1.35);
      }
      var productInfo = BX.AIGenerator.getTargetProductsCount
        ? BX.AIGenerator.getTargetProductsCount()
        : { count: 0 };
      var productCount = productInfo.count || 0;
      var usdPer1k = 2.5 / 1000;
      renderEstimate({
        productCount: productCount,
        tokensPerProduct: tokens,
        totalTokens: tokens * productCount,
        costUsdTotal: tokens * productCount * usdPer1k,
        costUsdPerProduct: tokens * usdPer1k
      });
    }

    function fetchEstimate() {
      syncSeoEstimateUi();

      if (!BX.AIGenerator.isModuleMode()) {
        if (isSeoProEstimateActive()) {
          renderFallback();
          return;
        }
        recalcLocal();
        return;
      }

      var formData = BX.AIGenerator.collectGenerationFormData();
      if (!formData) {
        renderFallback();
        return;
      }

      var productInfo = BX.AIGenerator.getTargetProductsCount
        ? BX.AIGenerator.getTargetProductsCount()
        : { count: 0 };
      var product = BX.AIGenerator.getFirstPreviewProduct
        ? BX.AIGenerator.getFirstPreviewProduct()
        : null;
      var payload = Object.assign({}, formData, {
        productCount: productInfo.count || 0,
        elementId: product ? product.id : 0
      });
      var previewState = window.__aiGenerationPreview;
      if (
        previewState &&
        previewState.jobId &&
        previewState.itemId &&
        previewState.elementId
      ) {
        payload.previewJobId = previewState.jobId;
        payload.previewItemId = previewState.itemId;
        payload.previewElementId = previewState.elementId;
      }

      var seq = ++estimateSeq;
      renderLoading();

      BX.AIGenerator.api("generation.estimate", payload)
        .then(function (data) {
          if (seq !== estimateSeq) {
            return;
          }
          renderEstimate(data);
        })
        .catch(function () {
          if (seq !== estimateSeq) {
            return;
          }
          renderFallback();
        });
    }

    function scheduleEstimate() {
      clearTimeout(estimateTimer);
      estimateTimer = setTimeout(fetchEstimate, 350);
    }

    var fields = root.querySelectorAll("[data-cost-weight]");
    var htmlFields = root.querySelectorAll("[data-ai-html-format]");
    fields.forEach(function (el) {
      el.addEventListener("change", scheduleEstimate);
    });
    htmlFields.forEach(function (el) {
      el.addEventListener("change", scheduleEstimate);
    });
    root.querySelectorAll("[data-ai-generation-provider], [data-ai-generation-max-tokens], [data-ai-generation-temperature]").forEach(function (el) {
      el.addEventListener("change", scheduleEstimate);
    });
    root.querySelectorAll("[data-ai-openrouter-model]").forEach(function (el) {
      el.addEventListener("change", scheduleEstimate);
    });
    root.querySelectorAll("[data-ai-seo-pipeline], [data-ai-seo-pipeline-version], [data-ai-seo-max-words]").forEach(function (el) {
      el.addEventListener("change", scheduleEstimate);
    });
    var promptEl = root.querySelector("[data-ai-prompt-autosave]");
    if (promptEl) {
      promptEl.addEventListener("input", scheduleEstimate);
    }
    document.addEventListener("ai:seo-mode-changed", scheduleEstimate);
    document.addEventListener("ai:seo-pipeline-changed", scheduleEstimate);
    document.addEventListener("ai:products-changed", scheduleEstimate);
    document.addEventListener("ai:sections-changed", scheduleEstimate);
    document.addEventListener("ai:cost-estimate", scheduleEstimate);
    if (window.__aiAppDataPromise) {
      window.__aiAppDataPromise.then(scheduleEstimate);
    }
    scheduleEstimate();
    syncSeoEstimateUi();
  };

  BX.AIGenerator.initSeoWizard = function (root) {
    root = root || document;
    var wizard = root.querySelector("[data-ai-seo-wizard]");
    if (!wizard) {
      return;
    }
    var currentStep = 1;
    var maxStep = 3;
    var stepButtons = wizard.querySelectorAll("[data-ai-step-goto]");
    var panels = wizard.querySelectorAll("[data-ai-step-panel]");
    var nextButtons = wizard.querySelectorAll("[data-ai-step-next]");

    function hasProducts() {
      return BX.AIGenerator.hasSelectedProducts ? BX.AIGenerator.hasSelectedProducts() : false;
    }

    function syncLocks(skipStepReset) {
      var unlocked = hasProducts();
      stepButtons.forEach(function (btn) {
        var btnStep = parseInt(btn.getAttribute("data-ai-step-goto"), 10);
        var locked = btnStep > 1 && !unlocked;
        btn.disabled = locked;
        btn.classList.toggle("ai-seo-stepper__item--disabled", locked);
      });
      nextButtons.forEach(function (btn) {
        btn.disabled = !unlocked;
      });
      if (!skipStepReset && !unlocked && currentStep > 1) {
        setStep(1);
      }
    }

    function setStep(step) {
      if (step > 1 && !hasProducts()) {
        step = 1;
      }
      step = Math.max(1, Math.min(maxStep, step));
      var stepChanged = step !== currentStep;
      currentStep = step;
      stepButtons.forEach(function (btn) {
        var btnStep = parseInt(btn.getAttribute("data-ai-step-goto"), 10);
        var isActive = btnStep === currentStep;
        btn.classList.toggle("ai-seo-stepper__item--active", isActive);
        if (isActive) {
          btn.setAttribute("aria-current", "step");
        } else {
          btn.removeAttribute("aria-current");
        }
      });
      panels.forEach(function (panel) {
        var panelStep = parseInt(panel.getAttribute("data-ai-step-panel"), 10);
        var isActive = panelStep === currentStep;
        panel.hidden = !isActive;
        panel.classList.toggle("ai-seo-wizard__panel--active", isActive);
      });
      if (BX.AIGenerator.updateTargetProductsCount) {
        BX.AIGenerator.updateTargetProductsCount();
      }
      // Смена шага = новый контекст: снять защиту от повторного клика.
      // Пока пользователь остаётся на шаге 3 после отправки в очередь — lock сохраняется.
      if (stepChanged && BX.AIGenerator.clearGenerationApplyLock) {
        BX.AIGenerator.clearGenerationApplyLock();
      }
      if (currentStep === 3) {
        if (BX.AIGenerator.syncSeoProEligibility) {
          BX.AIGenerator.syncSeoProEligibility(root);
        }
        if (BX.AIGenerator.applySeoProDefaultMode) {
          BX.AIGenerator.applySeoProDefaultMode(root);
        }
        if (BX.AIGenerator.syncResultPreviewBlocks) {
          BX.AIGenerator.syncResultPreviewBlocks(root);
        }
        if (BX.AIGenerator.isSeoProActive && BX.AIGenerator.isSeoProActive() && BX.AIGenerator.reloadPropertyMapping) {
          BX.AIGenerator.reloadPropertyMapping();
        }
        if (BX.AIGenerator.refreshProviderKeyState) {
          BX.AIGenerator.refreshProviderKeyState();
        }
        if (BX.AIGenerator.loadPromptForGenerationType) {
          var prevType = window.__aiCurrentPromptGenType;
          var nextType = BX.AIGenerator.getSelectedGenerationType();
          if (prevType && prevType !== nextType) {
            BX.AIGenerator.savePromptDraft(prevType);
          }
          BX.AIGenerator.loadPromptForGenerationType(nextType);
        }
        document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
      }
      syncLocks(true);
    }

    stepButtons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        setStep(parseInt(btn.getAttribute("data-ai-step-goto"), 10));
      });
    });
    nextButtons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (btn.disabled) {
          return;
        }
        setStep(currentStep + 1);
      });
    });
    wizard.querySelectorAll("[data-ai-step-prev]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setStep(currentStep - 1);
      });
    });
    document.addEventListener("ai:products-changed", function () {
      syncLocks(false);
    });
    document.addEventListener("ai:sections-changed", function () {
      syncLocks(false);
    });
    setStep(1);
  };

  BX.AIGenerator.initPromptAutosave = function () {
    var ta = document.querySelector('[data-ai-prompt-autosave]');
    if (!ta) {
      return;
    }
    var t;
    ta.addEventListener("input", function () {
      clearTimeout(t);
      t = setTimeout(function () {
        try {
          var draftType = window.__aiCurrentPromptGenType || BX.AIGenerator.getSelectedGenerationType();
          localStorage.setItem(
            BX.AIGenerator.getPromptDraftKey(draftType),
            BX.AIGenerator.stripHtmlPromptSuffix(ta.value)
          );
        } catch (e) {}
        BX.UI.Notification.Center.notify({ content: "Черновик промпта сохранён", type: "success" });
      }, 800);
    });
  };

  BX.AIGenerator.initTemplateChips = function () {
    document.querySelectorAll(".ai-template-chip").forEach(function (chip) {
      chip.addEventListener("click", function () {
        document.querySelectorAll(".ai-template-chip").forEach(function (c) {
          c.classList.remove("ai-template-chip--active");
        });
        chip.classList.add("ai-template-chip--active");
        var ta = document.querySelector("[data-ai-prompt-autosave]");
        if (ta && !ta.disabled) {
          var id = chip.getAttribute("data-template");
          var snippets = {
            marketplace: "Ты — копирайтер маркетплейса. Создай структурированное описание для {NAME} с УТП, буллетами и блоком «Комплектация». Бренд: {BRAND}.",
            electronics: "Опиши {NAME} для карточки электроники: чипсет, экран, батарея, связь, ОС. Цена {PRICE}. Свойства: {PROPERTIES}.",
            clothing: "Сгенерируй описание одежды {NAME}: состав, посадка, уход, сезонность. Бренд {BRAND}.",
            furniture: "Опиши {NAME} как предмет мебели: материалы, габариты из {PROPERTIES}, стиль интерьера.",
            pharma: "Соблюдай нейтральный информативный тон для {NAME}. Без медицинских обещаний. Свойства: {PROPERTIES}.",
            b2b: "B2B-описание для {NAME}: сценарии использования, интеграции, экономический эффект. {BRAND}."
          };
          ta.value = snippets[id] || ta.value;
        }
      });
    });
  };

  BX.AIGenerator.initStyleCards = function () {
    document.querySelectorAll(".ai-style-card").forEach(function (card) {
      card.addEventListener("click", function () {
        document.querySelectorAll(".ai-style-card").forEach(function (c) {
          c.classList.remove("ai-style-card--active");
        });
        card.classList.add("ai-style-card--active");
      });
    });
  };

  BX.AIGenerator._settingsGroupsCache = [];

  BX.AIGenerator.loadSettingsGroups = function () {
    if (BX.AIGenerator._settingsGroupsCache.length) {
      return Promise.resolve(BX.AIGenerator._settingsGroupsCache);
    }
    if (!BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator._settingsGroupsCache = [
        { id: 1, name: "Администраторы" },
        { id: 2, name: "Контент-менеджеры" }
      ];
      return Promise.resolve(BX.AIGenerator._settingsGroupsCache);
    }
    return BX.AIGenerator.api("groups.list").then(function (groups) {
      BX.AIGenerator._settingsGroupsCache = groups || [];
      return BX.AIGenerator._settingsGroupsCache;
    });
  };

  BX.AIGenerator.renderSettingsGroupSelect = function (container, selectedIds) {
    if (!container) {
      return;
    }
    selectedIds = (selectedIds || []).map(String);
    container.innerHTML = "";
    BX.AIGenerator._settingsGroupsCache.forEach(function (group) {
      var option = document.createElement("option");
      option.value = String(group.id);
      option.textContent = group.name;
      option.selected = selectedIds.indexOf(String(group.id)) !== -1;
      container.appendChild(option);
    });
  };

  BX.AIGenerator.getSettingsSelectedGroupIds = function (container) {
    if (!container) {
      return [];
    }
    if (container.tagName === "SELECT") {
      return Array.prototype.slice.call(container.selectedOptions).map(function (option) {
        return option.value;
      });
    }
    return Array.prototype.slice
      .call(container.querySelectorAll("input[type='checkbox']:checked"))
      .map(function (input) {
        return input.value;
      });
  };

  BX.AIGenerator.PAGE_ACCESS_DEFS = [
    {
      id: "dashboard",
      label: "Дашборд",
      tooltip: "Кто видит главную страницу со статистикой и историей генераций."
    },
    {
      id: "seo",
      label: "Генерация SEO",
      tooltip: "Доступ к запуску генерации SEO-текстов и описаний товаров."
    },
    {
      id: "queue",
      label: "Очередь заданий",
      tooltip: "Просмотр очереди фоновых заданий и управление ими."
    },
    {
      id: "settings",
      label: "Настройки",
      tooltip: "Настройки провайдеров, агентов и прав доступа к модулю."
    },
    {
      id: "docs",
      label: "Документация",
      tooltip: "Раздел с документацией по модулю."
    },
    {
      id: "seo_billing",
      label: "Биллинг SEO PRO",
      adminOnlyHint: true,
      tooltip: "Управление балансом ГЕН и тарифами SEO PRO. Пустой список — только администраторы Bitrix."
    }
  ];

  BX.AIGenerator.renderSettingsPageAccess = function (listEl, pageAccess) {
    if (!listEl) {
      return;
    }
    pageAccess = pageAccess || {};
    listEl.innerHTML = "";
    BX.AIGenerator.PAGE_ACCESS_DEFS.forEach(function (page) {
      var row = document.createElement("div");
      row.className = "ai-settings-page-access__row";
      var label = document.createElement("div");
      label.className = "ai-settings-page-access__label ai-label-with-help";
      label.innerHTML =
        page.label + (page.tooltip ? BX.AIGenerator.settingsHelpTooltip(page.tooltip) : "");
      var select = document.createElement("select");
      select.className = "ui-form-input ai-settings-groups-select";
      select.multiple = true;
      select.size = 6;
      select.setAttribute("data-ai-settings-page-access", page.id);
      select.setAttribute("aria-label", "Группы с доступом: " + page.label);
      row.appendChild(label);
      row.appendChild(select);
      if (page.adminOnlyHint) {
        var hint = document.createElement("p");
        hint.className = "text-muted ai-settings-page-access__row-hint";
        hint.textContent =
          "Пустой список — доступ только администраторам Bitrix.";
        row.appendChild(hint);
      }
      listEl.appendChild(row);
      BX.AIGenerator.renderSettingsGroupSelect(select, pageAccess[page.id] || []);
    });
    BX.AIGenerator.initHelpTooltips(listEl);
  };

  BX.AIGenerator.setSettingsSaveStatus = function (tab, message, type) {
    var el = document.querySelector('[data-ai-settings-save-status="' + tab + '"]');
    if (!el) {
      return;
    }
    if (!message) {
      el.textContent = "";
      el.hidden = true;
      el.className = "ai-settings-save-status";
      return;
    }
    el.textContent = message;
    el.hidden = false;
    el.className =
      "ai-settings-save-status " +
      (type === "error" ? "ai-text-error" : type === "success" ? "ai-text-success" : "text-muted");
  };

  BX.AIGenerator.notifyApiError = function (error) {
    if (error && error.wallet) {
      BX.AIGenerator.applySeoWalletFromApi(error.wallet);
    }
    var message = (error && error.message) || "Ошибка запроса";
    if (error && error.paymentRequired) {
      var billingUrl =
        error.billingUrl ||
        BX.AIGenerator.buildSeoBillingUrl({
          pipeline: error.pipelineCode,
          version: error.pipelineVersion,
          deficit: error.deficitGen
        });
      var wrap = document.createElement("span");
      wrap.appendChild(document.createTextNode(message + " "));
      var link = document.createElement("a");
      link.href = billingUrl;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = "Перейти в биллинг SEO PRO";
      wrap.appendChild(link);
      if (BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
        BX.UI.Notification.Center.notify({ content: wrap, type: "error", autoHideDelay: 12000 });
      } else {
        alert(message + " " + billingUrl);
      }
      return;
    }
    if (BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
      BX.UI.Notification.Center.notify({ content: message, type: "error" });
    } else {
      alert(message);
    }
  };

  BX.AIGenerator.renderSeoGenerationBalances = function (container, balances, options) {
    if (!container) {
      return;
    }

    options = options || {};
    balances = balances || [];
    var balanceError = options.balanceError || "";

    container.innerHTML = "";

    if (balanceError) {
      var errorValue = document.createElement("div");
      errorValue.className = "ai-openrouter-balance__value";
      errorValue.textContent = "—";
      container.appendChild(errorValue);

      var errorHint = document.createElement("p");
      errorHint.className = "text-muted ai-openrouter-balance__hint";
      errorHint.textContent = balanceError;
      container.appendChild(errorHint);
    } else if (BX.AIGenerator.isSeoWalletFormat(balances)) {
      var wallet = balances;
      var totalAvailable = wallet.total_available != null ? wallet.total_available : 0;
      var genAvailable = wallet.gen && wallet.gen.available != null ? wallet.gen.available : 0;
      var genHeld = wallet.gen && wallet.gen.held != null ? wallet.gen.held : 0;
      var bonusAvailable = wallet.bonus && wallet.bonus.available != null ? wallet.bonus.available : 0;
      var bonusHeld = wallet.bonus && wallet.bonus.held != null ? wallet.bonus.held : 0;

      var walletValue = document.createElement("div");
      walletValue.className = "ai-openrouter-balance__value";
      walletValue.textContent = formatGenAmount(totalAvailable) + " ГЕН";
      container.appendChild(walletValue);

      var breakdown = document.createElement("div");
      breakdown.className = "ai-seo-wallet-breakdown";

      var genRow = document.createElement("div");
      genRow.className = "ai-seo-wallet-breakdown__row";
      genRow.innerHTML = "<span>ГЕН</span><strong>" + formatGenAmount(genAvailable) + "</strong>";
      breakdown.appendChild(genRow);
      if (genHeld > 0) {
        var genHeldRow = document.createElement("div");
        genHeldRow.className = "ai-seo-wallet-breakdown__held text-muted";
        genHeldRow.textContent = "Зарезервировано " + formatGenAmount(genHeld);
        breakdown.appendChild(genHeldRow);
      }

      var bonusRow = document.createElement("div");
      bonusRow.className = "ai-seo-wallet-breakdown__row";
      bonusRow.innerHTML = "<span>Бонус</span><strong>" + formatGenAmount(bonusAvailable) + "</strong>";
      breakdown.appendChild(bonusRow);
      if (bonusHeld > 0) {
        var bonusHeldRow = document.createElement("div");
        bonusHeldRow.className = "ai-seo-wallet-breakdown__held text-muted";
        bonusHeldRow.textContent = "Зарезервировано " + formatGenAmount(bonusHeld);
        breakdown.appendChild(bonusHeldRow);
      }

      container.appendChild(breakdown);
    } else if (!balances.length) {
      var emptyValue = document.createElement("div");
      emptyValue.className = "ai-openrouter-balance__value";
      emptyValue.textContent = "—";
      container.appendChild(emptyValue);

      var emptyHint = document.createElement("p");
      emptyHint.className = "text-muted ai-openrouter-balance__hint";
      emptyHint.textContent = options.notConfigured
        ? "Настройте подключение SEO PRO."
        : options.catalogLoaded
          ? "Остаток не указан в API."
          : "Не удалось загрузить баланс.";
      container.appendChild(emptyHint);
    } else {
      var primary = balances[0];
      var legacyValue = document.createElement("div");
      legacyValue.className = "ai-openrouter-balance__value";
      legacyValue.textContent = formatNumber(primary && primary.available != null ? primary.available : 0);
      container.appendChild(legacyValue);
    }

    var noteEl = document.createElement("p");
    noteEl.className = "text-muted ai-openrouter-balance__note";
    noteEl.textContent =
      "Доступно ГЕН (основной + бонусный баланс). Зарезервированные средства учитываются отдельно.";
    container.appendChild(noteEl);

    if (options.billingUrl && options.showBillingLink) {
      var link = document.createElement("a");
      link.className = "ui-btn ui-btn--primary ai-settings-seo-billing-link mt-md";
      link.href = options.billingUrl;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = "Пополнить баланс";
      container.appendChild(link);
    }
  };

  BX.AIGenerator.buildSeoBillingFileUrl = function (options) {
    options = options || {};
    var config =
      typeof window.HCAIG_resolveConfig === "function"
        ? window.HCAIG_resolveConfig()
        : window.HCAIG_CONFIG;
    if (!config || !config.ajaxUrl) {
      return "#";
    }
    var params = new URLSearchParams();
    params.set("action", "seoBilling.downloadBillingFile");
    params.set("sessid", config.sessid);
    params.set("kind", String(options.kind || "order"));
    if (options.orderId != null) {
      params.set("orderId", String(options.orderId));
    }
    if (options.documentId != null) {
      params.set("documentId", String(options.documentId));
    }
    if (options.format) {
      params.set("format", String(options.format));
    }
    return config.ajaxUrl + "?" + params.toString();
  };

  BX.AIGenerator.buildSeoBillingDocumentUrl = function (orderId, documentId) {
    return BX.AIGenerator.buildSeoBillingFileUrl({
      kind: "order",
      orderId: orderId,
      documentId: documentId
    });
  };

  BX.AIGenerator.seoBillingPaymentStateLabel = function (state) {
    var map = {
      unpaid: "Не оплачен",
      partial: "Частично оплачен",
      ready_to_confirm: "Ожидает подтверждения",
      paid: "Оплачен"
    };
    return map[String(state || "")] || state || "—";
  };

  BX.AIGenerator.seoBillingPaymentMethodLabel = function (method) {
    var map = {
      bank_invoice: "Безнал (счёт)",
      tbank_acquiring: "T-Bank (эквайринг)",
      card: "Карта",
      sbp: "СБП"
    };
    return map[String(method || "")] || method || "—";
  };

  BX.AIGenerator.seoBillingPaymentKindLabel = function (kind) {
    var map = {
      payment: "Поступление",
      refund: "Возврат"
    };
    return map[String(kind || "")] || kind || "—";
  };

  BX.AIGenerator.seoBillingPaymentRecordStatusLabel = function (status) {
    var map = {
      recorded: "Зарегистрирована",
      cancelled: "Отменена",
      refunded: "Возвращена"
    };
    return map[String(status || "")] || status || "—";
  };

  BX.AIGenerator.seoBillingDocumentWorkflowStatusLabel = function (status) {
    var map = {
      created: "Создан",
      sent: "Отправлен",
      sent_edo: "Отправлен по ЭДО",
      signed: "Подписан",
      signed_edo: "Подписан по ЭДО",
      return_completed: "Возврат завершён"
    };
    return map[String(status || "").toLowerCase()] || status || "—";
  };

  BX.AIGenerator.collectPageAccessPayload = function (root) {
    root = root || document;
    var payload = {};
    root.querySelectorAll("[data-ai-settings-page-access]").forEach(function (select) {
      var pageId = select.getAttribute("data-ai-settings-page-access");
      if (!pageId) {
        return;
      }
      payload["page_access_" + pageId] = BX.AIGenerator.getSettingsSelectedGroupIds(select);
    });
    return payload;
  };

  BX.AIGenerator.PROVIDER_SETTINGS_META = {
    openrouter: {
      label: "OpenRouter",
      placeholder: "sk-or-v1-...",
      keyHint: "Ключ OpenRouter из личного кабинета openrouter.ai"
    },
    openai: {
      label: "OpenAI",
      placeholder: "sk-...",
      keyHint: "Ключ из platform.openai.com"
    },
    gemini: {
      label: "Gemini",
      placeholder: "AIza...",
      keyHint: "Ключ из Google AI Studio"
    },
    anthropic: {
      label: "Anthropic",
      placeholder: "sk-ant-...",
      keyHint: "Ключ из console.anthropic.com"
    },
    deepseek: {
      label: "DeepSeek",
      placeholder: "sk-...",
      keyHint: "Ключ из platform.deepseek.com"
    },
    gigachat: {
      label: "GigaChat",
      placeholder: "Authorization key (Base64)",
      keyHint: "Authorization key из личного кабинета GigaChat"
    }
  };

  BX.AIGenerator.getProviderLabel = function (providerId) {
    providerId = providerId || "";
    var available = window.__aiAvailableProviders || [];
    for (var i = 0; i < available.length; i++) {
      if (available[i].id === providerId) {
        return available[i].label || providerId;
      }
    }
    var meta = BX.AIGenerator.PROVIDER_SETTINGS_META[providerId];
    return meta ? meta.label : providerId || "—";
  };

  BX.AIGenerator.formatProviderBalance = function (balanceEl, balanceHintEl, balance) {
    function formatUsd(value) {
      var num = Number(value);
      if (!isFinite(num)) {
        return "—";
      }
      return "$" + num.toFixed(2);
    }

    if (!balanceEl) {
      return;
    }
    if (!balance) {
      balanceEl.textContent = "—";
      if (balanceHintEl) {
        balanceHintEl.hidden = true;
        balanceHintEl.textContent = "";
      }
      return;
    }
    if (balance.error) {
      balanceEl.textContent = "—";
      if (balanceHintEl) {
        balanceHintEl.textContent = balance.error;
        balanceHintEl.hidden = false;
      }
      return;
    }
    if (balance.formatted) {
      balanceEl.textContent = balance.formatted;
    } else if (balance.remaining != null) {
      balanceEl.textContent = formatUsd(balance.remaining);
    } else if (balance.balance != null) {
      balanceEl.textContent = String(balance.balance);
    } else {
      balanceEl.textContent = "—";
    }
    if (balanceHintEl) {
      var hintParts = [];
      if (balance.total_credits != null) {
        hintParts.push("Пополнено: " + formatUsd(balance.total_credits));
      }
      if (balance.total_usage != null) {
        hintParts.push("Использовано: " + formatUsd(balance.total_usage));
      } else if (balance.usage != null) {
        hintParts.push("Использовано: " + formatUsd(balance.usage));
      }
      if (balance.message) {
        hintParts.push(balance.message);
      }
      if (balance.link) {
        var linkLabel = balance.linkLabel || balance.link;
        var linkHtml =
          '<a href="' +
          String(balance.link).replace(/"/g, "&quot;") +
          '" target="_blank" rel="noopener noreferrer">' +
          linkLabel +
          "</a>";
        balanceHintEl.innerHTML = (hintParts.length ? hintParts.join(" • ") + " · " : "") + linkHtml;
        balanceHintEl.hidden = false;
      } else {
        balanceHintEl.textContent = hintParts.join(" • ");
        balanceHintEl.hidden = hintParts.length === 0;
      }
    }
  };

  BX.AIGenerator.buildProviderSettingsPanelHtml = function (providerId) {
    var meta = BX.AIGenerator.PROVIDER_SETTINGS_META[providerId] || {
      label: providerId,
      placeholder: "API key",
      keyHint: "API key провайдера"
    };
    var scopeBlock =
      providerId === "gigachat"
        ? '<div class="ui-form-row">' +
          BX.AIGenerator.settingsLabelHtml(
            "Scope OAuth",
            "Область OAuth для доступа к GigaChat API: персональный, B2B или корпоративный контур."
          ) +
          '<select class="ui-form-input" data-ai-settings-provider-scope>' +
          '<option value="GIGACHAT_API_PERS">GIGACHAT_API_PERS</option>' +
          '<option value="GIGACHAT_API_B2B">GIGACHAT_API_B2B</option>' +
          '<option value="GIGACHAT_API_CORP">GIGACHAT_API_CORP</option>' +
          "</select></div>" +
          '<div class="ui-form-row" data-ai-settings-admin-only>' +
          '<label class="ui-form-label"><span class="ai-label-with-help">' +
          '<span class="ui-checkbox">' +
          '<input type="checkbox" data-ai-settings-provider-disable-ssl-verify />' +
          "<span>Отключить проверку SSL-сертификата</span></span>" +
          BX.AIGenerator.settingsHelpTooltip(
            "Отключает проверку SSL при подключении к GigaChat. Используйте только при проблемах с сертификатами на сервере."
          ) +
          "</span></label>" +
          '<p class="text-muted">По умолчанию проверка включена. Отключайте только если на сервере не установлены корневые сертификаты Минцифры и GigaChat не подключается. Отключение снижает защиту от перехвата трафика.</p>' +
          "</div>"
        : "";

    return (
      '<div class="ai-settings-openrouter-layout">' +
      '<div class="ai-settings-openrouter-layout__main">' +
      '<div class="ai-card" data-ai-settings-provider-card="' +
      providerId +
      '">' +
      '<div class="ai-card__header"><span class="ai-card__title">Подключение ' +
      meta.label +
      "</span></div>" +
      '<div class="ai-card__body ui-form">' +
      '<div class="ui-alert ui-alert--info">Модели для генерации подгружаются из API автоматически.</div>' +
      '<div class="ui-form-row mt-md">' +
      BX.AIGenerator.settingsLabelHtml("API key", meta.keyHint || "Секретный ключ API для авторизации запросов к провайдеру.", true) +
      '<div class="ai-settings-api-key-row">' +
      '<input class="ui-form-input" type="password" data-ai-settings-provider-key autocomplete="off" placeholder="' +
      meta.placeholder +
      '" />' +
      '<button type="button" class="ui-btn ui-btn--light" data-ai-settings-provider-reveal hidden>Показать</button>' +
      '<span class="ai-settings-api-key-status" data-ai-settings-provider-key-status hidden></span>' +
      "</div>" +
      '<p class="ai-settings-api-key-hint text-muted" data-ai-settings-provider-key-hint hidden>Ключ сохранён. Оставьте поле пустым, чтобы не менять.</p>' +
      "</div>" +
      scopeBlock +
      '<div class="ui-form-row">' +
      BX.AIGenerator.settingsLabelHtml(
        "Base URL (опционально)",
        "Свой endpoint API. Оставьте пустым для адреса по умолчанию провайдера."
      ) +
      '<input class="ui-form-input" type="text" data-ai-settings-provider-base-url placeholder="По умолчанию" autocomplete="off" />' +
      "</div>" +
      '<div class="ui-form-row">' +
      BX.AIGenerator.settingsLabelHtml("Таймаут (сек)", "Максимальное время ожидания ответа API в секундах.") +
      '<input class="ui-form-input" type="number" data-ai-settings-provider-timeout min="10" />' +
      "</div>" +
      '<div class="ai-card__header mt-md" data-ai-settings-admin-only><span class="ai-card__title">Прокси (опционально)</span></div>' +
      '<p class="text-muted" data-ai-settings-admin-only>Если указаны сервер и порт, запросы к API провайдера идут через прокси.</p>' +
      '<div class="ui-form-row" data-ai-settings-admin-only>' +
      BX.AIGenerator.settingsLabelHtml("Тип прокси", "HTTP — стандартный прокси. SOCKS5 — для прокси с логином socks5 и аналогичных сервисов.") +
      '<select class="ui-form-input" data-ai-settings-provider-proxy-type>' +
      '<option value="http">HTTP</option>' +
      '<option value="socks5">SOCKS5</option>' +
      "</select>" +
      "</div>" +
      '<div class="ui-form-row" data-ai-settings-admin-only>' +
      BX.AIGenerator.settingsLabelHtml("Сервер", "Адрес прокси-сервера.") +
      '<input class="ui-form-input" type="text" data-ai-settings-provider-proxy-host placeholder="proxy.example.com" autocomplete="off" />' +
      "</div>" +
      '<div class="ui-form-row" data-ai-settings-admin-only>' +
      BX.AIGenerator.settingsLabelHtml("Порт", "Порт прокси-сервера.") +
      '<input class="ui-form-input" type="number" data-ai-settings-provider-proxy-port min="1" max="65535" placeholder="8080" />' +
      "</div>" +
      '<div class="ui-form-row" data-ai-settings-admin-only>' +
      BX.AIGenerator.settingsLabelHtml("Логин", "Логин для авторизации на прокси, если требуется.") +
      '<input class="ui-form-input" type="text" data-ai-settings-provider-proxy-login autocomplete="off" />' +
      "</div>" +
      '<div class="ui-form-row" data-ai-settings-admin-only>' +
      BX.AIGenerator.settingsLabelHtml(
        "Пароль",
        "Пароль прокси. Оставьте поле пустым, чтобы не менять сохранённый пароль."
      ) +
      '<input class="ui-form-input" type="password" data-ai-settings-provider-proxy-password autocomplete="off" />' +
      '<p class="ai-settings-api-key-hint text-muted" data-ai-settings-provider-proxy-password-hint hidden>Пароль сохранён. Оставьте поле пустым, чтобы не менять.</p>' +
      "</div>" +
      '<div class="ui-form-row">' +
      BX.AIGenerator.settingsLabelHtml(
        "Группы с доступом к " + meta.label,
        "Группы пользователей Bitrix с доступом к этому провайдеру. Пустой список — доступ для всех с доступом к модулю."
      ) +
      '<select class="ui-form-input ai-settings-groups-select" data-ai-settings-provider-groups multiple size="8"></select>' +
      '<p class="ai-settings-groups-select__hint text-muted">Удерживайте Ctrl (Cmd на Mac), чтобы выбрать несколько групп.</p>' +
      "</div>" +
      '<div class="ai-toolbar-actions">' +
      '<button type="button" class="ui-btn ui-btn--primary" data-ai-settings-provider-save>Сохранить</button>' +
      '<button type="button" class="ui-btn ui-btn--secondary" data-ai-settings-provider-test>Проверить ключ</button>' +
      "</div>" +
      '<p class="ai-settings-save-status" data-ai-settings-save-status="' +
      providerId +
      '" hidden role="status"></p>' +
      "</div></div></div>" +
      '<aside class="ai-settings-openrouter-layout__aside">' +
      '<div class="ai-card ai-card--highlight">' +
      '<div class="ai-card__header"><span class="ai-card__title">Баланс ' +
      meta.label +
      "</span></div>" +
      '<div class="ai-card__body">' +
      '<div class="ai-openrouter-balance__value" data-ai-settings-provider-balance>—</div>' +
      '<p class="text-muted ai-openrouter-balance__hint" data-ai-settings-provider-balance-hint hidden></p>' +
      "</div></div></aside></div>"
    );
  };

  BX.AIGenerator.collectProviderProxyPayload = function (panel, proxyState) {
    proxyState = proxyState || {};
    var typeEl = panel.querySelector("[data-ai-settings-provider-proxy-type]");
    var hostEl = panel.querySelector("[data-ai-settings-provider-proxy-host]");
    var portEl = panel.querySelector("[data-ai-settings-provider-proxy-port]");
    var loginEl = panel.querySelector("[data-ai-settings-provider-proxy-login]");
    var passwordEl = panel.querySelector("[data-ai-settings-provider-proxy-password]");
    var payload = {
      proxy_type: typeEl ? typeEl.value : "http",
      proxy_host: hostEl ? hostEl.value.trim() : "",
      proxy_port: portEl ? portEl.value.trim() : "",
      proxy_login: loginEl ? loginEl.value.trim() : ""
    };
    var passwordValue = passwordEl ? passwordEl.value : "";
    if (passwordValue) {
      payload.proxy_password = passwordValue;
    } else if (proxyState.password_configured) {
      payload.proxy_password = "***";
    }
    return payload;
  };

  BX.AIGenerator.initSettingsProviderPanels = function (root) {
    root = root || document;
    var panels = root.querySelectorAll("[data-ai-settings-provider-panel]");
    if (!panels.length) {
      return;
    }

    panels.forEach(function (panel) {
      var providerId = panel.getAttribute("data-ai-settings-provider-panel");
      if (!providerId) {
        return;
      }
      panel.innerHTML = BX.AIGenerator.buildProviderSettingsPanelHtml(providerId);
    });
    BX.AIGenerator.initHelpTooltips(root);
    if (!BX.AIGenerator.isBitrixAdmin()) {
      root.querySelectorAll("[data-ai-settings-admin-only]").forEach(function (el) {
        el.hidden = true;
      });
    }

    function applyProviderPanelState(providerId, state, balance) {
      state = state || {};
      var panel = root.querySelector('[data-ai-settings-provider-panel="' + providerId + '"]');
      if (!panel) {
        return;
      }
      var keyInput = panel.querySelector("[data-ai-settings-provider-key]");
      var keyHintEl = panel.querySelector("[data-ai-settings-provider-key-hint]");
      var keyStatusEl = panel.querySelector("[data-ai-settings-provider-key-status]");
      var revealBtn = panel.querySelector("[data-ai-settings-provider-reveal]");
      var baseUrlInput = panel.querySelector("[data-ai-settings-provider-base-url]");
      var timeoutInput = panel.querySelector("[data-ai-settings-provider-timeout]");
      var proxyTypeInput = panel.querySelector("[data-ai-settings-provider-proxy-type]");
      var proxyHostInput = panel.querySelector("[data-ai-settings-provider-proxy-host]");
      var proxyPortInput = panel.querySelector("[data-ai-settings-provider-proxy-port]");
      var proxyLoginInput = panel.querySelector("[data-ai-settings-provider-proxy-login]");
      var proxyPasswordInput = panel.querySelector("[data-ai-settings-provider-proxy-password]");
      var proxyPasswordHintEl = panel.querySelector("[data-ai-settings-provider-proxy-password-hint]");
      var groupsEl = panel.querySelector("[data-ai-settings-provider-groups]");
      var scopeEl = panel.querySelector("[data-ai-settings-provider-scope]");
      var configured = !!state.configured;
      var proxy = state.proxy || {};

      if (keyInput) {
        keyInput.value = "";
        keyInput.placeholder = configured ? "Ключ сохранён ••••••••" : keyInput.placeholder;
      }
      if (keyStatusEl) {
        keyStatusEl.hidden = !configured;
        keyStatusEl.textContent = configured ? "Подключён" : "";
        keyStatusEl.classList.toggle("ai-settings-api-key-status--ok", configured);
      }
      if (keyHintEl) {
        keyHintEl.hidden = !configured;
      }
      if (revealBtn) {
        revealBtn.hidden = !configured || !BX.AIGenerator.isModuleMode() || !BX.AIGenerator.isBitrixAdmin();
      }
      if (baseUrlInput) {
        baseUrlInput.value = state.base_url || "";
      }
      if (timeoutInput) {
        timeoutInput.value = state.timeout || "";
      }
      if (proxyTypeInput) {
        proxyTypeInput.value = proxy.type || "http";
      }
      if (proxyHostInput) {
        proxyHostInput.value = proxy.host || "";
      }
      if (proxyPortInput) {
        proxyPortInput.value = proxy.port || "";
      }
      if (proxyLoginInput) {
        proxyLoginInput.value = proxy.login || "";
      }
      if (proxyPasswordInput) {
        proxyPasswordInput.value = "";
        proxyPasswordInput.placeholder = proxy.password_configured ? "Пароль сохранён ••••••••" : "";
      }
      if (proxyPasswordHintEl) {
        proxyPasswordHintEl.hidden = !proxy.password_configured;
      }
      if (scopeEl && state.extra && state.extra.scope) {
        scopeEl.value = state.extra.scope;
      }
      var sslVerifyEl = panel.querySelector("[data-ai-settings-provider-disable-ssl-verify]");
      if (sslVerifyEl && state.extra) {
        sslVerifyEl.checked = !!state.extra.disable_ssl_verify;
      }
      BX.AIGenerator.renderSettingsGroupSelect(groupsEl, state.allowed_groups || []);
      BX.AIGenerator.formatProviderBalance(
        panel.querySelector("[data-ai-settings-provider-balance]"),
        panel.querySelector("[data-ai-settings-provider-balance-hint]"),
        balance
      );
    }

    function fillAllProviderPanels(settings) {
      settings = settings || {};
      var providers = settings.providers || {};
      var balances = settings.provider_balances || {};
      window.__aiProviderSettingsCache = providers;
      Object.keys(BX.AIGenerator.PROVIDER_SETTINGS_META).forEach(function (providerId) {
        applyProviderPanelState(providerId, providers[providerId] || {}, balances[providerId]);
      });
    }

    function loadProviderSettingsUi() {
      if (!BX.AIGenerator.isModuleMode()) {
        return;
      }
      Promise.all([BX.AIGenerator.api("settings.get"), BX.AIGenerator.loadSettingsGroups()])
        .then(function (results) {
          fillAllProviderPanels(results[0] || {});
        })
        .catch(function (error) {
          BX.AIGenerator.setSettingsSaveStatus("openrouter", error.message || "Не удалось загрузить настройки", "error");
        });
    }

    panels.forEach(function (panel) {
      var providerId = panel.getAttribute("data-ai-settings-provider-panel");
      if (!providerId) {
        return;
      }

      var saveBtn = panel.querySelector("[data-ai-settings-provider-save]");
      var testBtn = panel.querySelector("[data-ai-settings-provider-test]");
      var revealBtn = panel.querySelector("[data-ai-settings-provider-reveal]");
      var keyInput = panel.querySelector("[data-ai-settings-provider-key]");

      if (saveBtn) {
        saveBtn.addEventListener("click", function () {
          BX.AIGenerator.setSettingsSaveStatus(providerId, "", "");
          if (!BX.AIGenerator.isModuleMode()) {
            BX.AIGenerator.setSettingsSaveStatus(providerId, "Настройки сохранены (демо)", "success");
            return;
          }
          var payload = {
            provider: providerId,
            base_url: panel.querySelector("[data-ai-settings-provider-base-url]")
              ? panel.querySelector("[data-ai-settings-provider-base-url]").value
              : "",
            timeout: panel.querySelector("[data-ai-settings-provider-timeout]")
              ? panel.querySelector("[data-ai-settings-provider-timeout]").value
              : "",
            allowed_groups: BX.AIGenerator.getSettingsSelectedGroupIds(
              panel.querySelector("[data-ai-settings-provider-groups]")
            )
          };
          var keyValue = keyInput ? keyInput.value.trim() : "";
          if (keyValue) {
            payload.api_key = keyValue;
          }
          var scopeEl = panel.querySelector("[data-ai-settings-provider-scope]");
          if (scopeEl) {
            payload.scope = scopeEl.value;
          }
          var sslVerifyEl = panel.querySelector("[data-ai-settings-provider-disable-ssl-verify]");
          if (sslVerifyEl) {
            payload.disable_ssl_verify = sslVerifyEl.checked ? "1" : "0";
          }
          Object.assign(payload, BX.AIGenerator.collectProviderProxyPayload(panel));
          saveBtn.disabled = true;
          BX.AIGenerator.api("settings.saveProvider", payload)
            .then(function () {
              BX.AIGenerator.setSettingsSaveStatus(
                providerId,
                "Настройки " + BX.AIGenerator.getProviderLabel(providerId) + " сохранены",
                "success"
              );
              loadProviderSettingsUi();
              document.dispatchEvent(new CustomEvent("ai:settings-changed"));
            })
            .catch(function (error) {
              BX.AIGenerator.setSettingsSaveStatus(providerId, error.message, "error");
            })
            .finally(function () {
              saveBtn.disabled = false;
            });
        });
      }

      if (testBtn) {
        testBtn.addEventListener("click", function () {
          BX.AIGenerator.setSettingsSaveStatus(providerId, "", "");
          if (!BX.AIGenerator.isModuleMode()) {
            BX.AIGenerator.setSettingsSaveStatus(providerId, "Ключ проверен (демо)", "success");
            return;
          }
          var payload = {
            provider: providerId,
            api_key: keyInput && keyInput.value.trim() ? keyInput.value.trim() : "***",
            base_url: panel.querySelector("[data-ai-settings-provider-base-url]")
              ? panel.querySelector("[data-ai-settings-provider-base-url]").value
              : ""
          };
          var scopeEl = panel.querySelector("[data-ai-settings-provider-scope]");
          if (scopeEl) {
            payload.scope = scopeEl.value;
          }
          var sslVerifyEl = panel.querySelector("[data-ai-settings-provider-disable-ssl-verify]");
          if (sslVerifyEl) {
            payload.disable_ssl_verify = sslVerifyEl.checked ? "1" : "0";
          }
          Object.assign(
            payload,
            BX.AIGenerator.collectProviderProxyPayload(
              panel,
              (window.__aiProviderSettingsCache && window.__aiProviderSettingsCache[providerId]
                ? window.__aiProviderSettingsCache[providerId].proxy
                : null) || {}
            )
          );
          testBtn.disabled = true;
          BX.AIGenerator.api("settings.testProviderKey", payload)
            .then(function (result) {
              BX.AIGenerator.setSettingsSaveStatus(
                providerId,
                "Ключ " + BX.AIGenerator.getProviderLabel(providerId) + " действителен",
                "success"
              );
              if (result && result.balance) {
                BX.AIGenerator.formatProviderBalance(
                  panel.querySelector("[data-ai-settings-provider-balance]"),
                  panel.querySelector("[data-ai-settings-provider-balance-hint]"),
                  result.balance
                );
              }
            })
            .catch(function (error) {
              BX.AIGenerator.setSettingsSaveStatus(providerId, error.message, "error");
            })
            .finally(function () {
              testBtn.disabled = false;
            });
        });
      }

      if (revealBtn) {
        revealBtn.addEventListener("click", function () {
          if (!BX.AIGenerator.isModuleMode()) {
            return;
          }
          revealBtn.disabled = true;
          BX.AIGenerator.api("settings.revealProviderSecret", { provider: providerId })
            .then(function (result) {
              if (keyInput && result && result.value) {
                keyInput.type = "text";
                keyInput.value = result.value;
              }
            })
            .catch(function (error) {
              BX.AIGenerator.setSettingsSaveStatus(providerId, error.message, "error");
            })
            .finally(function () {
              revealBtn.disabled = false;
            });
        });
      }
    });

    loadProviderSettingsUi();
  };

  BX.AIGenerator.getSelectedGenerationProvider = function () {
    var el = document.querySelector("[data-ai-generation-provider]");
    return el && el.value ? el.value : "";
  };

  BX.AIGenerator.isGenerationProviderAvailable = function (providerId) {
    if (!providerId) {
      return false;
    }
    return (window.__aiAvailableProviders || []).some(function (item) {
      return item.id === providerId;
    });
  };

  BX.AIGenerator.loadGenerationProviderModels = function (providerId) {
    providerId = providerId || BX.AIGenerator.getSelectedGenerationProvider();
    var wraps = document.querySelectorAll("[data-ai-openrouter-model-wrap]");
    if (!providerId || !wraps.length) {
      return Promise.resolve([]);
    }

    function fillModels(models) {
      wraps.forEach(function (wrap) {
        if (wrap._setOpenRouterModels) {
          wrap._setOpenRouterModels(models || []);
        }
      });
      window.__aiProviderModelsLoading = false;
      BX.AIGenerator.syncGenerationActionsState();
      document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
    }

    function clearModelsWhileLoading() {
      window.__aiProviderModelsLoading = true;
      wraps.forEach(function (wrap) {
        if (wrap._setOpenRouterModels) {
          wrap._setOpenRouterModels([], { loading: true, silent: true });
        }
      });
      BX.AIGenerator.syncGenerationActionsState();
    }

    if (!BX.AIGenerator.isModuleMode()) {
      return window.__aiAppDataPromise.then(function (data) {
        var provider = (data.providers || []).find(function (p) {
          return p.id === providerId;
        });
        fillModels(
          (provider ? provider.models : []).map(function (model) {
            return typeof model === "string" ? { id: model, name: model } : model;
          })
        );
      });
    }

    if (!BX.AIGenerator.isGenerationProviderAvailable(providerId)) {
      fillModels([]);
      return Promise.resolve([]);
    }

    clearModelsWhileLoading();

    return BX.AIGenerator.api("provider.models", { provider: providerId })
      .then(fillModels)
      .catch(function () {
        fillModels([]);
      });
  };

  BX.AIGenerator.initGenerationProviders = function (root) {
    root = root || document;
    var providerSelect = root.querySelector("[data-ai-generation-provider]");
    if (!providerSelect) {
      return;
    }

    var tempRange = root.querySelector("[data-ai-generation-temperature]");
    var tempLabel = document.getElementById("ai-temp-label");
    if (tempRange && tempLabel) {
      tempRange.addEventListener("input", function () {
        tempLabel.textContent = tempRange.value;
      });
    }

    function fillProviderSelect(providers) {
      providers = providers || [];
      var previous = providerSelect.value;
      providerSelect.innerHTML = "";
      if (!providers.length) {
        var emptyOpt = document.createElement("option");
        emptyOpt.value = "";
        emptyOpt.textContent = "Нет доступных провайдеров";
        providerSelect.appendChild(emptyOpt);
        providerSelect.disabled = true;
        return;
      }
      providerSelect.disabled = false;
      providers.forEach(function (provider) {
        var option = document.createElement("option");
        option.value = provider.id;
        option.textContent = provider.label || provider.id;
        providerSelect.appendChild(option);
      });
      if (previous && providers.some(function (p) { return p.id === previous; })) {
        providerSelect.value = previous;
      }
    }

    function onProviderChanged() {
      root.querySelectorAll("[data-ai-openrouter-model-wrap]").forEach(function (wrap) {
        var hidden = wrap.querySelector("[data-ai-openrouter-model]");
        if (hidden) {
          hidden.value = "";
        }
      });
      BX.AIGenerator.loadGenerationProviderModels(providerSelect.value);
      BX.AIGenerator.syncProviderHint();
      BX.AIGenerator.syncGenerationActionsState();
      document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
    }

    providerSelect.addEventListener("change", onProviderChanged);

    root.querySelectorAll("[data-ai-generation-max-tokens], [data-ai-generation-temperature]").forEach(function (el) {
      el.addEventListener("change", function () {
        document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
      });
    });

    function applyProviders(providers) {
      window.__aiAvailableProviders = providers || [];
      fillProviderSelect(providers);
      onProviderChanged();
    }

    if (BX.AIGenerator.isModuleMode()) {
      var providersPromise = BX.AIGenerator.api("generation.status")
        .then(function (status) {
          BX.AIGenerator.applyGenerationStatus(status);
          applyProviders(status.ai_providers || []);
        })
        .catch(function () {
          applyProviders([]);
        });
      BX.AIGenerator.waitForPageLoad(providersPromise);
      return;
    }

    window.__aiAppDataPromise.then(function (data) {
      applyProviders(
        (data.providers || []).map(function (p) {
          return { id: p.id === "openroute" ? "openrouter" : p.id, label: p.name || p.id };
        })
      );
    });

    BX.AIGenerator.refreshGenerationProviderSelect = applyProviders;
  };

  BX.AIGenerator.initSettingsOpenRouter = function (root) {
    root = root || document;
    var agentWrap = root.querySelector("[data-ai-settings-agent]");
    var hasProviderPanels = root.querySelector("[data-ai-settings-provider-panel]");
    if (!agentWrap && !hasProviderPanels) {
      return;
    }

    if (hasProviderPanels) {
      BX.AIGenerator.initSettingsProviderPanels(root);
    }

    if (!agentWrap) {
      if (BX.AIGenerator.getCurrentAppPage() === "settings") {
        BX.AIGenerator.waitForPageLoad(Promise.resolve());
      }
      return;
    }

    var historyDaysInput = root.querySelector("[data-ai-settings-history-days]");
    var tokenLimitInput = root.querySelector("[data-ai-settings-token-limit]");
    var tokensUsedEl = root.querySelector("[data-ai-settings-tokens-used]");
    var moduleGroupsEl = root.querySelector("[data-ai-settings-module-groups]");
    var pageAccessListEl = root.querySelector("[data-ai-settings-page-access-list]");
    var agentEnabledBtn = agentWrap.querySelector("[data-ai-settings-agent-enabled]");
    var agentIntervalInput = agentWrap.querySelector("[data-ai-settings-agent-interval]");
    var batchSizeInput = agentWrap.querySelector("[data-ai-settings-batch-size]");
    var maxJobsInput = agentWrap.querySelector("[data-ai-settings-max-jobs]");
    var retryCountInput = agentWrap.querySelector("[data-ai-settings-retry-count]");
    var retryDelayInput = agentWrap.querySelector("[data-ai-settings-retry-delay]");
    var onErrorSelect = agentWrap.querySelector("[data-ai-settings-on-error]");

    function fillSettingsForm(settings) {
      settings = settings || {};
      if (historyDaysInput) {
        historyDaysInput.value = settings.openrouter_history_days || settings.ai_history_days || "90";
      }
      if (tokenLimitInput) {
        tokenLimitInput.value = settings.ai_token_limit != null ? settings.ai_token_limit : "";
      }
      if (tokensUsedEl) {
        tokensUsedEl.textContent = formatNumber(settings.ai_tokens_used || settings.openrouter_tokens_used || 0);
      }
      if (agentIntervalInput) {
        agentIntervalInput.value = settings.agent_interval || "300";
      }
      if (batchSizeInput) {
        batchSizeInput.value = settings.agent_batch_size || "20";
      }
      if (maxJobsInput) {
        maxJobsInput.value = settings.agent_max_jobs || "5";
      }
      if (retryCountInput) {
        retryCountInput.value = settings.agent_retry_count || "2";
      }
      if (retryDelayInput) {
        retryDelayInput.value = settings.agent_retry_delay || "60";
      }
      if (onErrorSelect) {
        onErrorSelect.value = settings.agent_on_error || "stop_item";
      }
      if (agentEnabledBtn) {
        var enabled =
          settings.agent_enabled === true ||
          settings.agent_enabled === "Y" ||
          settings.agent_enabled === 1 ||
          settings.agent_enabled === "1";
        if (settings.agent_enabled === undefined) {
          enabled = true;
        }
        agentEnabledBtn.classList.toggle("ui-toggle--on", enabled);
        agentEnabledBtn.setAttribute("aria-pressed", enabled ? "true" : "false");
      }
      BX.AIGenerator.renderSettingsGroupSelect(moduleGroupsEl, settings.module_access_groups || []);
      BX.AIGenerator.renderSettingsPageAccess(pageAccessListEl, settings.page_access || {});
      var accessSecurityCard = root.querySelector("[data-ai-settings-access-security]");
      var allowInternalEl = root.querySelector("[data-ai-settings-allow-internal-urls]");
      var saveAccessBtn = root.querySelector("[data-ai-settings-save-access]");
      var canManageAccess =
        settings.can_manage_module_access !== false && BX.AIGenerator.isBitrixAdmin();
      if (accessSecurityCard) {
        accessSecurityCard.hidden = !BX.AIGenerator.isBitrixAdmin();
      }
      if (allowInternalEl) {
        allowInternalEl.checked = !!settings.allow_internal_outbound_urls;
      }
      if (!canManageAccess) {
        if (moduleGroupsEl) {
          moduleGroupsEl.disabled = true;
        }
        if (pageAccessListEl) {
          pageAccessListEl.querySelectorAll("select").forEach(function (select) {
            select.disabled = true;
          });
        }
        if (saveAccessBtn) {
          saveAccessBtn.hidden = true;
        }
      } else if (saveAccessBtn) {
        saveAccessBtn.hidden = false;
      }
      window.__aiUserCanUseSeoPro = settings.can_use_seo_pro !== false;
      if (BX.AIGenerator.syncSeoProEligibility) {
        BX.AIGenerator.syncSeoProEligibility(document);
      }
    }

    function loadSettingsUi() {
      if (BX.AIGenerator.isModuleMode()) {
        BX.AIGenerator.waitForPageLoad(
          Promise.all([BX.AIGenerator.api("settings.get"), BX.AIGenerator.loadSettingsGroups()])
            .then(function (results) {
              fillSettingsForm(results[0]);
            })
            .catch(function (error) {
              BX.AIGenerator.setSettingsSaveStatus("agent", error.message || "Не удалось загрузить настройки", "error");
            })
        );
        return;
      }

      BX.AIGenerator.waitForPageLoad(
        window.__aiAppDataPromise
          .then(function (data) {
            BX.AIGenerator._settingsGroupsCache = (data.groups || []).map(function (group) {
              return { id: group.id, name: group.name || group.label };
            });
            fillSettingsForm(data.settings || {});
          })
      );
    }

    if (agentEnabledBtn) {
      agentEnabledBtn.addEventListener("click", function () {
        var enabled = agentEnabledBtn.classList.contains("ui-toggle--on");
        agentEnabledBtn.classList.toggle("ui-toggle--on", !enabled);
        agentEnabledBtn.setAttribute("aria-pressed", !enabled ? "true" : "false");
      });
    }

    var saveAgentBtn = agentWrap.querySelector("[data-ai-settings-save-agent]");
    if (saveAgentBtn) {
      saveAgentBtn.addEventListener("click", function () {
        BX.AIGenerator.setSettingsSaveStatus("agent", "", "");
        if (!BX.AIGenerator.isModuleMode()) {
          BX.AIGenerator.setSettingsSaveStatus("agent", "Настройки агента сохранены (демо)", "success");
          return;
        }
        var batchSizeValue = batchSizeInput ? parseInt(batchSizeInput.value, 10) : 20;
        if (isNaN(batchSizeValue) || batchSizeValue < 1) {
          batchSizeValue = 1;
        } else if (batchSizeValue > 100) {
          batchSizeValue = 100;
        }
        if (batchSizeInput) {
          batchSizeInput.value = String(batchSizeValue);
        }
        saveAgentBtn.disabled = true;
        BX.AIGenerator.api("settings.save", {
          agent_enabled: agentEnabledBtn && agentEnabledBtn.classList.contains("ui-toggle--on") ? "Y" : "N",
          agent_interval: agentIntervalInput ? agentIntervalInput.value : "",
          agent_batch_size: String(batchSizeValue),
          agent_max_jobs: maxJobsInput ? maxJobsInput.value : "",
          agent_retry_count: retryCountInput ? retryCountInput.value : "",
          agent_retry_delay: retryDelayInput ? retryDelayInput.value : "",
          agent_on_error: onErrorSelect ? onErrorSelect.value : "stop_item",
          openrouter_history_days: historyDaysInput ? historyDaysInput.value : "",
          ai_token_limit: tokenLimitInput ? tokenLimitInput.value : ""
        })
          .then(function () {
            BX.AIGenerator.setSettingsSaveStatus("agent", "Настройки агента сохранены", "success");
          })
          .catch(function (error) {
            BX.AIGenerator.setSettingsSaveStatus("agent", error.message, "error");
          })
          .finally(function () {
            saveAgentBtn.disabled = false;
          });
      });
    }

    var saveAccessBtn = root.querySelector("[data-ai-settings-save-access]");
    if (saveAccessBtn) {
      saveAccessBtn.addEventListener("click", function () {
        BX.AIGenerator.setSettingsSaveStatus("access", "", "");
        if (!BX.AIGenerator.isModuleMode()) {
          BX.AIGenerator.setSettingsSaveStatus("access", "Доступ сохранён (демо)", "success");
          return;
        }
        saveAccessBtn.disabled = true;
        var accessPayload = {
          module_access_groups: BX.AIGenerator.getSettingsSelectedGroupIds(moduleGroupsEl)
        };
        var allowInternalUrlsEl = root.querySelector("[data-ai-settings-allow-internal-urls]");
        if (allowInternalUrlsEl && BX.AIGenerator.isBitrixAdmin()) {
          accessPayload.allow_internal_outbound_urls = allowInternalUrlsEl.checked ? "Y" : "N";
        }
        BX.AIGenerator.api("settings.save", Object.assign(accessPayload, BX.AIGenerator.collectPageAccessPayload(root)))
          .then(function () {
            BX.AIGenerator.setSettingsSaveStatus("access", "Доступ к модулю сохранён", "success");
          })
          .catch(function (error) {
            BX.AIGenerator.setSettingsSaveStatus("access", error.message, "error");
          })
          .finally(function () {
            saveAccessBtn.disabled = false;
          });
      });
    }

    loadSettingsUi();
  };

  BX.AIGenerator.notify = function (content, type, duration) {
    if (BX.UI && BX.UI.Notification && BX.UI.Notification.Center) {
      BX.UI.Notification.Center.notify({
        content: content,
        type: type || "info",
        duration: duration || 4000
      });
      return;
    }
    if (type === "error") {
      window.alert(content);
    }
  };

  BX.AIGenerator.formatSeoRegistrationStatus = function (status) {
    var map = {
      pending_verification: "Ожидает подтверждения",
      pending_review: "На проверке",
      pending: "В обработке",
      active: "Активна",
      approved: "Одобрена",
      rejected: "Отклонена",
      completed: "Завершена"
    };
    return map[status] || status || "—";
  };

  BX.AIGenerator.initSeoBillingAccess = function (root, options) {
    options = options || {};
    root = root || document;
    var accessRoot =
      options.accessRoot ||
      root.querySelector("[data-ai-seo-pro-access-embed]") ||
      root.querySelector('[data-tab-panel="access"]');
    if (!accessRoot) {
      return { reload: function () { return Promise.resolve(null); }, stopPoll: function () {} };
    }

    var registerBlock = accessRoot.querySelector("[data-ai-seo-billing-access-register]");
    var manualCard = accessRoot.querySelector("[data-ai-seo-billing-access-manual]");
    var manualInfoEl = accessRoot.querySelector("[data-ai-seo-access-manual-info]");
    var keyInput = accessRoot.querySelector("[data-ai-seo-access-api-key]");
    var keyReplaceInput = accessRoot.querySelector("[data-ai-seo-access-api-key-replace]");
    var apiKeyPrimaryRow = accessRoot.querySelector("[data-ai-seo-access-api-key-primary-row]");
    var apiKeySavedWrap = accessRoot.querySelector("[data-ai-seo-access-api-key-saved-wrap]");
    var apiKeyInputWrap = accessRoot.querySelector("[data-ai-seo-access-api-key-input-wrap]");
    var apiKeyReplaceRow = accessRoot.querySelector("[data-ai-seo-access-api-key-replace-row]");
    var apiKeyDisplayInput = accessRoot.querySelector("[data-ai-seo-access-api-key-display]");
    var apiKeyLabel = accessRoot.querySelector("[data-ai-seo-access-api-key-label]");
    var connectModeWrap = accessRoot.querySelector(".ai-seo-access-connect-mode");
    var keyStatusEl = accessRoot.querySelector("[data-ai-seo-access-api-key-status]");
    var keyHintEl = accessRoot.querySelector("[data-ai-seo-access-api-key-hint]");
    var statusEl = accessRoot.querySelector("[data-ai-seo-access-status]");
    var registerStatusEl = accessRoot.querySelector("[data-ai-seo-access-register-status]");
    var shopNameInput = accessRoot.querySelector("[data-ai-seo-access-shop-name]");
    var shopUrlInput = accessRoot.querySelector("[data-ai-seo-access-shop-url]");
    var emailInput = accessRoot.querySelector("[data-ai-seo-access-contact-email]");
    var phoneInput = accessRoot.querySelector("[data-ai-seo-access-contact-phone]");
    var registrationCard = accessRoot.querySelector("[data-ai-seo-billing-access-registration-card]");
    var registrationStatusEl = accessRoot.querySelector("[data-ai-seo-access-registration-status]");
    var refreshStatusBtn = accessRoot.querySelector("[data-ai-seo-access-refresh-status]");
    var accessBalancesEl = accessRoot.querySelector("[data-ai-seo-access-balances]");
    var offerConsentRow = accessRoot.querySelector("[data-ai-seo-access-offer-consent-row]");
    var privacyConsentRow = accessRoot.querySelector("[data-ai-seo-access-privacy-consent-row]");
    var offerConsentInput = accessRoot.querySelector("[data-ai-seo-access-offer-consent]");
    var privacyConsentInput = accessRoot.querySelector("[data-ai-seo-access-privacy-consent]");
    var offerConsentLabel = accessRoot.querySelector("[data-ai-seo-access-offer-consent-label]");
    var privacyConsentLabel = accessRoot.querySelector("[data-ai-seo-access-privacy-consent-label]");
    var consentsContainer = accessRoot.querySelector("[data-ai-seo-access-consents]");
    var isBillingAccess = options.billingMode === true;
    var captchaWrap = accessRoot.querySelector("[data-ai-seo-access-captcha-wrap]");
    var captchaContainer = accessRoot.querySelector("[data-ai-seo-access-captcha]");
    var registerBtn = accessRoot.querySelector("[data-ai-seo-access-register]");
    var phoneRow = accessRoot.querySelector("[data-ai-seo-access-phone-row]");
    var emailRow = accessRoot.querySelector("[data-ai-seo-access-email-row]");
    var emailHintEl = accessRoot.querySelector("[data-ai-seo-access-email-hint]");
    var phoneHintEl = accessRoot.querySelector("[data-ai-seo-access-phone-hint]");
    var verifyIntroEl = accessRoot.querySelector("[data-ai-seo-access-verify-intro]");
    var verifyEmailBlock = accessRoot.querySelector("[data-ai-seo-access-verify-email-block]");
    var verifyPhoneBlock = accessRoot.querySelector("[data-ai-seo-access-verify-phone-block]");
    var verifyEmailCodeInput = accessRoot.querySelector("[data-ai-seo-access-verify-email-code]");
    var verifyPhoneCodeInput = accessRoot.querySelector("[data-ai-seo-access-verify-phone-code]");
    var resendEmailCaptchaEl = accessRoot.querySelector("[data-ai-seo-access-resend-email-captcha]");
    var resendPhoneCaptchaEl = accessRoot.querySelector("[data-ai-seo-access-resend-phone-captcha]");
    var welcomeBonusEl = accessRoot.querySelector("[data-ai-seo-access-welcome-bonus]");
    var bitrixBonusEl = accessRoot.querySelector("[data-ai-seo-access-bitrix-bonus]");
    var marketplaceCard = accessRoot.querySelector("[data-ai-seo-access-marketplace-card]");
    var marketplaceStatusEl = accessRoot.querySelector("[data-ai-seo-access-marketplace-status]");
    var marketplaceMessageEl = accessRoot.querySelector("[data-ai-seo-access-marketplace-message]");
    var moduleBindBtn = accessRoot.querySelector("[data-ai-seo-access-module-bind]");
    var multishopCard = accessRoot.querySelector("[data-ai-seo-access-multishop-card]");
    var orgLinkTokenInput = accessRoot.querySelector("[data-ai-seo-access-org-link-token]");
    var orgTokenDisplayInput = accessRoot.querySelector("[data-ai-seo-access-org-token-display]");
    var orgTokenIntroEl = accessRoot.querySelector("[data-ai-seo-access-org-token-intro]");
    var orgTokenCreateActions = accessRoot.querySelector("[data-ai-seo-access-org-token-create-actions]");
    var orgTokenExpiresEl = accessRoot.querySelector("[data-ai-seo-access-org-token-expires]");
    var addShopNameInput = accessRoot.querySelector("[data-ai-seo-access-add-shop-name]");
    var createOrgTokenBtn = accessRoot.querySelector("[data-ai-seo-access-create-org-token]");
    var addShopBtn = accessRoot.querySelector("[data-ai-seo-access-add-shop]");
    var multishopStatusEl = accessRoot.querySelector("[data-ai-seo-access-multishop-status]");
    var connectModeInputs = accessRoot.querySelectorAll('input[data-ai-seo-access-connect-mode]');
    var manualApiPanel = accessRoot.querySelector("[data-ai-seo-access-manual-api-panel]");
    var manualTokenPanel = accessRoot.querySelector("[data-ai-seo-access-manual-token-panel]");
    var manualTokenEmailRow = accessRoot.querySelector("[data-ai-seo-access-manual-token-email-row]");
    var manualTokenPhoneRow = accessRoot.querySelector("[data-ai-seo-access-manual-token-phone-row]");
    var manualTokenEmailInput = accessRoot.querySelector("[data-ai-seo-access-manual-token-email]");
    var manualTokenPhoneInput = accessRoot.querySelector("[data-ai-seo-access-manual-token-phone]");
    var manualTokenCaptchaWrap = accessRoot.querySelector("[data-ai-seo-access-manual-token-captcha-wrap]");
    var manualTokenCaptchaContainer = accessRoot.querySelector("[data-ai-seo-access-manual-token-captcha]");
    var seoProGroupsEl = accessRoot.querySelector("[data-ai-seo-access-seo-pro-groups]");
    var saveGroupsBtn = accessRoot.querySelector("[data-ai-seo-access-save-groups]");
    var groupsStatusEl = accessRoot.querySelector("[data-ai-seo-access-groups-status]");
    var seoKeyConfigured = false;
    var seoApiBaseUrl = "https://api.bot-gena.ru";
    var statusPollTimer = null;
    var accessState = {
      policy: null,
      captchaToken: "",
      captchaWidgetId: null,
      captchaClientKey: "",
      manualConnectMode: "register",
      manualTokenCaptchaToken: "",
      manualTokenCaptchaWidgetId: null,
      manualTokenCaptchaClientKey: "",
      registration: null,
      consentInputs: {},
      lastAccess: null,
      bitrixSiteSettingsUrl: ""
    };

    function getSeoApiBaseUrl() {
      return (seoApiBaseUrl || "https://api.bot-gena.ru").replace(/\/+$/, "");
    }

    function showWizardStep(step) {
      accessRoot.querySelectorAll("[data-ai-seo-access-step]").forEach(function (el) {
        var current = parseInt(el.getAttribute("data-ai-seo-access-step"), 10);
        el.hidden = current !== step;
      });
    }

    function setAccessStatus(message, type) {
      if (!statusEl) {
        return;
      }
      if (!message) {
        statusEl.hidden = true;
        statusEl.textContent = "";
        statusEl.className = "text-muted mt-md";
        return;
      }
      statusEl.hidden = false;
      statusEl.textContent = message;
      statusEl.className =
        "mt-md " + (type === "error" ? "ai-text-error" : type === "success" ? "ai-text-success" : "text-muted");
    }

    function normalizeSeoRegisterErrorMessage(message) {
      var text = String(message || "").trim();
      if (!text) {
        return "";
      }
      text = text.replace(/^SEO-сервис:\s*/i, "");
      return text;
    }

    function setRegisterStatus(message, type, allowHtml) {
      if (!registerStatusEl) {
        setAccessStatus(message, type);
        return;
      }
      if (!message) {
        registerStatusEl.hidden = true;
        registerStatusEl.textContent = "";
        registerStatusEl.className = "text-muted mt-md";
        return;
      }
      var normalized = type === "error" ? normalizeSeoRegisterErrorMessage(message) : String(message);
      registerStatusEl.hidden = false;
      if (type === "error") {
        registerStatusEl.className = "ui-alert ui-alert--danger mt-md";
      } else if (type === "success") {
        registerStatusEl.className = "ui-alert ui-alert--success mt-md";
      } else {
        registerStatusEl.className = "text-muted mt-md";
      }
      if (allowHtml) {
        registerStatusEl.innerHTML = normalized;
      } else {
        registerStatusEl.textContent = normalized;
      }
    }

    function getRegisterCaptchaToken() {
      var token = accessState.captchaToken || "";
      if (window.smartCaptcha && typeof window.smartCaptcha.getResponse === "function") {
        var fresh = window.smartCaptcha.getResponse(accessState.captchaWidgetId);
        if (fresh) {
          token = fresh;
        }
      }
      return token;
    }

    function getManualConnectMode() {
      var mode = accessState.manualConnectMode || "register";
      if (mode === "api_key" || mode === "org_token") {
        return mode;
      }
      return "register";
    }

    function setManualConnectMode(mode) {
      if (mode === "api_key" || mode === "org_token") {
        accessState.manualConnectMode = mode;
      } else {
        accessState.manualConnectMode = "register";
      }
      connectModeInputs.forEach(function (input) {
        input.checked = input.value === accessState.manualConnectMode;
      });
      syncManualConnectPanels();
    }

    function syncRegisterBlockVisibility(access) {
      if (!registerBlock) {
        return;
      }
      access = access || {};
      var isActive = BX.AIGenerator.isSeoProConfigured(access);
      var pending = access.registration_pending_verification === true;
      if (isActive) {
        registerBlock.hidden = true;
        registerBlock.style.display = "none";
        return;
      }
      if (pending || access.registration_status === "pending_verification") {
        registerBlock.hidden = false;
        registerBlock.style.display = "";
        return;
      }
      var policy = accessState.policy || {};
      var enabled = policy.enabled !== false;
      var show = getManualConnectMode() === "register" && enabled;
      registerBlock.hidden = !show;
      registerBlock.style.display = show ? "" : "none";
    }

    function syncManualConnectPanels(access) {
      access = access || {};
      var isConnected = isAccessConnected(access);
      var mode = getManualConnectMode();
      if (manualApiPanel) {
        var showApi = isConnected ? true : mode === "api_key";
        manualApiPanel.hidden = !showApi;
        manualApiPanel.style.display = showApi ? "" : "none";
      }
      if (manualTokenPanel) {
        var showToken = !isConnected && mode === "org_token";
        manualTokenPanel.hidden = !showToken;
        manualTokenPanel.style.display = showToken ? "" : "none";
      }
      syncRegisterBlockVisibility(access);
      updateAddShopButtonState();
    }

    function getManualTokenCaptchaToken() {
      var token = accessState.manualTokenCaptchaToken || "";
      if (window.smartCaptcha && typeof window.smartCaptcha.getResponse === "function") {
        var fresh = window.smartCaptcha.getResponse(accessState.manualTokenCaptchaWidgetId);
        if (fresh) {
          token = fresh;
        }
      }
      return token;
    }

    function resetManualTokenCaptcha() {
      accessState.manualTokenCaptchaToken = "";
      if (window.smartCaptcha && typeof window.smartCaptcha.reset === "function") {
        try {
          window.smartCaptcha.reset(accessState.manualTokenCaptchaWidgetId);
        } catch (e) {
          /* ignore */
        }
      }
      updateAddShopButtonState();
    }

    function mountManualTokenCaptcha(clientKey) {
      if (!manualTokenCaptchaWrap || !manualTokenCaptchaContainer || !clientKey) {
        return Promise.resolve(null);
      }
      manualTokenCaptchaWrap.hidden = false;
      if (accessState.manualTokenCaptchaClientKey === clientKey && accessState.manualTokenCaptchaWidgetId != null) {
        return Promise.resolve(accessState.manualTokenCaptchaWidgetId);
      }
      accessState.manualTokenCaptchaToken = "";
      accessState.manualTokenCaptchaClientKey = clientKey;
      accessState.manualTokenCaptchaWidgetId = null;
      return BX.AIGenerator.renderSmartCaptcha(
        manualTokenCaptchaContainer,
        clientKey,
        function (token) {
          accessState.manualTokenCaptchaToken = token || "";
          updateAddShopButtonState();
        },
        {
          onExpired: function () {
            accessState.manualTokenCaptchaToken = "";
            updateAddShopButtonState();
          }
        }
      )
        .then(function (widgetId) {
          accessState.manualTokenCaptchaWidgetId = widgetId != null ? widgetId : null;
          return accessState.manualTokenCaptchaWidgetId;
        })
        .catch(function (error) {
          setAccessStatus(error.message, "error");
          return null;
        });
    }

    function updateAddShopButtonState() {
      if (!addShopBtn) {
        return;
      }
      if (getManualConnectMode() !== "org_token") {
        addShopBtn.disabled = true;
        return;
      }
      var policy = accessState.policy || {};
      var verification = policy.verification || {};
      var emailRequired = verification.email !== false;
      var phoneRequired = verification.phone === true;
      var captchaRequired = !!(policy.captcha && policy.captcha.enabled);
      var tokenOk = orgLinkTokenInput && orgLinkTokenInput.value.trim() !== "";
      var emailOk = !emailRequired || (manualTokenEmailInput && manualTokenEmailInput.value.trim() !== "");
      var phoneOk = !phoneRequired || (manualTokenPhoneInput && manualTokenPhoneInput.value.trim() !== "");
      var captchaOk = !captchaRequired || getManualTokenCaptchaToken() !== "";
      addShopBtn.disabled = !tokenOk || !emailOk || !phoneOk || !captchaOk;
    }

    function resetRegisterCaptcha() {
      accessState.captchaToken = "";
      if (window.smartCaptcha && typeof window.smartCaptcha.reset === "function") {
        try {
          window.smartCaptcha.reset(accessState.captchaWidgetId);
        } catch (e) {
          /* ignore */
        }
      }
      updateRegisterButtonState();
    }

    function mountRegisterCaptcha(clientKey) {
      if (!captchaWrap || !captchaContainer || !clientKey) {
        return Promise.resolve(null);
      }
      captchaWrap.hidden = false;
      if (accessState.captchaClientKey === clientKey && accessState.captchaWidgetId != null) {
        return Promise.resolve(accessState.captchaWidgetId);
      }
      accessState.captchaToken = "";
      accessState.captchaClientKey = clientKey;
      accessState.captchaWidgetId = null;
      return BX.AIGenerator.renderSmartCaptcha(
        captchaContainer,
        clientKey,
        function (token) {
          accessState.captchaToken = token || "";
          updateRegisterButtonState();
        },
        {
          onExpired: function () {
            accessState.captchaToken = "";
            updateRegisterButtonState();
          }
        }
      )
        .then(function (widgetId) {
          accessState.captchaWidgetId = widgetId != null ? widgetId : null;
          return accessState.captchaWidgetId;
        })
        .catch(function (error) {
          setRegisterStatus(error.message, "error");
          return null;
        });
    }

    function renderConsentLabel(el, consent, consentKey) {
      if (!el) {
        return;
      }
      el.innerHTML = "";
      var labelText = String((consent && consent.label) || "").trim();
      if (!labelText) {
        return;
      }
      var url = consent && consent.document_url ? String(consent.document_url) : "";
      var linkPhrases = {
        terms: "Пользовательским соглашением",
        personal_data: "Политикой конфиденциальности"
      };
      var phrase = linkPhrases[consentKey] || "";
      if (url && phrase && labelText.indexOf(phrase) >= 0) {
        var parts = labelText.split(phrase);
        el.appendChild(document.createTextNode(parts[0]));
        var link = document.createElement("a");
        link.href = url;
        link.target = "_blank";
        link.rel = "noopener noreferrer";
        link.textContent = phrase;
        el.appendChild(link);
        el.appendChild(document.createTextNode(parts.slice(1).join(phrase)));
        return;
      }
      el.appendChild(document.createTextNode(labelText));
    }

    function buildConsentLabel(el, prefix, url) {
      if (!el || !url) {
        return;
      }
      el.innerHTML = "";
      el.appendChild(document.createTextNode(prefix + " "));
      var link = document.createElement("a");
      link.href = url;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = url.indexOf("offer") >= 0 || prefix.indexOf("оферт") >= 0 ? "публичную оферту" : "политику конфиденциальности";
      el.appendChild(link);
      el.appendChild(document.createTextNode(" SEO PRO"));
    }

    var consentFieldMap = {
      terms: "consent_terms_accepted",
      personal_data: "consent_personal_data_accepted",
      cross_border_transfer: "consent_cross_border_transfer_accepted",
      marketing: "consent_marketing_accepted"
    };

    function renderPolicyConsents(policy) {
      if (!consentsContainer) {
        return;
      }
      policy = policy || {};
      accessState.consentInputs = {};
      consentsContainer.innerHTML = "";
      var consents = policy.consents || {};
      var order = ["terms", "personal_data", "cross_border_transfer", "marketing"];
      if (!order.some(function (key) { return consents[key] && consents[key].label; })) {
        consents = {};
        if (policy.public_offer_url) {
          consents.terms = {
            required: true,
            label: "Я ознакомлен с Пользовательским соглашением и принимаю его условия.",
            document_url: policy.public_offer_url
          };
        }
        if (policy.privacy_policy_url) {
          consents.personal_data = {
            required: true,
            label: "Я даю согласие на обработку моих персональных данных в соответствии с Политикой конфиденциальности.",
            document_url: policy.privacy_policy_url
          };
        }
      }
      order.forEach(function (key, index) {
        var item = consents[key];
        if (!item || !item.label) {
          return;
        }
        var row = document.createElement("label");
        row.className = "ui-checkbox";
        var input = document.createElement("input");
        input.type = "checkbox";
        input.checked = false;
        input.setAttribute("data-ai-seo-access-consent", key);
        var text = document.createElement("span");
        renderConsentLabel(text, item, key);
        row.appendChild(input);
        row.appendChild(text);
        consentsContainer.appendChild(row);
        accessState.consentInputs[key] = input;
        input.addEventListener("change", updateRegisterButtonState);
      });
    }

    function getRegisterConsentsPayload() {
      var payload = {};
      var inputs = accessState.consentInputs || {};
      Object.keys(consentFieldMap).forEach(function (key) {
        if (inputs[key]) {
          payload[consentFieldMap[key]] = !!inputs[key].checked;
        }
      });
      return payload;
    }

    function requiredConsentsAccepted() {
      if (consentsContainer && accessState.consentInputs && Object.keys(accessState.consentInputs).length) {
        var policy = accessState.policy || {};
        var consents = policy.consents || {};
        return Object.keys(accessState.consentInputs).every(function (key) {
          var item = consents[key] || {};
          var required = item.required !== false;
          if (key === "marketing") {
            required = false;
          }
          return !required || accessState.consentInputs[key].checked;
        });
      }
      var offerOk = !offerConsentRow || offerConsentRow.hidden || (offerConsentInput && offerConsentInput.checked);
      var privacyOk =
        !privacyConsentRow || privacyConsentRow.hidden || (privacyConsentInput && privacyConsentInput.checked);
      return offerOk && privacyOk;
    }

    function formatRegistrationPhoneMask(value) {
      return BX.AIGenerator.formatRuMobilePhoneMask(value);
    }

    function normalizeRegistrationPhoneForApi(value) {
      return BX.AIGenerator.normalizeRuMobilePhoneForApi(value);
    }

    function isValidRegistrationPhone(value, required) {
      return BX.AIGenerator.isValidRuMobilePhone(value, required);
    }

    function bindRegistrationPhoneInput(input) {
      BX.AIGenerator.bindRuMobilePhoneInput(input, updateRegisterButtonState);
    }

    function isPolicyVerificationChannelEnabled(channel) {
      var verification = (accessState.policy || {}).verification || {};
      if (channel === "email") {
        return verification.email !== false;
      }
      if (channel === "phone") {
        return verification.phone === true;
      }
      return false;
    }

    function isRegistrationVerifyChannelPending(registration, channel) {
      if (!isPolicyVerificationChannelEnabled(channel)) {
        return false;
      }
      registration = registration || {};
      var verification = registration.verification || {};
      var status = String(verification[channel] || "").toLowerCase();
      if (status === "skipped" || status === "verified") {
        return false;
      }
      var required = verification.required || [];
      if (required.length && required.indexOf(channel) < 0) {
        return false;
      }
      return status === "pending" || status === "sent" || status === "required";
    }

    function updateRegisterButtonState() {
      if (!registerBtn) {
        return;
      }
      var policy = accessState.policy || {};
      var verification = policy.verification || {};
      var emailRequired = verification.email !== false;
      var emailOk = !emailRequired || (emailInput && emailInput.value.trim() !== "");
      var phoneOk = phoneInput && isValidRegistrationPhone(phoneInput.value, true);
      var captchaOk = !(policy.captcha && policy.captcha.enabled) || getRegisterCaptchaToken() !== "";
      registerBtn.disabled = !requiredConsentsAccepted() || !emailOk || !phoneOk || !captchaOk;
    }

    function applyPolicy(policy) {
      accessState.policy = policy || {};
      var enabled = policy.enabled !== false;

      var verification = policy.verification || {};
      if (emailRow) {
        emailRow.hidden = verification.email === false;
      }
      if (phoneRow) {
        phoneRow.hidden = false;
      }
      if (emailHintEl) {
        if (verification.email !== false) {
          emailHintEl.hidden = false;
          emailHintEl.textContent = "Код подтверждения придёт на этот email";
        } else {
          emailHintEl.hidden = true;
        }
      }
      if (phoneHintEl) {
        phoneHintEl.hidden = false;
        phoneHintEl.textContent =
          verification.phone === true
            ? "Код подтверждения придёт в SMS на этот номер"
            : "Контактный телефон для связи и выставления счетов";
      }

      if (manualTokenEmailRow) {
        manualTokenEmailRow.hidden = verification.email === false;
      }
      if (manualTokenPhoneRow) {
        manualTokenPhoneRow.hidden = verification.phone !== true;
      }

      if (consentsContainer) {
        renderPolicyConsents(policy);
      }

      if (captchaWrap && captchaContainer) {
        var captcha = policy.captcha || {};
        if (captcha.enabled && captcha.client_key) {
          mountRegisterCaptcha(captcha.client_key).then(function () {
            updateRegisterButtonState();
          });
        } else {
          captchaWrap.hidden = true;
          accessState.captchaToken = "";
          accessState.captchaWidgetId = null;
          accessState.captchaClientKey = "";
        }
      }

      if (manualTokenCaptchaWrap && manualTokenCaptchaContainer) {
        var manualCaptcha = policy.captcha || {};
        if (manualCaptcha.enabled && manualCaptcha.client_key) {
          mountManualTokenCaptcha(manualCaptcha.client_key).then(function () {
            updateAddShopButtonState();
          });
        } else {
          manualTokenCaptchaWrap.hidden = true;
          accessState.manualTokenCaptchaToken = "";
          accessState.manualTokenCaptchaWidgetId = null;
          accessState.manualTokenCaptchaClientKey = "";
        }
      }

      updateRegisterButtonState();
      updateAddShopButtonState();
      renderVerifyBlocks(accessState.registration);
    }

    function renderVerifyBlocks(registration) {
      registration = registration || accessState.registration || {};
      var emailPending = isRegistrationVerifyChannelPending(registration, "email");
      var phonePending = isRegistrationVerifyChannelPending(registration, "phone");
      setAccessFieldVisible(verifyEmailBlock, emailPending);
      setAccessFieldVisible(verifyPhoneBlock, phonePending);
      if (verifyIntroEl) {
        if (emailPending && phonePending) {
          verifyIntroEl.textContent =
            "Коды подтверждения отправлены на email и SMS. Введите коды для активации доступа.";
        } else if (emailPending) {
          verifyIntroEl.textContent = "Код подтверждения отправлен на email. Введите код для активации доступа.";
        } else if (phonePending) {
          verifyIntroEl.textContent = "Код подтверждения отправлен в SMS. Введите код для активации доступа.";
        } else {
          verifyIntroEl.textContent = "Подтвердите контактные данные для активации доступа.";
        }
      }
      if (!emailPending && !phonePending) {
        return false;
      }
      return true;
    }

    function isAccessConnected(access) {
      access = access || {};
      return access.seo_api_key_configured === true
        || access.organization_link_token_configured === true
        || BX.AIGenerator.isSeoProConfigured(access);
    }

    function setGroupsStatus(message, type) {
      if (!groupsStatusEl) {
        return;
      }
      if (!message) {
        groupsStatusEl.hidden = true;
        groupsStatusEl.textContent = "";
        groupsStatusEl.className = "ai-settings-save-status";
        return;
      }
      groupsStatusEl.hidden = false;
      groupsStatusEl.textContent = message;
      groupsStatusEl.className =
        "ai-settings-save-status " + (type === "error" ? "ai-text-error" : "ai-text-success");
    }

    function renderSeoProGroups(access) {
      access = access || {};
      if (!seoProGroupsEl) {
        return;
      }
      BX.AIGenerator.loadSettingsGroups().then(function () {
        BX.AIGenerator.renderSettingsGroupSelect(seoProGroupsEl, access.seo_pro_allowed_groups || []);
      });
    }

    function syncAccessBlocksVisibility(access) {
      access = access || {};
      var isActive = BX.AIGenerator.isSeoProConfigured(access);
      var isConnected = isAccessConnected(access);
      var pending = access.registration_pending_verification === true;
      if (manualCard) {
        manualCard.hidden = false;
      }
      if (manualInfoEl) {
        manualInfoEl.hidden = isConnected;
      }
      if (connectModeWrap) {
        connectModeWrap.hidden = isConnected;
        connectModeWrap.style.display = isConnected ? "none" : "";
      }
      syncManualConnectPanels(access);
      if (registrationCard) {
        registrationCard.hidden = isActive || (!access.registration_status && !pending);
      }
      if (isActive) {
        showWizardStep(3);
        setAccessStatus("", "");
        stopStatusPoll();
      } else if (pending || access.registration_status === "pending_verification") {
        showWizardStep(2);
        if (refreshStatusBtn) {
          refreshStatusBtn.hidden = false;
        }
      } else {
        showWizardStep(1);
      }
    }

    function formatOrgTokenExpires(value) {
      if (!value) {
        return "";
      }
      var date = new Date(value);
      if (isNaN(date.getTime())) {
        return String(value);
      }
      var dd = String(date.getDate()).padStart(2, "0");
      var mm = String(date.getMonth() + 1).padStart(2, "0");
      var yyyy = date.getFullYear();
      var hh = String(date.getHours()).padStart(2, "0");
      var min = String(date.getMinutes()).padStart(2, "0");
      return dd + "." + mm + "." + yyyy + " " + hh + ":" + min;
    }

    function renderOrganizationLinkToken(access) {
      access = access || {};
      if (!orgTokenDisplayInput) {
        return;
      }
      var hasToken = access.organization_link_token_configured === true;
      if (orgTokenIntroEl) {
        orgTokenIntroEl.hidden = hasToken;
        orgTokenIntroEl.style.display = hasToken ? "none" : "";
      }
      if (orgTokenCreateActions) {
        orgTokenCreateActions.hidden = false;
        orgTokenCreateActions.style.display = "";
      }
      if (createOrgTokenBtn) {
        createOrgTokenBtn.textContent = hasToken ? "Перевыпустить токен" : "Создать токен";
      }
      if (orgTokenExpiresEl) {
        var expiresRaw = String(access.organization_link_token_expires || "");
        var expiresFormatted = expiresRaw ? formatOrgTokenExpires(expiresRaw) : "";
        if (hasToken && expiresFormatted) {
          orgTokenExpiresEl.hidden = false;
          orgTokenExpiresEl.textContent = "Действует до: " + expiresFormatted;
        } else {
          orgTokenExpiresEl.hidden = true;
          orgTokenExpiresEl.textContent = "";
        }
      }
      if (hasToken) {
        BX.AIGenerator.setupSecretCopyField(orgTokenDisplayInput, {
          masked: String(access.organization_link_token_masked || ""),
          revealAction: "seoAccess.revealSecret",
          revealType: "organization_link_token"
        });
      } else {
        orgTokenDisplayInput.type = "password";
        orgTokenDisplayInput.readOnly = true;
        orgTokenDisplayInput.value = "";
        orgTokenDisplayInput.placeholder = "Нажмите «Создать токен»";
        var orgWrap = orgTokenDisplayInput.closest(".ai-secret-field");
        if (orgWrap) {
          delete orgWrap.dataset.secretValue;
          orgWrap.dataset.secretConfigured = "0";
          orgWrap.dataset.secretRevealAction = "";
          orgWrap.dataset.secretRevealType = "";
        }
      }
    }

    function setAccessFieldVisible(el, visible) {
      if (!el) {
        return;
      }
      el.hidden = !visible;
      el.style.display = visible ? "" : "none";
    }

    function applyKeyState(access) {
      access = access || {};
      seoKeyConfigured = BX.AIGenerator.isSeoProConfigured(access);
      var isActive = seoKeyConfigured;
      var hasSavedKey = !!access.seo_api_key_configured;
      var showSavedKey = hasSavedKey && !!access.seo_api_key_masked;

      if (!apiKeySavedWrap && !apiKeyInputWrap) {
        if (apiKeyDisplayInput && access.seo_api_key_masked) {
          BX.AIGenerator.setupSecretCopyField(apiKeyDisplayInput, {
            masked: access.seo_api_key_masked,
            revealAction: "seoAccess.revealSecret",
            revealType: "seo_api_key"
          });
        }
        if (apiKeyLabel) {
          apiKeyLabel.textContent = isActive ? "Новый API key (необязательно)" : "API key (X-Api-Key)";
        }
        if (keyInput) {
          keyInput.value = "";
          keyInput.type = "password";
          keyInput.placeholder = isActive
            ? "Введите новый ключ, чтобы заменить текущий"
            : hasSavedKey && !seoKeyConfigured
              ? "Ключ сохранён, ожидает активации"
              : "seo_...";
        }
        if (keyStatusEl) {
          keyStatusEl.hidden = !access.seo_api_key_configured;
          keyStatusEl.textContent = seoKeyConfigured ? "Подключён" : access.seo_api_key_configured ? "Ожидает активации" : "";
          keyStatusEl.classList.toggle("ai-settings-api-key-status--ok", seoKeyConfigured);
        }
        if (keyHintEl) {
          keyHintEl.hidden = !access.seo_api_key_configured || !isActive;
        }
        syncAccessBlocksVisibility(access);
        return;
      }

      if (isBillingAccess) {
        setAccessFieldVisible(apiKeySavedWrap, showSavedKey);
        setAccessFieldVisible(apiKeyInputWrap, !showSavedKey);
        setAccessFieldVisible(apiKeyReplaceRow, showSavedKey);
        if (apiKeyDisplayInput && showSavedKey) {
          BX.AIGenerator.setupSecretCopyField(apiKeyDisplayInput, {
            masked: access.seo_api_key_masked,
            revealAction: "seoAccess.revealSecret",
            revealType: "seo_api_key"
          });
        }
        if (apiKeyLabel) {
          apiKeyLabel.textContent = showSavedKey ? "Текущий API key" : "Ваш API key SEO PRO";
        }
        if (keyInput) {
          keyInput.value = "";
          keyInput.type = "password";
          keyInput.placeholder = "seo_...";
        }
        if (keyReplaceInput) {
          keyReplaceInput.value = "";
          keyReplaceInput.type = "password";
        }
        if (keyStatusEl) {
          keyStatusEl.hidden = !showSavedKey;
          keyStatusEl.textContent = seoKeyConfigured ? "Подключён" : hasSavedKey ? "Ожидает активации" : "";
          keyStatusEl.classList.toggle("ai-settings-api-key-status--ok", seoKeyConfigured);
        }
        syncAccessBlocksVisibility(access);
        return;
      }

      if (apiKeySavedWrap) {
        setAccessFieldVisible(apiKeySavedWrap, showSavedKey);
      }
      if (apiKeyInputWrap) {
        setAccessFieldVisible(apiKeyInputWrap, !showSavedKey);
      }
      if (apiKeyReplaceRow) {
        setAccessFieldVisible(apiKeyReplaceRow, showSavedKey);
      }
      if (apiKeyDisplayInput && access.seo_api_key_masked && hasSavedKey) {
        BX.AIGenerator.setupSecretCopyField(apiKeyDisplayInput, {
          masked: access.seo_api_key_masked,
          revealAction: "seoAccess.revealSecret",
          revealType: "seo_api_key"
        });
      }
      if (apiKeyLabel) {
        apiKeyLabel.textContent = showSavedKey ? "Текущий API key" : "Ваш API key SEO PRO";
      }
      if (keyInput) {
        keyInput.value = "";
        keyInput.type = "password";
        keyInput.placeholder = showSavedKey
          ? ""
          : hasSavedKey && !seoKeyConfigured
            ? "Ключ сохранён, ожидает активации"
            : "seo_...";
      }
      if (keyReplaceInput) {
        keyReplaceInput.value = "";
        keyReplaceInput.type = "password";
      }
      if (keyStatusEl) {
        keyStatusEl.hidden = !showSavedKey;
        keyStatusEl.textContent = seoKeyConfigured ? "Подключён" : hasSavedKey ? "Ожидает активации" : "";
        keyStatusEl.classList.toggle("ai-settings-api-key-status--ok", seoKeyConfigured);
      }
      if (keyHintEl) {
        keyHintEl.hidden = true;
      }
      syncAccessBlocksVisibility(access);
    }

    function renderRegistrationStatus(access) {
      access = access || {};
      var registration = access.registration || {};
      var status = access.registration_status || registration.status || "";
      if (!registrationStatusEl) {
        return;
      }
      if (!status) {
        registrationStatusEl.textContent = "—";
        return;
      }
      var parts = ["Статус: " + BX.AIGenerator.formatSeoRegistrationStatus(status)];
      if (access.registration_id || registration.registration_id) {
        parts.push("ID: " + (access.registration_id || registration.registration_id));
      }
      if (access.registration_error) {
        parts.push(access.registration_error);
      }
      if (access.bitrix_module_verification) {
        parts.push("Верификация модуля: включена");
        if (access.module_bound) {
          parts.push("модуль привязан");
        } else {
          parts.push("требуется привязка");
        }
        if (access.marketplace_status) {
          parts.push("маркетплейс: " + access.marketplace_status);
        }
      }
      registrationStatusEl.textContent = parts.join(" · ");
    }

    function setMarketplaceMessage(message, type) {
      if (!marketplaceMessageEl) {
        return;
      }
      if (!message) {
        marketplaceMessageEl.hidden = true;
        marketplaceMessageEl.textContent = "";
        marketplaceMessageEl.className = "text-muted mt-sm";
        return;
      }
      marketplaceMessageEl.hidden = false;
      marketplaceMessageEl.textContent = message;
      marketplaceMessageEl.className =
        "mt-sm " + (type === "error" ? "ai-text-error" : type === "success" ? "ai-text-success" : "text-muted");
    }

    function setMultishopStatus(message, type) {
      if (!multishopStatusEl) {
        return;
      }
      if (!message) {
        multishopStatusEl.hidden = true;
        multishopStatusEl.textContent = "";
        multishopStatusEl.className = "text-muted mt-sm";
        return;
      }
      multishopStatusEl.hidden = false;
      multishopStatusEl.textContent = message;
      multishopStatusEl.className =
        "mt-sm " + (type === "error" ? "ai-text-error" : type === "success" ? "ai-text-success" : "text-muted");
    }

    function renderMarketplaceCard(access) {
      access = access || {};
      var show =
        BX.AIGenerator.isSeoProConfigured(access) &&
        (access.bitrix_module_verification === true || access.marketplace_status);
      if (marketplaceCard) {
        marketplaceCard.hidden = !show;
      }
      if (!show || !marketplaceStatusEl) {
        return;
      }
      var parts = [];
      if (access.module_bound) {
        parts.push("Модуль привязан к SEO PRO");
      } else if (access.bitrix_module_verification) {
        parts.push("Модуль не привязан — нажмите «Привязать модуль»");
      }
      if (access.marketplace_status) {
        parts.push("Статус маркетплейса: " + access.marketplace_status);
      }
      marketplaceStatusEl.textContent = parts.length ? parts.join(". ") : "—";
      if (moduleBindBtn) {
        moduleBindBtn.hidden = !access.bitrix_module_verification || access.module_bound === true;
      }
    }

    function isPrimarySeoShop(access) {
      access = access || {};
      return access.is_secondary_shop !== true;
    }

    function renderMultishopCard(access) {
      access = access || {};
      var show = BX.AIGenerator.isSeoProConfigured(access) && isPrimarySeoShop(access);
      if (multishopCard) {
        multishopCard.hidden = !show;
      }
    }

    function renderBonuses(access) {
      access = access || {};
      var registration = access.registration || {};
      var welcome = registration.welcome_bonus || {};
      if (welcomeBonusEl) {
        if (welcome.enabled && welcome.amount) {
          welcomeBonusEl.hidden = false;
          welcomeBonusEl.textContent = "Приветственный бонус: " + welcome.amount + " ГЕН";
        } else {
          welcomeBonusEl.hidden = true;
        }
      }
      var bitrixBonus = access.bitrix_bonus || {};
      if (bitrixBonusEl) {
        if (bitrixBonus.bonus_amount || bitrixBonus.status === "granted") {
          bitrixBonusEl.hidden = false;
          bitrixBonusEl.textContent =
            "Начислено " + (bitrixBonus.bonus_amount || "") + " бонусных ГЕН за покупку модуля";
        } else {
          bitrixBonusEl.hidden = true;
        }
      }
    }

    function stopStatusPoll() {
      if (statusPollTimer) {
        clearInterval(statusPollTimer);
        statusPollTimer = null;
      }
    }

    function shouldPollStatus(status) {
      return status === "pending_verification" || status === "pending" || status === "pending_review";
    }

    function handleRegistrationPayload(registration) {
      accessState.registration = registration || {};
      renderVerifyBlocks(registration);
      renderRegistrationStatus({
        registration: registration,
        registration_status: registration.status,
        registration_id: registration.registration_id
      });
      if (registration.status === "active" || registration.status === "approved") {
        return reloadAccess();
      }
      if (renderVerifyBlocks(registration)) {
        showWizardStep(2);
      }
      return Promise.resolve(null);
    }

    function startStatusPoll() {
      stopStatusPoll();
      statusPollTimer = setInterval(function () {
        BX.AIGenerator.api("seoAccess.status")
          .then(function (data) {
            var registration = data.registration || data;
            return handleRegistrationPayload(registration).then(function () {
              if (
                !shouldPollStatus(registration.status) &&
                BX.AIGenerator.isSeoProConfigured({
                  registration_status: registration.status,
                  seo_api_key_configured: true,
                  registration_pending_verification: BX.AIGenerator.isSeoProRegistrationPending({
                    registration_status: registration.status
                  })
                })
              ) {
                if (typeof options.onConfigured === "function") {
                  options.onConfigured();
                }
                stopStatusPoll();
              }
            });
          })
          .catch(function () {});
      }, 8000);
    }

    function fillAccessForm(access) {
      access = access || {};
      accessState.lastAccess = access;
      accessState.bitrixSiteSettingsUrl = access.bitrix_site_settings_url || accessState.bitrixSiteSettingsUrl || "";
      seoApiBaseUrl = access.seo_api_base_url || "https://api.bot-gena.ru";
      applyPolicy(access.policy || {});
      applyKeyState(access);
      syncManualConnectPanels(access);
      var prefill = access.prefill || {};
      if (shopNameInput) {
        shopNameInput.value = prefill.shop_name || "";
      }
      if (shopUrlInput) {
        shopUrlInput.value = prefill.shop_url || "";
      }
      if (prefill.error && shopNameInput) {
        shopNameInput.placeholder = prefill.error;
      }
      accessState.registration = access.registration || accessState.registration;
      renderVerifyBlocks(accessState.registration);
      renderBonuses(access);
      BX.AIGenerator.renderSeoGenerationBalances(accessBalancesEl, access.wallet, {
        catalogLoaded: access.seo_pro_configured === true,
        notConfigured: !BX.AIGenerator.isSeoProConfigured(access)
      });
      renderRegistrationStatus(access);
      renderMarketplaceCard(access);
      renderMultishopCard(access);
      renderOrganizationLinkToken(access);
      renderSeoProGroups(access);
      window.__aiUserCanUseSeoPro = true;
      if (BX.AIGenerator.syncSeoProEligibility) {
        BX.AIGenerator.syncSeoProEligibility(document);
      }
      if (shouldPollStatus(access.registration_status) && access.registration_pending_verification) {
        startStatusPoll();
      } else {
        stopStatusPoll();
      }
      var accessLoadedPromise = Promise.resolve();
      if (typeof options.onAccessLoaded === "function") {
        accessLoadedPromise = Promise.resolve(options.onAccessLoaded(access)).catch(function () {});
      }
      if (BX.AIGenerator.syncSeoProStep3Workspace) {
        BX.AIGenerator.syncSeoProStep3Workspace();
      }
      return accessLoadedPromise;
    }

    function reloadAccess() {
      if (!BX.AIGenerator.isModuleMode()) {
        return fillAccessForm({}).then(function () {
          return null;
        });
      }
      return BX.AIGenerator.api("seoAccess.get")
        .then(function (access) {
          return fillAccessForm(access).then(function () {
            return access;
          });
        })
        .catch(function (error) {
          setAccessStatus(error.message || "Не удалось загрузить настройки доступа", "error");
          return null;
        });
    }

    [offerConsentInput, privacyConsentInput].forEach(function (input) {
      if (input) {
        input.addEventListener("change", updateRegisterButtonState);
      }
    });
    bindRegistrationPhoneInput(phoneInput);
    bindRegistrationPhoneInput(manualTokenPhoneInput);
    if (emailInput) {
      emailInput.addEventListener("input", updateRegisterButtonState);
    }
    [emailInput, phoneInput].forEach(function (input) {
      if (input) {
        input.addEventListener("input", updateRegisterButtonState);
      }
    });
    [manualTokenEmailInput, manualTokenPhoneInput, orgLinkTokenInput].forEach(function (input) {
      if (input) {
        input.addEventListener("input", updateAddShopButtonState);
      }
    });
    connectModeInputs.forEach(function (input) {
      input.addEventListener("change", function () {
        if (input.checked) {
          setManualConnectMode(input.value);
        }
      });
    });

    if (saveGroupsBtn) {
      saveGroupsBtn.addEventListener("click", function () {
        setGroupsStatus("", "");
        if (!BX.AIGenerator.isModuleMode()) {
          setGroupsStatus("Доступ к SEO PRO сохранён (демо)", "success");
          return;
        }
        saveGroupsBtn.disabled = true;
        BX.AIGenerator.api("seoAccess.save", {
          seo_pro_allowed_groups: BX.AIGenerator.getSettingsSelectedGroupIds(seoProGroupsEl)
        })
          .then(function (data) {
            setGroupsStatus("Доступ к SEO PRO сохранён", "success");
            fillAccessForm((data && data.access) || {});
          })
          .catch(function (error) {
            setGroupsStatus((error && error.message) || "Не удалось сохранить доступ", "error");
          })
          .finally(function () {
            saveGroupsBtn.disabled = false;
          });
      });
    }

    function getAccessApiKeyValue() {
      if (apiKeyReplaceRow && apiKeyReplaceRow.style.display !== "none" && !apiKeyReplaceRow.hidden && keyReplaceInput) {
        return keyReplaceInput.value.trim();
      }
      if (keyInput && apiKeyInputWrap && apiKeyInputWrap.style.display !== "none" && !apiKeyInputWrap.hidden) {
        return keyInput.value.trim();
      }
      return keyInput ? keyInput.value.trim() : "";
    }

    var saveBtn = accessRoot.querySelector("[data-ai-seo-access-save]");
    if (saveBtn) {
      saveBtn.addEventListener("click", function () {
        setAccessStatus("", "");
        if (!BX.AIGenerator.isModuleMode()) {
          setAccessStatus("Настройки SEO PRO сохранены (демо)", "success");
          return;
        }
        var keyValue = getAccessApiKeyValue();
        var hasSavedKeyUi = apiKeySavedWrap && apiKeySavedWrap.style.display !== "none" && !apiKeySavedWrap.hidden;
        if (!keyValue && !seoKeyConfigured && !hasSavedKeyUi && !(keyInput && keyInput.placeholder.indexOf("сохранён") >= 0)) {
          setAccessStatus(isBillingAccess ? "Введите ваш API key SEO PRO" : "Введите API key (X-Api-Key)", "error");
          return;
        }
        var payload = { seo_api_base_url: getSeoApiBaseUrl() };
        if (keyValue) {
          payload.seo_api_key = keyValue;
        }
        saveBtn.disabled = true;
        BX.AIGenerator.api("seoAccess.save", payload)
          .then(function (data) {
            setAccessStatus("Настройки SEO PRO сохранены", "success");
            fillAccessForm(data.access || {});
            document.dispatchEvent(new CustomEvent("ai:settings-changed"));
            if (typeof options.onConfigured === "function") {
              options.onConfigured();
            }
          })
          .catch(function (error) {
            setAccessStatus((error && error.message) || "Не удалось сохранить настройки", "error");
          })
          .finally(function () {
            saveBtn.disabled = false;
          });
      });
    }

    var testBtn = accessRoot.querySelector("[data-ai-seo-access-test-key]");
    if (testBtn) {
      testBtn.addEventListener("click", function () {
        setAccessStatus("", "");
        testBtn.disabled = true;
        BX.AIGenerator.api("seoAccess.testKey", {
          seo_api_base_url: getSeoApiBaseUrl(),
          seo_api_key: getAccessApiKeyValue() || "***"
        })
          .then(function () {
            setAccessStatus("SEO PRO API key действителен", "success");
          })
          .catch(function (error) {
            setAccessStatus((error && error.message) || "Ключ не прошёл проверку", "error");
          })
          .finally(function () {
            testBtn.disabled = false;
          });
      });
    }

    if (registerBtn) {
      registerBtn.addEventListener("click", function () {
        setRegisterStatus("", "");
        var policy = accessState.policy || {};
        var verification = policy.verification || {};
        var emailRequired = verification.email !== false;
        var captchaRequired = !!(policy.captcha && policy.captcha.enabled);
        var email = emailInput ? emailInput.value.trim() : "";
        var phone = phoneInput ? normalizeRegistrationPhoneForApi(phoneInput.value) : "";
        if (emailRequired && !email) {
          setRegisterStatus("Укажите email", "error");
          return;
        }
        if (!phone) {
          setRegisterStatus("Укажите телефон", "error");
          return;
        }
        if (!isValidRegistrationPhone(phoneInput ? phoneInput.value : "", true)) {
          setRegisterStatus("Укажите телефон в формате +7 (9XX) XXX-XX-XX", "error");
          return;
        }
        if (!requiredConsentsAccepted()) {
          setRegisterStatus("Отметьте обязательные согласия", "error");
          return;
        }
        var captchaToken = getRegisterCaptchaToken();
        if (captchaRequired && !captchaToken) {
          setRegisterStatus("Пройдите проверку captcha", "error");
          return;
        }
        registerBtn.disabled = true;
        var payload = {
          shop_name: shopNameInput ? shopNameInput.value.trim() : "",
          captcha_token: captchaToken
        };
        if (emailRequired) {
          payload.contact_email = email;
        }
        if (phone) {
          payload.contact_phone = phone;
        }
        if (email || phone) {
          window.__aiSeoRegistrationContacts = {
            email: email || "",
            phone: phone || ""
          };
        }
        Object.assign(payload, getRegisterConsentsPayload());
        BX.AIGenerator.api("seoAccess.register", payload)
          .then(function (data) {
            setRegisterStatus(data.message || "Коды отправлены", "success");
            if (data.registration) {
              accessState.registration = data.registration;
              renderVerifyBlocks(data.registration);
            }
            showWizardStep(2);
            return reloadAccess().then(function () {
              startStatusPoll();
            });
          })
          .catch(function (error) {
            var message = (error && error.message) || "Не удалось отправить регистрацию";
            var lower = String(message).toLowerCase();
            var isDomainError =
              lower.indexOf("домен") >= 0 ||
              lower.indexOf("shop_url") >= 0 ||
              lower.indexOf("domain") >= 0 ||
              lower.indexOf("url магазина") >= 0;
            if (isDomainError) {
              var settingsUrl = accessState.bitrixSiteSettingsUrl || "/bitrix/admin/site_admin.php";
              message =
                BX.AIGenerator.escapeHtml(normalizeSeoRegisterErrorMessage(message)) +
                ' <a href="' +
                settingsUrl +
                '" target="_blank" rel="noopener noreferrer">Открыть настройки сайтов Bitrix</a>';
              setRegisterStatus(message, "error", true);
            } else {
              setRegisterStatus(message, "error");
            }
            resetRegisterCaptcha();
            updateRegisterButtonState();
          })
          .finally(function () {
            registerBtn.disabled = false;
          });
    });
    }

    function bindVerify(btn, codeInput, action, resendBtn, resendCaptchaEl, channel) {
      if (!btn || !codeInput) {
        return;
      }
      btn.addEventListener("click", function () {
        var code = codeInput.value.trim();
        if (!code) {
          setAccessStatus("Введите код", "error");
          return;
        }
        btn.disabled = true;
        BX.AIGenerator.api(action, { code: code })
          .then(function (data) {
            setAccessStatus(data.message || "Код принят", "success");
            return reloadAccess().then(function (access) {
              if (access && (access.registration_status === "active" || access.seo_pro_configured)) {
                showWizardStep(3);
                if (typeof options.onConfigured === "function") {
                  options.onConfigured();
                }
              }
            });
          })
          .catch(function (error) {
            setAccessStatus((error && error.message) || "Неверный код", "error");
          })
          .finally(function () {
            btn.disabled = false;
          });
      });

      if (!resendBtn) {
        return;
      }
      var resendCaptchaToken = "";
      resendBtn.addEventListener("click", function () {
        var payload = {};
        if (resendCaptchaToken) {
          payload.captcha_token = resendCaptchaToken;
        }
        resendBtn.disabled = true;
        BX.AIGenerator.api(channel === "email" ? "seoAccess.resendEmail" : "seoAccess.resendPhone", payload)
          .then(function (data) {
            setAccessStatus(data.message || "Код отправлен повторно", "success");
          })
          .catch(function (error) {
            if (String(error.message || "").indexOf("captcha") >= 0 && resendCaptchaEl) {
              var captchaKey = accessState.policy && accessState.policy.captcha ? accessState.policy.captcha.client_key : "";
              resendCaptchaEl.hidden = false;
              BX.AIGenerator.renderSmartCaptcha(resendCaptchaEl, captchaKey, function (token) {
                resendCaptchaToken = token || "";
              });
            }
            setAccessStatus((error && error.message) || "Не удалось отправить код", "error");
          })
          .finally(function () {
            resendBtn.disabled = false;
          });
      });
    }

    bindVerify(
      accessRoot.querySelector("[data-ai-seo-access-verify-email]"),
      verifyEmailCodeInput,
      "seoAccess.verifyEmail",
      accessRoot.querySelector("[data-ai-seo-access-resend-email]"),
      resendEmailCaptchaEl,
      "email"
    );
    bindVerify(
      accessRoot.querySelector("[data-ai-seo-access-verify-phone]"),
      verifyPhoneCodeInput,
      "seoAccess.verifyPhone",
      accessRoot.querySelector("[data-ai-seo-access-resend-phone]"),
      resendPhoneCaptchaEl,
      "phone"
    );

    if (refreshStatusBtn) {
      refreshStatusBtn.addEventListener("click", function () {
        refreshStatusBtn.disabled = true;
        BX.AIGenerator.api("seoAccess.status")
          .then(function (data) {
            return handleRegistrationPayload(data.registration || data);
          })
          .catch(function (error) {
            setAccessStatus((error && error.message) || "Не удалось обновить статус", "error");
          })
          .finally(function () {
            refreshStatusBtn.disabled = false;
          });
      });
    }

    if (moduleBindBtn) {
      moduleBindBtn.addEventListener("click", function () {
        moduleBindBtn.disabled = true;
        setMarketplaceMessage("", "");
        BX.AIGenerator.api("seoAccess.moduleBind")
          .then(function (data) {
            setMarketplaceMessage(data.message || "Модуль привязан", "success");
            return reloadAccess();
          })
          .catch(function (error) {
            setMarketplaceMessage((error && error.message) || "Не удалось привязать модуль", "error");
          })
          .finally(function () {
            moduleBindBtn.disabled = false;
          });
      });
    }

    if (createOrgTokenBtn) {
      createOrgTokenBtn.addEventListener("click", function () {
        var orgWrap = orgTokenDisplayInput ? orgTokenDisplayInput.closest(".ai-secret-field") : null;
        var hadToken = orgWrap && orgWrap.dataset.secretConfigured === "1";
        createOrgTokenBtn.disabled = true;
        setMultishopStatus("", "");
        BX.AIGenerator.api("seoAccess.createOrganizationLinkToken")
          .then(function (data) {
            var defaultMessage = hadToken
              ? "Токен перевыпущен — скопируйте новый и передайте на второй сайт"
              : "Токен создан — скопируйте и передайте на второй сайт";
            setMultishopStatus(data.message || defaultMessage, "success");
            return reloadAccess();
          })
          .catch(function (error) {
            setMultishopStatus((error && error.message) || "Не удалось получить токен", "error");
          })
          .finally(function () {
            createOrgTokenBtn.disabled = false;
          });
      });
    }

    if (addShopBtn) {
      addShopBtn.addEventListener("click", function () {
        var token = orgLinkTokenInput ? orgLinkTokenInput.value.trim() : "";
        if (!token) {
          setAccessStatus("Укажите organization link token", "error");
          return;
        }
        var policy = accessState.policy || {};
        var verification = policy.verification || {};
        var emailRequired = verification.email !== false;
        var captchaRequired = !!(policy.captcha && policy.captcha.enabled);
        var email = manualTokenEmailInput ? manualTokenEmailInput.value.trim() : "";
        var phone = manualTokenPhoneInput ? manualTokenPhoneInput.value.trim() : "";
        if (emailRequired && !email) {
          setAccessStatus("Укажите email", "error");
          return;
        }
        if (phoneRequired && !phone) {
          setAccessStatus("Укажите телефон", "error");
          return;
        }
        var captchaToken = getManualTokenCaptchaToken();
        if (captchaRequired && !captchaToken) {
          setAccessStatus("Пройдите проверку captcha", "error");
          return;
        }
        addShopBtn.disabled = true;
        setAccessStatus("", "");
        var payload = {
          organization_link_token: token,
          shop_name: addShopNameInput ? addShopNameInput.value.trim() : "",
          captcha_token: captchaToken || undefined
        };
        if (emailRequired) {
          payload.contact_email = email;
        }
        if (phoneRequired) {
          payload.contact_phone = phone;
        }
        BX.AIGenerator.api("seoAccess.addShop", payload)
          .then(function (data) {
            setAccessStatus(data.message || "Магазин подключён к организации", "success");
            return reloadAccess().then(function (access) {
              if (access && BX.AIGenerator.isSeoProConfigured(access)) {
                if (typeof options.onConfigured === "function") {
                  options.onConfigured();
                }
                document.dispatchEvent(new CustomEvent("ai:settings-changed"));
              }
            });
          })
          .catch(function (error) {
            setAccessStatus((error && error.message) || "Не удалось подключить магазин", "error");
            resetManualTokenCaptcha();
            updateAddShopButtonState();
          })
          .finally(function () {
            addShopBtn.disabled = false;
            updateAddShopButtonState();
          });
      });
    }

    BX.AIGenerator.waitForPageLoad(reloadAccess());

    return {
      reload: reloadAccess,
      stopPoll: stopStatusPoll,
      getRegistrationContacts: function () {
        return {
          email: emailInput ? emailInput.value.trim() : "",
          phone: phoneInput ? normalizeRegistrationPhoneForApi(phoneInput.value) : ""
        };
      }
    };
  };

  BX.AIGenerator.initBulkTable = function () {
    var master = document.querySelector('[data-bulk-check-all]');
    var boxes = document.querySelectorAll(".js-bulk-row-check");
    if (!master) {
      return;
    }
    master.addEventListener("change", function () {
      boxes.forEach(function (b) {
        b.checked = master.checked;
      });
    });
  };

  BX.AIGenerator.formatChartDate = function (isoDate) {
    if (!isoDate) {
      return "";
    }
    var parts = String(isoDate).split("-");
    if (parts.length === 3) {
      return parts[2] + "." + parts[1];
    }
    return isoDate;
  };

  BX.AIGenerator.CHART_PROVIDER_COLORS = {
    openrouter: "#2066b0",
    openai: "#10a37f",
    gemini: "#4285f4",
    anthropic: "#d97757",
    deepseek: "#6366f1",
    gigachat: "#21a038",
    seo_pro: "#ffa900"
  };

  BX.AIGenerator.getChartProviderColor = function (providerId, index) {
    if (BX.AIGenerator.CHART_PROVIDER_COLORS[providerId]) {
      return BX.AIGenerator.CHART_PROVIDER_COLORS[providerId];
    }
    var palette = ["#2066b0", "#6366f1", "#10a37f", "#d97757", "#4285f4", "#ffa900", "#80868e"];
    return palette[index % palette.length];
  };

  BX.AIGenerator.normalizeDashboardChart = function (chart) {
    if (!chart) {
      return {
        days: 14,
        dates: [],
        hasCost: false,
        providers: [],
        generationTypes: [],
        points: []
      };
    }
    if (Array.isArray(chart)) {
      var dates = chart.map(function (item) {
        return item.date;
      });
      return {
        days: chart.length || 14,
        dates: dates,
        hasCost: false,
        providers: [{ id: "openrouter", label: "OpenRouter", kind: "ai" }],
        generationTypes: [],
        points: chart.map(function (item) {
          return {
            date: item.date,
            provider: "openrouter",
            generationType: "",
            products: item.requests || 0,
            tokens: item.tokens || 0,
            cost: 0
          };
        })
      };
    }
    return chart;
  };

  BX.AIGenerator.initDashboardChartFilters = function () {
    var metricToggle = document.querySelector("[data-ai-chart-metric-toggle]");
    if (!metricToggle || metricToggle._chartMetricBound) {
      return;
    }
    metricToggle._chartMetricBound = true;
    metricToggle.addEventListener("click", function (event) {
      var btn = event.target.closest("[data-ai-chart-metric]");
      if (!btn || btn.hidden) {
        return;
      }
      metricToggle.querySelectorAll("[data-ai-chart-metric]").forEach(function (item) {
        item.classList.toggle("is-active", item === btn);
      });
      BX.AIGenerator.renderUsageChart(window.__aiDashboardChartData || {});
    });
  };

  BX.AIGenerator.getDashboardHistoryFilters = function () {
    return {
      periodDays: parseInt(
        (document.querySelector("[data-ai-history-period]") || {}).value || "0",
        10
      ),
      provider: (document.querySelector("[data-ai-history-provider]") || {}).value || "",
      model: (document.querySelector("[data-ai-history-model]") || {}).value || "",
      userId: parseInt((document.querySelector("[data-ai-history-user]") || {}).value || "0", 10) || 0,
      type: (document.querySelector("[data-ai-history-type]") || {}).value || "",
      jobId: parseInt((document.querySelector("[data-ai-history-job]") || {}).value || "0", 10) || 0
    };
  };

  BX.AIGenerator.reloadDashboardChart = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return Promise.resolve();
    }
    return BX.AIGenerator.api("dashboard.get", BX.AIGenerator.getDashboardHistoryFilters())
      .then(function (dashboard) {
        window.__aiDashboardChartData = dashboard.chart || {};
        BX.AIGenerator.renderUsageChart(window.__aiDashboardChartData);
      })
      .catch(function () {});
  };

  BX.AIGenerator.getDashboardChartFilters = function () {
    var metricBtn = document.querySelector("[data-ai-chart-metric-toggle] .is-active[data-ai-chart-metric]");
    return {
      provider: "",
      generationType: "",
      metric: metricBtn ? metricBtn.getAttribute("data-ai-chart-metric") : "products"
    };
  };

  BX.AIGenerator.buildDashboardChartSeries = function (chartData, filters) {
    chartData = BX.AIGenerator.normalizeDashboardChart(chartData);
    filters = filters || BX.AIGenerator.getDashboardChartFilters();
    var dates = chartData.dates || [];
    var providers = (chartData.providers || []).filter(function (provider) {
      if (filters.metric === "costUsd" && provider.id === "gigachat") {
        return false;
      }
      if (filters.metric === "costRub" && provider.id !== "gigachat") {
        return false;
      }
      if (!filters.provider) {
        return true;
      }
      if (filters.provider === "ai") {
        return provider.kind === "ai";
      }
      if (filters.provider === "seo_pro") {
        return provider.id === "seo_pro";
      }
      return provider.id === filters.provider;
    });

    var series = providers.map(function (provider) {
      var values = dates.map(function (date) {
        var total = 0;
        (chartData.points || []).forEach(function (point) {
          if (point.date !== date || point.provider !== provider.id) {
            return;
          }
          if (filters.generationType && point.generationType !== filters.generationType) {
            return;
          }
          total += Number(point[filters.metric] || 0);
        });
        return total;
      });
      return {
        id: provider.id,
        label: provider.label,
        values: values
      };
    });

    return {
      dates: dates,
      metric: filters.metric,
      series: series
    };
  };

  BX.AIGenerator.formatChartMetricValue = function (metric, value) {
    value = Number(value || 0);
    if (metric === "gen") {
      return formatGenAmount(value) + " ГЕН";
    }
    if (metric === "costUsd") {
      return value >= 1 ? "$" + value.toFixed(2) : "$" + value.toFixed(4);
    }
    if (metric === "costRub") {
      return value.toFixed(2) + " ₽";
    }
    if (metric === "cost") {
      return formatGenAmount(value) + " ГЕН";
    }
    return formatNumber(Math.round(value));
  };

  BX.AIGenerator.getChartMetricLabel = function (metric) {
    return (
      {
        products: "Товары",
        tokens: "Токены",
        gen: "ГЕН",
        costUsd: "USD",
        costRub: "₽",
        cost: "Стоимость, ГЕН"
      }[metric] || ""
    );
  };

  BX.AIGenerator._usageChartInstance = null;
  BX.AIGenerator._dashboardChartLibsPromise = null;
  BX.AIGenerator._dashboardChartPluginsRegistered = false;

  BX.AIGenerator.loadExternalScript = function (src) {
    return new Promise(function (resolve, reject) {
      if (document.querySelector('script[src="' + src + '"]')) {
        resolve();
        return;
      }
      var script = document.createElement("script");
      script.src = src;
      script.onload = resolve;
      script.onerror = function () {
        reject(new Error("Не удалось загрузить " + src));
      };
      document.head.appendChild(script);
    });
  };

  BX.AIGenerator.getDashboardChartVendorBase = function () {
    if (BX.AIGenerator.isModuleMode()) {
      return "/bitrix/js/hardcode.aicontentgenerator/vendor/";
    }
    return "../../install/js/hardcode.aicontentgenerator/vendor/";
  };

  BX.AIGenerator.registerDashboardChartPlugins = function () {
    if (!window.Chart || BX.AIGenerator._dashboardChartPluginsRegistered) {
      return;
    }
    var zoomPlugin = window.ChartZoom || window.zoomPlugin || window["chartjs-plugin-zoom"];
    if (zoomPlugin && Chart.register) {
      Chart.register(zoomPlugin);
    }
    BX.AIGenerator._dashboardChartPluginsRegistered = true;
  };

  BX.AIGenerator.ensureDashboardChartLibs = function () {
    if (window.Chart) {
      BX.AIGenerator.registerDashboardChartPlugins();
      return Promise.resolve();
    }
    if (BX.AIGenerator._dashboardChartLibsPromise) {
      return BX.AIGenerator._dashboardChartLibsPromise;
    }
    var vendor = BX.AIGenerator.getDashboardChartVendorBase();
    BX.AIGenerator._dashboardChartLibsPromise = BX.AIGenerator.loadExternalScript(vendor + "hammer.min.js")
      .then(function () {
        return BX.AIGenerator.loadExternalScript(vendor + "chart.umd.min.js");
      })
      .then(function () {
        return BX.AIGenerator.loadExternalScript(vendor + "chartjs-plugin-zoom.min.js");
      })
      .then(function () {
        BX.AIGenerator.registerDashboardChartPlugins();
      });
    return BX.AIGenerator._dashboardChartLibsPromise;
  };

  BX.AIGenerator.destroyUsageChart = function () {
    if (BX.AIGenerator._usageChartInstance) {
      BX.AIGenerator._usageChartInstance.destroy();
      BX.AIGenerator._usageChartInstance = null;
    }
  };

  BX.AIGenerator.bindUsageChartControls = function (wrap) {
    if (!wrap || wrap._chartControlsBound) {
      return;
    }
    wrap._chartControlsBound = true;
    var resetBtn = wrap.querySelector("[data-ai-chart-reset-zoom]");
    if (resetBtn) {
      resetBtn.addEventListener("click", function () {
        if (BX.AIGenerator._usageChartInstance && BX.AIGenerator._usageChartInstance.resetZoom) {
          BX.AIGenerator._usageChartInstance.resetZoom();
          resetBtn.hidden = true;
        }
      });
    }
  };

  BX.AIGenerator.renderUsageChartWithChartJs = function (chart, filters, built, series, dates) {
    var wrap = document.querySelector("[data-ai-usage-chart]");
    if (!wrap || !window.Chart) {
      return;
    }

    BX.AIGenerator.bindUsageChartControls(wrap);
    var canvasWrap = wrap.querySelector(".ai-chart__canvas-wrap");
    var canvas = wrap.querySelector("[data-ai-chart-canvas]");
    if (!canvasWrap) {
      return;
    }

    var resetBtn = wrap.querySelector("[data-ai-chart-reset-zoom]");
    BX.AIGenerator.destroyUsageChart();

    if (!series.length || !dates.length) {
      canvasWrap.innerHTML =
        '<div class="text-muted ai-chart__empty">Нет данных для выбранных фильтров</div>';
      if (resetBtn) {
        resetBtn.hidden = true;
      }
      return;
    }

    if (!canvas) {
      canvasWrap.innerHTML =
        '<canvas data-ai-chart-canvas role="img" aria-label="График использования"></canvas>';
      canvas = wrap.querySelector("[data-ai-chart-canvas]");
    }

    var metric = filters.metric;
    var labels = dates.map(BX.AIGenerator.formatChartDate);
    var datasets = series.map(function (item, index) {
      var color = BX.AIGenerator.getChartProviderColor(item.id, index);
      return {
        label: item.label,
        data: item.values,
        borderColor: color,
        backgroundColor: color,
        pointBackgroundColor: color,
        pointBorderColor: "#fff",
        pointBorderWidth: 1,
        borderWidth: 2,
        pointRadius: 3,
        pointHoverRadius: 5,
        tension: 0.25,
        fill: false
      };
    });

    var formatValue = function (value) {
      return BX.AIGenerator.formatChartMetricValue(metric, value);
    };

    BX.AIGenerator._usageChartInstance = new Chart(canvas, {
      type: "line",
      data: {
        labels: labels,
        datasets: datasets
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
          mode: "index",
          intersect: false
        },
        plugins: {
          legend: {
            display: true,
            position: "bottom",
            labels: {
              boxWidth: 12,
              boxHeight: 3,
              usePointStyle: false,
              color: "#535c69",
              padding: 16
            }
          },
          tooltip: {
            mode: "index",
            intersect: false,
            callbacks: {
              title: function (items) {
                if (!items.length) {
                  return "";
                }
                var index = items[0].dataIndex;
                return dates[index] ? BX.AIGenerator.formatChartDate(dates[index]) : items[0].label;
              },
              label: function (context) {
                return context.dataset.label + ": " + formatValue(context.parsed.y);
              },
              footer: function (items) {
                if (!items.length || items.length < 2) {
                  return "";
                }
                var total = items.reduce(function (sum, item) {
                  return sum + Number(item.parsed.y || 0);
                }, 0);
                return "Итого: " + formatValue(total);
              }
            }
          },
          zoom: {
            pan: {
              enabled: true,
              mode: "x",
              threshold: 8
            },
            zoom: {
              wheel: {
                enabled: true,
                speed: 0.08
              },
              pinch: {
                enabled: true
              },
              drag: {
                enabled: false
              },
              mode: "x"
            },
            limits: {
              x: { min: "original", max: "original" }
            }
          }
        },
        scales: {
          x: {
            grid: {
              color: "rgba(224, 232, 234, 0.8)"
            },
            ticks: {
              color: "#80868e",
              maxRotation: 0,
              autoSkip: true,
              maxTicksLimit: 8
            }
          },
          y: {
            beginAtZero: true,
            title: {
              display: !!BX.AIGenerator.getChartMetricLabel(metric),
              text: BX.AIGenerator.getChartMetricLabel(metric),
              color: "#80868e",
              font: { size: 11 }
            },
            grid: {
              color: "rgba(224, 232, 234, 0.8)"
            },
            ticks: {
              color: "#80868e",
              callback: function (value) {
                return formatValue(value);
              }
            }
          }
        }
      }
    });

    if (resetBtn) {
      resetBtn.hidden = false;
    }
  };

  BX.AIGenerator.renderUsageChart = function (chart) {
    var wrap = document.querySelector("[data-ai-usage-chart]");
    if (!wrap) {
      return;
    }
    chart = BX.AIGenerator.normalizeDashboardChart(chart);
    window.__aiDashboardChartData = chart;
    BX.AIGenerator.initDashboardChartFilters();

    var summary = wrap.querySelector("[data-ai-chart-summary]");
    var filters = BX.AIGenerator.getDashboardChartFilters();
    var built = BX.AIGenerator.buildDashboardChartSeries(chart, filters);
    var dates = built.dates;
    var series = built.series.filter(function (item) {
      return item.values.some(function (value) {
        return value > 0;
      });
    });

    var totals = { products: 0, tokens: 0, gen: 0, costUsd: 0, costRub: 0 };
    (chart.points || []).forEach(function (point) {
      totals.products += Number(point.products || 0);
      totals.tokens += Number(point.tokens || 0);
      totals.gen += Number(point.gen || 0);
      totals.costUsd += Number(point.costUsd || 0);
      totals.costRub += Number(point.costRub || 0);
    });

    if (summary) {
      if (!chart.points || !chart.points.length) {
        summary.textContent =
          "Нет данных за выбранный период. После генерации обновите фильтры.";
      } else {
        var parts = [
          "За " + (chart.days || 14) + " дней:",
          formatNumber(totals.products) + " товаров",
          formatNumber(totals.tokens) + " токенов"
        ];
        if (totals.gen > 0) {
          parts.push(BX.AIGenerator.formatChartMetricValue("gen", totals.gen));
        }
        if (totals.costUsd > 0) {
          parts.push(BX.AIGenerator.formatChartMetricValue("costUsd", totals.costUsd));
        }
        if (totals.costRub > 0) {
          parts.push(BX.AIGenerator.formatChartMetricValue("costRub", totals.costRub));
        }
        summary.textContent = parts.join(" · ");
      }
    }

    BX.AIGenerator.ensureDashboardChartLibs()
      .then(function () {
        BX.AIGenerator.renderUsageChartWithChartJs(chart, filters, built, series, dates);
      })
      .catch(function () {
        BX.AIGenerator.destroyUsageChart();
        var canvasWrap = wrap.querySelector(".ai-chart__canvas-wrap");
        if (canvasWrap) {
          canvasWrap.innerHTML =
            '<div class="text-muted ai-chart__empty">Не удалось загрузить Chart.js. Обновите модуль до последней версии.</div>';
        }
      });
  };

  BX.AIGenerator.formatTimeSaved = function (stats) {
    stats = stats || {};
    var minutes = Number(stats.timeSavedMinutes);
    if (isFinite(minutes) && minutes > 0) {
      if (minutes < 60) {
        return minutes + " мин";
      }
      var hours = minutes / 60;
      return (hours >= 10 ? Math.round(hours) : Math.round(hours * 10) / 10) + " ч";
    }
    return formatNumber(stats.timeSavedHours || 0) + " ч";
  };

  BX.AIGenerator.initDashboard = function () {
    var hasDashboard =
      document.getElementById("ai-stat-products") || document.querySelector("[data-ai-chart-canvas]");
    if (!hasDashboard) {
      return;
    }

    function renderDashboardStats(d) {
      d = d || {};
      var stats = d.stats || {};

      setText("ai-stat-products", formatNumber(stats.productsGenerated));
      setText("ai-stat-previews", formatNumber(stats.previewsGenerated));
      setText("ai-stat-tokens", formatNumber(stats.tokensSpent));
      setText("ai-stat-time", BX.AIGenerator.formatTimeSaved(stats));
      var popular = stats.popularModel || {};
      setText("ai-stat-model-provider", popular.providerLabel || "—");
      var modelNameEl = document.getElementById("ai-stat-model-name");
      if (modelNameEl) {
        modelNameEl.textContent = popular.model || "";
        modelNameEl.hidden = !popular.model;
      }
    }

    function renderDashboardChart(chart) {
      window.__aiDashboardChartData = chart || {};
      BX.AIGenerator.initDashboardChartFilters();
      BX.AIGenerator.renderUsageChart(window.__aiDashboardChartData);
    }

    if (BX.AIGenerator.isModulePageContext()) {
      BX.AIGenerator.waitForPageLoad(
        BX.AIGenerator.api("dashboard.get")
          .then(function (dashboard) {
            renderDashboardStats(dashboard);
            renderDashboardChart(dashboard.chart || {});
          })
          .catch(function (error) {
            renderDashboardChart({});
            if (typeof BX !== "undefined" && BX.UI && BX.UI.Notification) {
              BX.UI.Notification.Center.notify({
                content: error.message || "Не удалось загрузить дашборд",
                type: "error"
              });
            }
          })
      );
    } else {
      BX.AIGenerator.waitForPageLoad(
        window.__aiAppDataPromise.then(function (data) {
          renderDashboardStats(data.dashboard);
          renderDashboardChart((data.dashboard || {}).chart || data.chart || []);
        })
      );
    }
  };

  BX.AIGenerator.isOpenRouterKeyConfigured = function (settings) {
    settings = settings || {};
    return settings.openrouter_api_key_configured === true || settings.openrouter_api_key === "***";
  };

  BX.AIGenerator.isSeoProRegistrationPending = function (settings) {
    settings = settings || {};
    if (settings.registration_pending_verification === true) {
      return true;
    }
    var status = String(
      settings.registration_status || (settings.registration && settings.registration.status) || ""
    ).toLowerCase();
    return status === "pending_verification" || status === "pending" || status === "pending_review";
  };

  BX.AIGenerator.isSeoProConfigured = function (settings) {
    settings = settings || {};
    if (BX.AIGenerator.isSeoProRegistrationPending(settings)) {
      return false;
    }
    if (settings.seo_pro_configured === true || settings.seo_pro_active === true) {
      return true;
    }
    if (settings.seo_api_key_configured === true) {
      return true;
    }
    return false;
  };

  BX.AIGenerator.loadYandexSmartCaptcha = function () {
    if (window.smartCaptcha) {
      return Promise.resolve();
    }
    if (window.__aiSmartCaptchaLoading) {
      return window.__aiSmartCaptchaLoading;
    }
    window.__aiSmartCaptchaLoading = new Promise(function (resolve, reject) {
      var script = document.createElement("script");
      script.src = "https://smartcaptcha.cloud.yandex.ru/captcha.js";
      script.defer = true;
      script.onload = function () {
        resolve();
      };
      script.onerror = function () {
        reject(new Error("Не удалось загрузить Yandex SmartCaptcha"));
      };
      document.head.appendChild(script);
    });
    return window.__aiSmartCaptchaLoading;
  };

  BX.AIGenerator.renderSmartCaptcha = function (container, clientKey, onToken, options) {
    options = options || {};
    if (!container || !clientKey) {
      return Promise.resolve(null);
    }
    container.innerHTML = "";
    return BX.AIGenerator.loadYandexSmartCaptcha().then(function () {
      if (!window.smartCaptcha || typeof window.smartCaptcha.render !== "function") {
        throw new Error("SmartCaptcha недоступна");
      }
      var widgetId = window.smartCaptcha.render(container, {
        sitekey: clientKey,
        hl: "ru",
        callback: function (token) {
          if (typeof onToken === "function") {
            onToken(token);
          }
        }
      });
      if (widgetId != null && typeof window.smartCaptcha.subscribe === "function" && typeof options.onExpired === "function") {
        try {
          window.smartCaptcha.subscribe(widgetId, "token-expired", options.onExpired);
        } catch (e) {
          /* ignore unsupported subscribe */
        }
      }
      return widgetId;
    });
  };

  BX.AIGenerator.formatPaymentProfileLabel = function (profile) {
    profile = profile || {};
    var type = profile.type || "";
    var details = profile.details || profile;
    var name =
      type === "individual"
        ? details.full_name || ""
        : details.legal_name || profile.legal_name || "";
    var label = profile.label ? String(profile.label).trim() : "";
    var typeLabel =
      type === "legal_entity" ? "ЮЛ" : type === "individual_entrepreneur" ? "ИП" : type === "individual" ? "ФЛ" : type;
    var title = name || label || "Профиль " + (profile.id || "");
    if (label && label !== name) {
      title += " · " + label;
    }
    return title + " (" + typeLabel + ")";
  };

  BX.AIGenerator.isGenerationModelValid = function () {
    if (BX.AIGenerator.isSeoProActive()) {
      return true;
    }
    var modelEl = document.querySelector("[data-ai-openrouter-model]");
    var providerId = BX.AIGenerator.getSelectedGenerationProvider();
    if (!modelEl || !modelEl.value || !providerId) {
      return false;
    }
    if (window.__aiProviderModelsLoading) {
      return false;
    }
    var wrap = document.querySelector("[data-ai-openrouter-model-wrap]");
    if (!wrap || !Array.isArray(wrap._openRouterModels)) {
      return true;
    }
    if (!wrap._openRouterModels.length) {
      return false;
    }
    return wrap._openRouterModels.some(function (model) {
      var id = model.id || model;
      return String(id) === String(modelEl.value);
    });
  };

  BX.AIGenerator.canRunGeneration = function () {
    if (window.__aiSharewareLocked) {
      return false;
    }
    if (BX.AIGenerator.isSeoProActive()) {
      return window.__aiSeoProConfigured === true && BX.AIGenerator.canUserUseSeoPro();
    }
    if (!BX.AIGenerator.canUserUseProvider()) {
      return false;
    }
    var providerId = BX.AIGenerator.getSelectedGenerationProvider();
    if (!providerId || !BX.AIGenerator.isGenerationProviderAvailable(providerId)) {
      return false;
    }
    return BX.AIGenerator.isGenerationModelValid();
  };

  BX.AIGenerator.getSettingsPageUrl = function (tab) {
    var config = window.HCAIG_CONFIG || {};
    var base = config.appBaseUrl || "/bitrix/tools/hardcode.aicontentgenerator/app.php";
    var lang = config.lang || "ru";
    var url = base + "?page=settings&lang=" + encodeURIComponent(lang);
    if (tab) {
      url += "&tab=" + encodeURIComponent(tab);
    }
    return url;
  };

  BX.AIGenerator.getSeoBillingPageUrl = function (tab) {
    var billingUrl =
      (window.__aiSeoCatalogContext && window.__aiSeoCatalogContext.billingUrl) || "";
    if (billingUrl) {
      if (!tab) {
        return billingUrl;
      }
      var sep = billingUrl.indexOf("?") >= 0 ? "&" : "?";
      return billingUrl + sep + "tab=" + encodeURIComponent(tab);
    }
    var config =
      typeof window.HCAIG_resolveConfig === "function"
        ? window.HCAIG_resolveConfig()
        : window.HCAIG_CONFIG || {};
    var base = config.appBaseUrl || "/bitrix/tools/hardcode.aicontentgenerator/app.php";
    var lang = config.lang || "ru";
    var url = base + "?page=seo_billing&lang=" + encodeURIComponent(lang);
    if (tab) {
      url += "&tab=" + encodeURIComponent(tab);
    }
    return url;
  };

  BX.AIGenerator.fillSeoProConnectionBadge = function (badge) {
    if (!badge) {
      return;
    }

    badge.classList.remove("ai-token-badge--success", "ai-token-badge--warning", "ai-token-badge--danger");
    badge.innerHTML = "";

    if (!BX.AIGenerator.canUserUseSeoPro()) {
      badge.classList.add("ai-token-badge--warning");
      badge.textContent = "SEO PRO · Без доступа";
      return;
    }

    if (window.__aiSeoProConfigured) {
      badge.classList.add("ai-token-badge--success");
      badge.textContent = "SEO PRO доступен";
      return;
    }

    if (window.__aiSeoRegistrationPending || window.__aiSeoApiKeyConfigured) {
      badge.classList.add("ai-token-badge--warning");
      badge.textContent = "SEO PRO · Ожидает верификации";
      return;
    }

    badge.classList.add("ai-token-badge--danger");
    badge.appendChild(document.createTextNode("SEO PRO не подключен"));
    if (BX.AIGenerator.canUserAccessSeoBilling()) {
      var accessEmbed = document.querySelector("[data-ai-seo-pro-access-embed]");
      if (!accessEmbed || accessEmbed.hidden) {
        badge.appendChild(document.createTextNode(" · "));
        var link = document.createElement("a");
        link.href = BX.AIGenerator.getSeoBillingPageUrl("access");
        link.className = "ai-token-badge__link";
        link.textContent = "Настройки";
        badge.appendChild(link);
      }
    }
  };

  BX.AIGenerator.syncSeoProStep3Workspace = function () {
    var panel = document.querySelector('[data-ai-step-panel="3"]');
    if (!panel) {
      return;
    }
    var embed = panel.querySelector("[data-ai-seo-pro-access-embed]");
    var workspace = panel.querySelector("[data-ai-seo-pro-workspace]");
    if (!embed && !workspace) {
      return;
    }
    var seoActive = BX.AIGenerator.isSeoProActive();
    var canUse = BX.AIGenerator.canUserUseSeoPro();
    var configured = window.__aiSeoProConfigured === true;
    var showSetup = seoActive && canUse && !configured;

    if (embed) {
      embed.hidden = !showSetup;
    }
    if (workspace) {
      workspace.hidden = showSetup;
    }
    var previewCol = panel.querySelector(".ai-layout-split__col--sticky-preview");
    if (previewCol) {
      previewCol.hidden = showSetup;
    }
    BX.AIGenerator.syncSeoProStepHint();
  };

  BX.AIGenerator.syncSeoProStatusBadge = function () {
    var badge = document.querySelector("[data-ai-seo-pro-status-badge]");
    if (!badge) {
      BX.AIGenerator.syncSeoProStepHint();
      return;
    }

    BX.AIGenerator.fillSeoProConnectionBadge(badge);
    BX.AIGenerator.syncSeoProStepHint();
  };

  BX.AIGenerator.syncSeoProStepHint = function () {
    var badge = document.querySelector("[data-ai-seo-pro-step-hint]");
    if (!badge) {
      return;
    }

        if (!BX.AIGenerator.isSeoProActive() || window.__aiSeoProConfigured || !BX.AIGenerator.canUserUseSeoPro()) {
      badge.hidden = true;
      badge.innerHTML = "";
      badge.classList.remove("ai-token-badge--success", "ai-token-badge--warning", "ai-token-badge--danger");
      return;
    }

    badge.hidden = false;
    if (!badge.classList.contains("ai-token-badge")) {
      badge.classList.add("ai-token-badge");
    }
    BX.AIGenerator.fillSeoProConnectionBadge(badge);
  };

  BX.AIGenerator.hasAvailableProviders = function () {
    return (window.__aiAvailableProviders || []).length > 0;
  };

  BX.AIGenerator.appendProviderSettingsLink = function (container, linkText, providerTab) {
    linkText = linkText || "Открыть настройки";
    if (!container) {
      return;
    }
    if (!BX.AIGenerator.canUserAccessSettings()) {
      container.appendChild(document.createTextNode(linkText));
      return;
    }
    var settingsLink = document.createElement("a");
    settingsLink.href = BX.AIGenerator.getSettingsPageUrl(providerTab || "openrouter");
    settingsLink.setAttribute("data-ai-provider-settings-link", "");
    settingsLink.className = "ai-token-badge__link";
    settingsLink.textContent = linkText;
    container.appendChild(settingsLink);
  };

  BX.AIGenerator.syncProviderHint = function () {
    var hint = document.querySelector("[data-ai-provider-key-hint]");
    if (!hint) {
      return;
    }

    if (BX.AIGenerator.isSeoProActive()) {
      hint.hidden = true;
      return;
    }

    if (BX.AIGenerator.canRunGeneration()) {
      hint.hidden = true;
      return;
    }

    hint.classList.remove("text-muted");
    if (!hint.classList.contains("ai-token-badge")) {
      hint.classList.add("ai-token-badge");
    }
    hint.classList.remove("ai-token-badge--success", "ai-token-badge--warning", "ai-token-badge--danger");
    hint.innerHTML = "";

    if (!BX.AIGenerator.hasAvailableProviders()) {
      hint.hidden = false;
      hint.classList.add("ai-token-badge--warning");
      hint.appendChild(document.createTextNode("AI-провайдер · Без доступа · "));
      BX.AIGenerator.appendProviderSettingsLink(
        hint,
        "Перейдите в настройки и подключите API ключ для нужного провайдера."
      );
      return;
    }

    if (!BX.AIGenerator.canUserUseProvider()) {
      hint.hidden = false;
      hint.classList.add("ai-token-badge--warning");
      hint.textContent = "AI-провайдер · Без доступа";
      return;
    }

    var providerId = BX.AIGenerator.getSelectedGenerationProvider();
    var providerLabel = BX.AIGenerator.getProviderLabel(providerId);
    if (!providerId || !BX.AIGenerator.isGenerationProviderAvailable(providerId)) {
      hint.hidden = false;
      hint.classList.add("ai-token-badge--danger");
      hint.appendChild(
        document.createTextNode(
          "API-ключ " + (providerLabel !== "—" ? providerLabel : "провайдера") + " не подключён."
        )
      );
      if (BX.AIGenerator.canUserAccessSettings()) {
        hint.appendChild(document.createTextNode(" "));
        BX.AIGenerator.appendProviderSettingsLink(hint, "Открыть настройки", providerId || "openrouter");
      }
      return;
    }

    // Ключ ок — ждём выбор модели (или загрузку списка). Красный баннер про ключ не показываем.
    hint.hidden = true;
  };

  BX.AIGenerator.getFirstPreviewProduct = function () {
    var picker = document.querySelector("[data-ai-product-picker]");
    if (!picker) {
      return null;
    }
    if (picker._allProductsSelected && picker._productItems && picker._productItems.length) {
      return picker._productItems[0];
    }
    var selected = BX.AIGenerator.getSelectedProducts();
    if (selected.length) {
      return selected[0];
    }
    return null;
  };

  BX.AIGenerator.clearGenerationPreview = function (options) {
    options = options || {};
    window.__aiGenerationPreview = null;
    window.__aiGenerationPreviewContent = "";
    window.__aiGenerationPreviewBefore = "";
    window.__aiGenerationPreviewHtml = false;
    window.__aiGenerationPreviewGenType = "";
    var note = document.querySelector("[data-ai-preview-product-note]");
    var out = document.getElementById("ai-result-text");
    var htmlBox = document.querySelector("[data-ai-preview-html]");
    if (note) {
      note.hidden = true;
      note.textContent = "";
    }
    if (out) {
      out.textContent = "";
    }
    if (htmlBox) {
      htmlBox.innerHTML = "";
      htmlBox.hidden = true;
    }
    var beforeHtml = document.querySelector("[data-ai-preview-before-html]");
    if (beforeHtml) {
      beforeHtml.innerHTML = "";
      beforeHtml.hidden = true;
    }
    BX.AIGenerator.setSeoProPreviewStatus("");
    if (!options.preserveQueueStatus) {
      BX.AIGenerator.setGenerationQueueStatus("");
    }
    BX.AIGenerator.setPreviewProgressVisible(false);
    BX.AIGenerator.syncPreviewViewMode();
    BX.AIGenerator.stopGenerationProgress(false);
    BX.AIGenerator.syncGenerationActionsState();
    document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
  };

  BX.AIGenerator.collectGenerationFormData = function () {
    var iblockSelect = document.querySelector("[data-ai-iblock-select]");
    var picker = document.querySelector("[data-ai-product-picker]");
    var genTypeEl = document.querySelector('[name="generation_type"]:checked');
    var modelEl = document.querySelector("[data-ai-openrouter-model]");
    var providerEl = document.querySelector("[data-ai-generation-provider]");
    var temperatureEl = document.querySelector("[data-ai-generation-temperature]");
    var maxTokensEl = document.querySelector("[data-ai-generation-max-tokens]");
    var promptEl = document.querySelector("[data-ai-prompt-autosave]");
    var overwriteEl = document.querySelector("[data-ai-overwrite-content]");
    var seoToggle = document.querySelector("[data-seo-pro-toggle]");
    var seoBriefEl = document.querySelector("[data-ai-seo-brief]");
    var seoMaxWordsEl = document.querySelector("[data-ai-seo-max-words]");

    if (!iblockSelect || !iblockSelect.value || !genTypeEl) {
      return null;
    }

    var seoMode = BX.AIGenerator.isSeoProActive();
    if (!seoMode && (!modelEl || !modelEl.value)) {
      return null;
    }

    var genType = genTypeEl.value;
    var activeRow = genTypeEl.closest(".ai-gen-type-row");
    var targetFieldEl = activeRow ? activeRow.querySelector("[data-ai-gen-type-field]") : null;
    var htmlFormatEl = activeRow ? activeRow.querySelector("[data-ai-html-format]") : null;
    var provider = providerEl && providerEl.value ? providerEl.value : "openrouter";
    var temperature = temperatureEl ? parseFloat(temperatureEl.value) : 0.7;
    var includesTextVolume = BX.AIGenerator.isTextGenerationType(genType);
    var maxTokens = includesTextVolume && maxTokensEl ? parseInt(maxTokensEl.value, 10) || 1024 : null;
    var seoMaxWords =
      includesTextVolume && seoMaxWordsEl ? parseInt(seoMaxWordsEl.value, 10) || 400 : null;

    return {
      iblockId: iblockSelect.value,
      sectionIds: BX.AIGenerator.getSelectedSectionIds(),
      productScope: BX.AIGenerator.resolveGenerationProductScope
        ? BX.AIGenerator.resolveGenerationProductScope()
        : picker && picker._allProductsSelected
          ? "all"
          : "selected",
      productIds: picker ? picker._selectedProducts.map(function (p) { return p.id; }) : [],
      generationType: genType,
      targetField: targetFieldEl ? targetFieldEl.value : "",
      overwrite: overwriteEl ? overwriteEl.checked : false,
      htmlFormat: seoMode ? true : htmlFormatEl ? htmlFormatEl.checked : false,
      provider: seoMode ? "seo_pro" : provider,
      model: seoMode ? "SEO PRO" : modelEl.value,
      temperature: seoMode ? null : temperature,
      maxTokens: seoMode ? null : maxTokens,
      prompt: promptEl ? promptEl.value : "",
      seoMode: seoMode,
      seoBrief: seoBriefEl ? seoBriefEl.value : "",
      seoMaxWords: seoMaxWords,
      seoPipeline: (function () {
        var el = document.querySelector("[data-ai-seo-pipeline]");
        return el && el.value ? el.value : "";
      })(),
      seoPipelineVersion: (function () {
        var el = document.querySelector("[data-ai-seo-pipeline-version]");
        return el && el.value ? parseInt(el.value, 10) || 0 : 0;
      })()
    };
  };

  BX.AIGenerator.applyPreviewPanel = function (root, data, options) {
    root = root || document;
    data = data || {};
    options = options || {};

    var genType = data.generationType || BX.AIGenerator.getSelectedGenerationType() || "";
    var generatedBlock =
      root.querySelector("[data-ai-preview-generated-block]") ||
      root.querySelector("[data-ai-queue-preview-generated-block]");
    var snippetBlock =
      root.querySelector("[data-ai-preview-snippet-block]") ||
      root.querySelector("[data-ai-queue-preview-snippet-block]");
    var showSnippet = BX.AIGenerator.SEO_META_GENERATION_TYPES.indexOf(genType) !== -1;
    var showGenerated = BX.AIGenerator.TEXT_GENERATION_TYPES.indexOf(genType) !== -1;

    if (generatedBlock) {
      generatedBlock.hidden = !showGenerated;
    }
    if (snippetBlock) {
      snippetBlock.hidden = !showSnippet;
    }

    var content = BX.AIGenerator.normalizeGeneratedContent(data.content || "");
    var before = data.before != null && data.before !== "" ? data.before : "—";

    window.__aiGenerationPreviewGenType = genType;
    window.__aiGenerationPreviewContent = content;
    window.__aiGenerationPreviewBefore = before;
    window.__aiGenerationPreviewHtml = !!data.htmlFormat;

    if (showSnippet) {
      BX.AIGenerator.syncSeoSnippetPreview(root, genType, content);
    }

    if (showGenerated) {
      var out = root.querySelector("[data-ai-preview-text], #ai-result-text");
      if (out) {
        out.textContent = content;
      }
    }

    BX.AIGenerator.syncPreviewViewMode(root);
    BX.AIGenerator.initPreviewViewToggle(root);

    var note =
      root.querySelector("[data-ai-preview-product-note]") ||
      root.querySelector("[data-ai-queue-preview-note]");
    if (note) {
      var productsCount = options.productsCount || 0;
      if (productsCount > 1 && data.elementName) {
        note.hidden = false;
        note.textContent =
          "Показан результат для первого товара из выборки: «" + data.elementName + "».";
      } else if (data.elementName) {
        note.hidden = false;
        note.textContent = "Товар: «" + data.elementName + "».";
      } else {
        note.hidden = true;
        note.textContent = "";
      }
    }
  };

  BX.AIGenerator.renderGenerationPreview = function (result, productsCount) {
    BX.AIGenerator.applyPreviewPanel(document, result, { productsCount: productsCount || 0 });
    BX.AIGenerator.stopGenerationProgress(true);
  };

  BX.AIGenerator.ensurePreviewResultContent = function (result) {
    result = result || {};
    if (BX.AIGenerator.normalizeGeneratedContent(result.content || "")) {
      return Promise.resolve(result);
    }
    if (!BX.AIGenerator.isModuleMode() || !result.jobId || !result.itemId) {
      return Promise.reject(
        new Error("Модель вернула пустой результат. Попробуйте ещё раз или выберите другую модель.")
      );
    }
    return BX.AIGenerator.api("queue.previewResult", {
      jobId: result.jobId,
      itemId: result.itemId
    }).then(function (data) {
      var content = BX.AIGenerator.normalizeGeneratedContent((data && data.content) || "");
      if (!content) {
        return Promise.reject(
          new Error("Модель вернула пустой результат. Попробуйте ещё раз или выберите другую модель.")
        );
      }
      return Object.assign({}, result, data, { content: content });
    });
  };

  BX.AIGenerator.formatPreviewCostLine = function (result, asHtml) {
    result = result || {};
    var isSeoPro = result.provider === "seo_pro" || BX.AIGenerator.isSeoProActive();
    var parts = [];

    if (isSeoPro) {
      var genTotal = Number(result.genCharged || 0) + Number(result.genBonus || 0);
      if (genTotal > 0) {
        parts.push(formatGenAmount(genTotal) + " ГЕН");
      } else if (Number(result.genBonus || 0) > 0) {
        parts.push("бесплатно (бонус)");
      }
    } else if (result.costUsd != null && Number(result.costUsd) > 0) {
      parts.push("$" + Number(result.costUsd).toFixed(4));
      if (result.tokens > 0) {
        parts.push("~" + formatNumber(result.tokens) + " токенов");
      }
    } else if (result.tokens > 0) {
      parts.push("~" + formatNumber(result.tokens) + " токенов");
    } else if (result.costLabel && result.costLabel !== "—") {
      parts.push(result.costLabel);
    }

    if (!parts.length) {
      return "";
    }
    if (asHtml) {
      return "Стоимость предпросмотра: <strong>" + parts.join(" · ") + "</strong>";
    }
    return "Стоимость предпросмотра: " + parts.join(" · ");
  };

  BX.AIGenerator.formatHistoryCostCell = function (row) {
    row = row || {};
    if (row.provider === "seo_pro" || String(row.model || "").indexOf("SEO PRO") >= 0) {
      return "—";
    }
    return row.costLabel || "—";
  };

  BX.AIGenerator.notifyGenerationPreviewReady = function (result) {
    result = result || {};
    var queueUrl = BX.AIGenerator.buildQueueUrl();
    var jobLabel = result.jobLabel || BX.AIGenerator.formatQueueJobLabel(result.jobId || 0);
    var lines = [
      jobLabel +
        " — предпросмотр готов. <a href=\"" +
        queueUrl +
        "\" target=\"_blank\" rel=\"noopener noreferrer\">Очередь</a>"
    ];
    var costLine = BX.AIGenerator.formatPreviewCostLine(result, true);
    if (costLine) {
      lines.push(costLine);
    }
    BX.AIGenerator.setGenerationQueueStatus(lines.join("<br>"), "success", { html: true });
  };

  BX.AIGenerator.SEO_PRO_PREVIEW_MESSAGE =
    "Генерация SEO PRO может занять до 5 минут. Дождитесь завершения — не закрывайте страницу.";

  BX.AIGenerator.SEO_PRO_LONG_RUNNING_MESSAGE =
    "Генерация выполняется дольше чем обычно, напишите в Техническую поддержку";

  BX.AIGenerator.setSeoProPreviewStatus = function (message, type) {
    var el = document.querySelector("[data-ai-seo-pro-preview-status]");
    if (!el) {
      return;
    }
    if (!message) {
      el.textContent = "";
      el.hidden = true;
      el.className = "ai-generation-form__queue-status";
      return;
    }
    el.textContent = message;
    el.hidden = false;
    if (type === "success") {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--success";
    } else if (type === "error") {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--danger";
    } else {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--info";
    }
  };

  BX.AIGenerator.pollSeoProPreview = function (initial, formData) {
    var delay = 4000;
    var maxAttempts = 150;
    var attempt = 0;

    function applyServerProgress(result) {
      if (!result || result.progress == null) {
        return;
      }
      var fill = document.querySelector(".ai-progress__fill");
      var percentEl = document.getElementById("ai-gen-percent");
      var val = Math.min(95, Math.max(20, parseInt(result.progress, 10) || 20));
      if (fill) {
        fill.style.width = val + "%";
      }
      if (percentEl) {
        percentEl.textContent = val + "%";
      }
    }

    function poll() {
      var pollPayload = Object.assign({}, formData, {
        previewKey: initial.previewKey,
        jobId: initial.jobId || formData.jobId || 0,
        itemId: initial.itemId || formData.itemId || 0
      });
      return BX.AIGenerator.api("generation.preview.poll", pollPayload).then(function (result) {
        if (!result || !result.pending) {
          return result;
        }
        applyServerProgress(result);
        attempt += 1;
        if (attempt >= maxAttempts) {
          throw new Error(BX.AIGenerator.SEO_PRO_LONG_RUNNING_MESSAGE);
        }
        return new Promise(function (resolve) {
          setTimeout(resolve, delay);
        }).then(poll);
      });
    }

    return poll();
  };

  BX.AIGenerator.buildGenerationQueueMessage = function (result, asHtml) {
    result = result || {};
    if (result.demo) {
      return "Задание добавлено в очередь (демо)";
    }
    var jobLabel = BX.AIGenerator.formatQueueJobLabel(result.jobId || 0);
    var count = result.itemsCount || 0;
    var countLabel = count + " " + BX.AIGenerator.pluralizeProducts(count);
    if (asHtml) {
      var queueUrl = BX.AIGenerator.buildQueueUrl();
      return (
        jobLabel +
        " добавлено в <a href=\"" +
        queueUrl +
        "\" target=\"_blank\" rel=\"noopener noreferrer\">очередь</a> (" +
        countLabel +
        ")"
      );
    }
    return jobLabel + " добавлено в очередь (" + countLabel + ")";
  };

  BX.AIGenerator.setGenerationQueueStatus = function (message, type, options) {
    options = options || {};
    var el = document.querySelector("[data-ai-generation-queue-status]");
    if (!el) {
      return;
    }
    if (!message) {
      el.textContent = "";
      el.innerHTML = "";
      el.hidden = true;
      el.className = "ai-generation-form__queue-status";
      return;
    }
    if (options.html) {
      el.innerHTML = message;
    } else {
      el.textContent = message;
    }
    el.hidden = false;
    if (type === "success") {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--success";
    } else if (type === "error") {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--danger";
    } else {
      el.className = "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--info";
    }
  };

  BX.AIGenerator.notifyGenerationQueued = function (result) {
    if (result && result.demo) {
      BX.AIGenerator.setGenerationQueueStatus("Генерация добавлена в очередь (демо)", "success");
      return;
    }
    BX.AIGenerator.setGenerationQueueStatus(
      BX.AIGenerator.buildGenerationQueueMessage(result, true),
      "success",
      { html: true }
    );
  };

  BX.AIGenerator.notifyGenerationStepError = function (error, seoProFriendly) {
    if (error && error.wallet) {
      BX.AIGenerator.applySeoWalletFromApi(error.wallet);
    }
    var message =
      seoProFriendly && BX.AIGenerator.isSeoProActive()
        ? BX.AIGenerator.SEO_PRO_LONG_RUNNING_MESSAGE
        : (error && error.message) || "Ошибка запроса";
    if (error && error.paymentRequired) {
      var billingUrl =
        error.billingUrl ||
        BX.AIGenerator.buildSeoBillingUrl({
          pipeline: error.pipelineCode,
          version: error.pipelineVersion,
          deficit: error.deficitGen
        });
      message =
        message +
        ' <a href="' +
        billingUrl +
        '" target="_blank" rel="noopener noreferrer">Перейти в биллинг SEO PRO</a>';
      BX.AIGenerator.setGenerationQueueStatus(message, "error", { html: true });
      return;
    }
    BX.AIGenerator.setGenerationQueueStatus(message, "error");
  };

  BX.AIGenerator.syncGenerationActionsState = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      return;
    }
    var configured = BX.AIGenerator.canRunGeneration();
    var seoActive = BX.AIGenerator.isSeoProActive();
    var estimate = window.__aiSeoLastEstimate;
    var insufficientBalance =
      seoActive &&
      estimate &&
      estimate.estimated &&
      estimate.productCount > 0 &&
      !estimate.sufficient;

    var tooltipWrap = document.querySelector("[data-ai-seo-pro-preview-tooltip-wrap]");

    document.querySelectorAll("[data-ai-generation-action]").forEach(function (btn) {
      var isPreview = btn.matches("[data-ai-generate-demo]");
      var isApply = btn.matches("[data-ai-generation-apply]");
      if (window.__aiGenerationApplyLocked) {
        if (isApply) {
          btn.disabled = true;
          return;
        }
        if (isPreview) {
          btn.disabled = true;
          btn.setAttribute(
            "title",
            "Задание уже добавлено в очередь. Измените выбор товаров, чтобы начать заново."
          );
          return;
        }
      }
      if (isPreview && seoActive) {
        if (window.__aiSeoProConfigured && BX.AIGenerator.canUserUseSeoPro()) {
          btn.disabled = !configured;
          btn.removeAttribute("title");
          if (tooltipWrap) {
            if (configured) {
              tooltipWrap.setAttribute("data-tooltip", BX.AIGenerator.SEO_PRO_PREVIEW_MESSAGE);
            } else {
              tooltipWrap.removeAttribute("data-tooltip");
              btn.setAttribute("title", BX.AIGenerator.getGenerationBlockMessage());
            }
          }
        } else {
          btn.disabled = true;
          btn.setAttribute("title", "Подключите SEO PRO: сохраните API key на вкладке «Доступ»");
          if (tooltipWrap) {
            tooltipWrap.removeAttribute("data-tooltip");
          }
        }
        return;
      }
      if (tooltipWrap && isPreview) {
        tooltipWrap.removeAttribute("data-tooltip");
      }
      if (isApply && insufficientBalance) {
        btn.disabled = true;
        btn.setAttribute(
          "title",
          "Недостаточно ГЕН. Пополните баланс или уменьшите количество товаров на шаге 1."
        );
        return;
      }
      btn.disabled = !configured;
      if (!configured) {
        btn.setAttribute("title", BX.AIGenerator.getGenerationBlockMessage());
      } else {
        btn.removeAttribute("title");
      }
    });
    BX.AIGenerator.syncProviderHint();
  };

  BX.AIGenerator.refreshProviderKeyState = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      window.__aiOpenRouterKeyConfigured = true;
      window.__aiUserCanUseProvider = true;
      window.__aiUserCanUseSeoPro = true;
      window.__aiUserCanAccessSettings = true;
      BX.AIGenerator.syncSeoProStatusBadge();
      BX.AIGenerator.syncGenerationActionsState();
      return Promise.resolve(true);
    }
    return BX.AIGenerator.api("generation.status")
      .then(function (status) {
        BX.AIGenerator.applyGenerationStatus(status);
        BX.AIGenerator.syncSeoProStatusBadge();
        if (BX.AIGenerator.syncSeoProEligibility) {
          BX.AIGenerator.syncSeoProEligibility(document);
        }
        BX.AIGenerator.syncGenerationActionsState();
        return window.__aiOpenRouterKeyConfigured;
      })
      .catch(function () {
        BX.AIGenerator.applyGenerationStatus({});
        BX.AIGenerator.syncSeoProStatusBadge();
        BX.AIGenerator.syncGenerationActionsState();
        return false;
      });
  };

  BX.AIGenerator.initGenerationActions = function () {
    document.querySelectorAll("[data-ai-generation-action]").forEach(function (btn) {
      btn.addEventListener(
        "click",
        function (event) {
          if (BX.AIGenerator.isModuleMode() && !BX.AIGenerator.canRunGeneration()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (btn.matches("[data-ai-generation-apply]")) {
              BX.AIGenerator.setGenerationQueueStatus(BX.AIGenerator.getGenerationBlockMessage(), "error");
            }
          }
        },
        true
      );
    });

    window.__aiAppDataPromise.then(function (data) {
      BX.AIGenerator.applyGenerationStatus(data.settings || {});
      BX.AIGenerator.syncSeoProStatusBadge();
      if (BX.AIGenerator.syncSeoProEligibility) {
        BX.AIGenerator.syncSeoProEligibility(document);
      }
      BX.AIGenerator.syncGenerationActionsState();
    });

    if (BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.refreshProviderKeyState();
    }

    document.addEventListener("ai:settings-changed", function () {
      BX.AIGenerator.refreshProviderKeyState();
    });

    document.addEventListener("ai:seo-mode-changed", function () {
      BX.AIGenerator.syncSeoProStepHint();
      BX.AIGenerator.syncGenerationActionsState();
    });

    document.addEventListener("ai:products-changed", function () {
      BX.AIGenerator.clearGenerationApplyLock();
      BX.AIGenerator.clearGenerationPreview();
    });
  };

  BX.AIGenerator.initGenerationWorkflow = function () {
    var previewBtn = document.querySelector("[data-ai-generate-demo]");
    var applyBtn = document.querySelector("[data-ai-generation-apply]");

    if (previewBtn) {
      previewBtn.addEventListener("click", function () {
        if (window.__aiGenerationApplyLocked) {
          return;
        }
        if (BX.AIGenerator.isModuleMode()) {
          var formData = BX.AIGenerator.collectGenerationFormData();
          if (!formData) {
            BX.UI.Notification.Center.notify({
              content: BX.AIGenerator.isSeoProActive()
                ? "Заполните инфоблок и параметры SEO PRO"
                : "Заполните инфоблок, тип генерации, провайдер и модель",
              type: "error"
            });
            return;
          }
          var product = BX.AIGenerator.getFirstPreviewProduct();
          if (!product || !product.id) {
            BX.UI.Notification.Center.notify({
              content: "Выберите хотя бы один товар для предпросмотра",
              type: "error"
            });
            return;
          }
          if (BX.AIGenerator.isSeoProActive()) {
            if (!window.__aiSeoProConfigured) {
              BX.UI.Notification.Center.notify({
                content: "Подключите SEO PRO: сохраните API key на вкладке «Доступ»",
                type: "error"
              });
              return;
            }
          } else if (!BX.AIGenerator.canRunGeneration()) {
            return;
          }
          var productsCount = BX.AIGenerator.getTargetProductsCount().count || 0;
          var previewPayload = Object.assign({}, formData, { elementId: product.id });
          previewBtn.disabled = true;
          BX.AIGenerator.setGenerationQueueStatus("");
          if (BX.AIGenerator.isSeoProActive()) {
            BX.AIGenerator.setSeoProPreviewStatus(BX.AIGenerator.SEO_PRO_PREVIEW_MESSAGE, "info");
          }
          BX.AIGenerator.startGenerationProgress();
          BX.AIGenerator.api("generation.preview", previewPayload)
            .then(function (result) {
              if (result && result.pending && result.previewKey && BX.AIGenerator.isSeoProActive()) {
                return BX.AIGenerator.pollSeoProPreview(result, previewPayload);
              }
              return result;
            })
            .then(function (result) {
              return BX.AIGenerator.ensurePreviewResultContent(result);
            })
            .then(function (result) {
              window.__aiGenerationPreview = {
                jobId: result.jobId,
                itemId: result.itemId,
                elementId: result.elementId,
                iblockId: result.iblockId,
                targetField: result.targetField,
                content: result.content,
                overwrite: result.overwrite,
                htmlFormat: result.htmlFormat,
                generationType: result.generationType,
                elementName: result.elementName,
                model: formData.model,
                provider: result.provider || formData.provider,
                tokens: result.tokens || 0,
                genCharged: result.genCharged || 0,
                genBonus: result.genBonus || 0
              };
              BX.AIGenerator.renderGenerationPreview(result, productsCount);
              BX.AIGenerator.setSeoProPreviewStatus("");
              BX.AIGenerator.syncGenerationActionsState();
              document.dispatchEvent(new CustomEvent("ai:cost-estimate"));
              BX.AIGenerator.notifyGenerationPreviewReady(result);
            })
            .catch(function (error) {
              BX.AIGenerator.stopGenerationProgress(false);
              BX.AIGenerator.setSeoProPreviewStatus("");
              BX.AIGenerator.clearGenerationPreview();
              BX.AIGenerator.notifyGenerationStepError(error, true);
            })
            .finally(function () {
              BX.AIGenerator.syncGenerationActionsState();
            });
          return;
        }

        previewBtn.disabled = true;
        var overwrite = document.querySelector("[data-ai-overwrite-content]");
        var overwriteEnabled = overwrite ? overwrite.checked : false;
        BX.UI.Notification.Center.notify({
          content: overwriteEnabled
            ? "Запрос отправлен: существующий контент будет перезаписан (демо)"
            : "Запрос отправлен: будут заполнены только пустые поля (демо)",
          type: "info"
        });
        var out = document.getElementById("ai-result-text");
        var title = document.getElementById("ai-seo-title");
        var desc = document.getElementById("ai-seo-desc");
        if (out) {
          out.textContent = "";
        }
        BX.AIGenerator.setPreviewProgressVisible(true);
        BX.AIGenerator.runProgressDemo(".ai-progress__fill", null, {
          target: 100,
          duration: 1600,
          onDone: function () {
            BX.AIGenerator.setPreviewProgressVisible(false);
            var text =
              "Смартфон Galaxy A55 сочетает защиту IP67, плавный AMOLED-дисплей 120 Гц и сбалансированную автономность. Камера 50 Мп с OIS позволяет снимать днём и ночью, а чипсет обеспечивает комфорт в играх и многозадачности.";
            if (out) {
              out.textContent = text;
            }
            if (title) {
              title.textContent = "Galaxy A55 128GB — официальная гарантия, доставка за 1 день";
            }
            if (desc) {
              desc.textContent =
                "Купите Galaxy A55: AMOLED 120 Гц, защита IP67, камера 50 Мп, NFC, 5G. Выгодная цена, рассрочка 0%, самовывоз и курьер.";
            }
            window.__aiGenerationPreviewContent = text;
            window.__aiGenerationPreviewHtml = false;
            BX.AIGenerator.syncPreviewViewMode();
            previewBtn.disabled = false;
            BX.UI.Notification.Center.notify({ content: "Генерация завершена", type: "success" });
          }
        });
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener("click", function () {
        if (!BX.AIGenerator.isModuleMode()) {
          BX.AIGenerator.lockGenerationApply();
          BX.AIGenerator.notifyGenerationQueued({ demo: true });
          return;
        }
        if (!BX.AIGenerator.canRunGeneration()) {
          return;
        }
        var formData = BX.AIGenerator.collectGenerationFormData();
        if (!formData) {
          BX.AIGenerator.setGenerationQueueStatus(
            BX.AIGenerator.isSeoProActive()
              ? "Заполните инфоблок и параметры SEO PRO"
              : "Заполните инфоблок, тип генерации и модель OpenRouter",
            "error"
          );
          return;
        }
        if (!BX.AIGenerator.hasSelectedProducts()) {
          BX.AIGenerator.setGenerationQueueStatus("Выберите товары для генерации", "error");
          return;
        }
        BX.AIGenerator.lockGenerationApply();
        BX.AIGenerator.setGenerationQueueStatus("Добавляем задание в очередь…", "info");
        var productInfo = BX.AIGenerator.getTargetProductsCount
          ? BX.AIGenerator.getTargetProductsCount()
          : { count: 0 };
        var createPayload = Object.assign({}, formData, {
          productCount: productInfo.count || 0
        });
        var previewState = window.__aiGenerationPreview;
        if (
          previewState &&
          previewState.jobId &&
          previewState.itemId &&
          previewState.elementId
        ) {
          createPayload.previewJobId = previewState.jobId;
          createPayload.previewItemId = previewState.itemId;
          createPayload.previewElementId = previewState.elementId;
        }
        BX.AIGenerator.api("generation.create", createPayload)
          .then(function (result) {
            BX.AIGenerator.notifyGenerationQueued(result);
            BX.AIGenerator.clearGenerationPreview({ preserveQueueStatus: true });
            BX.AIGenerator.refreshSharewareUi();
          })
          .catch(function (error) {
            BX.AIGenerator.clearGenerationApplyLock();
            BX.AIGenerator.notifyGenerationStepError(error, false);
          })
          .finally(function () {
            BX.AIGenerator.syncGenerationActionsState();
          });
      });
    }
  };

  BX.AIGenerator.initSeoBilling = function (root) {
    root = root || document;
    var billingRoot = root.querySelector("[data-ai-seo-billing-root]");
    if (!billingRoot || !BX.AIGenerator.isModuleMode()) {
      return;
    }

    var notConfiguredEl = billingRoot.querySelector("[data-ai-seo-billing-not-configured]");
    var contentEl = billingRoot.querySelector("[data-ai-seo-billing-content]");
    var walletAsideEl = billingRoot.querySelector("[data-ai-seo-billing-wallet-aside]");
    var billingTabRootEl = billingRoot.querySelector(".ai-seo-billing-tab-root");
    var billingCalculatorEl = billingRoot.querySelector("[data-ai-seo-billing-calculator]");
    var billingLoadingEl = billingRoot.querySelector("[data-ai-seo-billing-loading]");
    var balancesEl = billingRoot.querySelector("[data-ai-seo-billing-balances]");
    var billingConfigured = false;
    var orderFormEl = billingRoot.querySelector("[data-ai-seo-billing-order-form]");
    var orderFormFieldsEl = billingRoot.querySelector("[data-ai-seo-billing-order-form-fields]");
    var orderCreatedEl = billingRoot.querySelector("[data-ai-seo-billing-order-created]");
    var orderCardTitleEl = billingRoot.querySelector("[data-ai-seo-billing-order-card-title]");
    var orderCardEl = billingRoot.querySelector("[data-ai-seo-billing-order-card]");
    var createOrderBtn = billingRoot.querySelector("[data-ai-seo-billing-create-order]");
    var orderStatusEl = billingRoot.querySelector("[data-ai-seo-billing-order-status]");
    var orderFormStatusEl = billingRoot.querySelector("[data-ai-seo-billing-order-form-status]");
    var profilesListEl = billingRoot.querySelector("[data-ai-seo-billing-profiles-list]");
    var profilesListWrapEl = billingRoot.querySelector("[data-ai-seo-billing-profiles-list-wrap]");
    var profilesStatusEl = billingRoot.querySelector("[data-ai-seo-billing-profiles-status]");
    var profileFormWrapEl = billingRoot.querySelector("[data-ai-seo-billing-profile-form-wrap]");
    var createProfileBtn = billingRoot.querySelector("[data-ai-seo-billing-profile-create]");
    var profileFormEl = billingRoot.querySelector("[data-ai-seo-billing-profile-form]");
    var profileFormTitleEl = billingRoot.querySelector("[data-ai-seo-billing-profile-form-title]");
    var orderProfileSelect = billingRoot.querySelector("[data-ai-seo-billing-order-profile]");
    var noProfilesNoticeEl = billingRoot.querySelector("[data-ai-seo-billing-no-profiles-notice]");
    var closeProfileBtn = billingRoot.querySelector("[data-ai-seo-billing-profile-close]");
    var ordersTbody = billingRoot.querySelector("[data-ai-seo-billing-orders-tbody]");
    var ordersEmptyEl = billingRoot.querySelector("[data-ai-seo-billing-orders-empty]");
    var qrPreviewEl = billingRoot.querySelector("[data-ai-seo-billing-qr-preview]");
    var tariffsGridEl = billingRoot.querySelector("[data-ai-seo-billing-tariffs-grid]");
    var tariffsEmptyEl = billingRoot.querySelector("[data-ai-seo-billing-tariffs-empty]");
    var minimumDepositHintEl = billingRoot.querySelector("[data-ai-seo-billing-minimum-deposit-hint]");
    var saveProfileRow = billingRoot.querySelector("[data-ai-seo-billing-save-profile-row]");
    var savePaymentProfileInput = billingRoot.querySelector("[data-ai-seo-billing-save-payment-profile]");
    var orderLimitsHintEl = billingRoot.querySelector("[data-ai-seo-billing-order-limits-hint]");
    var amountInputEl = billingRoot.querySelector("[data-ai-seo-billing-amount]");
    var amountChipsEl = billingRoot.querySelector("[data-ai-seo-billing-amount-chips]");
    var tariffResultEl = billingRoot.querySelector("[data-ai-seo-billing-tariff-result]");
    var summaryEl = billingRoot.querySelector("[data-ai-seo-billing-order-summary]");
    var belowMinWarningEl = billingRoot.querySelector("[data-ai-seo-billing-below-min-warning]");
    var payerInfoEl = billingRoot.querySelector("[data-ai-seo-billing-payer-info]");
    var limitsBodyEl = billingRoot.querySelector("[data-ai-seo-billing-limits-body]");
    var tariffsToggleBtn = billingRoot.querySelector("[data-ai-seo-billing-tariffs-toggle]");
    var tariffsCollapsedEl = billingRoot.querySelector("[data-ai-seo-billing-tariffs-collapsed]");
    var walletTotalEl = billingRoot.querySelector("[data-ai-seo-billing-wallet-total]");
    var historyLinkEl = billingRoot.querySelector("[data-ai-seo-billing-history-link]");
    var payMethodsFooterEl = billingRoot.querySelector("[data-ai-seo-billing-pay-methods-footer]");
    var profileDefaultStarEl = billingRoot.querySelector("[data-ai-seo-billing-profile-default-star]");
    var onlinePaymentEl = billingRoot.querySelector("[data-ai-seo-billing-online-payment]");
    var docflowProfileSelect = billingRoot.querySelector("[data-ai-seo-billing-docflow-profile]");
    var docflowStatusEl = billingRoot.querySelector("[data-ai-seo-billing-docflow-status]");
    var docflowExpectationsWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-expectations]");
    var docflowExpectationsList = billingRoot.querySelector("[data-ai-seo-billing-docflow-expectations-list]");
    var docflowOrdersWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-orders-wrap]");
    var docflowOrdersTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-orders-tbody]");
    var docflowPeriodWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-period-wrap]");
    var docflowPeriodTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-period-tbody]");
    var docflowReturnsWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-returns-wrap]");
    var docflowReturnsTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-returns-tbody]");
    var docflowAdvanceWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-advance-wrap]");
    var docflowAdvanceTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-advance-tbody]");
    var docflowCorrectiveWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-corrective-wrap]");
    var docflowCorrectiveTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-corrective-tbody]");
    var docflowPaymentsWrap = billingRoot.querySelector("[data-ai-seo-billing-docflow-payments-wrap]");
    var docflowPaymentsTbody = billingRoot.querySelector("[data-ai-seo-billing-docflow-payments-tbody]");
    var docflowPaymentsPagination = billingRoot.querySelector("[data-ai-seo-billing-docflow-payments-pagination]");
    var docflowFromInput = billingRoot.querySelector("[data-ai-seo-billing-docflow-from]");
    var docflowToInput = billingRoot.querySelector("[data-ai-seo-billing-docflow-to]");
    var state = {
      catalog: null,
      catalogMeta: null,
      wallet: null,
      tariffs: [],
      offers: [],
      paymentProfiles: [],
      minimumDeposit: null,
      profileFormVisible: false,
      lastCreatedOrderId: null,
      orderPollTimer: null,
      docflowPollTimer: null,
      docflowOrdersIndex: null,
      docflowPaymentsPage: 1,
      docflowPaymentsPageSize: 25,
      docflowPaymentsAll: [],
      registrationContacts: { email: "", phone: "" }
    };
    var accessStateSnapshot = {};
    var seoAccessControls = null;

    function syncRegistrationContactsFromAccess(access) {
      access = access || {};
      var contacts = access.registration_contacts || {};
      var registration = access.registration || {};
      state.registrationContacts = {
        email: contacts.contact_email || registration.contact_email || "",
        phone: contacts.contact_phone || registration.contact_phone || ""
      };
      var cached = window.__aiSeoRegistrationContacts || {};
      if (!state.registrationContacts.email && cached.email) {
        state.registrationContacts.email = cached.email;
      }
      if (!state.registrationContacts.phone && cached.phone) {
        state.registrationContacts.phone = cached.phone;
      }
      if (seoAccessControls && typeof seoAccessControls.getRegistrationContacts === "function") {
        var live = seoAccessControls.getRegistrationContacts();
        if (live.email) {
          state.registrationContacts.email = live.email;
        }
        if (live.phone) {
          state.registrationContacts.phone = live.phone;
        }
      }
    }

    function applyRegistrationContactPrefill() {
      if (!profileFormEl) {
        return;
      }
      syncRegistrationContactsFromAccess(accessStateSnapshot || {});
      var defaults = state.registrationContacts || {};
      if (!defaults.email && !defaults.phone) {
        return;
      }
      profileFormEl
        .querySelectorAll('[data-ai-seo-billing-profile-field="contact_email"], [data-ai-seo-billing-profile-field="email"]')
        .forEach(function (input) {
          if (!String(input.value || "").trim() && defaults.email) {
            input.value = defaults.email;
          }
        });
      var phoneField = profileFormEl.querySelector('[data-ai-seo-billing-profile-field="phone"]');
      if (phoneField && !String(phoneField.value || "").trim() && defaults.phone) {
        phoneField.value = BX.AIGenerator.formatRuMobilePhoneMask(defaults.phone);
      }
    }

    function setBillingLoading(loading) {
      if (billingLoadingEl) {
        billingLoadingEl.hidden = !loading;
        billingLoadingEl.setAttribute("aria-busy", loading ? "true" : "false");
      }
      if (contentEl) {
        contentEl.classList.toggle("ai-seo-billing-content--loading", !!loading);
      }
    }

    function setWalletAsideVisible(visible) {
      if (billingTabRootEl) {
        billingTabRootEl.classList.toggle("ai-seo-billing-tab-root--with-wallet", !!visible);
      }
      setVisible(walletAsideEl, visible);
      if (visible) {
        syncBillingTabAside(getActiveBillingTabId());
      }
    }

    function getActiveBillingTabId() {
      if (!billingTabRootEl) {
        return "billing";
      }
      var active = billingTabRootEl.querySelector(".ui-tabs__tab--active[data-tab]");
      return active ? active.getAttribute("data-tab") || "billing" : "billing";
    }

    function syncBillingTabAside(tabId) {
      if (billingCalculatorEl && billingConfigured) {
        billingCalculatorEl.hidden = false;
      }
    }

    function clearOrderTierForAutoPick() {
      var tierEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-tier]") : null;
      if (tierEl) {
        tierEl.value = "";
      }
    }

    function findTariffForQuantity(quantity, tierValue) {
      quantity = parseInt(quantity, 10) || 0;
      if (!quantity || !state.tariffs.length) {
        return null;
      }
      if (tierValue) {
        return (
          state.tariffs.find(function (tariff) {
            return (tariff.tier || tariff.code || "") === tierValue;
          }) || null
        );
      }
      var sorted = state.tariffs.slice().sort(function (a, b) {
        return getTariffMinOrderRub(b) - getTariffMinOrderRub(a);
      });
      for (var i = 0; i < sorted.length; i++) {
        var tariff = sorted[i];
        var totalRub = calculateOrderTotalRub(quantity, tariff);
        var minRub = getTariffMinOrderRub(tariff);
        if (totalRub != null && (minRub <= 0 || totalRub + 0.001 >= minRub)) {
          return tariff;
        }
      }
      return sorted[sorted.length - 1] || null;
    }

    function getTariffMinOrderRub(tariff) {
      if (!tariff) {
        return 0;
      }
      var rub = parseFloat(tariff.min_order_rub != null ? tariff.min_order_rub : tariff.min_quantity);
      return isNaN(rub) || rub <= 0 ? 0 : rub;
    }

    function parseAmountRub(value) {
      return parseInt(String(value || "").replace(/[^\d]/g, ""), 10) || 0;
    }

    function formatAmountRubInput(value) {
      var num = parseAmountRub(value);
      if (!num) {
        return "";
      }
      return formatNumber(num);
    }

    function getUnitPriceRub(tariff) {
      if (!tariff) {
        return NaN;
      }
      return parseFloat(tariff.price_per_unit_rub || tariff.price_per_gen_rub);
    }

    function findTariffForRub(amountRub, tierValue) {
      amountRub = parseAmountRub(amountRub);
      if (!amountRub || !state.tariffs.length) {
        return null;
      }
      if (tierValue) {
        return (
          state.tariffs.find(function (tariff) {
            return (tariff.tier || tariff.code || "") === tierValue;
          }) || null
        );
      }
      var sorted = state.tariffs.slice().sort(function (a, b) {
        return getTariffMinOrderRub(b) - getTariffMinOrderRub(a);
      });
      for (var i = 0; i < sorted.length; i++) {
        var tariff = sorted[i];
        var minRub = getTariffMinOrderRub(tariff);
        if (minRub <= 0 || amountRub + 0.001 >= minRub) {
          return tariff;
        }
      }
      return sorted[sorted.length - 1] || null;
    }

    function quantityFromRub(amountRub, tariff) {
      var unitPrice = getUnitPriceRub(tariff);
      if (!tariff || !unitPrice || unitPrice <= 0) {
        return 0;
      }
      return Math.floor(parseAmountRub(amountRub) / unitPrice);
    }

    function rubFromQuantity(quantity, tariff) {
      var totalRub = calculateOrderTotalRub(quantity, tariff);
      return totalRub != null ? Math.round(totalRub) : 0;
    }

    function getOrderFormState() {
      var amountRub = amountInputEl ? parseAmountRub(amountInputEl.value) : 0;
      var tierEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-tier]") : null;
      var tierValue = tierEl ? tierEl.value : "";
      var tariff = findTariffForRub(amountRub, tierValue);
      var quantity = quantityFromRub(amountRub, tariff);
      var totalRub = calculateOrderTotalRub(quantity, tariff);
      return {
        amountRub: amountRub,
        quantity: quantity,
        tariff: tariff,
        tierValue: tierValue,
        totalRub: totalRub
      };
    }

    function highlightSelectedTariffCard(tariff) {
      if (!tariffsGridEl || !tariff) {
        return;
      }
      var tierValue = tariff.tier || tariff.code || "";
      tariffsGridEl.querySelectorAll(".ai-seo-billing-tariff-card--picker").forEach(function (card) {
        card.classList.toggle(
          "ai-seo-billing-tariff-card--selected",
          card.getAttribute("data-tariff-tier") === tierValue
        );
      });
    }

    function updateTariffResultBlock(formState) {
      formState = formState || getOrderFormState();
      if (!tariffResultEl) {
        return;
      }
      if (!formState.tariff || !state.tariffs.length) {
        tariffResultEl.hidden = true;
        return;
      }
      tariffResultEl.hidden = false;
      var tariff = formState.tariff;
      var nameEl = tariffResultEl.querySelector("[data-ai-seo-billing-tariff-result-name]");
      var badgeEl = tariffResultEl.querySelector("[data-ai-seo-billing-tariff-result-badge]");
      var descEl = tariffResultEl.querySelector("[data-ai-seo-billing-tariff-result-desc]");
      if (nameEl) {
        nameEl.textContent = "Тариф «" + (tariff.name || tariff.tier || tariff.code || "—") + "»";
      }
      var bonusPercent = parseFloat(tariff.bonus_percent) || 0;
      if (badgeEl) {
        badgeEl.hidden = false;
        if (bonusPercent > 0) {
          badgeEl.textContent = "+" + bonusPercent + "% бонус";
          badgeEl.classList.remove("ai-billing-tariff-result__badge--muted");
        } else {
          badgeEl.textContent = "без бонуса";
          badgeEl.classList.add("ai-billing-tariff-result__badge--muted");
        }
      }
      if (descEl) {
        var minRub = getTariffMinOrderRub(tariff);
        var unitPrice = getUnitPriceRub(tariff);
        var parts = [];
        if (minRub > 0) {
          parts.push("Применяется автоматически при пополнении от " + formatRub(minRub) + " ₽");
        }
        if (unitPrice && unitPrice > 0) {
          parts.push("цена " + formatRub(unitPrice) + " ₽ за 1 ГЕН");
        }
        if (bonusPercent > 0) {
          parts.push("бонус +" + bonusPercent + "%");
        }
        descEl.textContent = (parts.length ? parts.join(" — ") : "Базовые условия тарифа") + ".";
      }
      highlightSelectedTariffCard(tariff);
    }

    function updateOrderSummaryBlock(formState) {
      formState = formState || getOrderFormState();
      if (!summaryEl) {
        return;
      }
      if (!formState.quantity || formState.quantity <= 0 || formState.totalRub == null) {
        summaryEl.hidden = true;
        summaryEl.innerHTML = "";
        return;
      }
      var bonus = calculateBonusGen(formState.quantity, formState.tariff);
      var bonusPercent = formState.tariff ? parseFloat(formState.tariff.bonus_percent) || 0 : 0;
      summaryEl.hidden = false;
      summaryEl.innerHTML =
        '<div class="ai-billing-order-summary__pay"><span class="label">Итого к оплате</span><span class="value">' +
        formatRub(formState.totalRub) +
        ' ₽</span></div><div class="ai-billing-order-summary__rows">' +
        '<div class="ai-billing-order-summary__row"><span>Зачислится ГЕН</span><span class="val">' +
        formatGenAmount(formState.quantity) +
        "</span></div>" +
        (bonus > 0
          ? '<div class="ai-billing-order-summary__row ai-billing-order-summary__row--bonus"><span>Бонусные ГЕН' +
            (bonusPercent > 0 ? " (+" + bonusPercent + "%)" : "") +
            '</span><span class="val">+' +
            formatGenAmount(bonus) +
            "</span></div>"
          : "") +
        '<div class="ai-billing-order-summary__row ai-billing-order-summary__row--total"><span>Итого на балансе</span><span class="val">' +
        formatGenAmount(formState.quantity + bonus) +
        "</span></div></div>";
    }

    function updateBelowMinWarning(formState) {
      if (!belowMinWarningEl) {
        return;
      }
      var validation = getOrderAmountValidation();
      if (!validation.ok && validation.reason === "below_minimum" && validation.message) {
        belowMinWarningEl.hidden = false;
        belowMinWarningEl.textContent = validation.message;
        return;
      }
      belowMinWarningEl.hidden = true;
      belowMinWarningEl.textContent = "";
    }

    function renderAmountChipsActive(amountRub) {
      if (!amountChipsEl) {
        return;
      }
      amountChipsEl.querySelectorAll(".ai-billing-chip").forEach(function (chip) {
        chip.classList.toggle("ai-billing-chip--active", parseAmountRub(chip.textContent) === parseAmountRub(amountRub));
      });
    }

    function renderAmountChips() {
      if (!amountChipsEl) {
        return;
      }
      var amounts = [10000, 20000, 30000];
      amountChipsEl.innerHTML = "";
      amounts.forEach(function (amount) {
        var chip = document.createElement("button");
        chip.type = "button";
        chip.className = "ai-billing-chip";
        chip.textContent = formatRub(amount) + " ₽";
        chip.addEventListener("click", function () {
          if (amountInputEl) {
            clearOrderTierForAutoPick();
            amountInputEl.value = formatAmountRubInput(amount);
            setOrderFormError("");
            syncOrderFormFromAmount();
          }
        });
        amountChipsEl.appendChild(chip);
      });
      renderAmountChipsActive(amountInputEl ? amountInputEl.value : 0);
    }

    function syncOrderFormFromAmount() {
      var formState = getOrderFormState();
      var qtyEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-quantity]") : null;
      var tierEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-tier]") : null;
      if (qtyEl) {
        qtyEl.value = String(formState.quantity || 0);
      }
      if (tierEl && formState.tariff) {
        var tier = formState.tariff.tier || formState.tariff.code || "";
        if (tier && tierEl.querySelector('option[value="' + tier + '"]')) {
          tierEl.value = tier;
        } else if (!tierEl.value) {
          tierEl.value = "";
        }
      }
      updateTariffResultBlock(formState);
      updateOrderSummaryBlock(formState);
      updateBelowMinWarning(formState);
      renderAmountChipsActive(formState.amountRub);
      syncCreateOrderButtonState();
      updateLimitsAccordion();
    }

    function quantityForTariffMinOrder(tariff) {
      if (!tariff) {
        return 1;
      }
      var minRub = getTariffMinOrderRub(tariff);
      var unitPrice = parseFloat(tariff.price_per_unit_rub || tariff.price_per_gen_rub);
      if (minRub <= 0 || isNaN(unitPrice) || unitPrice <= 0) {
        return 1;
      }
      return Math.max(1, Math.ceil(minRub / unitPrice));
    }

    function calculateBonusGen(quantity, tariff) {
      if (!tariff || quantity <= 0) {
        return 0;
      }
      var bonus = 0;
      var bonusPercent = parseFloat(tariff.bonus_percent);
      if (!isNaN(bonusPercent) && bonusPercent > 0) {
        bonus += Math.floor((quantity * bonusPercent) / 100);
      }
      var bonusFixed = parseFloat(tariff.bonus_fixed);
      if (!isNaN(bonusFixed) && bonusFixed > 0) {
        bonus += Math.floor(bonusFixed);
      }
      return bonus;
    }

    function calculateOrderTotalRub(quantity, tariff) {
      if (!tariff || quantity <= 0) {
        return null;
      }
      var unitPrice = parseFloat(tariff.price_per_unit_rub || tariff.price_per_gen_rub);
      if (isNaN(unitPrice) || unitPrice <= 0) {
        return null;
      }
      return quantity * unitPrice;
    }

    function getMinimumDepositRub(payerType) {
      payerType = payerType || "legal_entity";
      var entry = state.minimumDeposit && state.minimumDeposit[payerType];
      var rub = entry && entry.rub != null ? parseFloat(entry.rub) : NaN;
      if (!isNaN(rub) && rub > 0) {
        return rub;
      }
      return payerType === "individual" ? 300 : 1000;
    }

    var billingInfoAlertClass = "ai-seo-catalog-desc ui-alert ui-alert--info mt-sm";
    var billingWarningAlertClass = "ai-seo-catalog-desc ui-alert ui-alert--warning mt-sm";

    function setOrderFormError(message) {
      if (!orderFormStatusEl) {
        if (message) {
          BX.AIGenerator.notifyApiError(new Error(message));
        }
        return;
      }
      if (!message) {
        orderFormStatusEl.hidden = true;
        orderFormStatusEl.textContent = "";
        orderFormStatusEl.className =
          "ai-generation-form__queue-status ai-generation-queue-alert ui-alert";
        return;
      }
      if (orderFormFieldsEl) {
        orderFormFieldsEl.hidden = false;
      }
      if (orderCreatedEl) {
        orderCreatedEl.hidden = true;
      }
      if (orderCardTitleEl) {
        orderCardTitleEl.textContent = "Новый заказ";
      }
      orderFormStatusEl.hidden = false;
      orderFormStatusEl.textContent = message;
      orderFormStatusEl.className =
        "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--danger";
    }

    function setOrderStatus(message, type) {
      if (!orderStatusEl) {
        if (message && type === "error") {
          setOrderFormError(message);
        }
        return;
      }
      if (!message) {
        orderStatusEl.hidden = true;
        orderStatusEl.textContent = "";
        orderStatusEl.className =
          "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--success";
        return;
      }
      orderStatusEl.hidden = false;
      orderStatusEl.textContent = message;
      if (type === "error") {
        setOrderFormError(message);
        orderStatusEl.hidden = true;
        return;
      }
      orderStatusEl.className =
        "ai-generation-form__queue-status ai-generation-queue-alert ui-alert ui-alert--success";
    }

    function resetOrderFormView() {
      if (orderFormFieldsEl) {
        orderFormFieldsEl.hidden = false;
      }
      if (orderCreatedEl) {
        orderCreatedEl.hidden = true;
      }
      if (orderCardTitleEl) {
        orderCardTitleEl.textContent = "Новый заказ";
      }
      setOrderFormError("");
      setOrderStatus("", "");
      if (qrPreviewEl) {
        qrPreviewEl.hidden = true;
        qrPreviewEl.innerHTML = "";
      }
      if (onlinePaymentEl) {
        onlinePaymentEl.hidden = true;
        onlinePaymentEl.innerHTML = "";
      }
    }

    function showOrderCreatedView(created, message) {
      created = created || {};
      if (orderFormFieldsEl) {
        orderFormFieldsEl.hidden = true;
      }
      if (orderCreatedEl) {
        orderCreatedEl.hidden = false;
      }
      if (orderCardTitleEl) {
        orderCardTitleEl.textContent = "Заказ создан";
      }
      setOrderFormError("");
      setOrderStatus(message, "success");
      var orderId = created.id;
      if (orderId && created.documents && created.documents.length) {
        renderQrPreview(orderId, created.documents);
      } else if (qrPreviewEl) {
        qrPreviewEl.hidden = true;
        qrPreviewEl.innerHTML = "";
      }
      if (
        orderId &&
        (created.payer_type === "individual" || created.payment_method === "tbank_acquiring")
      ) {
        renderOnlinePayment(orderId, created);
      } else if (onlinePaymentEl) {
        onlinePaymentEl.hidden = true;
        onlinePaymentEl.innerHTML = "";
      }
      if (orderCardEl) {
        orderCardEl.scrollIntoView({ behavior: "smooth", block: "start" });
      }
    }

    function isPaymentProfileArchived(profile) {
      profile = profile || {};
      return profile.status === "archived" || profile.is_archived === true;
    }

    function getOrderAmountValidation() {
      var profile = getSelectedOrderProfile();
      var formState = getOrderFormState();
      if (!formState.amountRub || formState.amountRub < 1) {
        return { ok: false, reason: "empty_amount" };
      }
      if (!formState.quantity || formState.quantity < 1) {
        return {
          ok: false,
          reason: "empty_quantity",
          message:
            "Не удалось рассчитать количество ГЕН по сумме и тарифу SEO PRO. Проверьте сумму пополнения."
        };
      }
      var payerType =
        profile && profile.type === "individual"
          ? "individual"
          : profile && profile.type === "individual_entrepreneur"
            ? "individual_entrepreneur"
            : "legal_entity";
      var tariff = formState.tariff;
      var totalRub = formState.totalRub;
      var minRub = getMinimumDepositRub(payerType);
      var tierMinRub = getTariffMinOrderRub(tariff);
      var requiredRub = Math.max(minRub, tierMinRub);
      if (totalRub != null && totalRub + 0.001 < requiredRub) {
        var reasonText =
          tierMinRub > minRub && totalRub + 0.001 < tierMinRub
            ? "минимума тарифа " + formatRub(tierMinRub) + " ₽"
            : "минимального порога " + formatRub(minRub) + " ₽";
        return {
          ok: false,
          reason: "below_minimum",
          totalRub: totalRub,
          requiredRub: requiredRub,
          message:
            "Сумма счёта " +
            formatRub(totalRub) +
            " ₽ ниже " +
            reasonText +
            ". Увеличьте сумму пополнения."
        };
      }
      return { ok: true, totalRub: totalRub, requiredRub: requiredRub, quantity: formState.quantity };
    }

    function updateMinimumDepositHint() {
      updateLimitsAccordion();
      syncCreateOrderButtonState();
    }

    function updateLimitsAccordion() {
      if (!limitsBodyEl) {
        return;
      }
      var profile = getSelectedOrderProfile();
      var payerType =
        profile && profile.type === "individual"
          ? "individual"
          : profile && profile.type === "individual_entrepreneur"
            ? "individual_entrepreneur"
            : "legal_entity";
      var formState = getOrderFormState();
      var meta = state.catalogMeta || {};
      var rows = [];
      if (profile) {
        if (payerType === "individual") {
          var receiptEmail =
            profile.contact_email || profile.email || profile.receipt_email || state.registrationContacts.email || "";
          rows.push({
            label: "Чек",
            value: receiptEmail ? "придёт на " + receiptEmail : "придёт на почту профиля"
          });
        }
      }
      rows.push({
        label: "Мин. сумма счёта",
        value: formatRub(getMinimumDepositRub(payerType)) + " ₽"
      });
      var maxOrder = (meta.maximum_order || {})[payerType] || (meta.maximum_order || {}).legal_entity || {};
      if (maxOrder.rub) {
        rows.push({ label: "Макс. сумма заказа", value: formatRub(maxOrder.rub) + " ₽" });
      }
      if (payerType === "individual" && meta.individual_daily_payment_limit) {
        var dl = meta.individual_daily_payment_limit;
        if (dl.rub) {
          rows.push({
            label: "Дневной лимит оплат (ФЛ)",
            value:
              formatRub(dl.rub) +
              " ₽ (использовано " +
              formatRub(dl.paid_rub || 0) +
              " + в ожидании " +
              formatRub(dl.pending_rub || 0) +
              ")"
          });
        }
      } else if (payerType === "individual_entrepreneur") {
        rows.push({ label: "Оплата", value: "счёт на ИП, ГЕН после поступления средств" });
      } else if (payerType === "legal_entity") {
        rows.push({ label: "Оплата", value: "счёт на юрлицо, ГЕН после поступления средств" });
      }
      if (formState.tariff && getTariffMinOrderRub(formState.tariff) > 0) {
        rows.push({
          label: "Мин. сумма тарифа",
          value: formatRub(getTariffMinOrderRub(formState.tariff)) + " ₽"
        });
      }
      limitsBodyEl.innerHTML = rows
        .map(function (row) {
          return "<div><span>" + row.label + "</span><span>" + row.value + "</span></div>";
        })
        .join("");
    }

    function updateOrderLimitsHint() {
      updateLimitsAccordion();
    }

    function syncCreateOrderButtonState() {
      if (!createOrderBtn) {
        return;
      }
      var profile = getSelectedOrderProfile();
      var amountValidation = getOrderAmountValidation();
      var disabled = false;
      if (!profile) {
        disabled = true;
      } else if (isPaymentProfileArchived(profile)) {
        disabled = true;
      } else if (profile.type !== "individual" && profile.complete === false) {
        disabled = true;
      } else if (!amountValidation.ok && amountValidation.reason === "below_minimum") {
        disabled = true;
      } else if (!amountValidation.ok && amountValidation.reason === "empty_amount") {
        disabled = true;
      } else if (!amountValidation.ok && amountValidation.reason === "empty_quantity") {
        disabled = true;
      }
      createOrderBtn.disabled = disabled;
    }

    function renderOrderBonusPreview(scope) {
      syncOrderFormFromAmount();
    }

    function updateAllOrderBonusPreviews() {
      syncOrderFormFromAmount();
    }

    function scrollToSeoBillingOrderForm() {
      var scrollTarget = orderCardEl || orderFormEl;
      if (!scrollTarget) {
        return;
      }
      ensureBillingTabVisible();
      scrollTarget.scrollIntoView({ behavior: "smooth", block: "start" });
    }

    function computePurchaseQuantityForTarget(targetGen) {
      targetGen = Math.max(0, Math.ceil(Number(targetGen) || 0));
      if (targetGen <= 0) {
        return null;
      }
      var bestQ = null;
      var bestCredit = Infinity;
      var maxBonusFixed = 0;
      state.tariffs.forEach(function (tariff) {
        var fixed = parseFloat(tariff.bonus_fixed);
        if (!isNaN(fixed) && fixed > maxBonusFixed) {
          maxBonusFixed = fixed;
        }
      });
      var searchLimit = targetGen + Math.ceil(maxBonusFixed) + 50;
      for (var q = 1; q <= searchLimit; q++) {
        var tariff = findTariffForQuantity(q, "");
        var bonus = calculateBonusGen(q, tariff);
        var credit = q + bonus;
        if (credit >= targetGen) {
          if (credit < bestCredit || (credit === bestCredit && q < bestQ)) {
            bestQ = q;
            bestCredit = credit;
          }
        }
      }
      if (bestQ === null) {
        return null;
      }
      var matchedTariff = findTariffForQuantity(bestQ, "");
      return {
        quantity: bestQ,
        tier: matchedTariff ? matchedTariff.tier || matchedTariff.code || "" : "",
        credited: bestCredit
      };
    }

    function applyQuantityToOrderForms(quantity, tier) {
      quantity = parseInt(quantity, 10);
      if (!quantity || quantity < 1) {
        return;
      }
      var previewTariff = findTariffForQuantity(quantity, tier || "");
      var amountRub = rubFromQuantity(quantity, previewTariff);
      if (amountInputEl) {
        amountInputEl.value = formatAmountRubInput(amountRub || quantity);
      }
      billingRoot.querySelectorAll("[data-ai-seo-billing-quantity]").forEach(function (input) {
        input.value = String(quantity);
      });
      if (tier && orderFormEl) {
        var tierSelect = orderFormEl.querySelector("[data-ai-seo-billing-tier]");
        if (tierSelect && tierSelect.querySelector('option[value="' + tier + '"]')) {
          tierSelect.value = tier;
        }
      }
      var bonus = calculateBonusGen(quantity, previewTariff);
      var notifyText = "В форму заказа подставлено " + formatRub(amountRub || quantity) + " ₽";
      if (bonus > 0) {
        notifyText +=
          " (на баланс: " + formatGenAmount(quantity + bonus) + " ГЕН с бонусом)";
      }
      BX.UI.Notification.Center.notify({
        content: notifyText,
        type: "success",
        duration: 3000
      });
      syncOrderFormFromAmount();
    }

    function readBillingCalcQuery() {
      var params = new URLSearchParams(window.location.search);
      return {
        pipeline: params.get("pipeline") || "",
        version: params.get("version") || "",
        products: params.get("products") || "",
        quantity: params.get("quantity") || "",
        deficit: params.get("deficit") || ""
      };
    }

    function ensureBillingTabVisible() {
      var tabRoot = billingRoot.querySelector("[data-ai-tab-root]");
      if (!tabRoot) {
        return;
      }
      var billingBtn = tabRoot.querySelector('[data-tab="billing"]');
      var tabBar = tabRoot.querySelector(".ui-tabs[data-ai-tabs]");
      if (tabBar) {
        tabBar.querySelectorAll(".ui-tabs__tab").forEach(function (btn) {
          btn.classList.toggle("ui-tabs__tab--active", btn === billingBtn);
        });
      }
      Array.prototype.forEach.call(tabRoot.children, function (panel) {
        if (!panel.matches || !panel.matches(".ui-tabs__panel[data-tab-panel]")) {
          return;
        }
        panel.classList.toggle("ui-tabs__panel--active", panel.getAttribute("data-tab-panel") === "billing");
      });
      syncBillingTabAside("billing");
    }

    function applyBillingDeepLink() {
      var billingQuery = readBillingCalcQuery();
      var hasDeepLink = !!(billingQuery.deficit || billingQuery.quantity);
      if (!hasDeepLink) {
        return;
      }
      ensureBillingTabVisible();
      if (billingQuery.deficit) {
        var deficitValue = parseFloat(billingQuery.deficit);
        var purchase = computePurchaseQuantityForTarget(deficitValue);
        if (purchase) {
          applyQuantityToOrderForms(purchase.quantity, purchase.tier);
        } else {
          var fallbackQty = Math.ceil(deficitValue);
          if (fallbackQty > 0) {
            applyQuantityToOrderForms(fallbackQty, "");
          }
        }
      } else if (billingQuery.quantity) {
        applyQuantityToOrderForms(parseInt(billingQuery.quantity, 10), "");
      }
      window.requestAnimationFrame(function () {
        window.setTimeout(scrollToSeoBillingOrderForm, 200);
      });
    }

    function renderBillingCalculator(queryParams) {
      var calcRoot = billingRoot.querySelector("[data-ai-seo-billing-calculator]");
      if (!calcRoot) {
        return;
      }
      queryParams = queryParams || readBillingCalcQuery();
      var productsInput = calcRoot.querySelector("[data-ai-seo-billing-calc-products]");
      var summaryEl = calcRoot.querySelector("[data-ai-seo-billing-calc-summary]");
      var buyBtn = calcRoot.querySelector("[data-ai-seo-billing-calc-buy]");
      if (!productsInput || !summaryEl) {
        return;
      }

      var calcContext = {
        pipelines: state.pipelines || [],
        defaultPipelineCode: state.defaultPipelineCode || "product_description",
        defaultPipelineVersion: state.defaultPipelineVersion || 1
      };

      if (!state.calcControls) {
        state.calcControls = BX.AIGenerator.bindSeoPipelineSelects(calcRoot, calcContext, recalcBillingCalculator);
        if (queryParams.pipeline || queryParams.version) {
          state.calcControls.refresh({
            pipeline: queryParams.pipeline,
            version: queryParams.version
          });
        }
        if (queryParams.products) {
          productsInput.value = String(queryParams.products);
        }
        if (!calcRoot.__aiSeoBillingCalcProductsBound) {
          calcRoot.__aiSeoBillingCalcProductsBound = true;
          productsInput.addEventListener("input", recalcBillingCalculator);
        }
        if (buyBtn && !buyBtn.__aiSeoBillingCalcBuyBound) {
          buyBtn.__aiSeoBillingCalcBuyBound = true;
          buyBtn.addEventListener("click", function () {
            var deficit = buyBtn.__aiCalcDeficit;
            if (!deficit || deficit <= 0) {
              return;
            }
            var purchase = computePurchaseQuantityForTarget(deficit);
            if (!purchase) {
              return;
            }
            applyQuantityToOrderForms(purchase.quantity, purchase.tier);
            scrollToSeoBillingOrderForm();
          });
        }
      } else {
        calcContext.pipelines = state.pipelines || calcContext.pipelines;
        state.calcControls.refresh({
          pipeline: queryParams.pipeline || undefined,
          version: queryParams.version || undefined
        });
      }

      recalcBillingCalculator();

      function getCalcGenCost() {
        if (!state.calcControls) {
          return 0;
        }
        var values = state.calcControls.getValues();
        var pipeline = (state.pipelines || []).find(function (item) {
          return item.code === values.pipeline;
        });
        if (!pipeline || !pipeline.versions) {
          return 0;
        }
        var version = pipeline.versions.find(function (item) {
          return parseInt(item.version, 10) === values.version;
        });
        return version && version.gen_cost != null ? Number(version.gen_cost) : 0;
      }

      function recalcBillingCalculator() {
        var productCount = parseInt(productsInput.value, 10) || 0;
        var genCost = getCalcGenCost();
        var needed = productCount > 0 ? genCost * productCount : 0;
        var wallet = state.wallet || {};
        var available =
          wallet.total_available != null
            ? Number(wallet.total_available)
            : Number((wallet.gen && wallet.gen.available) || 0) + Number((wallet.bonus && wallet.bonus.available) || 0);
        var deficit = Math.max(0, needed - available);

        summaryEl.innerHTML = "";
        if (productCount <= 0 || genCost <= 0) {
          summaryEl.textContent = "Выберите продукт, версию и укажите количество товаров.";
          if (buyBtn) {
            buyBtn.disabled = true;
            buyBtn.__aiCalcDeficit = 0;
          }
          return;
        }

        var lines = [
          document.createTextNode(
            formatGenAmount(genCost) +
              " ГЕН за карточку × " +
              formatNumber(productCount) +
              " " +
              BX.AIGenerator.pluralizeProducts(productCount) +
              " = "
          )
        ];
        var strong = document.createElement("strong");
        strong.textContent = formatGenAmount(needed) + " ГЕН";
        summaryEl.appendChild(lines[0]);
        summaryEl.appendChild(strong);
        summaryEl.appendChild(document.createElement("br"));

        var balanceLine = document.createElement("div");
        balanceLine.className = "text-muted mt-sm";
        balanceLine.textContent =
          "Доступно " + formatGenAmount(available) + " ГЕН (основной + бонус).";
        summaryEl.appendChild(balanceLine);

        if (deficit > 0) {
          var deficitLine = document.createElement("div");
          deficitLine.className = "mt-sm";
          deficitLine.textContent =
            "Не хватает " +
            formatGenAmount(deficit) +
            " ГЕН для запуска генерации.";
          summaryEl.appendChild(deficitLine);
          if (deficit > 0) {
            var purchaseHint = computePurchaseQuantityForTarget(deficit);
            if (purchaseHint) {
              var hintTariff = findTariffForQuantity(purchaseHint.quantity, purchaseHint.tier);
              var hintBonus = calculateBonusGen(purchaseHint.quantity, hintTariff);
              var offerLine = document.createElement("div");
              offerLine.className = "mt-sm";
              var offerStrong = document.createElement("strong");
              offerStrong.textContent =
                "К покупке: " +
                formatNumber(purchaseHint.quantity) +
                " ГЕН" +
                (hintBonus > 0 ? " + " + formatGenAmount(hintBonus) + " бонус" : "") +
                " = " +
                formatGenAmount(purchaseHint.credited) +
                " ГЕН";
              offerLine.appendChild(offerStrong);
              summaryEl.appendChild(offerLine);
            }
          }
        } else {
          var okLine = document.createElement("div");
          okLine.className = "ai-text-success mt-sm";
          okLine.textContent = "Баланса достаточно для генерации.";
          summaryEl.appendChild(okLine);
        }

        if (buyBtn) {
          buyBtn.disabled = deficit <= 0;
          buyBtn.__aiCalcDeficit = deficit;
        }
      }
    }

    function setVisible(el, visible) {
      if (!el) {
        return;
      }
      if (visible) {
        el.removeAttribute("hidden");
        el.style.display = "";
      } else {
        el.setAttribute("hidden", "hidden");
        el.style.display = "none";
      }
    }

    function sanitizePayerFieldValue(key, value) {
      value = String(value || "").trim();
      if (key === "inn" || key === "kpp" || key === "bank_bik" || key === "bank_account") {
        return value.replace(/\D/g, "");
      }
      if (key === "contact_email") {
        return value.toLowerCase();
      }
      return value;
    }

    function readPayerFields() {
      var fields = {};
      if (!payerFormEl) {
        return fields;
      }
      payerFormEl.querySelectorAll("[data-ai-seo-billing-field]").forEach(function (input) {
        var key = input.getAttribute("data-ai-seo-billing-field");
        if (key) {
          fields[key] = sanitizePayerFieldValue(key, input.value);
        }
      });
      return fields;
    }

    function isValidPayerEmail(email) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || "").trim());
    }

    function getPayerLegalFieldLabels() {
      return {
        legal_name: "Наименование",
        inn: "ИНН",
        kpp: "КПП",
        legal_address: "Юридический адрес",
        contact_email: "Email",
        bank_name: "Банк",
        bank_bik: "БИК",
        bank_account: "Расчётный счёт"
      };
    }

    function formatPayerMissingFieldLabels(missingFields) {
      var labels = getPayerLegalFieldLabels();
      return (missingFields || []).map(function (key) {
        return labels[key] || key;
      });
    }

    function validatePayerLegalFields(fields) {
      fields = fields || readPayerFields();
      var errors = [];
      var labels = getPayerLegalFieldLabels();

      ["legal_name", "legal_address", "bank_name"].forEach(function (key) {
        if (!fields[key]) {
          errors.push((labels[key] || key) + ": поле обязательно для заполнения.");
        }
      });

      if (!fields.inn) {
        errors.push("ИНН: поле обязательно для заполнения.");
      } else if (!/^\d{10}$/.test(fields.inn)) {
        errors.push("ИНН: укажите 10 цифр (для юридического лица).");
      }

      if (!fields.kpp) {
        errors.push("КПП: поле обязательно для заполнения.");
      } else if (!/^\d{9}$/.test(fields.kpp)) {
        errors.push("КПП: укажите ровно 9 цифр.");
      }

      if (!fields.bank_bik) {
        errors.push("БИК: поле обязательно для заполнения.");
      } else if (!/^\d{9}$/.test(fields.bank_bik)) {
        errors.push("БИК: укажите ровно 9 цифр.");
      }

      if (!fields.bank_account) {
        errors.push("Расчётный счёт: поле обязательно для заполнения.");
      } else if (!/^\d{20}$/.test(fields.bank_account)) {
        errors.push("Расчётный счёт: укажите ровно 20 цифр.");
      }

      if (!fields.contact_email) {
        errors.push("Email: поле обязательно для заполнения.");
      } else if (!isValidPayerEmail(fields.contact_email)) {
        errors.push("Email: укажите корректный адрес (например, billing@company.ru).");
      }

      return errors;
    }

    function bindPayerFieldConstraints() {
      if (!payerFormEl || payerFormEl.__aiSeoBillingConstraintsBound) {
        return;
      }
      payerFormEl.__aiSeoBillingConstraintsBound = true;
      payerFormEl.querySelectorAll("[data-ai-seo-billing-numeric]").forEach(function (input) {
        input.addEventListener("input", function () {
          input.value = input.value.replace(/\D/g, "");
        });
        input.addEventListener("paste", function (event) {
          event.preventDefault();
          var text = (event.clipboardData || window.clipboardData).getData("text") || "";
          input.value = text.replace(/\D/g, "");
        });
      });
      var emailInput = payerFormEl.querySelector('[data-ai-seo-billing-field="contact_email"]');
      if (emailInput) {
        emailInput.addEventListener("blur", function () {
          emailInput.value = sanitizePayerFieldValue("contact_email", emailInput.value);
        });
      }
    }

    function fillPayerFields(payer) {
      payer = payer || {};
      if (!payerFormEl) {
        return;
      }
      payerFormEl.querySelectorAll("[data-ai-seo-billing-field]").forEach(function (input) {
        var key = input.getAttribute("data-ai-seo-billing-field");
        if (key && payer[key] !== undefined && payer[key] !== null) {
          input.value = String(payer[key]);
        }
      });
      if (payerStatusEl) {
        if (payer.complete) {
          payerStatusEl.textContent = "Профиль плательщика заполнен — реквизиты можно не указывать в заказе.";
          payerStatusEl.className = "text-muted ai-text-success";
        } else if (payer.missing_fields && payer.missing_fields.length) {
          payerStatusEl.textContent =
            "Не заполнено: " + formatPayerMissingFieldLabels(payer.missing_fields).join(", ");
          payerStatusEl.className = "text-muted ai-text-error";
        } else {
          payerStatusEl.textContent = "Заполните реквизиты для выставления счетов юрлицу.";
          payerStatusEl.className = "text-muted";
        }
      }
    }

    function formatRub(value) {
      if (value == null || value === "") {
        return "—";
      }
      var num = Number(value);
      if (!isFinite(num)) {
        return String(value);
      }
      var rounded = Math.round(num * 100) / 100;
      if (Math.abs(rounded - Math.round(rounded)) < 0.001) {
        return formatNumber(Math.round(rounded));
      }
      var parts = rounded.toFixed(2).split(".");
      parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, " ");
      return parts[0] + "," + parts[1];
    }

    function fillTierSelects(tariffs) {
      var selects = billingRoot.querySelectorAll("[data-ai-seo-billing-tier]");
      selects.forEach(function (select) {
        var current = select.value;
        select.innerHTML = '<option value="">Авто (по количеству)</option>';
        (tariffs || []).forEach(function (tariff) {
          var tierValue = tariff.tier || tariff.code || tariff.name;
          if (!tierValue) {
            return;
          }
          var option = document.createElement("option");
          option.value = tierValue;
          var label = tariff.name || tierValue;
          if (getTariffMinOrderRub(tariff) > 0) {
            label += ", от " + formatRub(getTariffMinOrderRub(tariff)) + " ₽";
          }
          if (tariff.price_per_unit_rub != null) {
            label += " — " + tariff.price_per_unit_rub + " ₽/ГЕН";
          }
          option.textContent = label;
          option.setAttribute("data-min-order-rub", String(getTariffMinOrderRub(tariff)));
          select.appendChild(option);
        });
        if (current) {
          select.value = current;
        }
      });
    }

    if (!billingRoot.__aiSeoBillingTierBound) {
      billingRoot.__aiSeoBillingTierBound = true;
      billingRoot.addEventListener("change", function (event) {
        var select = event.target;
        if (
          !select ||
          !select.matches("[data-ai-seo-billing-tier], [data-ai-seo-billing-tier-individual]")
        ) {
          return;
        }
        var selected = select.options[select.selectedIndex];
        if (!selected || !selected.value) {
          return;
        }
        var tierCode = selected.value;
        var tierObj = (state.tariffs || []).find(function (tariff) {
          return (tariff.tier || tariff.code || "") === tierCode;
        });
        var scope = select.closest(
          "[data-ai-seo-billing-order-legal], [data-ai-seo-billing-order-individual]"
        );
        var qtyInput = scope ? scope.querySelector("[data-ai-seo-billing-quantity]") : null;
        if (tierObj) {
          var minRub = getTariffMinOrderRub(tierObj);
          var amountRub = minRub > 0 ? minRub : rubFromQuantity(quantityForTariffMinOrder(tierObj), tierObj);
          if (amountInputEl) {
            amountInputEl.value = formatAmountRubInput(amountRub);
          } else if (qtyInput) {
            qtyInput.value = String(quantityForTariffMinOrder(tierObj));
          }
        }
        syncOrderFormFromAmount();
      });
    }

    function getTariffDescription(tariff) {
      if (tariff.description) {
        return String(tariff.description);
      }

      var descriptions = {
        base: "Подходит для разовых заказов и небольших объёмов генерации SEO-описаний.",
        standard: "Оптимален для регулярного наполнения каталога описаниями товаров.",
        bulk: "Выгодный пакет для серийной генерации по разделам и средних объёмов.",
        volume: "Максимальная экономия при массовой обработке большого числа товаров."
      };

      var tier = String(tariff.tier || "").toLowerCase();
      if (descriptions[tier]) {
        return descriptions[tier];
      }

      var minQty = parseInt(tariff.min_quantity, 10) || 0;
      if (minQty >= 200) {
        return "Пакет для крупных объёмов генерации с максимальной выгодой на одну генерацию.";
      }
      if (minQty >= 50) {
        return "Пакет для оптовых заказов и регулярного пополнения остатка генераций.";
      }
      if (minQty >= 10) {
        return "Сбалансированный тариф для регулярной работы с каталогом товаров.";
      }

      return "Стартовый тариф для пробных запусков и небольших партий генерации.";
    }

    function getTariffBasePrice(tariffs) {
      var prices = (tariffs || [])
        .map(function (tariff) {
          return parseFloat(tariff.price_per_unit_rub);
        })
        .filter(function (price) {
          return !isNaN(price) && price > 0;
        });

      if (!prices.length) {
        return null;
      }

      return Math.max.apply(null, prices);
    }

    function getTariffDiscountInfo(tariff, basePrice) {
      var price = parseFloat(tariff.price_per_unit_rub);
      if (!basePrice || isNaN(price) || price <= 0 || price >= basePrice) {
        return {
          label: "Базовая цена",
          value: "Без скидки",
          isBase: true
        };
      }

      var percent = Math.round((1 - price / basePrice) * 100);
      return {
        label: "Экономия к базовому тарифу",
        value: "−" + percent + "%",
        isBase: false
      };
    }

    function renderTariffs(tariffs) {
      tariffs = tariffs || [];
      state.tariffs = tariffs;
      if (!tariffsGridEl) {
        fillTierSelects(tariffs);
        syncOrderFormFromAmount();
        return;
      }
      tariffsGridEl.innerHTML = "";
      setVisible(tariffsEmptyEl, tariffs.length === 0);
      if (!tariffs.length && tariffResultEl) {
        tariffResultEl.hidden = true;
      }

      tariffs.forEach(function (tariff) {
        var tierValue = tariff.tier || tariff.code || "";
        var card = document.createElement("article");
        card.className = "ai-seo-billing-tariff-card ai-seo-billing-tariff-card--picker";
        card.setAttribute("data-tariff-tier", tierValue);
        var bonusPercent = parseFloat(tariff.bonus_percent) || 0;
        var unitPrice = getUnitPriceRub(tariff);
        card.innerHTML =
          '<div class="ai-seo-billing-tariff-card__head">' +
          '<span class="ai-seo-billing-tariff-card__title">' +
          (tariff.name || tierValue || "Тариф") +
          "</span>" +
          '<span class="ai-seo-billing-tariff-card__radio" aria-hidden="true"></span>' +
          "</div>" +
          '<p class="ai-seo-billing-tariff-card__desc text-muted">' +
          getTariffDescription(tariff) +
          "</p>" +
          '<div class="ai-seo-billing-tariff-card__meta">' +
          '<div class="ai-seo-billing-tariff-card__row"><span>Цена за 1 ГЕН</span><strong>' +
          (unitPrice > 0 ? formatRub(unitPrice) + " ₽" : "—") +
          "</strong></div>" +
          '<div class="ai-seo-billing-tariff-card__row"><span>Бонус</span><strong class="' +
          (bonusPercent > 0 ? "ai-text-success" : "") +
          '">' +
          (bonusPercent > 0 ? "+" + bonusPercent + "%" : "— нет") +
          "</strong></div>" +
          '<div class="ai-seo-billing-tariff-card__min text-muted">' +
          (getTariffMinOrderRub(tariff) > 0 ? "от " + formatRub(getTariffMinOrderRub(tariff)) + " ₽" : "от 1 ₽") +
          "</div></div>";
        card.addEventListener("click", function () {
          var minRub = getTariffMinOrderRub(tariff);
          var amountRub = minRub > 0 ? minRub : Math.max(1, rubFromQuantity(1, tariff));
          if (amountInputEl) {
            amountInputEl.value = formatAmountRubInput(amountRub);
          }
          if (orderFormEl) {
            var tierSelect = orderFormEl.querySelector("[data-ai-seo-billing-tier]");
            if (tierSelect && tierValue) {
              tierSelect.value = tierValue;
            }
          }
          setOrderFormError("");
          syncOrderFormFromAmount();
        });
        tariffsGridEl.appendChild(card);
      });

      fillTierSelects(tariffs);
      renderAmountChips();
      syncOrderFormFromAmount();
    }

    function renderBalances(wallet, catalogLoaded) {
      if (walletTotalEl) {
        if (BX.AIGenerator.isSeoWalletFormat(wallet)) {
          var totalAvailable = wallet.total_available != null ? wallet.total_available : 0;
          walletTotalEl.textContent = formatGenAmount(totalAvailable);
        } else {
          walletTotalEl.textContent = "—";
        }
      }
      if (!balancesEl) {
        return;
      }
      balancesEl.innerHTML = "";
      if (BX.AIGenerator.isSeoWalletFormat(wallet)) {
        var genAvailable = wallet.gen && wallet.gen.available != null ? wallet.gen.available : 0;
        var bonusAvailable = wallet.bonus && wallet.bonus.available != null ? wallet.bonus.available : 0;
        balancesEl.innerHTML =
          '<div class="ai-billing-wallet-card__row"><span>Основной баланс</span><span class="val">' +
          formatGenAmount(genAvailable) +
          '</span></div><div class="ai-billing-wallet-card__row"><span>Бонусный баланс</span><span class="val">' +
          formatGenAmount(bonusAvailable) +
          "</span></div>";
        return;
      }
      BX.AIGenerator.renderSeoGenerationBalances(balancesEl, wallet, {
        catalogLoaded: catalogLoaded
      });
    }

    function orderStatusLabel(status) {
      var map = {
        awaiting_payment: "Ожидает оплаты",
        paid: "Оплачен",
        fulfilled: "Выполнен",
        cancelled: "Отменён"
      };
      return map[status] || status || "—";
    }

    function orderStatusPillClass(status) {
      if (status === "fulfilled" || status === "paid") {
        return "ai-status-pill--ok";
      }
      if (status === "awaiting_payment") {
        return "ai-status-pill--pending";
      }
      if (status === "cancelled" || status === "error") {
        return "ai-status-pill--error";
      }
      return "";
    }

    function getOrderStatusDisplay(order) {
      order = order || {};
      var status = order.status;
      if (status === "awaiting_payment" && order.payment_state === "ready_to_confirm") {
        return { label: "Ожидает подтверждения", pillClass: "ai-status-pill--pending" };
      }
      if (status === "awaiting_payment" && order.payment_state === "partial") {
        return { label: "Частично оплачен", pillClass: "ai-status-pill--pending" };
      }
      return {
        label: orderStatusLabel(status),
        pillClass: orderStatusPillClass(status)
      };
    }

    function renderOrderStatusPill(order) {
      var display =
        order && typeof order === "object"
          ? getOrderStatusDisplay(order)
          : { label: orderStatusLabel(order), pillClass: orderStatusPillClass(order) };
      var span = document.createElement("span");
      span.className = "ai-status-pill ai-seo-billing-status-pill";
      if (display.pillClass) {
        span.className += " " + display.pillClass;
      }
      span.textContent = display.label;
      return span;
    }

    function documentTypeLabel(doc) {
      var title = doc.title || doc.label || doc.name || doc.display_name;
      if (title && String(title).trim() !== "") {
        return String(title).trim();
      }

      var type = String(doc.type || "").trim();
      var map = {
        invoice_qr_sbp: "QR СБП",
        invoice_qr_requisites: "QR реквизиты",
        invoice_pdf: "PDF",
        payment_order_1c_txt: "1С",
        closing_act: "Акт/УПД",
        acquiring_qr_sbp: "QR СБП (эквайринг)",
        advance_invoice_sf: "Авансовая СФ",
        corrective_invoice_sf: "Корр. СФ",
        upd: "УПД"
      };

      if (map[type]) {
        return map[type];
      }

      return type || doc.filename || "файл";
    }

    function isQrPreviewDocumentType(type) {
      var t = String(type || "");
      return t === "invoice_qr_sbp" || t === "invoice_qr_requisites" || t === "acquiring_qr_sbp";
    }

    function renderDocumentButtons(orderId, documents, container) {
      container = container || document.createElement("div");
      container.className = "ai-seo-billing-docs";
      container.innerHTML = "";
      (documents || []).forEach(function (doc) {
        var docId = doc.id != null ? doc.id : doc.document_id;
        if (docId == null) {
          return;
        }
        // QR уже в превью — отдельные кнопки (в т.ч. «QR СБП (эквайринг)») не показываем.
        if (isQrPreviewDocumentType(doc.type)) {
          return;
        }
        var btn = document.createElement("a");
        btn.className = "ui-btn ui-btn--secondary";
        btn.href = BX.AIGenerator.buildSeoBillingDocumentUrl(orderId, docId);
        btn.target = "_blank";
        btn.rel = "noopener noreferrer";
        btn.textContent = documentTypeLabel(doc);
        container.appendChild(btn);
      });
      return container;
    }

    function renderQrPreview(orderId, documents) {
      if (!qrPreviewEl) {
        return;
      }
      var qrDocs = (documents || []).filter(function (doc) {
        return isQrPreviewDocumentType(doc.type);
      });
      if (!qrDocs.length) {
        qrPreviewEl.hidden = true;
        return;
      }
      qrPreviewEl.hidden = false;
      qrPreviewEl.innerHTML = "";
      qrDocs.forEach(function (doc) {
        var docId = doc.id != null ? doc.id : doc.document_id;
        var item = document.createElement("div");
        item.className = "ai-seo-billing-qr-preview__item";
        var img = document.createElement("img");
        img.alt = doc.type || "QR";
        img.src = BX.AIGenerator.buildSeoBillingDocumentUrl(orderId, docId);
        var caption = document.createElement("div");
        caption.className = "ai-seo-billing-qr-preview__caption";
        caption.textContent =
          doc.type === "invoice_qr_sbp" || doc.type === "acquiring_qr_sbp"
            ? "Оплата через СБП"
            : "QR с реквизитами";
        item.appendChild(img);
        item.appendChild(caption);
        qrPreviewEl.appendChild(item);
      });
      var extraDocList = (documents || []).filter(function (doc) {
        return !isQrPreviewDocumentType(doc.type);
      });
      if (extraDocList.length) {
        var extraDocs = document.createElement("div");
        extraDocs.className = "ai-seo-billing-docs";
        renderDocumentButtons(orderId, extraDocList, extraDocs);
        if (extraDocs.childNodes.length) {
          qrPreviewEl.appendChild(extraDocs);
        }
      }
    }

    function formatOrderProfileLabel(order) {
      if (order.payment_profile_label) {
        return order.payment_profile_label;
      }
      if (order.payment_profile && typeof order.payment_profile === "object") {
        return BX.AIGenerator.formatPaymentProfileLabel(order.payment_profile);
      }
      if (order.payment_profile_id) {
        var profile = (state.paymentProfiles || []).find(function (item) {
          return String(item.id) === String(order.payment_profile_id);
        });
        if (profile) {
          return BX.AIGenerator.formatPaymentProfileLabel(profile);
        }
        return order.payment_profile_id;
      }
      if (order.payer_type === "individual") {
        return "ФЛ (QR)";
      }
      if (order.payer_type === "individual_entrepreneur") {
        return "ИП";
      }
      if (order.payer_type === "legal_entity") {
        return "ЮЛ";
      }
      return "—";
    }

    function renderPaymentProfiles(profiles) {
      state.paymentProfiles = Array.isArray(profiles) ? profiles : [];
      if (profilesListEl) {
        profilesListEl.innerHTML = "";
        state.paymentProfiles.forEach(function (profile) {
          var archived = isPaymentProfileArchived(profile);
          var card = document.createElement("div");
          card.className = "ai-seo-billing-profile-card" + (archived ? " ai-seo-billing-profile-card--archived" : "");
          var title = document.createElement("div");
          title.className = "ai-seo-billing-profile-card__title";
          title.textContent = BX.AIGenerator.formatPaymentProfileLabel(profile);
          if (profile.is_default) {
            title.textContent += " ★";
          }
          if (archived) {
            var badge = document.createElement("span");
            badge.className = "ai-seo-billing-profile-card__badge";
            badge.textContent = "В архиве";
            title.appendChild(badge);
          }
          card.appendChild(title);
          var meta = document.createElement("div");
          meta.className = "text-muted ai-seo-billing-profile-card__meta";
          if (archived) {
            meta.textContent = "Профиль архивирован и недоступен для новых заказов";
          } else {
            meta.textContent = profile.complete ? "Профиль заполнен" : "Не хватает: " + (profile.missing_fields || []).join(", ");
          }
          card.appendChild(meta);
          var actions = document.createElement("div");
          actions.className = "ai-toolbar-actions mt-sm";
          var editBtn = document.createElement("button");
          editBtn.type = "button";
          editBtn.className = "ui-btn ui-btn--secondary";
          editBtn.textContent = "Редактировать";
          editBtn.addEventListener("click", function () {
            fillProfileForm(profile);
            state.profileFormVisible = true;
            syncProfilesCardLayout();
            if (profileFormWrapEl && profileFormWrapEl.scrollIntoView) {
              profileFormWrapEl.scrollIntoView({ behavior: "smooth", block: "start" });
            }
          });
          actions.appendChild(editBtn);
          if (!archived) {
            var orderBtn = document.createElement("button");
            orderBtn.type = "button";
            orderBtn.className = "ui-btn ui-btn--primary";
            orderBtn.textContent = "Заказать";
            orderBtn.addEventListener("click", function () {
              selectProfileForOrder(profile.id);
            });
            actions.appendChild(orderBtn);
          }
          if (!profile.is_default && !archived) {
            var defaultBtn = document.createElement("button");
            defaultBtn.type = "button";
            defaultBtn.className = "ui-btn ui-btn--secondary";
            defaultBtn.textContent = "По умолчанию";
            defaultBtn.addEventListener("click", function () {
              BX.AIGenerator.api("seoBilling.paymentProfileMakeDefault", { profileId: profile.id })
                .then(function () {
                  return loadOverview();
                })
                .catch(BX.AIGenerator.notifyApiError);
            });
            actions.appendChild(defaultBtn);
            var archiveBtn = document.createElement("button");
            archiveBtn.type = "button";
            archiveBtn.className = "ui-btn ui-btn--danger";
            archiveBtn.textContent = "В архив";
            archiveBtn.addEventListener("click", function () {
              if (!window.confirm("Архивировать профиль?")) {
                return;
              }
              BX.AIGenerator.api("seoBilling.paymentProfileArchive", { profileId: profile.id })
                .then(function () {
                  return loadOverview();
                })
                .catch(BX.AIGenerator.notifyApiError);
            });
            actions.appendChild(archiveBtn);
          }
          card.appendChild(actions);
          profilesListEl.appendChild(card);
        });
      }
      if (profilesStatusEl && state.payment_profiles_error) {
        profilesStatusEl.textContent = state.payment_profiles_error;
        profilesStatusEl.hidden = false;
        profilesStatusEl.className = "text-muted ai-text-error";
      } else if (profilesStatusEl) {
        profilesStatusEl.textContent = "";
        profilesStatusEl.hidden = true;
      }
      fillOrderProfileSelect(state.paymentProfiles);
      syncProfilesCardLayout();
    }

    function getSelectedOrderProfile() {
      if (!orderProfileSelect) {
        return null;
      }
      var profileId = orderProfileSelect.value;
      if (profileId) {
        return (state.paymentProfiles || []).find(function (item) {
          return String(item.id) === String(profileId);
        });
      }
      return (state.paymentProfiles || []).find(function (item) {
        return item.is_default;
      });
    }

    function selectProfileForOrder(profileId) {
      if (!orderProfileSelect || profileId == null) {
        return;
      }
      if (orderProfileSelect.querySelector('option[value="' + profileId + '"]')) {
        orderProfileSelect.value = String(profileId);
      }
      updateOrderUiForProfile();
      scrollToSeoBillingOrderForm();
    }

    function getActivePaymentProfiles(profiles) {
      return (profiles || []).filter(function (profile) {
        return !isPaymentProfileArchived(profile);
      });
    }

    function openPaymentProfilesTab(event) {
      if (event) {
        event.preventDefault();
      }
      var tabRoot = billingRoot.querySelector("[data-ai-tab-root]");
      var profilesBtn = tabRoot ? tabRoot.querySelector('[data-tab="profiles"]') : null;
      if (profilesBtn) {
        profilesBtn.click();
        return;
      }
      window.location.href = BX.AIGenerator.getSeoBillingPageUrl("profiles");
    }

    function syncNoPaymentProfilesNotice() {
      if (!noProfilesNoticeEl) {
        return;
      }
      var activeProfiles = getActivePaymentProfiles(state.paymentProfiles || []);
      if (activeProfiles.length > 0) {
        noProfilesNoticeEl.hidden = true;
        noProfilesNoticeEl.style.display = "none";
        noProfilesNoticeEl.className = "";
        noProfilesNoticeEl.innerHTML = "";
        if (orderProfileSelect) {
          orderProfileSelect.disabled = false;
        }
        if (createOrderBtn) {
          createOrderBtn.disabled = false;
        }
        return;
      }

      noProfilesNoticeEl.hidden = false;
      noProfilesNoticeEl.style.display = "";
      noProfilesNoticeEl.className = "ui-alert ui-alert--warning mt-sm";
      noProfilesNoticeEl.innerHTML =
        'Для покупки ГЕН вам необходимо добавить платежный профиль. Это можно сделать по ' +
        '<a href="' +
        BX.AIGenerator.escapeHtmlAttr(BX.AIGenerator.getSeoBillingPageUrl("profiles")) +
        '" data-ai-seo-billing-open-profiles-tab>ссылке</a>.';
      var link = noProfilesNoticeEl.querySelector("[data-ai-seo-billing-open-profiles-tab]");
      if (link && !link.__aiBound) {
        link.__aiBound = true;
        link.addEventListener("click", openPaymentProfilesTab);
      }
      if (orderProfileSelect) {
        orderProfileSelect.disabled = true;
      }
      if (createOrderBtn) {
        createOrderBtn.disabled = true;
      }
    }

    function fillOrderProfileSelect(profiles) {
      if (!orderProfileSelect) {
        return;
      }
      var current = orderProfileSelect.value;
      var activeProfiles = getActivePaymentProfiles(profiles);
      orderProfileSelect.innerHTML = activeProfiles.length
        ? '<option value="">Профиль по умолчанию</option>'
        : '<option value="">Нет платежных профилей</option>';
      activeProfiles.forEach(function (profile) {
        var option = document.createElement("option");
        option.value = profile.id;
        option.textContent = BX.AIGenerator.formatPaymentProfileLabel(profile) + (profile.is_default ? " ★" : "");
        orderProfileSelect.appendChild(option);
      });
      if (current && orderProfileSelect.querySelector('option[value="' + current + '"]')) {
        orderProfileSelect.value = current;
      }
      syncNoPaymentProfilesNotice();
      updateOrderUiForProfile();
    }

    function updateOrderUiForProfile() {
      var profile = getSelectedOrderProfile();
      if (profileDefaultStarEl) {
        profileDefaultStarEl.hidden = !(profile && profile.is_default);
      }
      if (payerInfoEl) {
        if (!profile || isPaymentProfileArchived(profile)) {
          payerInfoEl.hidden = true;
          payerInfoEl.textContent = "";
        } else if (profile.type === "individual") {
          payerInfoEl.hidden = false;
          payerInfoEl.textContent =
            "Для физлица — онлайн-оплата T-Bank (картой или СБП). ГЕН зачисляются сразу после подтверждения оплаты.";
        } else if (profile.type === "individual_entrepreneur") {
          payerInfoEl.hidden = false;
          payerInfoEl.textContent =
            "Для ИП — выставляется счёт на оплату. ГЕН зачисляются после поступления средств на расчётный счёт.";
        } else {
          payerInfoEl.hidden = false;
          payerInfoEl.textContent =
            "Для юрлица — выставляется счёт по реквизитам. ГЕН зачисляются после поступления оплаты.";
        }
      }
      if (createOrderBtn) {
        if (profile && profile.type === "individual") {
          createOrderBtn.innerHTML =
            'Создать заказ и оплатить онлайн<span class="ai-billing-cta-btn__sub">Зачисление на баланс — после оплаты и подтверждения</span>';
        } else {
          createOrderBtn.innerHTML =
            'Создать заказ и выставить счёт<span class="ai-billing-cta-btn__sub">ГЕН зачисляются после оплаты счёта и подтверждения</span>';
        }
      }
      if (payMethodsFooterEl) {
        if (profile && profile.type === "individual") {
          payMethodsFooterEl.hidden = false;
          payMethodsFooterEl.textContent = "Оплата картой или СБП через T-Bank · Чек придёт на почту";
        } else if (profile) {
          payMethodsFooterEl.hidden = false;
          payMethodsFooterEl.textContent = "Счёт и закрывающие документы — во вкладке «Счета и заказы»";
        } else {
          payMethodsFooterEl.hidden = true;
          payMethodsFooterEl.textContent = "";
        }
      }
      if (saveProfileRow) {
        saveProfileRow.hidden = !profile || profile.complete === true;
      }
      updateMinimumDepositHint();
    }

    function sanitizeProfileFieldValue(key, value) {
      value = String(value || "").trim();
      if (key === "inn" || key === "kpp" || key === "bank_bik" || key === "bank_account") {
        return value.replace(/\D/g, "");
      }
      if (key === "contact_email" || key === "email") {
        return value.toLowerCase();
      }
      return value;
    }

    function isValidProfilePhone(phone) {
      return BX.AIGenerator.isValidRuMobilePhone(phone, true);
    }

    function normalizeProfilePhoneInput(value) {
      return BX.AIGenerator.normalizeRuMobilePhoneForApi(value);
    }

    function getProfileFieldLabels() {
      return {
        legal_name: "Наименование",
        inn: "ИНН",
        kpp: "КПП",
        legal_address: "Юридический адрес",
        contact_email: "Email для счёта",
        bank_name: "Банк",
        bank_bik: "БИК",
        bank_account: "Расчётный счёт",
        full_name: "ФИО",
        email: "Email",
        phone: "Телефон"
      };
    }

    function validatePaymentProfileFields(fields) {
      fields = fields || {};
      var errors = {};
      var type = fields.type || "legal_entity";

      if (type === "individual") {
        if (!fields.full_name) {
          errors.full_name = "Поле обязательно для заполнения";
        }
        if (!fields.email) {
          errors.email = "Поле обязательно для заполнения";
        } else if (!isValidPayerEmail(fields.email)) {
          errors.email = "Укажите корректный email";
        }
        if (!fields.phone) {
          errors.phone = "Поле обязательно для заполнения";
        } else if (!isValidProfilePhone(fields.phone)) {
          errors.phone = "Укажите телефон в формате +7 (9XX) XXX-XX-XX";
        }
        return errors;
      }

      var isIe = type === "individual_entrepreneur";
      ["legal_name", "legal_address", "bank_name"].forEach(function (key) {
        if (!fields[key]) {
          errors[key] = "Поле обязательно для заполнения";
        }
      });

      if (!fields.inn) {
        errors.inn = "Поле обязательно для заполнения";
      } else if (!new RegExp("^\\d{" + (isIe ? "12" : "10") + "}$").test(fields.inn)) {
        errors.inn = "Укажите " + (isIe ? "12" : "10") + " цифр";
      }

      if (!isIe) {
        if (!fields.kpp) {
          errors.kpp = "Поле обязательно для заполнения";
        } else if (!/^\d{9}$/.test(fields.kpp)) {
          errors.kpp = "Укажите ровно 9 цифр";
        }
      }

      if (!fields.bank_bik) {
        errors.bank_bik = "Поле обязательно для заполнения";
      } else if (!/^\d{9}$/.test(fields.bank_bik)) {
        errors.bank_bik = "Укажите ровно 9 цифр";
      }

      if (!fields.bank_account) {
        errors.bank_account = "Поле обязательно для заполнения";
      } else if (!/^\d{20}$/.test(fields.bank_account)) {
        errors.bank_account = "Укажите ровно 20 цифр";
      }

      if (!fields.contact_email) {
        errors.contact_email = "Поле обязательно для заполнения";
      } else if (!isValidPayerEmail(fields.contact_email)) {
        errors.contact_email = "Укажите корректный email";
      }

      return errors;
    }

    function getProfileFieldInput(fieldKey) {
      if (!profileFormEl) {
        return null;
      }
      return profileFormEl.querySelector('[data-ai-seo-billing-profile-field="' + fieldKey + '"]');
    }

    function getOrCreateProfileFieldErrorEl(input) {
      if (!input) {
        return null;
      }
      var row = input.closest(".ui-form-row");
      if (!row) {
        return null;
      }
      var err = row.querySelector(".ui-form-field-error");
      if (!err) {
        err = document.createElement("p");
        err.className = "ui-form-field-error";
        err.hidden = true;
        row.appendChild(err);
      }
      return err;
    }

    function clearProfileFieldErrors() {
      if (!profileFormEl) {
        return;
      }
      profileFormEl.querySelectorAll(".ui-form-input--error").forEach(function (input) {
        input.classList.remove("ui-form-input--error");
      });
      profileFormEl.querySelectorAll(".ui-form-field-error").forEach(function (el) {
        el.hidden = true;
        el.textContent = "";
      });
    }

    function showProfileFieldErrors(fieldErrors) {
      clearProfileFieldErrors();
      Object.keys(fieldErrors || {}).forEach(function (key) {
        var message = fieldErrors[key];
        if (!message) {
          return;
        }
        var input = getProfileFieldInput(key);
        if (!input) {
          return;
        }
        input.classList.add("ui-form-input--error");
        var errEl = getOrCreateProfileFieldErrorEl(input);
        if (errEl) {
          errEl.textContent = message;
          errEl.hidden = false;
        }
      });
      var firstErrorInput = profileFormEl && profileFormEl.querySelector(".ui-form-input--error");
      if (firstErrorInput && typeof firstErrorInput.focus === "function") {
        firstErrorInput.focus();
      }
    }

    function parseProfileApiFieldErrors(message) {
      var fieldErrors = {};
      var labels = getProfileFieldLabels();
      String(message || "")
        .split(/(?<=\.)\s+/)
        .forEach(function (part) {
          part = part.trim();
          if (!part) {
            return;
          }
          Object.keys(labels).some(function (key) {
            var label = labels[key];
            if (part.indexOf(label + ":") === 0) {
              fieldErrors[key] = part.slice(label.length + 1).trim().replace(/\.$/, "");
              return true;
            }
            return false;
          });
        });
      return fieldErrors;
    }

    function syncProfilesCardLayout() {
      var hasProfiles = (state.paymentProfiles || []).length > 0;
      var showForm = !hasProfiles || state.profileFormVisible;
      if (profilesListWrapEl) {
        setVisible(profilesListWrapEl, hasProfiles);
      }
      if (profileFormWrapEl) {
        setVisible(profileFormWrapEl, showForm);
      }
      if (createProfileBtn) {
        setVisible(createProfileBtn, hasProfiles && !state.profileFormVisible);
        createProfileBtn.hidden = !(hasProfiles && !state.profileFormVisible);
      }
      if (closeProfileBtn) {
        closeProfileBtn.hidden = !(hasProfiles && showForm);
      }
      if (showForm && !hasProfiles) {
        applyRegistrationContactPrefill();
      }
    }

    function showProfileForm(mode) {
      state.profileFormVisible = true;
      syncRegistrationContactsFromAccess(accessStateSnapshot || {});
      if (mode === "create") {
        resetProfileForm();
      }
      syncProfilesCardLayout();
      if (profileFormWrapEl && profileFormWrapEl.scrollIntoView) {
        profileFormWrapEl.scrollIntoView({ behavior: "smooth", block: "nearest" });
      }
    }

    function hideProfileForm() {
      if ((state.paymentProfiles || []).length === 0) {
        state.profileFormVisible = true;
      } else {
        state.profileFormVisible = false;
        clearProfileFieldErrors();
      }
      syncProfilesCardLayout();
    }

    function readProfileFormFields() {
      var fields = { type: "legal_entity" };
      if (!profileFormEl) {
        return fields;
      }
      var typeEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-type]");
      if (typeEl) {
        fields.type = typeEl.value || "legal_entity";
      }
      var labelEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-label]");
      if (labelEl && labelEl.value.trim()) {
        fields.label = labelEl.value.trim();
      }
      var defaultEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-is-default]");
      if (defaultEl && defaultEl.checked) {
        fields.is_default = true;
      }
      profileFormEl.querySelectorAll("[data-ai-seo-billing-profile-field]").forEach(function (input) {
        var key = input.getAttribute("data-ai-seo-billing-profile-field");
        if (!key) {
          return;
        }
        var parent = input.closest("[data-ai-seo-billing-profile-fields-legal], [data-ai-seo-billing-profile-fields-individual]");
        if (parent && parent.hidden) {
          return;
        }
        fields[key] = sanitizeProfileFieldValue(key, input.value);
      });
      if (fields.type === "individual_entrepreneur") {
        delete fields.kpp;
      }
      if (fields.type === "individual" && fields.phone) {
        fields.phone = normalizeProfilePhoneInput(fields.phone);
      }
      return fields;
    }

    function validateProfileEmailInput(input) {
      if (!input) {
        return;
      }
      var key = input.getAttribute("data-ai-seo-billing-profile-field");
      if (key !== "contact_email" && key !== "email") {
        return;
      }
      var value = sanitizeProfileFieldValue(key, input.value);
      input.value = value;
      var errors = {};
      if (!value) {
        errors[key] = "Поле обязательно для заполнения";
      } else if (!isValidPayerEmail(value)) {
        errors[key] = "Укажите корректный email";
      }
      if (errors[key]) {
        showProfileFieldErrors(errors);
      } else {
        input.classList.remove("ui-form-input--error");
        var errEl = getOrCreateProfileFieldErrorEl(input);
        if (errEl) {
          errEl.hidden = true;
          errEl.textContent = "";
        }
      }
    }

    function validateProfilePhoneInput(input) {
      if (!input) {
        return;
      }
      var value = String(input.value || "").trim();
      if (!value) {
        showProfileFieldErrors({ phone: "Поле обязательно для заполнения" });
        return;
      }
      if (!isValidProfilePhone(value)) {
        showProfileFieldErrors({ phone: "Укажите телефон в формате +7 (9XX) XXX-XX-XX" });
        return;
      }
      input.classList.remove("ui-form-input--error");
      var errEl = getOrCreateProfileFieldErrorEl(input);
      if (errEl) {
        errEl.hidden = true;
        errEl.textContent = "";
      }
    }

    function fillProfileForm(profile) {
      profile = profile || {};
      clearProfileFieldErrors();
      if (!profileFormEl) {
        return;
      }
      var idEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-id]");
      if (idEl) {
        idEl.value = profile.id || "";
      }
      if (profileFormTitleEl) {
        profileFormTitleEl.textContent = profile.id ? "Редактирование профиля" : "Новый профиль";
      }
      var typeEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-type]");
      if (typeEl) {
        typeEl.value = profile.type || "legal_entity";
        typeEl.disabled = !!profile.id;
      }
      syncProfileFormTypeFields(typeEl ? typeEl.value : "legal_entity");
      var details = profile.details || profile;
      profileFormEl.querySelectorAll("[data-ai-seo-billing-profile-field]").forEach(function (input) {
        var key = input.getAttribute("data-ai-seo-billing-profile-field");
        if (key && details[key] !== undefined) {
          if (key === "phone" && details[key]) {
            input.value = BX.AIGenerator.formatRuMobilePhoneMask(details[key]);
          } else {
            input.value = String(details[key]);
          }
        } else {
          input.value = "";
        }
      });
      var labelEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-label]");
      if (labelEl) {
        labelEl.value = profile.label || "";
      }
      var defaultEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-is-default]");
      if (defaultEl) {
        defaultEl.checked = !!profile.is_default;
      }
      if (!profile.id) {
        applyRegistrationContactPrefill();
      }
    }

    function resetProfileForm() {
      fillProfileForm({});
      clearProfileFieldErrors();
      var typeEl = profileFormEl && profileFormEl.querySelector("[data-ai-seo-billing-profile-type]");
      if (typeEl) {
        typeEl.disabled = false;
      }
    }

    function syncProfileFormTypeFields(type) {
      if (!profileFormEl) {
        return;
      }
      var legalBlock = profileFormEl.querySelector("[data-ai-seo-billing-profile-fields-legal]");
      var individualBlock = profileFormEl.querySelector("[data-ai-seo-billing-profile-fields-individual]");
      var kppRow = profileFormEl.querySelector("[data-ai-seo-billing-profile-kpp-row]");
      var innInput = profileFormEl.querySelector('[data-ai-seo-billing-profile-field="inn"]');
      var isIndividual = type === "individual";
      var isIe = type === "individual_entrepreneur";
      if (legalBlock) {
        legalBlock.hidden = isIndividual;
      }
      if (individualBlock) {
        individualBlock.hidden = !isIndividual;
      }
      if (kppRow) {
        kppRow.classList.toggle("ai-seo-billing-profile-kpp-row--hidden", isIe || isIndividual);
        kppRow.hidden = isIe || isIndividual;
        if (isIe || isIndividual) {
          var kppInput = kppRow.querySelector('[data-ai-seo-billing-profile-field="kpp"]');
          if (kppInput) {
            kppInput.value = "";
          }
        }
      }
      if (innInput) {
        innInput.maxLength = isIe ? 12 : 10;
      }
      clearProfileFieldErrors();
    }

    function formatOnlinePaymentSyncMessage(order) {
      order = order || {};
      var display = getOrderStatusDisplay(order);
      if (order.status === "fulfilled" || order.payment_state === "paid") {
        return "Оплата подтверждена. Статус заказа: " + display.label + ".";
      }
      if (order.payment_state === "ready_to_confirm") {
        return "Оплата получена. Заказ ожидает подтверждения администратором SEO-сервиса.";
      }
      if (order.payment_state === "partial") {
        return "Оплата частично поступила. Статус: " + display.label + ".";
      }
      return "Оплата пока не поступила. Текущий статус: " + display.label + ".";
    }

    function renderOnlinePayment(orderId, order, options) {
      options = options || {};
      if (!onlinePaymentEl) {
        return;
      }
      onlinePaymentEl.innerHTML = "";
      var online = order && order.online_payment;
      if (!online) {
        onlinePaymentEl.hidden = true;
        return;
      }
      onlinePaymentEl.hidden = false;
      var title = document.createElement("div");
      title.className = "ai-generation-form__section-title";
      title.textContent = "Онлайн-оплата T-Bank";
      onlinePaymentEl.appendChild(title);
      var actions = document.createElement("div");
      actions.className = "ai-toolbar-actions mt-sm";
      if (online.payment_url) {
        var payLink = document.createElement("a");
        payLink.className = "ui-btn ui-btn--primary";
        payLink.href = online.payment_url;
        payLink.target = "_blank";
        payLink.rel = "noopener noreferrer";
        payLink.textContent = "Оплатить картой";
        actions.appendChild(payLink);
      }
      var syncBtn = document.createElement("button");
      syncBtn.type = "button";
      syncBtn.className = "ui-btn ui-btn--secondary";
      syncBtn.textContent = "Проверить оплату";
      var syncStatusEl = document.createElement("div");
      syncStatusEl.className = "ai-seo-billing-online-payment-status mt-sm";
      syncStatusEl.setAttribute("data-ai-seo-billing-online-payment-status", "");
      if (options.syncMessage) {
        syncStatusEl.hidden = false;
        syncStatusEl.textContent = options.syncMessage;
        syncStatusEl.className =
          "ai-seo-billing-online-payment-status mt-sm" +
          (options.syncType === "error"
            ? " ai-text-error"
            : options.syncType === "success"
              ? " ai-text-success"
              : " text-muted");
      } else {
        syncStatusEl.hidden = true;
      }
      syncBtn.addEventListener("click", function () {
        syncBtn.disabled = true;
        syncStatusEl.hidden = false;
        syncStatusEl.className = "ai-seo-billing-online-payment-status mt-sm text-muted";
        syncStatusEl.textContent = "Проверяем оплату…";
        BX.AIGenerator.api("seoBilling.syncAcquiringPayment", { orderId: orderId })
          .then(function (data) {
            var updated = data.order || data;
            var paid =
              updated.status === "fulfilled" ||
              updated.payment_state === "paid" ||
              updated.payment_state === "ready_to_confirm";
            renderOnlinePayment(orderId, updated, {
              syncMessage: formatOnlinePaymentSyncMessage(updated),
              syncType: paid ? "success" : "info"
            });
            if (updated.documents) {
              renderQrPreview(orderId, updated.documents);
            }
            loadOrders();
            if (updated.status === "fulfilled" || updated.payment_state === "paid") {
              loadOverview();
            }
          })
          .catch(function (error) {
            syncStatusEl.hidden = false;
            syncStatusEl.className = "ai-seo-billing-online-payment-status mt-sm ai-text-error";
            syncStatusEl.textContent = (error && error.message) || "Не удалось проверить оплату";
            BX.AIGenerator.notifyApiError(error);
          })
          .finally(function () {
            syncBtn.disabled = false;
          });
      });
      actions.appendChild(syncBtn);
      onlinePaymentEl.appendChild(actions);
      onlinePaymentEl.appendChild(syncStatusEl);
      var hint = document.createElement("p");
      hint.className = billingInfoAlertClass;
      hint.textContent =
        "После успешной оплаты заказ перейдёт в «Ожидает подтверждения». ГЕН зачисляются после подтверждения администратором SEO-сервиса.";
      onlinePaymentEl.appendChild(hint);
    }

    function fillDocflowProfileSelect(profiles) {
      if (!docflowProfileSelect) {
        return;
      }
      var current = docflowProfileSelect.value;
      docflowProfileSelect.innerHTML = '<option value="">Все профили</option>';
      (profiles || []).forEach(function (profile) {
        if (isPaymentProfileArchived(profile)) {
          return;
        }
        var option = document.createElement("option");
        option.value = profile.id;
        option.textContent = BX.AIGenerator.formatPaymentProfileLabel(profile);
        docflowProfileSelect.appendChild(option);
      });
      if (current && docflowProfileSelect.querySelector('option[value="' + current + '"]')) {
        docflowProfileSelect.value = current;
      }
    }

    function renderDocflowDownloadLink(label, kind, documentId, format) {
      var link = document.createElement("a");
      link.className = "ui-btn ui-btn--secondary";
      link.href = BX.AIGenerator.buildSeoBillingFileUrl({
        kind: kind,
        documentId: documentId,
        format: format || "pdf"
      });
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = label;
      return link;
    }

    function formatDocflowRub(value) {
      if (value == null || value === "") {
        return "—";
      }
      var raw = String(value).replace(/\s/g, "").replace(",", ".");
      var num = Number(raw);
      if (!isFinite(num)) {
        return String(value);
      }
      return formatNumber(Math.round(num));
    }

    function formatDocflowRubLabel(value) {
      var formatted = formatDocflowRub(value);
      return formatted === "—" ? "—" : formatted + " ₽";
    }

    function formatDocflowMessageText(text) {
      return String(text || "").replace(/(-?\d+(?:[.,]\d+)?)\s*₽/g, function (_match, amount) {
        return formatDocflowRubLabel(amount);
      });
    }

    function getServerTimezone() {
      var config =
        (typeof window.HCAIG_resolveConfig === "function" ? window.HCAIG_resolveConfig() : null) ||
        window.HCAIG_CONFIG ||
        {};
      return (
        config.serverTimezone ||
        (Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC")
      );
    }

    function formatDocflowDateTime(value) {
      if (value == null || value === "") {
        return "—";
      }
      var date = parseDocflowDate(value);
      if (!date) {
        return String(value);
      }
      try {
        var parts = new Intl.DateTimeFormat("en-CA", {
          timeZone: getServerTimezone(),
          year: "numeric",
          month: "2-digit",
          day: "2-digit",
          hour: "2-digit",
          minute: "2-digit",
          second: "2-digit",
          hour12: false
        }).formatToParts(date);
        var map = {};
        parts.forEach(function (part) {
          if (part.type !== "literal") {
            map[part.type] = part.value;
          }
        });
        var hour = map.hour === "24" ? "00" : map.hour;
        return (
          map.year +
          "-" +
          map.month +
          "-" +
          map.day +
          " " +
          hour +
          ":" +
          map.minute +
          ":" +
          map.second
        );
      } catch (_err) {
        var y = date.getFullYear();
        var m = String(date.getMonth() + 1).padStart(2, "0");
        var d = String(date.getDate()).padStart(2, "0");
        var hh = String(date.getHours()).padStart(2, "0");
        var mm = String(date.getMinutes()).padStart(2, "0");
        var ss = String(date.getSeconds()).padStart(2, "0");
        return y + "-" + m + "-" + d + " " + hh + ":" + mm + ":" + ss;
      }
    }

    function formatLocalDateYmd(dateObj) {
      dateObj = dateObj instanceof Date ? dateObj : new Date();
      if (isNaN(dateObj.getTime())) {
        return "";
      }
      var y = dateObj.getFullYear();
      var m = String(dateObj.getMonth() + 1).padStart(2, "0");
      var d = String(dateObj.getDate()).padStart(2, "0");
      return y + "-" + m + "-" + d;
    }

    function getDocflowDateRange() {
      return {
        from: docflowFromInput && docflowFromInput.value ? docflowFromInput.value : "",
        to: docflowToInput && docflowToInput.value ? docflowToInput.value : ""
      };
    }

    function initDocflowDateDefaults() {
      if (!docflowFromInput || !docflowToInput) {
        return;
      }
      var now = new Date();
      var todayLocal = formatLocalDateYmd(now);
      var monthStartLocal = formatLocalDateYmd(new Date(now.getFullYear(), now.getMonth(), 1));
      if (!docflowFromInput.value) {
        docflowFromInput.value = monthStartLocal;
      }
      // toISOString давал вчерашнюю дату в MSK — всегда держим «по» не раньше сегодня (локально).
      if (!docflowToInput.value || docflowToInput.value < todayLocal) {
        docflowToInput.value = todayLocal;
      }
    }

    function parseDocflowDate(value) {
      if (!value) {
        return null;
      }
      var date = new Date(value);
      return isNaN(date.getTime()) ? null : date;
    }

    function isWithinDocflowDateRange(dateValue, fromStr, toStr) {
      if (!fromStr && !toStr) {
        return true;
      }
      var date = parseDocflowDate(dateValue);
      if (!date) {
        return true;
      }
      if (fromStr) {
        var from = new Date(fromStr + "T00:00:00");
        if (date < from) {
          return false;
        }
      }
      if (toStr) {
        var to = new Date(toStr + "T23:59:59.999");
        if (date > to) {
          return false;
        }
      }
      return true;
    }

    function isWithinDocflowPeriod(year, month, fromStr, toStr) {
      if (!fromStr && !toStr) {
        return true;
      }
      year = parseInt(year, 10);
      month = parseInt(month, 10);
      if (!year || !month) {
        return true;
      }
      var periodStart = new Date(year, month - 1, 1);
      var periodEnd = new Date(year, month, 0, 23, 59, 59, 999);
      if (fromStr) {
        var from = new Date(fromStr + "T00:00:00");
        if (periodEnd < from) {
          return false;
        }
      }
      if (toStr) {
        var to = new Date(toStr + "T23:59:59.999");
        if (periodStart > to) {
          return false;
        }
      }
      return true;
    }

    function resolveDocflowPaymentProfileLabel(profileId) {
      if (!profileId) {
        return "—";
      }
      var profile = (state.paymentProfiles || []).find(function (entry) {
        return String(entry.id) === String(profileId);
      });
      return profile ? BX.AIGenerator.formatPaymentProfileLabel(profile) : String(profileId);
    }

    function resolveDocflowEntityProfileLabel(entity) {
      entity = entity || {};
      if (entity.payment_profile_label) {
        return String(entity.payment_profile_label);
      }
      if (entity.payment_profile && typeof entity.payment_profile === "object") {
        return BX.AIGenerator.formatPaymentProfileLabel(entity.payment_profile);
      }
      return resolveDocflowPaymentProfileLabel(entity.payment_profile_id);
    }

    function formatDocflowPeriodLabel(year, month, periodLabel) {
      if (periodLabel) {
        return periodLabel;
      }
      year = parseInt(year, 10);
      month = parseInt(month, 10);
      if (year && month) {
        return String(month).padStart(2, "0") + "." + year;
      }
      return "—";
    }

    function extractDocflowPeriodParts(entity) {
      entity = entity || {};
      var year = parseInt(entity.period_year, 10) || 0;
      var month = parseInt(entity.period_month, 10) || 0;
      if (!year || !month) {
        var date = parseDocflowDate(
          entity.issued_at || entity.created_at || entity.generated_at || entity.period_date
        );
        if (date) {
          year = date.getFullYear();
          month = date.getMonth() + 1;
        }
      }
      return {
        year: year,
        month: month,
        label: formatDocflowPeriodLabel(year, month, entity.period_label),
        hasExplicitPeriod: !!(parseInt(entity.period_year, 10) && parseInt(entity.period_month, 10))
      };
    }

    function mergeUpdAndMonthlyReports(updDocs, reports) {
      updDocs = Array.isArray(updDocs) ? updDocs.slice() : [];
      reports = Array.isArray(reports) ? reports.slice() : [];
      var usedUpd = {};

      function entityKey(doc) {
        if (!doc) {
          return "";
        }
        return String(doc.id != null ? doc.id : doc.document_id || "");
      }

      function sameProfile(a, b) {
        return String((a && a.payment_profile_id) || "") === String((b && b.payment_profile_id) || "");
      }

      function scoreUpdForReport(upd, report) {
        if (!sameProfile(upd, report)) {
          return -1;
        }
        var score = 100;
        var up = extractDocflowPeriodParts(upd);
        var rp = extractDocflowPeriodParts(report);
        if (up.year && rp.year && up.month && rp.month) {
          if (up.year === rp.year && up.month === rp.month) {
            score += 50;
          } else if (up.hasExplicitPeriod && rp.hasExplicitPeriod) {
            return -1;
          } else {
            score -= 15;
          }
        }
        var ua = parseFloat(upd.amount_rub);
        var ra = parseFloat(
          report.amount_rub != null ? report.amount_rub : report.total_gen_charged
        );
        if (!isNaN(ua) && !isNaN(ra) && Math.abs(ua - ra) < 0.011) {
          score += 30;
        }
        return score;
      }

      function pickUpdForReport(report) {
        var best = null;
        var bestScore = -1;
        var topCount = 0;
        updDocs.forEach(function (upd) {
          var key = entityKey(upd);
          if (key && usedUpd[key]) {
            return;
          }
          var score = scoreUpdForReport(upd, report);
          if (score < 100) {
            return;
          }
          if (score > bestScore) {
            bestScore = score;
            best = upd;
            topCount = 1;
          } else if (score === bestScore) {
            topCount += 1;
          }
        });
        if (!best) {
          return null;
        }
        // Надёжное совпадение (период/сумма) или один кандидат с максимальным score.
        if (bestScore >= 150 || topCount === 1) {
          return best;
        }
        return null;
      }

      var rows = [];
      reports.forEach(function (report) {
        var matched = pickUpdForReport(report);
        if (matched) {
          var matchedKey = entityKey(matched);
          if (matchedKey) {
            usedUpd[matchedKey] = true;
          }
        }
        var period = extractDocflowPeriodParts(report);
        rows.push({
          periodLabel: period.label,
          profileId: report.payment_profile_id || (matched && matched.payment_profile_id) || "",
          upd: matched,
          report: report,
          sortYear: period.year || 0,
          sortMonth: period.month || 0,
          sortStamp: parseDocflowDate(report.generated_at)
        });
      });

      updDocs.forEach(function (upd) {
        var key = entityKey(upd);
        if (key && usedUpd[key]) {
          return;
        }
        var period = extractDocflowPeriodParts(upd);
        rows.push({
          periodLabel: period.label,
          profileId: upd.payment_profile_id || "",
          upd: upd,
          report: null,
          sortYear: period.year || 0,
          sortMonth: period.month || 0,
          sortStamp: parseDocflowDate(upd.issued_at || upd.created_at)
        });
      });

      return rows.sort(function (a, b) {
        if (b.sortYear !== a.sortYear) {
          return b.sortYear - a.sortYear;
        }
        if (b.sortMonth !== a.sortMonth) {
          return b.sortMonth - a.sortMonth;
        }
        var aStamp = a.sortStamp ? a.sortStamp.getTime() : 0;
        var bStamp = b.sortStamp ? b.sortStamp.getTime() : 0;
        return bStamp - aStamp;
      });
    }

    function buildSnapshotOrdersIndex(orders) {
      var byId = {};
      var byInvoice = {};
      var cancelledInvoiceNumbers = {};
      (orders || []).forEach(function (order) {
        if (!order) {
          return;
        }
        if (order.id != null) {
          byId[String(order.id)] = order;
        }
        if (order.invoice_number) {
          byInvoice[String(order.invoice_number)] = order;
        }
        if (order.status === "cancelled" && order.invoice_number) {
          cancelledInvoiceNumbers[String(order.invoice_number)] = true;
        }
      });
      return { byId: byId, byInvoice: byInvoice, cancelledInvoiceNumbers: cancelledInvoiceNumbers };
    }

    function isCancelledOrderExpectation(item, ordersIndex) {
      item = item || {};
      ordersIndex = ordersIndex || { byId: {}, byInvoice: {}, cancelledInvoiceNumbers: {} };
      var subject = item.subject || {};
      if (subject.type === "order" && subject.id != null) {
        var order = ordersIndex.byId[String(subject.id)];
        if (order && order.status === "cancelled") {
          return true;
        }
      }
      var facts = item.facts || {};
      if (facts.invoice_number && ordersIndex.cancelledInvoiceNumbers[String(facts.invoice_number)]) {
        return true;
      }
      return false;
    }

    function isAdvanceSfReady(doc) {
      if (!doc) {
        return false;
      }
      if (doc.download_url) {
        return true;
      }
      var status = String(doc.workflow_status || "").toLowerCase();
      return (
        status === "signed" ||
        status === "signed_edo" ||
        status === "sent_edo" ||
        status === "sent"
      );
    }

    function resolveExpectationOrder(item, snapshot, ordersIndex) {
      ordersIndex = ordersIndex || { byId: {}, byInvoice: {} };
      var subject = (item && item.subject) || {};
      if (subject.type === "order" && subject.id != null) {
        return ordersIndex.byId[String(subject.id)] || null;
      }
      var facts = (item && item.facts) || {};
      if (facts.invoice_number) {
        return ordersIndex.byInvoice[String(facts.invoice_number)] || null;
      }
      return null;
    }

    function orderHasAdvanceSf(order, advanceDocs) {
      if (!order) {
        return false;
      }
      if (
        Array.isArray(order.documents) &&
        order.documents.some(function (doc) {
          return doc.type === "advance_invoice_sf";
        })
      ) {
        return true;
      }
      advanceDocs = advanceDocs || [];
      return advanceDocs.some(function (doc) {
        if (!isAdvanceSfReady(doc)) {
          return false;
        }
        if (doc.order_id && String(doc.order_id) === String(order.id)) {
          return true;
        }
        var profileId = order.payment_profile_id;
        if (!profileId || String(doc.payment_profile_id) !== String(profileId)) {
          return false;
        }
        if (doc.order_id && String(doc.order_id) !== String(order.id)) {
          return false;
        }
        var received = parseFloat(order.received_payments_rub || order.total_rub || 0);
        var docAmount = parseFloat(doc.amount_rub || 0);
        if (received > 0 && !isNaN(docAmount) && Math.abs(docAmount - received) < 0.02) {
          return true;
        }
        return order.status === "fulfilled" || order.payment_state === "paid";
      });
    }

    function isResolvedAdvanceSfExpectation(item, snapshot, ordersIndex) {
      var messageText = ((item.message && item.message.text) || "").toLowerCase();
      var waitsAdvance =
        item.service_action === "upload_advance_sf" ||
        (item.message_code && /advance/i.test(item.message_code)) ||
        /авансов/i.test(messageText);
      if (!waitsAdvance) {
        return false;
      }
      var order = resolveExpectationOrder(item, snapshot, ordersIndex);
      return orderHasAdvanceSf(order, snapshot.advance_invoice_sf || []);
    }

    function shouldHideOpenExpectation(item, snapshot, ordersIndex) {
      return (
        isCancelledOrderExpectation(item, ordersIndex) ||
        isResolvedAdvanceSfExpectation(item, snapshot, ordersIndex)
      );
    }

    function renderDocumentFlowSnapshot(snapshot) {
      snapshot = snapshot || {};
      var range = getDocflowDateRange();
      var orders = (snapshot.orders || []).filter(function (order) {
        var orderDates = [
          order.created_at,
          order.updated_at,
          order.fulfilled_at,
          order.paid_at,
          order.payment_due_at,
          order.due_at
        ].filter(Boolean);
        if (!orderDates.length) {
          return true;
        }
        return orderDates.some(function (dateValue) {
          var date = parseDocflowDate(dateValue);
          if (!date) {
            return false;
          }
          if (range.from) {
            var from = new Date(range.from + "T00:00:00");
            if (date < from) {
              return false;
            }
          }
          if (range.to) {
            var to = new Date(range.to + "T23:59:59.999");
            if (date > to) {
              return false;
            }
          }
          return true;
        });
      });
      var ordersIndex = buildSnapshotOrdersIndex(snapshot.orders || []);
      state.docflowOrdersIndex = ordersIndex;

      if (docflowExpectationsList && docflowExpectationsWrap) {
        var expectations = (snapshot.open_expectations || []).filter(function (item) {
          return !shouldHideOpenExpectation(item, snapshot, ordersIndex);
        });
        docflowExpectationsList.innerHTML = "";
        expectations.forEach(function (item) {
          var row = document.createElement("div");
          row.className = "ai-seo-billing-docflow-expectation";
          var text =
            (item.message && item.message.text) ||
            item.message_code ||
            (item.client_action ? "Действие: " + item.client_action : "—");
          row.textContent = formatDocflowMessageText(text);
          docflowExpectationsList.appendChild(row);
        });
        docflowExpectationsWrap.hidden = expectations.length === 0;
      }

      if (docflowOrdersTbody && docflowOrdersWrap) {
        docflowOrdersTbody.innerHTML = "";
        orders.forEach(function (order) {
          var tr = document.createElement("tr");
          if (order.status === "cancelled") {
            tr.className = "ai-seo-billing-docflow-order-row ai-seo-billing-docflow-order-row--cancelled";
          }
          var docsCell = document.createElement("td");
          renderDocumentButtons(order.id, order.documents || [], docsCell);
          [
            order.id || "—",
            formatOrderProfileLabel(order),
            order.invoice_number || "—",
            orderStatusLabel(order.status),
            BX.AIGenerator.seoBillingPaymentStateLabel(order.payment_state),
            order.received_payments_rub != null ? formatDocflowRubLabel(order.received_payments_rub) : "—",
            order.amount_due_rub != null ? formatDocflowRubLabel(order.amount_due_rub) : "—"
          ].forEach(function (text) {
            var td = document.createElement("td");
            td.textContent = text;
            tr.appendChild(td);
          });
          tr.appendChild(docsCell);
          docflowOrdersTbody.appendChild(tr);
        });
        docflowOrdersWrap.hidden = orders.length === 0;
      }

      if (docflowPeriodTbody && docflowPeriodWrap) {
        var updDocs = (snapshot.upd_documents || []).filter(function (doc) {
          if (doc.period_year && doc.period_month) {
            return isWithinDocflowPeriod(doc.period_year, doc.period_month, range.from, range.to);
          }
          return isWithinDocflowDateRange(doc.issued_at || doc.created_at, range.from, range.to);
        });
        var reports = (snapshot.monthly_reports || []).filter(function (report) {
          if (report.period_year && report.period_month) {
            return isWithinDocflowPeriod(report.period_year, report.period_month, range.from, range.to);
          }
          return isWithinDocflowDateRange(report.generated_at, range.from, range.to);
        });
        var mergedRows = mergeUpdAndMonthlyReports(updDocs, reports);
        docflowPeriodTbody.innerHTML = "";
        mergedRows.forEach(function (row) {
          var tr = document.createElement("tr");
          var upd = row.upd;
          var report = row.report;
          [
            row.periodLabel || "—",
            resolveDocflowPaymentProfileLabel(row.profileId),
            upd && upd.amount_rub != null ? formatDocflowRubLabel(upd.amount_rub) : "—"
          ].forEach(function (text) {
            var td = document.createElement("td");
            td.textContent = text;
            tr.appendChild(td);
          });
          var updTd = document.createElement("td");
          if (upd) {
            var updId = upd.id != null ? upd.id : upd.document_id;
            if (updId != null) {
              updTd.appendChild(renderDocflowDownloadLink("PDF", "upd", updId));
            } else {
              updTd.textContent = "—";
            }
          } else {
            updTd.textContent = "—";
          }
          tr.appendChild(updTd);
          var genTd = document.createElement("td");
          genTd.textContent =
            report && report.total_gen_charged != null ? report.total_gen_charged : "—";
          tr.appendChild(genTd);
          var reportPdfTd = document.createElement("td");
          var reportCsvTd = document.createElement("td");
          if (report && report.id != null) {
            reportPdfTd.appendChild(renderDocflowDownloadLink("PDF", "monthly_report", report.id, "pdf"));
            reportCsvTd.appendChild(renderDocflowDownloadLink("CSV", "monthly_report", report.id, "csv"));
          } else {
            reportPdfTd.textContent = "—";
            reportCsvTd.textContent = "—";
          }
          tr.appendChild(reportPdfTd);
          tr.appendChild(reportCsvTd);
          docflowPeriodTbody.appendChild(tr);
        });
        docflowPeriodWrap.hidden = mergedRows.length === 0;
      }

      if (docflowReturnsTbody && docflowReturnsWrap) {
        var returns = (snapshot.return_requests || []).filter(function (item) {
          return isWithinDocflowDateRange(item.issued_at || item.created_at, range.from, range.to);
        });
        docflowReturnsTbody.innerHTML = "";
        returns.forEach(function (item) {
          var tr = document.createElement("tr");
          [
            item.id || "—",
            resolveDocflowEntityProfileLabel(item),
            item.amount_rub != null ? formatDocflowRubLabel(item.amount_rub) : "—",
            BX.AIGenerator.seoBillingDocumentWorkflowStatusLabel(
              item.workflow_status || item.status
            )
          ].forEach(function (text) {
            var td = document.createElement("td");
            td.textContent = text;
            tr.appendChild(td);
          });
          var actionTd = document.createElement("td");
          var docId = item.id;
          if (docId != null) {
            actionTd.appendChild(renderDocflowDownloadLink("PDF", "accounting", docId));
          }
          tr.appendChild(actionTd);
          docflowReturnsTbody.appendChild(tr);
        });
        docflowReturnsWrap.hidden = returns.length === 0;
      }

      function renderProfileInvoiceSfTable(wrap, tbody, docs, emptyTitle) {
        if (!wrap || !tbody) {
          return;
        }
        var filteredDocs = (docs || []).filter(function (doc) {
          return isWithinDocflowDateRange(doc.issued_at || doc.created_at, range.from, range.to);
        });
        tbody.innerHTML = "";
        filteredDocs.forEach(function (doc) {
          var tr = document.createElement("tr");
          [
            doc.id || "—",
            resolveDocflowPaymentProfileLabel(doc.payment_profile_id),
            doc.amount_rub != null ? formatDocflowRubLabel(doc.amount_rub) : "—",
            formatDocflowDateTime(doc.issued_at || doc.created_at)
          ].forEach(function (text) {
            var td = document.createElement("td");
            td.textContent = text;
            tr.appendChild(td);
          });
          var actionTd = document.createElement("td");
          var docId = doc.id != null ? doc.id : doc.document_id;
          if (docId != null) {
            actionTd.appendChild(renderDocflowDownloadLink("PDF", "accounting", docId));
          }
          tr.appendChild(actionTd);
          tbody.appendChild(tr);
        });
        wrap.hidden = filteredDocs.length === 0;
        if (wrap.hidden && emptyTitle) {
          wrap.setAttribute("data-empty-title", emptyTitle);
        }
      }

      renderProfileInvoiceSfTable(
        docflowAdvanceWrap,
        docflowAdvanceTbody,
        snapshot.advance_invoice_sf || [],
        "Авансовые СФ"
      );
      renderProfileInvoiceSfTable(
        docflowCorrectiveWrap,
        docflowCorrectiveTbody,
        snapshot.corrective_invoice_sf || [],
        "Корректировочные СФ"
      );
    }

    function renderFiscalReceiptLink(payment) {
      var receipt = payment && payment.fiscal_receipt;
      if (!receipt || !receipt.receipt_url) {
        return "—";
      }
      var label = receipt.type === "refund" ? "Чек возврата" : "Чек";
      var link = document.createElement("a");
      link.href = receipt.receipt_url;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = label;
      return link;
    }

    function renderDocflowPaymentsPagination(total, page, pageSize) {
      if (!docflowPaymentsPagination) {
        return;
      }
      docflowPaymentsPagination.innerHTML = "";
      var totalPages = Math.max(1, Math.ceil(total / pageSize));
      if (total <= 0) {
        docflowPaymentsPagination.hidden = true;
        return;
      }
      var from = (page - 1) * pageSize + 1;
      var to = Math.min(page * pageSize, total);
      var summary = document.createElement("span");
      summary.className = "ai-history-pagination__summary text-muted";
      summary.textContent = "Показано " + from + "–" + to + " из " + total;
      docflowPaymentsPagination.appendChild(summary);

      function appendButton(label, targetPage, disabled, active) {
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-history-pagination__page";
        btn.textContent = label;
        btn.disabled = disabled;
        if (active) {
          btn.classList.add("ai-history-pagination__page--active");
        }
        btn.addEventListener("click", function () {
          state.docflowPaymentsPage = targetPage;
          renderDocflowPaymentsPage();
        });
        docflowPaymentsPagination.appendChild(btn);
      }

      appendButton("Назад", page - 1, page <= 1, false);
      appendButton(String(page), page, true, true);
      appendButton("Вперёд", page + 1, page >= totalPages, false);
      docflowPaymentsPagination.hidden = false;
    }

    function resolvePaymentRegistryProfileLabel(payment) {
      var direct = resolveDocflowEntityProfileLabel(payment);
      if (direct && direct !== "—") {
        return direct;
      }
      var allocations = (payment && payment.allocations) || [];
      for (var i = 0; i < allocations.length; i++) {
        var orderId = allocations[i] && allocations[i].order_id;
        if (!orderId) {
          continue;
        }
        var order = (state.docflowOrdersIndex && state.docflowOrdersIndex.byId
          ? state.docflowOrdersIndex.byId[String(orderId)]
          : null);
        if (order) {
          return formatOrderProfileLabel(order);
        }
      }
      return "—";
    }

    function renderDocflowPaymentsPage() {
      if (!docflowPaymentsTbody || !docflowPaymentsWrap) {
        return;
      }
      var payments = state.docflowPaymentsAll || [];
      var page = state.docflowPaymentsPage || 1;
      var pageSize = state.docflowPaymentsPageSize || 25;
      var start = (page - 1) * pageSize;
      var slice = payments.slice(start, start + pageSize);
      docflowPaymentsTbody.innerHTML = "";
      slice.forEach(function (payment) {
        var tr = document.createElement("tr");
        [
          payment.id || "—",
          resolvePaymentRegistryProfileLabel(payment),
          BX.AIGenerator.seoBillingPaymentKindLabel(payment.kind),
          payment.amount_rub != null ? formatDocflowRubLabel(payment.amount_rub) : "—",
          BX.AIGenerator.seoBillingPaymentMethodLabel(payment.method),
          BX.AIGenerator.seoBillingPaymentRecordStatusLabel(payment.status)
        ].forEach(function (text) {
          var td = document.createElement("td");
          td.textContent = text;
          tr.appendChild(td);
        });
        var receiptTd = document.createElement("td");
        var receiptNode = renderFiscalReceiptLink(payment);
        if (typeof receiptNode === "string") {
          receiptTd.textContent = receiptNode;
        } else {
          receiptTd.appendChild(receiptNode);
        }
        tr.appendChild(receiptTd);
        docflowPaymentsTbody.appendChild(tr);
      });
      docflowPaymentsWrap.hidden = payments.length === 0;
      renderDocflowPaymentsPagination(payments.length, page, pageSize);
    }

    function loadDocumentFlowPayments() {
      if (!docflowPaymentsTbody || !docflowPaymentsWrap) {
        return Promise.resolve();
      }
      var payload = {};
      if (docflowProfileSelect && docflowProfileSelect.value) {
        payload.payment_profile_id = docflowProfileSelect.value;
      }
      var range = getDocflowDateRange();
      return BX.AIGenerator.api("seoBilling.paymentsList", payload).then(function (data) {
        var payments = (data.payments || data || []).filter(function (payment) {
          return isWithinDocflowDateRange(
            payment.recorded_at || payment.created_at,
            range.from,
            range.to
          );
        });
        state.docflowPaymentsAll = payments;
        var totalPages = Math.max(1, Math.ceil(payments.length / state.docflowPaymentsPageSize));
        if (state.docflowPaymentsPage > totalPages) {
          state.docflowPaymentsPage = 1;
        }
        renderDocflowPaymentsPage();
      });
    }

    function loadDocumentFlow() {
      if (docflowStatusEl) {
        docflowStatusEl.textContent = "Загрузка…";
        docflowStatusEl.hidden = false;
      }
      initDocflowDateDefaults();
      var payload = {};
      if (docflowProfileSelect && docflowProfileSelect.value) {
        payload.payment_profile_id = docflowProfileSelect.value;
      }
      return BX.AIGenerator.api("seoBilling.documentFlowSnapshot", payload)
        .then(function (data) {
          renderDocumentFlowSnapshot(data.snapshot || data);
          if (docflowStatusEl) {
            docflowStatusEl.hidden = true;
          }
          return loadDocumentFlowPayments();
        })
        .catch(function (error) {
          if (docflowStatusEl) {
            docflowStatusEl.hidden = false;
            docflowStatusEl.textContent = error.message || "Не удалось загрузить документооборот";
            docflowStatusEl.className = "text-muted ai-text-error";
          }
        });
    }

    function startOrderPolling() {
      if (state.orderPollTimer) {
        clearInterval(state.orderPollTimer);
      }
      state.orderPollTimer = setInterval(function () {
        if (getActiveBillingTabId() !== "orders" && getActiveBillingTabId() !== "billing") {
          return;
        }
        loadOrders().catch(function () {});
      }, 600000);
    }

    function startDocflowPolling() {
      if (state.docflowPollTimer) {
        clearInterval(state.docflowPollTimer);
      }
      state.docflowPollTimer = setInterval(function () {
        if (getActiveBillingTabId() !== "documents") {
          return;
        }
        loadDocumentFlow().catch(function () {});
      }, 600000);
    }

    function renderOrdersList(ordersPayload) {
      if (!ordersTbody) {
        return;
      }
      var items = [];
      if (Array.isArray(ordersPayload)) {
        items = ordersPayload;
      } else if (ordersPayload && Array.isArray(ordersPayload.data)) {
        items = ordersPayload.data;
      } else if (ordersPayload && Array.isArray(ordersPayload.items)) {
        items = ordersPayload.items;
      }
      ordersTbody.innerHTML = "";
      setVisible(ordersEmptyEl, items.length === 0);
      items.forEach(function (order) {
        var tr = document.createElement("tr");
        tr.className = "ai-seo-billing-orders-row";
        var docsCell = document.createElement("td");
        docsCell.className = "ai-seo-billing-orders-docs-cell";
        renderDocumentButtons(order.id, order.documents || [], docsCell);
        var actionsCell = document.createElement("td");
        actionsCell.className = "ai-seo-billing-orders-actions-cell";
        var actionsWrap = document.createElement("div");
        actionsWrap.className = "ai-seo-billing-orders-actions";
        if (order.status === "awaiting_payment") {
          if (order.payer_type === "legal_entity") {
            var cancelBtn = document.createElement("button");
            cancelBtn.type = "button";
            cancelBtn.className = "ui-btn ui-btn--danger";
            cancelBtn.textContent = "Отменить";
            cancelBtn.addEventListener("click", function () {
              if (!window.confirm("Отменить заказ #" + order.id + "?")) {
                return;
              }
              BX.AIGenerator.api("seoBilling.orderCancel", { orderId: order.id })
                .then(function () {
                  loadOrders();
                })
                .catch(BX.AIGenerator.notifyApiError);
            });
            actionsWrap.appendChild(cancelBtn);
          }
          if (order.payment_method === "tbank_acquiring" || order.payer_type === "individual") {
            var syncBtn = document.createElement("button");
            syncBtn.type = "button";
            syncBtn.className = "ui-btn ui-btn--secondary";
            syncBtn.textContent = "Проверить оплату";
            syncBtn.addEventListener("click", function () {
              syncBtn.disabled = true;
              BX.AIGenerator.api("seoBilling.syncAcquiringPayment", { orderId: order.id })
                .then(function () {
                  return loadOrders({ enrich: true, refreshing: true });
                })
                .then(function () {
                  return loadOverview();
                })
                .catch(BX.AIGenerator.notifyApiError)
                .finally(function () {
                  syncBtn.disabled = false;
                });
            });
            actionsWrap.appendChild(syncBtn);
          }
        }
        actionsCell.appendChild(actionsWrap);
        var idTd = document.createElement("td");
        idTd.className = "ai-seo-billing-orders-id-cell";
        var idText = order.id || "—";
        if (idText !== "—") {
          var idSpan = document.createElement("span");
          idSpan.className = "ai-seo-billing-orders-id";
          idSpan.textContent = idText;
          idSpan.title = idText;
          idTd.appendChild(idSpan);
        } else {
          idTd.textContent = idText;
        }
        tr.appendChild(idTd);

        var invoiceTd = document.createElement("td");
        invoiceTd.className = "ai-seo-billing-orders-invoice-cell";
        invoiceTd.textContent = order.invoice_number || "—";
        tr.appendChild(invoiceTd);

        var profileTd = document.createElement("td");
        profileTd.textContent = formatOrderProfileLabel(order);
        tr.appendChild(profileTd);

        var statusTd = document.createElement("td");
        statusTd.className = "ai-seo-billing-orders-status-cell";
        statusTd.appendChild(renderOrderStatusPill(order));
        tr.appendChild(statusTd);

        [
          order.quantity != null ? String(order.quantity) : "—",
          order.total_rub != null ? formatRub(Math.round(Number(order.total_rub))) + " ₽" : "—"
        ].forEach(function (text) {
          var td = document.createElement("td");
          td.textContent = text;
          tr.appendChild(td);
        });
        tr.appendChild(docsCell);
        tr.appendChild(actionsCell);
        ordersTbody.appendChild(tr);
      });
    }

    function normalizeOrdersList(payload) {
      if (Array.isArray(payload)) {
        return payload;
      }
      if (payload && Array.isArray(payload.data)) {
        return payload.data;
      }
      if (payload && Array.isArray(payload.items)) {
        return payload.items;
      }
      return [];
    }

    function enrichOrdersList(items) {
      if (!items.length) {
        return Promise.resolve(items);
      }
      return Promise.all(
        items.map(function (order) {
          if (!order || !order.id) {
            return Promise.resolve(order);
          }
          return BX.AIGenerator.api("seoBilling.orderGet", { orderId: order.id })
            .then(function (data) {
              var fresh = data.order || {};
              if (fresh.status) {
                order.status = fresh.status;
              }
              if (fresh.payment_state) {
                order.payment_state = fresh.payment_state;
              }
              if (data.documents && data.documents.length) {
                order.documents = data.documents;
              } else if (fresh.documents) {
                order.documents = fresh.documents;
              }
              return order;
            })
            .catch(function () {
              return order;
            });
        })
      ).then(function () {
        return items;
      });
    }

    function loadOrders(options) {
      options = options || {};
      var statusFilter = billingRoot.querySelector("[data-ai-seo-billing-orders-status]");
      var query = { page: 1, per_page: 100 };
      if (statusFilter && statusFilter.value) {
        query.status = statusFilter.value;
      }
      if (refreshOrdersBtn && options.refreshing) {
        refreshOrdersBtn.disabled = true;
        refreshOrdersBtn.textContent = "Обновление…";
      }
      return BX.AIGenerator.api("seoBilling.ordersList", query)
        .then(function (data) {
          var items = normalizeOrdersList(data.orders || data);
          if (options.enrich) {
            return enrichOrdersList(items);
          }
          return items;
        })
        .then(function (items) {
          renderOrdersList(items);
        })
        .finally(function () {
          if (refreshOrdersBtn && options.refreshing) {
            refreshOrdersBtn.disabled = false;
            refreshOrdersBtn.textContent = "Обновить";
          }
        });
    }

    function loadOverview() {
      if (!billingConfigured) {
        setVisible(notConfiguredEl, true);
        setWalletAsideVisible(false);
        setBillingLoading(false);
        setVisible(contentEl, false);
        return Promise.resolve(null);
      }
      setVisible(notConfiguredEl, false);
      setWalletAsideVisible(true);
      setVisible(contentEl, true);
      setBillingLoading(true);
      var promise = BX.AIGenerator.api("seoBilling.overview")
        .then(function (data) {
          state.catalog = data.catalog;
          state.catalogMeta = data.catalog_meta || (data.catalog && data.catalog.meta) || {};
          state.wallet = data.wallet || data.balances || null;
          state.pipelines = data.pipelines || [];
          state.defaultPipelineCode = data.default_pipeline_code || "product_description";
          state.defaultPipelineVersion = data.default_pipeline_version || 1;
          state.tariffs = data.tariffs || data.offers || [];
          state.offers = state.tariffs;
          state.minimumDeposit = data.minimum_deposit || null;
          state.payment_profiles_error = data.payment_profiles_error || null;
          renderBalances(state.wallet, true);
          renderTariffs(state.tariffs);
          renderBillingCalculator(readBillingCalcQuery());
          renderPaymentProfiles(data.paymentProfiles || []);
          fillDocflowProfileSelect(data.paymentProfiles || []);
          setBillingLoading(false);
          applyBillingDeepLink();
          startOrderPolling();
          startDocflowPolling();
          initDocflowDateDefaults();
          return loadOrders();
        })
        .catch(function (error) {
          setBillingLoading(false);
          setVisible(contentEl, false);
          setWalletAsideVisible(false);
          setVisible(notConfiguredEl, true);
          if (notConfiguredEl) {
            notConfiguredEl.textContent =
              error.message || "SEO PRO не подключён. Перейдите на вкладку «Доступ».";
          }
        });
      return promise;
    }

    function handleBillingConfigured(access) {
      access = access || {};
      syncRegistrationContactsFromAccess(access);
      billingConfigured = BX.AIGenerator.isSeoProConfigured(access);
      if (billingConfigured) {
        return loadOverview().catch(BX.AIGenerator.notifyApiError);
      }
      setBillingLoading(false);
      setWalletAsideVisible(false);
      setVisible(contentEl, false);
      setVisible(notConfiguredEl, true);
      if (notConfiguredEl) {
        notConfiguredEl.textContent =
          "SEO PRO не подключён. Перейдите на вкладку «Доступ» и сохраните API key или получите ключ через регистрацию.";
      }
      return Promise.resolve(null);
    }

    function createOrderFromForm() {
      setOrderFormError("");
      setOrderStatus("", "");
      var profile = getSelectedOrderProfile();
      if (!profile) {
        setOrderStatus("Создайте или выберите профиль плательщика", "error");
        return;
      }
      if (isPaymentProfileArchived(profile)) {
        setOrderStatus("Профиль в архиве — выберите другой профиль", "error");
        return;
      }
      var qtyEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-quantity]") : null;
      var tierEl = orderFormEl ? orderFormEl.querySelector("[data-ai-seo-billing-tier]") : null;
      var formState = getOrderFormState();
      var qty = formState.quantity;
      if (!qty || qty < 1) {
        setOrderStatus("Укажите сумму пополнения", "error");
        return;
      }
      if (profile.type !== "individual" && profile.complete === false) {
        setOrderStatus("Дозаполните профиль перед выставлением счёта", "error");
        return;
      }
      var amountValidation = getOrderAmountValidation();
      if (!amountValidation.ok) {
        if (amountValidation.message) {
          setOrderStatus(amountValidation.message, "error");
        }
        return;
      }
      var payerType =
        profile.type === "individual"
          ? "individual"
          : profile.type === "individual_entrepreneur"
            ? "individual_entrepreneur"
            : "legal_entity";
      var order = {
        quantity: qty,
        payer_type: payerType,
        payment_profile_id: profile.id
      };
      if (tierEl && tierEl.value) {
        order.tier = tierEl.value;
      }
      if (savePaymentProfileInput && savePaymentProfileInput.checked) {
        order.save_payment_profile = true;
      }
      if (payerType === "individual") {
        order.payment_method = "tbank_acquiring";
      }
      if (qrPreviewEl) {
        qrPreviewEl.hidden = true;
        qrPreviewEl.innerHTML = "";
      }
      if (onlinePaymentEl) {
        onlinePaymentEl.hidden = true;
        onlinePaymentEl.innerHTML = "";
      }
      createOrderBtn.disabled = true;
      BX.AIGenerator.api("seoBilling.createOrder", { order: order })
        .then(function (data) {
          var created = data.order || data;
          var orderId = created.id;
          state.lastCreatedOrderId = orderId;
          var message =
            payerType === "individual"
              ? "Заказ #" + orderId + " создан. Оплатите онлайн (карта или СБП)."
              : "Заказ #" + orderId + " создан. Счёт: " + (created.invoice_number || "—");
          showOrderCreatedView(created, message);
          loadOrders();
          return loadOverview();
        })
        .catch(function (error) {
          setOrderStatus((error && error.message) || "Не удалось создать заказ", "error");
        })
        .finally(function () {
          syncCreateOrderButtonState();
        });
    }

    if (!billingRoot.__aiSeoBillingBonusPreviewBound) {
      billingRoot.__aiSeoBillingBonusPreviewBound = true;
      billingRoot.addEventListener("input", function (event) {
        if (event.target && event.target.matches("[data-ai-seo-billing-amount]")) {
          event.target.value = formatAmountRubInput(event.target.value);
          clearOrderTierForAutoPick();
          setOrderFormError("");
          syncOrderFormFromAmount();
        }
      });
      billingRoot.addEventListener("change", function (event) {
        if (event.target && event.target.matches("[data-ai-seo-billing-tier]")) {
          setOrderFormError("");
          syncOrderFormFromAmount();
        }
      });
    }

    if (tariffsToggleBtn && tariffsCollapsedEl && !tariffsToggleBtn.__aiBound) {
      tariffsToggleBtn.__aiBound = true;
      tariffsToggleBtn.addEventListener("click", function () {
        var open = tariffsCollapsedEl.classList.toggle("ai-billing-tariff-grid-collapsed--open");
        tariffsToggleBtn.textContent = open
          ? "Скрыть список тарифов ▴"
          : "Показать все тарифы и условия ▾";
      });
    }

    if (historyLinkEl && !historyLinkEl.__aiBound) {
      historyLinkEl.__aiBound = true;
      historyLinkEl.addEventListener("click", function (event) {
        event.preventDefault();
        var tabRoot = billingRoot.querySelector("[data-ai-tab-root]");
        var ordersBtn = tabRoot ? tabRoot.querySelector('[data-tab="orders"]') : null;
        if (ordersBtn) {
          ordersBtn.click();
        }
      });
    }

    document.addEventListener("ai:seo-wallet-updated", function (event) {
      if (event.detail && event.detail.wallet) {
        state.wallet = event.detail.wallet;
        renderBalances(state.wallet, true);
        renderBillingCalculator();
      }
    });

    if (profileFormEl) {
      var profileTypeEl = profileFormEl.querySelector("[data-ai-seo-billing-profile-type]");
      if (profileTypeEl) {
        profileTypeEl.addEventListener("change", function () {
          syncProfileFormTypeFields(profileTypeEl.value);
        });
        syncProfileFormTypeFields(profileTypeEl.value);
      }
      profileFormEl.querySelectorAll("[data-ai-seo-billing-numeric]").forEach(function (input) {
        input.addEventListener("input", function () {
          input.value = input.value.replace(/\D/g, "");
          input.classList.remove("ui-form-input--error");
          var errEl = getOrCreateProfileFieldErrorEl(input);
          if (errEl) {
            errEl.hidden = true;
            errEl.textContent = "";
          }
        });
      });
      profileFormEl.querySelectorAll("[data-ai-seo-billing-profile-field]").forEach(function (input) {
        var key = input.getAttribute("data-ai-seo-billing-profile-field");
        input.addEventListener("input", function () {
          input.classList.remove("ui-form-input--error");
          var errEl = getOrCreateProfileFieldErrorEl(input);
          if (errEl) {
            errEl.hidden = true;
            errEl.textContent = "";
          }
        });
        if (key === "contact_email" || key === "email") {
          input.addEventListener("blur", function () {
            validateProfileEmailInput(input);
          });
        }
        if (key === "phone") {
          BX.AIGenerator.bindRuMobilePhoneInput(input);
          input.addEventListener("blur", function () {
            if (String(input.value || "").trim()) {
              validateProfilePhoneInput(input);
            }
          });
        }
      });
    }

    var saveProfileBtn = billingRoot.querySelector("[data-ai-seo-billing-profile-save]");
    if (saveProfileBtn) {
      saveProfileBtn.addEventListener("click", function () {
        var fields = readProfileFormFields();
        var fieldErrors = validatePaymentProfileFields(fields);
        if (Object.keys(fieldErrors).length) {
          showProfileFieldErrors(fieldErrors);
          return;
        }
        clearProfileFieldErrors();
        var profileIdEl = profileFormEl && profileFormEl.querySelector("[data-ai-seo-billing-profile-id]");
        var profileId = profileIdEl ? profileIdEl.value.trim() : "";
        var payload = { fields: fields };
        if (profileId) {
          payload.profileId = profileId;
        }
        saveProfileBtn.disabled = true;
        BX.AIGenerator.api("seoBilling.paymentProfileSave", payload)
          .then(function () {
            BX.UI.Notification.Center.notify({ content: "Профиль сохранён", type: "success" });
            resetProfileForm();
            hideProfileForm();
            return loadOverview();
          })
          .catch(function (error) {
            var apiFieldErrors = parseProfileApiFieldErrors(error && error.message);
            if (Object.keys(apiFieldErrors).length) {
              showProfileFieldErrors(apiFieldErrors);
            } else {
              var statusEl = profilesStatusEl;
              if (statusEl) {
                statusEl.textContent = (error && error.message) || "Не удалось сохранить профиль";
                statusEl.hidden = false;
                statusEl.className = "text-muted ai-text-error";
              }
            }
          })
          .finally(function () {
            saveProfileBtn.disabled = false;
          });
      });
    }

    var resetProfileBtn = billingRoot.querySelector("[data-ai-seo-billing-profile-reset]");
    if (resetProfileBtn) {
      resetProfileBtn.addEventListener("click", function () {
        resetProfileForm();
        if ((state.paymentProfiles || []).length > 0) {
          hideProfileForm();
        }
      });
    }

    if (closeProfileBtn) {
      closeProfileBtn.addEventListener("click", function () {
        hideProfileForm();
      });
    }

    if (createProfileBtn) {
      createProfileBtn.addEventListener("click", function () {
        showProfileForm("create");
      });
    }

    if (orderProfileSelect) {
      orderProfileSelect.addEventListener("change", function () {
        setOrderFormError("");
        updateOrderUiForProfile();
      });
    }

    if (createOrderBtn) {
      createOrderBtn.addEventListener("click", createOrderFromForm);
    }

    var refreshOrdersBtn = billingRoot.querySelector("[data-ai-seo-billing-orders-refresh]");
    if (refreshOrdersBtn) {
      refreshOrdersBtn.addEventListener("click", function () {
        loadOrders({ enrich: true, refreshing: true }).catch(BX.AIGenerator.notifyApiError);
      });
    }

    var statusFilter = billingRoot.querySelector("[data-ai-seo-billing-orders-status]");
    if (statusFilter) {
      statusFilter.addEventListener("change", function () {
        loadOrders().catch(BX.AIGenerator.notifyApiError);
      });
    }

    billingRoot.querySelectorAll(".ai-seo-billing-tab-root .ui-tabs__tab[data-tab]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var tabId = btn.getAttribute("data-tab");
        syncBillingTabAside(tabId);
        if (tabId === "documents" && billingConfigured) {
          loadDocumentFlow().catch(BX.AIGenerator.notifyApiError);
        }
        if (tabId === "orders" && billingConfigured) {
          loadOrders({ enrich: true }).catch(BX.AIGenerator.notifyApiError);
        }
        if (tabId === "profiles" && billingConfigured) {
          syncRegistrationContactsFromAccess(accessStateSnapshot || {});
        }
      });
    });

    function onDocflowFiltersChange() {
      state.docflowPaymentsPage = 1;
      loadDocumentFlow().catch(BX.AIGenerator.notifyApiError);
    }

    var docflowRefreshBtn = billingRoot.querySelector("[data-ai-seo-billing-docflow-refresh]");
    if (docflowRefreshBtn) {
      docflowRefreshBtn.addEventListener("click", function () {
        loadDocumentFlow().catch(BX.AIGenerator.notifyApiError);
      });
    }
    if (docflowProfileSelect) {
      docflowProfileSelect.addEventListener("change", onDocflowFiltersChange);
    }
    if (docflowFromInput) {
      docflowFromInput.addEventListener("change", onDocflowFiltersChange);
    }
    if (docflowToInput) {
      docflowToInput.addEventListener("change", onDocflowFiltersChange);
    }

    seoAccessControls = BX.AIGenerator.initSeoBillingAccess(billingRoot, {
      billingMode: true,
      onAccessLoaded: function (access) {
        accessStateSnapshot = access || {};
        return handleBillingConfigured(access);
      },
      onConfigured: function () {
        BX.AIGenerator.api("seoAccess.get")
          .then(function (access) {
            accessStateSnapshot = access || {};
            return handleBillingConfigured(access);
          })
          .catch(function () {});
      }
    });
  };

  BX.AIGenerator.formatHistoryProvider = function (provider) {
    if (!provider || provider === "seo_pro") {
      return provider === "seo_pro" ? "SEO PRO" : "—";
    }
    return BX.AIGenerator.getProviderLabel(provider);
  };

  BX.AIGenerator.formatQueueJobLabel = function (jobRef) {
    if (jobRef && typeof jobRef === "object") {
      if (jobRef.label) {
        return jobRef.label;
      }
      jobRef = jobRef.id || jobRef.jobId || "";
    }
    var raw = String(jobRef || "");
    var match = raw.match(/^job-(\d+)$/i);
    if (match) {
      return "Задание-" + match[1];
    }
    if (/^\d+$/.test(raw)) {
      return "Задание-" + raw;
    }
    return raw || "—";
  };

  BX.AIGenerator.initHistoryRows = function () {
    var tbody = document.querySelector("[data-history-tbody]");
    if (!tbody) {
      return;
    }

    var filtersWrap = document.querySelector("[data-ai-history-filters]");
    var periodEl = document.querySelector("[data-ai-history-period]");
    var providerEl = document.querySelector("[data-ai-history-provider]");
    var modelEl = document.querySelector("[data-ai-history-model]");
    var userEl = document.querySelector("[data-ai-history-user]");
    var userWrap = document.querySelector("[data-ai-history-user-wrap]");
    if (userWrap && !BX.AIGenerator.isBitrixAdmin()) {
      userWrap.hidden = true;
    }
    var typeEl = document.querySelector("[data-ai-history-type]");
    var jobEl = document.querySelector("[data-ai-history-job]");
    var applyBtn = document.querySelector("[data-ai-history-apply]");
    var resetBtn = document.querySelector("[data-ai-history-reset]");
    var paginationEl = document.querySelector("[data-ai-history-pagination]");
    var pageSizeEl = document.querySelector("[data-ai-history-page-size]");
    var state = {
      page: 1,
      pageSize: pageSizeEl ? parseInt(pageSizeEl.value, 10) || 25 : 25,
      pageLoadReleased: false
    };

    function formatHistoryGenCell(row) {
      var total = Number(row.genTotal != null ? row.genTotal : (row.genCharged || 0) + (row.genBonus || 0));
      if (!(total > 0)) {
        return "—";
      }
      var label = formatGenAmount(total) + " ГЕН";
      if (Number(row.genBonus || 0) > 0) {
        label += ' <span class="text-muted">(бонус ' + formatGenAmount(row.genBonus) + ")</span>";
      }
      return label;
    }

    function isSeoProHistoryRow(row) {
      return row.provider === "seo_pro" || String(row.model || "").indexOf("SEO PRO") >= 0;
    }

    function reloadDashboardData() {
      if (typeof BX.AIGenerator.reloadDashboardChart === "function") {
        BX.AIGenerator.reloadDashboardChart();
      }
    }

    function fillSelect(selectEl, items, valueKey, labelKey) {
      if (!selectEl) {
        return;
      }
      selectEl.innerHTML = '<option value="">Все</option>';
      (items || []).forEach(function (item) {
        var option = document.createElement("option");
        if (typeof item === "string") {
          option.value = item;
          option.textContent = item;
        } else {
          option.value = String(item[valueKey]);
          option.textContent = item[labelKey];
        }
        selectEl.appendChild(option);
      });
      selectEl.value = "";
    }

    function getFiltersPayload() {
      return {
        periodDays: periodEl ? parseInt(periodEl.value, 10) : 0,
        provider: providerEl ? providerEl.value : "",
        model: modelEl ? modelEl.value : "",
        userId: userEl ? parseInt(userEl.value, 10) || 0 : 0,
        type: typeEl ? typeEl.value : "",
        jobId: jobEl ? parseInt(jobEl.value, 10) || 0 : 0
      };
    }

    function renderRows(items, meta) {
      meta = meta || {};
      tbody.innerHTML = "";
      if (!items.length) {
        var emptyText = "Записей не найдено";
        if ((meta.unfilteredTotal || 0) > 0 && (meta.total || 0) === 0) {
          emptyText =
            "По выбранным фильтрам записей нет (всего в истории: " +
            formatNumber(meta.unfilteredTotal) +
            "). Нажмите «Сбросить».";
        } else if ((meta.synced || 0) > 0) {
          emptyText = "Синхронизировано записей: " + meta.synced + ". Обновите фильтры.";
        }
        tbody.innerHTML =
          '<tr><td colspan="11" class="text-muted" style="padding:16px">' + emptyText + "</td></tr>";
        return;
      }

      items.forEach(function (row) {
        var tr = document.createElement("tr");
        tr.style.cursor = "pointer";
        var tokensCell = isSeoProHistoryRow(row)
          ? "—"
          : row.tokens > 0
            ? formatNumber(row.tokens)
            : "—";
        var genCellHtml = isSeoProHistoryRow(row) ? formatHistoryGenCell(row) : "—";
        var costCellHtml = BX.AIGenerator.formatHistoryCostCell(row);
        var jobLabel = row.jobLabel || (row.jobId > 0 ? BX.AIGenerator.formatQueueJobLabel(row.jobId) : "—");
        tr.innerHTML =
          "<td>" +
          row.id +
          "</td><td>" +
          jobLabel +
          "</td><td>" +
          (row.typeLabel || row.type || "—") +
          "</td><td>" +
          BX.AIGenerator.formatHistoryProvider(row.provider) +
          "</td><td>" +
          (row.model || "—") +
          "</td><td>" +
          tokensCell +
          "</td><td>" +
          genCellHtml +
          "</td><td>" +
          costCellHtml +
          "</td><td>" +
          (row.status || "—") +
          "</td><td>" +
          (row.user || "—") +
          "</td><td>" +
          (row.date || "—") +
          "</td>";
        tr.addEventListener("click", function () {
          setText("sp-prompt", row.product ? "Товар: " + row.product : "—");
          setText("sp-tokens", tokensCell);
          setText("sp-gen", genCellHtml.replace(/<[^>]+>/g, ""));
          setText("sp-cost", costCellHtml);
          setText(
            "sp-logs",
            [
              "ID: " + row.id,
              "Задание: " + jobLabel,
              "Тип: " + (row.typeLabel || row.type || "—"),
              "Провайдер: " + BX.AIGenerator.formatHistoryProvider(row.provider),
              "Модель: " + (row.model || "—"),
              "Статус: " + (row.status || "—"),
              "Дата: " + (row.date || "—")
            ].join("\n")
          );
          var overlay = document.querySelector('.ui-sidepanel-overlay[data-sidepanel="history"]');
          var panel = document.querySelector('.ui-sidepanel[data-sidepanel="history"]');
          if (overlay) {
            overlay.classList.add("ui-sidepanel-overlay--open");
          }
          if (panel) {
            panel.classList.add("ui-sidepanel--open");
          }
        });
        tbody.appendChild(tr);
      });
    }

    function renderPagination(meta) {
      if (!paginationEl) {
        return;
      }
      paginationEl.innerHTML = "";
      var total = meta.total || 0;
      var page = meta.page || 1;
      var pageSize = meta.pageSize || state.pageSize;
      var totalPages = meta.totalPages || 1;

      if (total <= 0) {
        paginationEl.hidden = true;
        return;
      }

      var from = (page - 1) * pageSize + 1;
      var to = Math.min(page * pageSize, total);
      var summary = document.createElement("span");
      summary.className = "ai-history-pagination__summary text-muted";
      summary.textContent = "Показано " + from + "–" + to + " из " + formatNumber(total);
      paginationEl.appendChild(summary);

      function appendButton(label, targetPage, disabled, active) {
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-history-pagination__page";
        btn.textContent = label;
        btn.disabled = disabled;
        if (active) {
          btn.classList.add("ai-history-pagination__page--active");
        }
        btn.addEventListener("click", function () {
          state.page = targetPage;
          loadHistory();
        });
        paginationEl.appendChild(btn);
      }

      appendButton("Назад", page - 1, page <= 1, false);

      var startPage = Math.max(1, page - 2);
      var endPage = Math.min(totalPages, page + 2);
      if (startPage > 1) {
        appendButton("1", 1, false, page === 1);
        if (startPage > 2) {
          var dots = document.createElement("span");
          dots.className = "ai-history-pagination__dots text-muted";
          dots.textContent = "…";
          paginationEl.appendChild(dots);
        }
      }
      for (var p = startPage; p <= endPage; p++) {
        appendButton(String(p), p, false, p === page);
      }
      if (endPage < totalPages) {
        if (endPage < totalPages - 1) {
          var dotsEnd = document.createElement("span");
          dotsEnd.className = "ai-history-pagination__dots text-muted";
          dotsEnd.textContent = "…";
          paginationEl.appendChild(dotsEnd);
        }
        appendButton(String(totalPages), totalPages, false, page === totalPages);
      }

      appendButton("Вперёд", page + 1, page >= totalPages, false);
      paginationEl.hidden = false;
    }

    function loadHistory() {
      if (!BX.AIGenerator.isModuleMode()) {
        return window.__aiAppDataPromise.then(function (data) {
          renderRows(data.history || []);
          renderPagination({
            total: (data.history || []).length,
            page: 1,
            pageSize: state.pageSize,
            totalPages: 1
          });
        });
      }

      tbody.innerHTML =
        '<tr><td colspan="11" class="text-muted" style="padding:16px">Загрузка…</td></tr>';

      var payload = Object.assign({}, getFiltersPayload(), {
        page: state.page,
        pageSize: state.pageSize
      });

      return BX.AIGenerator.api("history.list", payload)
        .then(function (data) {
          renderRows(data.items || [], data);
          renderPagination(data);
        })
        .catch(function (error) {
          tbody.innerHTML =
            '<tr><td colspan="11" class="text-muted" style="padding:16px">' +
            (error.message || "Ошибка загрузки") +
            "</td></tr>";
          if (paginationEl) {
            paginationEl.hidden = true;
          }
        });
    }

    function loadFilters() {
      if (!BX.AIGenerator.isModuleMode()) {
        return window.__aiAppDataPromise.then(function (data) {
          var models = {};
          var users = {};
          var types = {};
          (data.history || []).forEach(function (row) {
            if (row.model) {
              models[row.model] = true;
            }
            if (row.user) {
              users[row.user] = row.user;
            }
            if (row.type) {
              types[row.type] = row.type;
            }
          });
          fillSelect(modelEl, Object.keys(models).sort());
          fillSelect(
            userEl,
            Object.keys(users).map(function (name) {
              return { id: name, label: name };
            }),
            "id",
            "label"
          );
          fillSelect(
            typeEl,
            Object.keys(types).map(function (type) {
              return { id: type, label: type };
            }),
            "id",
            "label"
          );
          return loadHistory();
        });
      }

      return BX.AIGenerator.api("history.filters")
        .then(function (data) {
          fillSelect(
            providerEl,
            (data.providers || []).map(function (providerId) {
              return {
                id: providerId,
                label: BX.AIGenerator.formatHistoryProvider(providerId)
              };
            }),
            "id",
            "label"
          );
          fillSelect(modelEl, data.models || []);
          if (data.canFilterByUser === false || !BX.AIGenerator.isBitrixAdmin()) {
            if (userWrap) {
              userWrap.hidden = true;
            }
          } else {
            fillSelect(userEl, data.users || [], "id", "label");
          }
          fillSelect(typeEl, data.types || [], "id", "label");
          fillSelect(jobEl, data.jobs || [], "id", "label");
          return loadHistory();
        })
        .catch(function () {
          return loadHistory();
        });
    }

    if (resetBtn) {
      resetBtn.addEventListener("click", function () {
        if (periodEl) {
          periodEl.value = "0";
        }
        if (providerEl) {
          providerEl.value = "";
        }
        if (modelEl) {
          modelEl.value = "";
        }
        if (userEl) {
          userEl.value = "";
        }
        if (typeEl) {
          typeEl.value = "";
        }
        if (jobEl) {
          jobEl.value = "";
        }
        state.page = 1;
        loadHistory();
        reloadDashboardData();
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener("click", function () {
        state.page = 1;
        loadHistory();
        reloadDashboardData();
      });
    }

    if (pageSizeEl) {
      pageSizeEl.addEventListener("change", function () {
        state.pageSize = parseInt(pageSizeEl.value, 10) || 25;
        state.page = 1;
        loadHistory();
      });
    }

    if (filtersWrap) {
      filtersWrap.querySelectorAll("select").forEach(function (select) {
        select.addEventListener("keydown", function (event) {
          if (event.key === "Enter") {
            state.page = 1;
            loadHistory();
            reloadDashboardData();
          }
        });
      });
    }

    BX.AIGenerator.waitForPageLoad(loadFilters());
  };

  BX.AIGenerator.initQueuePreviewModal = function () {
    if (document.body._queuePreviewModalReady) {
      return;
    }
    document.body._queuePreviewModalReady = true;
    document.querySelectorAll("[data-ai-queue-preview-close]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var modal = document.querySelector("[data-ai-queue-preview-modal]");
        if (modal) {
          modal.hidden = true;
          modal.classList.remove("ai-queue-preview-modal--open");
        }
        window.__aiQueuePreviewState = null;
        BX.AIGenerator.setQueuePreviewSaveStatus("");
      });
    });

    var saveBtn = document.querySelector("[data-ai-queue-preview-save]");
    if (saveBtn && !saveBtn._queuePreviewSaveBound) {
      saveBtn._queuePreviewSaveBound = true;
      saveBtn.addEventListener("click", function () {
        BX.AIGenerator.saveQueuePreviewResult();
      });
    }
  };

  BX.AIGenerator.setQueuePreviewSaveStatus = function (message, type) {
    var el = document.querySelector("[data-ai-queue-preview-save-status]");
    if (!el) {
      return;
    }
    if (!message) {
      el.textContent = "";
      el.hidden = true;
      el.className = "ai-queue-preview-modal__status text-muted";
      return;
    }
    el.textContent = message;
    el.hidden = false;
    el.className = "ai-queue-preview-modal__status text-muted";
    if (type === "success") {
      el.className = "ai-queue-preview-modal__status ui-alert ui-alert--success";
    } else if (type === "error") {
      el.className = "ai-queue-preview-modal__status ui-alert ui-alert--danger";
    }
  };

  BX.AIGenerator.saveQueuePreviewResult = function () {
    var state = window.__aiQueuePreviewState;
    if (!state || !state.jobId || !state.itemId) {
      BX.AIGenerator.notify("Нет данных предпросмотра для сохранения", "error");
      return Promise.resolve();
    }
    if (!BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.notify("Сохранение доступно только в установленном модуле", "info");
      return Promise.resolve();
    }

    var saveBtn = document.querySelector("[data-ai-queue-preview-save]");
    if (saveBtn) {
      saveBtn.disabled = true;
    }
    BX.AIGenerator.setQueuePreviewSaveStatus("Сохранение…");

    return BX.AIGenerator.api("queue.previewSave", {
      jobId: state.jobId,
      itemId: state.itemId
    })
      .then(function (result) {
        result = result || {};
        var fieldLabel = result.fieldLabel || "Результат";
        var productName = result.elementName || state.data.elementName || "товар";
        var message = fieldLabel + " сохранён в карточку товара «" + productName + "».";
        BX.AIGenerator.setQueuePreviewSaveStatus(message, "success");
        BX.UI.Notification.Center.notify({ content: message, type: "success" });

        if (state.data) {
          state.data.before = result.before != null ? result.before : state.data.before;
          var modal = document.querySelector("[data-ai-queue-preview-modal]");
          var bodyEl = modal ? modal.querySelector(".ai-queue-preview-modal__body") : null;
          if (bodyEl) {
            BX.AIGenerator.applyPreviewPanel(bodyEl, state.data);
          }
        }
      })
      .catch(function (error) {
        var errText = error.message || "Не удалось сохранить результат";
        BX.AIGenerator.setQueuePreviewSaveStatus(errText, "error");
        BX.AIGenerator.notify(errText, "error");
      })
      .finally(function () {
        if (saveBtn) {
          saveBtn.disabled = false;
        }
      });
  };

  BX.AIGenerator.initQueueList = function () {
    var tbody = document.querySelector("[data-ai-queue-tbody]");
    if (!tbody) {
      return;
    }

    var paginationEl = document.querySelector("[data-ai-queue-pagination]");
    var pageSizeEl = document.querySelector("[data-ai-queue-page-size]");
    var statusFilter = document.querySelector("[data-ai-queue-status-filter]");
    var refreshStatusBtn = document.querySelector("[data-ai-queue-refresh-status]");
    var queueState = {
      page: 1,
      pageSize: pageSizeEl ? parseInt(pageSizeEl.value, 10) || 25 : 25,
      pageLoadRegistered: false
    };

    function renderQueuePagination(meta) {
      if (!paginationEl) {
        return;
      }
      paginationEl.innerHTML = "";
      var total = meta.total || 0;
      var page = meta.page || 1;
      var pageSize = meta.pageSize || queueState.pageSize;
      var totalPages = meta.totalPages || 1;
      if (total <= 0) {
        paginationEl.hidden = true;
        return;
      }
      var from = (page - 1) * pageSize + 1;
      var to = Math.min(page * pageSize, total);
      var summary = document.createElement("span");
      summary.className = "ai-history-pagination__summary text-muted";
      summary.textContent = "Показано " + from + "–" + to + " из " + formatNumber(total);
      paginationEl.appendChild(summary);

      function appendButton(label, targetPage, disabled, active) {
        var btn = document.createElement("button");
        btn.type = "button";
        btn.className = "ai-history-pagination__page";
        btn.textContent = label;
        btn.disabled = disabled;
        if (active) {
          btn.classList.add("ai-history-pagination__page--active");
        }
        btn.addEventListener("click", function () {
          queueState.page = targetPage;
          loadQueueList();
        });
        paginationEl.appendChild(btn);
      }

      appendButton("Назад", page - 1, page <= 1, false);
      appendButton(String(page), page, true, true);
      appendButton("Вперёд", page + 1, page >= totalPages, false);
      paginationEl.hidden = false;
    }

    function loadQueueList() {
      if (!BX.AIGenerator.isModuleMode()) {
        renderJobs([]);
        return Promise.resolve();
      }
      BX.AIGenerator._queueListLoaded = false;
      tbody.innerHTML = "";
      setQueueEmptyHint("loading");
      var payload = {
        page: queueState.page,
        pageSize: queueState.pageSize,
        status: statusFilter ? statusFilter.value : ""
      };
      var promise = BX.AIGenerator.api("queue.list", payload)
        .then(function (data) {
          renderJobs(data.items || []);
          renderQueuePagination(data);
        })
        .catch(function (error) {
          BX.AIGenerator._queueListLoaded = true;
          tbody.innerHTML =
            '<tr><td colspan="10" class="text-muted" style="padding:16px">' +
            (error.message || "Не удалось загрузить очередь") +
            "</td></tr>";
          setQueueEmptyHint("hidden");
          if (paginationEl) {
            paginationEl.hidden = true;
          }
        });
      if (!queueState.pageLoadRegistered) {
        queueState.pageLoadRegistered = true;
        BX.AIGenerator.waitForPageLoad(promise);
      }
      return promise;
    }

    BX.AIGenerator.reloadQueueList = loadQueueList;

    function setQueueEmptyHint(mode) {
      var emptyHint = document.querySelector("[data-ai-queue-filter-empty]");
      if (!emptyHint) {
        return;
      }
      emptyHint.classList.remove("ai-queue-empty-hint--loading");
      emptyHint.removeAttribute("data-ai-queue-loading");
      if (mode === "loading") {
        emptyHint.textContent = "Идёт обновление данных, подождите.";
        emptyHint.classList.add("ai-queue-empty-hint--loading");
        emptyHint.setAttribute("data-ai-queue-loading", "1");
        emptyHint.hidden = false;
        return;
      }
      emptyHint.textContent = "Нет заданий с выбранным статусом";
      if (mode === "hidden") {
        emptyHint.hidden = true;
      }
    }

    function statusPillClass(status) {
      if (status === "done") {
        return "ai-status-pill--ok";
      }
      if (status === "skipped") {
        return "ai-status-pill--muted";
      }
      if (status === "error") {
        return "ai-status-pill--error";
      }
      return "ai-status-pill--pending";
    }

    function isSeoQueueJob(job) {
      return !!(job && (job.seoMode === true || String(job.model || "").indexOf("SEO PRO") >= 0));
    }

    function formatQueueStatusLabel(status, statusCode) {
      var code = String(statusCode || status || "").toLowerCase();
      var map = {
        running: "В процессе",
        pending: "В очереди",
        done: "Выполнено",
        skipped: "Пропущено",
        error: "Ошибка",
        cancelled: "Отменено",
        пропущено: "Пропущено",
        "в процессе": "В процессе",
        "в работе": "В процессе",
        выполнено: "Выполнено",
        готово: "Выполнено",
        ошибка: "Ошибка",
        отменено: "Отменено",
        ожидает: "В очереди"
      };
      if (map[code]) {
        return map[code];
      }
      return status || statusCode || "—";
    }

    var queueTableColgroup =
      '<col class="ai-queue-col-check" />' +
      '<col class="ai-queue-col-expand" />' +
      '<col class="ai-queue-col-id" />' +
      '<col class="ai-queue-col-type" />' +
      '<col class="ai-queue-col-provider" />' +
      '<col class="ai-queue-col-progress" />' +
      '<col class="ai-queue-col-status" />' +
      '<col class="ai-queue-col-date-start" />' +
      '<col class="ai-queue-col-date-end" />' +
      '<col class="ai-queue-col-log" />';

    function formatQueueDate(value) {
      return value ? String(value) : "—";
    }

    function resolveQueueStatusDisplay(entity, isSeo) {
      var status = entity.statusCode || entity.status || "";
      if (isSeo && status === "error") {
        return {
          statusCode: "running",
          statusLabel: "В процессе",
          log: "Генерация выполняется дольше чем обычно, напишите в Техническую поддержку",
          pillClass: "ai-status-pill--pending"
        };
      }
      return {
        statusCode: status,
        statusLabel: formatQueueStatusLabel(entity.status, status),
        log: entity.log || "—",
        pillClass: statusPillClass(status)
      };
    }

    function escapeAttr(value) {
      return String(value || "")
        .replace(/&/g, "&amp;")
        .replace(/"/g, "&quot;")
        .replace(/</g, "&lt;");
    }

    function escapeHtml(value) {
      return String(value || "")
        .replace(/&/g, "&amp;")
        .replace(/"/g, "&quot;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;");
    }

    function renderQueueProductLinks(product) {
      var links = [];
      if (product.publicUrl) {
        links.push(
          '<a class="ai-queue-detail__link" href="' +
            escapeAttr(product.publicUrl) +
            '" target="_blank" rel="noopener noreferrer">На сайте</a>'
        );
      }
      if (product.adminUrl) {
        links.push(
          '<a class="ai-queue-detail__link" href="' +
            escapeAttr(product.adminUrl) +
            '" target="_blank" rel="noopener noreferrer">В админке</a>'
        );
      }
      if (!links.length) {
        return "";
      }
      return '<span class="ai-queue-detail__links">' + links.join("") + "</span>";
    }

    function renderQueueProductRows(products, isSeoJob, job) {
      job = job || {};
      return (products || [])
        .map(function (product) {
          var billingLine = BX.AIGenerator.formatQueueSeoBilling(product.seoBilling);
          var productDisplay = resolveQueueStatusDisplay(product, isSeoJob);
          var previewAction =
            job.isPreview && product.hasPreviewResult
            ? '<button type="button" class="ui-btn ui-btn--secondary js-queue-preview-result" data-queue-preview-job="' +
              escapeAttr(job.id || "") +
              '" data-queue-preview-item="' +
              product.id +
              '">Посмотреть результат</button>'
            : "";
          return (
            '<tr class="ai-queue-detail__product" data-queue-item-status="' +
            productDisplay.statusCode +
            '">' +
            "<td>" +
            (isSeoJob
              ? ""
              : '<input type="checkbox" class="js-queue-product-check" value="' +
                product.id +
                '" aria-label="Выбрать товар ' +
                escapeAttr(product.name) +
                '" />') +
            "</td>" +
            "<td></td>" +
            '<td colspan="4">' +
            '<div class="ai-queue-detail__product-main"><span class="ai-queue-detail__name">' +
            escapeAttr(product.name) +
            "</span>" +
            renderQueueProductLinks(product) +
            (billingLine
              ? '<span class="ai-queue-detail__billing text-muted">' + billingLine + "</span>"
              : "") +
            "</div></td>" +
            '<td><span class="ai-status-pill ' +
            productDisplay.pillClass +
            '">' +
            productDisplay.statusLabel +
            '</span></td><td></td><td></td><td class="text-muted ai-queue-detail__log">' +
            previewAction +
            (productDisplay.log === "—" && !previewAction ? "" : (previewAction && productDisplay.log !== "—" ? "<br />" : "")) +
            (productDisplay.log === "—" ? "" : escapeAttr(productDisplay.log)) +
            "</td></tr>"
          );
        })
        .join("");
    }

    function fillQueueDetailProducts(detailRow, products, isSeoJob) {
      var productsBody = detailRow.querySelector(".ai-queue-detail__products tbody");
      if (!productsBody) {
        return;
      }
      var tbody = document.querySelector("[data-ai-queue-tbody]");
      var jobId = detailRow.getAttribute("data-queue-job-id") || "";
      var job = tbody && tbody._queueJobsById ? tbody._queueJobsById[jobId] || { id: jobId } : { id: jobId };
      productsBody.innerHTML =
        renderQueueProductRows(products, isSeoJob, job) ||
        '<tr><td colspan="10" class="text-muted">Нет товаров</td></tr>';
      detailRow.dataset.itemsLoaded = "1";
      BX.AIGenerator.initQueueBulkActions();
      BX.AIGenerator.initQueueProductActions();
      if (BX.AIGenerator.refreshQueueStatusFilter) {
        BX.AIGenerator.refreshQueueStatusFilter();
      }
    }

    function loadQueueDetailProducts(detailRow, job) {
      if (!detailRow || detailRow.dataset.itemsLoaded === "1" || detailRow.dataset.itemsLoading === "1") {
        return;
      }
      detailRow.dataset.itemsLoading = "1";
      var productsBody = detailRow.querySelector(".ai-queue-detail__products tbody");
      if (productsBody) {
        productsBody.innerHTML =
          '<tr><td colspan="10" class="text-muted" style="padding:12px">Загрузка товаров…</td></tr>';
      }
      BX.AIGenerator.api("queue.items", {
        jobId: job.id,
        iblockId: job.iblockId || 0
      })
        .then(function (data) {
          delete detailRow.dataset.itemsLoading;
          fillQueueDetailProducts(detailRow, data.items || [], isSeoQueueJob(job));
        })
        .catch(function (error) {
          delete detailRow.dataset.itemsLoading;
          if (productsBody) {
            productsBody.innerHTML =
              '<tr><td colspan="10" class="text-muted" style="padding:12px">' +
              (error.message || "Не удалось загрузить товары") +
              "</td></tr>";
          }
        });
    }

    BX.AIGenerator.loadQueueDetailProducts = loadQueueDetailProducts;

    function renderJobs(jobs) {
      tbody.innerHTML = "";
      tbody._queueJobsById = {};
      (jobs || []).forEach(function (job) {
        tbody._queueJobsById[job.id] = job;
        var detailId = "queue-detail-" + job.id;
        var isSeoJob = isSeoQueueJob(job);
        var jobDisplay = resolveQueueStatusDisplay(job, isSeoJob);
        var jobLabel = BX.AIGenerator.formatQueueJobLabel(job);
        var tr = document.createElement("tr");
        tr.setAttribute("data-queue-status", jobDisplay.statusCode);
        tr.setAttribute("data-queue-provider", isSeoJob ? "seo" : "other");
        tr.innerHTML =
          (isSeoJob
            ? "<td></td>"
            : '<td><input type="checkbox" class="js-queue-row-check" value="' +
              job.id +
              '" aria-label="Выбрать ' +
              escapeAttr(jobLabel) +
              '" /></td>') +
          '<td><button type="button" class="ai-queue-expand" data-ai-queue-expand aria-expanded="false" aria-controls="' +
          detailId +
          '" title="Показать товары">▸</button></td>' +
          "<td>" +
          escapeHtml(jobLabel) +
          "</td><td>" +
          escapeHtml(job.type || "—") +
          "</td><td>" +
          BX.AIGenerator.formatHistoryProvider(job.provider) +
          '</td><td style="min-width:160px"><div class="ai-progress"><div class="ai-progress__bar"><div class="ai-progress__fill" style="width:' +
          (job.progress || 0) +
          '%"></div></div></div></td><td><span class="ai-status-pill ' +
          jobDisplay.pillClass +
          '">' +
          escapeHtml(jobDisplay.statusLabel) +
          '</span></td><td class="text-muted ai-queue-col-date-start">' +
          formatQueueDate(job.dateStart || job.dateCreate) +
          '</td><td class="text-muted ai-queue-col-date-end">' +
          formatQueueDate(job.dateEnd) +
          '</td><td class="text-muted">' +
          escapeHtml(jobDisplay.log) +
          "</td>";
        tbody.appendChild(tr);

        var detailTr = document.createElement("tr");
        detailTr.className = "ai-queue-detail-row";
        detailTr.id = detailId;
        detailTr.setAttribute("data-queue-detail", "");
        detailTr.setAttribute("data-queue-job-id", job.id);
        detailTr.setAttribute("data-queue-iblock-id", String(job.iblockId || 0));
        detailTr.hidden = true;
        detailTr.innerHTML =
          '<td colspan="10" class="ai-queue-detail-row__cell"><div class="ai-queue-detail"><div class="ai-queue-detail__head"><div class="ai-queue-detail__title">Детализация по товарам</div></div><table class="adm-list-table ai-queue-detail__products"><colgroup>' +
          queueTableColgroup +
          '</colgroup><tbody><tr><td colspan="10" class="text-muted" style="padding:12px">Раскройте задание для загрузки списка товаров</td></tr></tbody></table></div></td>';
        tbody.appendChild(detailTr);
      });
      var emptyHint = document.querySelector("[data-ai-queue-filter-empty]");
      if (emptyHint) {
        emptyHint.classList.remove("ai-queue-empty-hint--loading");
        emptyHint.removeAttribute("data-ai-queue-loading");
        var hasJobs = (jobs || []).length > 0;
        emptyHint.hidden = hasJobs;
        if (!hasJobs) {
          emptyHint.textContent = "Нет заданий с выбранным статусом";
        }
      }
      BX.AIGenerator.initQueueBulkActions();
      BX.AIGenerator.initQueueProductActions();
      BX.AIGenerator._queueListLoaded = true;
      if (BX.AIGenerator.refreshQueueStatusFilter) {
        BX.AIGenerator.refreshQueueStatusFilter();
      }
    }

    if (BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.initQueuePreviewModal();
      if (pageSizeEl) {
        pageSizeEl.addEventListener("change", function () {
          queueState.pageSize = parseInt(pageSizeEl.value, 10) || 25;
          queueState.page = 1;
          loadQueueList();
        });
      }
      if (statusFilter) {
        statusFilter.addEventListener("change", function () {
          queueState.page = 1;
          loadQueueList();
        });
      }
      if (refreshStatusBtn) {
        refreshStatusBtn.addEventListener("click", function () {
          if (!BX.AIGenerator.isModuleMode()) {
            return;
          }
          refreshStatusBtn.disabled = true;
          BX.AIGenerator.api("queue.refreshStatus", {})
            .then(function () {
              loadQueueList();
            })
            .catch(function (error) {
              BX.AIGenerator.notify(error.message || "Не удалось обновить статус заданий", "error");
            })
            .then(function () {
              refreshStatusBtn.disabled = false;
            });
        });
      }
      loadQueueList();
      return;
    }

    BX.AIGenerator.initQueuePreviewModal();
    renderJobs([]);
  };

  BX.AIGenerator.initImageGalleryDemo = function () {
    var btn = document.querySelector('[data-ai-image-generate]');
    if (!btn) {
      return;
    }
    btn.addEventListener("click", function () {
      btn.disabled = true;
      var grid = document.querySelector("[data-ai-image-grid]");
      if (grid) {
        grid.innerHTML = '<div class="ai-skeleton-card"></div><div class="ai-skeleton-card"></div>';
      }
      setTimeout(function () {
        window.__aiAppDataPromise.then(function (data) {
          if (!grid) {
            btn.disabled = false;
            return;
          }
          grid.innerHTML = "";
          (data.images || []).forEach(function (img) {
            var card = document.createElement("div");
            card.className = "ai-gallery-card";
            card.innerHTML =
              '<div class="ai-gallery-card__img">Превью · ' +
              img.label +
              '</div><div class="ai-gallery-card__body"><div class="text-muted">' +
              img.model +
              " · " +
              img.style +
              '</div><div class="ai-gallery-card__actions"><button type="button" class="ui-btn ui-btn--secondary">Скачать</button><button type="button" class="ui-btn ui-btn--primary">Применить</button><button type="button" class="ui-btn ui-btn--light">Regenerate</button></div></div>';
            grid.appendChild(card);
          });
          btn.disabled = false;
          BX.UI.Notification.Center.notify({ content: "Изображения сгенерированы (демо)", type: "success" });
        });
      }, 1200);
    });
  };

  BX.AIGenerator.initQueueStatusFilter = function () {
    var filter = document.querySelector("[data-ai-queue-status-filter]");
    var tbody = document.querySelector("[data-ai-queue-tbody]");
    var emptyHint = document.querySelector("[data-ai-queue-filter-empty]");
    if (!filter || !tbody) {
      return;
    }
    if (BX.AIGenerator.isModuleMode() && typeof BX.AIGenerator.reloadQueueList === "function") {
      return;
    }
    function applyFilter() {
      if (!BX.AIGenerator._queueListLoaded) {
        return;
      }
      if (emptyHint && emptyHint.getAttribute("data-ai-queue-loading") === "1") {
        emptyHint.classList.remove("ai-queue-empty-hint--loading");
        emptyHint.removeAttribute("data-ai-queue-loading");
        emptyHint.textContent = "Нет заданий с выбранным статусом";
      }
      var status = filter.value;
      var visible = 0;
      tbody.querySelectorAll("tr[data-queue-status]").forEach(function (row) {
        var show = !status || row.getAttribute("data-queue-status") === status;
        var btn = row.querySelector("[data-ai-queue-expand]");
        var detail = btn ? document.getElementById(btn.getAttribute("aria-controls")) : null;
        row.hidden = !show;
        if (detail) {
          var visibleProducts = 0;
          detail.querySelectorAll(".ai-queue-detail__product").forEach(function (productRow) {
            var productStatus = productRow.getAttribute("data-queue-item-status");
            var showProduct = !status || productStatus === status;
            productRow.hidden = !showProduct;
            if (showProduct) {
              visibleProducts++;
            }
          });
          var productsEmpty = detail.querySelector("[data-ai-queue-products-empty]");
          if (!productsEmpty) {
            productsEmpty = document.createElement("div");
            productsEmpty.className = "text-muted ai-queue-detail__products-empty";
            productsEmpty.setAttribute("data-ai-queue-products-empty", "1");
            productsEmpty.textContent = "Нет товаров с выбранным статусом";
            var productsTable = detail.querySelector(".ai-queue-detail__products");
            if (productsTable && productsTable.parentNode) {
              productsTable.parentNode.appendChild(productsEmpty);
            }
          }
          if (productsEmpty) {
            productsEmpty.hidden = !status || visibleProducts > 0;
          }
          detail.hidden = !show || btn.getAttribute("aria-expanded") !== "true";
        }
        if (show) {
          visible++;
        }
      });
      if (emptyHint) {
        emptyHint.hidden = visible > 0;
      }
    }
    filter.addEventListener("change", applyFilter);
    BX.AIGenerator.refreshQueueStatusFilter = applyFilter;
    applyFilter();
  };

  BX.AIGenerator.initQueueDetails = function () {
    var tbody = document.querySelector("[data-ai-queue-tbody]");
    if (!tbody || tbody._queueDetailsBound) {
      return;
    }
    tbody._queueDetailsBound = true;
    tbody.addEventListener("click", function (e) {
      var btn = e.target.closest("[data-ai-queue-expand]");
      if (!btn) {
        return;
      }
      var detail = document.getElementById(btn.getAttribute("aria-controls"));
      if (!detail) {
        return;
      }
      var expanded = btn.getAttribute("aria-expanded") === "true";
      if (expanded) {
        btn.setAttribute("aria-expanded", "false");
        btn.textContent = "▸";
        btn.title = "Показать товары";
        detail.hidden = true;
        return;
      }

      btn.setAttribute("aria-expanded", "true");
      btn.textContent = "▾";
      btn.title = "Скрыть товары";
      detail.hidden = false;

      var job = (tbody._queueJobsById || {})[detail.getAttribute("data-queue-job-id")];
      if (job && detail.dataset.itemsLoaded !== "1" && BX.AIGenerator.loadQueueDetailProducts) {
        BX.AIGenerator.loadQueueDetailProducts(detail, job);
      }
    });
  };

  BX.AIGenerator.initQueueBulkActions = function () {
    var master = document.querySelector("[data-ai-queue-check-all]");
    var tbody = document.querySelector("[data-ai-queue-tbody]");
    var restartBtn = document.querySelector("[data-ai-queue-restart]");
    var cancelBtn = document.querySelector("[data-ai-queue-cancel]");
    var countEl = document.querySelector("[data-ai-queue-selected-count]");
    if (!tbody) {
      return;
    }

    function getRowBoxes() {
      return tbody.querySelectorAll(".js-queue-row-check");
    }

    function getProductBoxes() {
      return tbody.querySelectorAll(".js-queue-product-check");
    }

    function getSelectedJobIds() {
      var ids = [];
      getRowBoxes().forEach(function (box) {
        if (box.checked) {
          ids.push(box.value);
        }
      });
      return ids;
    }

    function getSelectedProductIds() {
      var ids = [];
      getProductBoxes().forEach(function (box) {
        if (box.checked && !box.closest(".ai-queue-detail__product[hidden]")) {
          ids.push(parseInt(box.value, 10));
        }
      });
      return ids.filter(function (id) {
        return id > 0;
      });
    }

    function isCancellableQueueStatus(status) {
      return status === "pending" || status === "running";
    }

    function hasCancellableSelection() {
      var canCancel = false;
      getRowBoxes().forEach(function (box) {
        if (!box.checked) {
          return;
        }
        var row = box.closest("tr[data-queue-status]");
        if (row && isCancellableQueueStatus(row.getAttribute("data-queue-status"))) {
          canCancel = true;
        }
      });
      if (canCancel) {
        return true;
      }
      getProductBoxes().forEach(function (box) {
        if (!box.checked || box.closest(".ai-queue-detail__product[hidden]")) {
          return;
        }
        var productRow = box.closest(".ai-queue-detail__product");
        if (productRow && isCancellableQueueStatus(productRow.getAttribute("data-queue-item-status"))) {
          canCancel = true;
        }
      });
      return canCancel;
    }

    function sync() {
      var boxes = getRowBoxes();
      var selectedJobs = getSelectedJobIds();
      var selectedProducts = getSelectedProductIds();
      var hasSelection = selectedJobs.length > 0 || selectedProducts.length > 0;

      if (restartBtn) {
        restartBtn.disabled = !hasSelection;
      }
      if (cancelBtn) {
        cancelBtn.disabled = !hasCancellableSelection();
      }
      if (countEl) {
        if (selectedProducts.length > 0 && selectedJobs.length === 0) {
          countEl.textContent =
            "выбрано " +
            selectedProducts.length +
            " " +
            BX.AIGenerator.pluralizeProducts(selectedProducts.length);
        } else if (selectedJobs.length > 0 && selectedProducts.length === 0) {
          countEl.textContent = "выбрано " + selectedJobs.length + " задач";
        } else if (hasSelection) {
          countEl.textContent =
            "выбрано " +
            selectedJobs.length +
            " задач, " +
            selectedProducts.length +
            " " +
            BX.AIGenerator.pluralizeProducts(selectedProducts.length);
        } else {
          countEl.textContent = "выбрано 0 задач";
        }
      }
      if (master) {
        master.checked = boxes.length > 0 && selectedJobs.length === boxes.length;
        master.indeterminate = selectedJobs.length > 0 && selectedJobs.length < boxes.length;
      }
    }

    BX.AIGenerator.syncQueueBulkSelection = sync;

    if (!tbody._queueBulkBound) {
      tbody._queueBulkBound = true;
      tbody.addEventListener("change", function (e) {
        if (
          e.target.classList.contains("js-queue-row-check") ||
          e.target.classList.contains("js-queue-product-check")
        ) {
          sync();
        }
      });
      if (master) {
        master.addEventListener("change", function () {
          getRowBoxes().forEach(function (box) {
            box.checked = master.checked;
          });
          getProductBoxes().forEach(function (box) {
            box.checked = master.checked;
          });
          sync();
        });
      }
    }

    function runQueueAction(action, payload, successText) {
      if (!BX.AIGenerator.isModuleMode()) {
        BX.UI.Notification.Center.notify({
          content: successText,
          type: "success",
          duration: 3000
        });
        return;
      }
      BX.AIGenerator.api(action, payload)
        .then(function () {
          BX.UI.Notification.Center.notify({ content: successText, type: "success" });
          BX.AIGenerator.initQueueList();
        })
        .catch(function (error) {
          BX.UI.Notification.Center.notify({ content: error.message, type: "error" });
        });
    }

    if (restartBtn && !restartBtn._bound) {
      restartBtn._bound = true;
      restartBtn.addEventListener("click", function () {
        var productIds = getSelectedProductIds();
        var jobIds = getSelectedJobIds();
        if (productIds.length) {
          runQueueAction(
            "queue.restartItems",
            { ids: productIds },
            "Перезапуск генерации для выбранных товаров поставлен в очередь"
          );
          return;
        }
        if (jobIds.length) {
          runQueueAction(
            "queue.restart",
            { ids: jobIds },
            "Перезапуск генерации поставлен в очередь"
          );
        }
      });
    }
    if (cancelBtn && !cancelBtn._bound) {
      cancelBtn._bound = true;
      cancelBtn.addEventListener("click", function () {
        var productIds = getSelectedProductIds();
        var jobIds = getSelectedJobIds();
        if (productIds.length) {
          runQueueAction(
            "queue.cancelItems",
            { ids: productIds },
            "Отмена генерации для выбранных товаров отправлена"
          );
          return;
        }
        if (jobIds.length) {
          runQueueAction("queue.cancel", { ids: jobIds }, "Отмена генерации отправлена");
        }
      });
    }

    sync();
  };

  BX.AIGenerator.showQueuePreviewResult = function (jobId, itemId) {
    if (!BX.AIGenerator.isModuleMode()) {
      return;
    }
    BX.AIGenerator.api("queue.previewResult", { jobId: jobId, itemId: itemId })
      .then(function (data) {
        var modal = document.querySelector("[data-ai-queue-preview-modal]");
        var titleEl = document.querySelector("[data-ai-queue-preview-title]");
        var bodyEl = modal ? modal.querySelector(".ai-queue-preview-modal__body") : null;
        if (!modal || !bodyEl) {
          BX.AIGenerator.notify("Не удалось открыть окно предпросмотра", "error");
          return;
        }
        if (titleEl) {
          titleEl.textContent =
            (data.jobLabel || BX.AIGenerator.formatQueueJobLabel(jobId)) +
            " — " +
            (data.elementName || "товар");
        }
        BX.AIGenerator.applyPreviewPanel(bodyEl, data);
        window.__aiQueuePreviewState = {
          jobId: jobId,
          itemId: itemId,
          data: data
        };
        var saveBtn = document.querySelector("[data-ai-queue-preview-save]");
        if (saveBtn) {
          saveBtn.disabled = !BX.AIGenerator.normalizeGeneratedContent(data.content || "");
        }
        BX.AIGenerator.setQueuePreviewSaveStatus("");
        modal.hidden = false;
        modal.classList.add("ai-queue-preview-modal--open");
      })
      .catch(function (error) {
        BX.AIGenerator.notify(error.message || "Не удалось загрузить результат предпросмотра", "error");
      });
  };

  BX.AIGenerator.initQueueProductActions = function () {
    var tbody = document.querySelector("[data-ai-queue-tbody]");
    if (!tbody || tbody._queueProductsBound) {
      return;
    }
    tbody._queueProductsBound = true;
    tbody.addEventListener("click", function (e) {
      var previewBtn = e.target.closest(".js-queue-preview-result");
      if (!previewBtn) {
        return;
      }
      e.preventDefault();
      BX.AIGenerator.showQueuePreviewResult(
        previewBtn.getAttribute("data-queue-preview-job"),
        parseInt(previewBtn.getAttribute("data-queue-preview-item"), 10) || 0
      );
    });
    tbody.addEventListener("change", function (e) {
      if (!e.target.classList.contains("js-queue-product-check")) {
        return;
      }
      var productRow = e.target.closest(".ai-queue-detail__product");
      if (!productRow) {
        return;
      }
      var detailRow = productRow.closest("tr[data-queue-detail]");
      if (!detailRow) {
        return;
      }
      var jobRow = detailRow.previousElementSibling;
      if (!jobRow) {
        return;
      }
      var rowBox = jobRow.querySelector(".js-queue-row-check");
      var boxes = detailRow.querySelectorAll(".js-queue-product-check");
      if (!rowBox || !boxes.length) {
        return;
      }
      var checkedCount = 0;
      boxes.forEach(function (box) {
        if (box.checked) {
          checkedCount++;
        }
      });
      rowBox.checked = checkedCount === boxes.length;
      rowBox.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
      if (BX.AIGenerator.syncQueueBulkSelection) {
        BX.AIGenerator.syncQueueBulkSelection();
      }
    });
  };

  BX.AIGenerator.initQueueDemo = function () {
    if (BX.AIGenerator.isModuleMode()) {
      return;
    }
    var bar = document.querySelector("[data-queue-progress]");
    if (!bar) {
      return;
    }
    BX.AIGenerator.runProgressDemo("[data-queue-progress]", "[data-queue-label]", {
      target: 87,
      duration: 5000,
      textFn: function (v) {
        return "Общий прогресс: " + v + "% · Текущий товар: #502 · ETA: ~3 мин";
      }
    });
  };

  BX.AIGenerator.parseWikiXmlSections = function (xmlDoc) {
    var urlset = xmlDoc && xmlDoc.querySelector ? xmlDoc.querySelector("urlset") : null;
    if (!urlset) {
      return [];
    }

    function getDirectChild(parent, tagName) {
      var child = parent.firstElementChild;
      while (child) {
        if (child.tagName && child.tagName.toLowerCase() === tagName) {
          return child.textContent ? child.textContent.trim() : "";
        }
        child = child.nextElementSibling;
      }
      return "";
    }

    function isSafeDocUrl(url) {
      return /^https?:\/\//i.test(String(url || "").trim());
    }

    function parseUrlNode(node) {
      if (!node || node.tagName.toLowerCase() !== "url") {
        return null;
      }

      var name = getDirectChild(node, "name");
      var locRaw = getDirectChild(node, "loc");
      var loc = isSafeDocUrl(locRaw) ? locRaw : "";
      var childNodes = [];
      var child = node.firstElementChild;
      while (child) {
        if (child.tagName && child.tagName.toLowerCase() === "url") {
          childNodes.push(child);
        }
        child = child.nextElementSibling;
      }

      if (!childNodes.length) {
        if (!name || !loc) {
          return null;
        }
        return { name: name, loc: loc };
      }

      var children = [];
      childNodes.forEach(function (childNode) {
        var parsed = parseUrlNode(childNode);
        if (parsed && parsed.loc && !parsed.children) {
          children.push({ name: parsed.name, loc: parsed.loc });
        }
      });

      if (!name && !children.length) {
        return null;
      }

      var item = { name: name, loc: loc };
      if (children.length) {
        item.children = children;
      }
      return item;
    }

    var sections = [];
    var node = urlset.firstElementChild;
    while (node) {
      if (node.tagName && node.tagName.toLowerCase() === "url") {
        var section = parseUrlNode(node);
        if (section) {
          sections.push(section);
        }
      }
      node = node.nextElementSibling;
    }
    return sections;
  };

  BX.AIGenerator.fetchDocsWikiTree = function () {
    if (BX.AIGenerator.isModuleMode()) {
      return BX.AIGenerator.api("docs.wikiTree").then(function (data) {
        return (data && data.sections) || [];
      });
    }

    return fetch("https://bot-gena.ru/wiki.xml", { credentials: "omit", cache: "no-cache" })
      .then(function (response) {
        if (!response.ok) {
          throw new Error("wiki.xml недоступен");
        }
        return response.text();
      })
      .then(function (text) {
        var doc = new DOMParser().parseFromString(text, "application/xml");
        if (doc.querySelector("parsererror")) {
          throw new Error("Некорректный формат wiki.xml");
        }
        return BX.AIGenerator.parseWikiXmlSections(doc);
      });
  };

  BX.AIGenerator.initDocsTree = function () {
    var root = document.querySelector("[data-ai-docs-tree]");
    if (!root || root._docsTreeBound) {
      return;
    }
    BX.AIGenerator.removeSharewareBanners();
    root._docsTreeBound = true;

    var loadingEl = root.querySelector("[data-ai-docs-tree-loading]");
    var listEl = root.querySelector("[data-ai-docs-tree-list]");

    function showError(message) {
      message = String(message || "").trim();
      if (!message) {
        return;
      }
      if (loadingEl) {
        loadingEl.hidden = true;
      }
      if (listEl) {
        listEl.hidden = true;
      }
      if (typeof BX !== "undefined" && BX.UI && BX.UI.Notification) {
        BX.UI.Notification.Center.notify({
          content: message,
          type: "warning"
        });
      }
    }

    function renderLeaf(item) {
      var li = document.createElement("li");
      var link = document.createElement("a");
      link.className = "ai-docs-tree__link";
      link.href = item.loc;
      link.target = "_blank";
      link.rel = "noopener noreferrer";
      link.textContent = item.name || item.loc;
      li.appendChild(link);
      return li;
    }

    function renderSection(section) {
      var li = document.createElement("li");
      li.className = "ai-docs-tree__item";
      var children = section.children || [];
      var loc = String(section.loc || "").trim();
      var name = String(section.name || "").trim();

      if (children.length) {
        if (loc) {
          var sectionLink = document.createElement("a");
          sectionLink.className = "ai-docs-tree__link ai-docs-tree__link--section";
          sectionLink.href = loc;
          sectionLink.target = "_blank";
          sectionLink.rel = "noopener noreferrer";
          sectionLink.textContent = name;
          li.appendChild(sectionLink);
        } else if (name) {
          var sectionTitle = document.createElement("span");
          sectionTitle.className = "ai-docs-tree__section-title";
          sectionTitle.textContent = name;
          li.appendChild(sectionTitle);
        }

        var nestedList = document.createElement("ul");
        nestedList.className = "ai-docs-tree__list ai-docs-tree__list--nested";
        children.forEach(function (child) {
          nestedList.appendChild(renderLeaf(child));
        });
        li.appendChild(nestedList);
        return li;
      }

      if (loc) {
        return renderLeaf(section);
      }

      return li;
    }

    function renderTree(sections) {
      if (!listEl) {
        return;
      }
      listEl.innerHTML = "";
      (sections || []).forEach(function (section) {
        var item = renderSection(section);
        if (item) {
          listEl.appendChild(item);
        }
      });

      if (!listEl.children.length) {
        showError("Оглавление документации пусто");
        return;
      }

      if (loadingEl) {
        loadingEl.hidden = true;
      }
      listEl.hidden = false;
    }

    BX.AIGenerator.fetchDocsWikiTree()
      .then(renderTree)
      .catch(function (error) {
        showError((error && error.message) || "Не удалось загрузить оглавление документации");
      });
  };

    BX.AIGenerator.initModuleHealthCheck = function () {
    if (!BX.AIGenerator.isModuleMode()) {
      var main = document.querySelector(".ai-generator-module__main");
      if (main && !document.querySelector("[data-ai-demo-warning]")) {
        var alert = document.createElement("div");
        alert.className = "ui-alert ui-alert--warning";
        alert.setAttribute("data-ai-demo-warning", "1");
        alert.style.marginBottom = "16px";
        alert.textContent =
          "Демо-режим: модуль не подключён к Bitrix API. Данные не сохраняются в базу.";
        main.insertBefore(alert, main.firstChild);
      }
      return;
    }

    BX.AIGenerator.api("system.status")
      .then(function (status) {
        window.__aiDbStatus = status;
        if (status.shareware) {
          BX.AIGenerator.applySharewareUi(status.shareware);
        }
        var jobs = status.tables && status.tables.hcaig_jobs ? status.tables.hcaig_jobs.rows : 0;
        var history =
          status.tables && status.tables.hcaig_history ? status.tables.hcaig_history.rows : 0;
        if (!window.__aiSharewareLocked && jobs === 0 && history === 0) {
          console.info("[AIGenerator] БД модуля пуста. После генерации здесь должны появиться записи.", status);
        }
      })
      .catch(function (error) {
        console.warn("[AIGenerator] system.status:", error.message || error);
      });
  };

  BX.ready(function () {
    BX.AIGenerator.bootstrapPageLoading();
    BX.AIGenerator.initSharewareFromConfig();
    window.__aiAppDataPromise = window.__aiAppDataPromise || loadAppData();
    if (BX.AIGenerator.getCurrentAppPage() === "seo" && BX.AIGenerator.isModuleMode()) {
      BX.AIGenerator.waitForPageLoad(window.__aiAppDataPromise);
    }

    BX.AIGenerator.initHelpTooltips(document);
    BX.AIGenerator.initModuleHealthCheck();
    BX.AIGenerator.initTabs(document);
    BX.AIGenerator.initSidepanel();
    BX.AIGenerator.initSeoWizard(document);
    BX.AIGenerator.initSettingsOpenRouter(document);
    BX.AIGenerator.initIblockList();
    BX.AIGenerator.initIblockContext();
    BX.AIGenerator.initOpenRouterModels(document);
    BX.AIGenerator.initIblockSections();
    BX.AIGenerator.initProductSearch();
    document.addEventListener("ai:products-changed", BX.AIGenerator.updateTargetProductsCount);
    document.addEventListener("ai:sections-changed", BX.AIGenerator.updateTargetProductsCount);
    window.__aiAppDataPromise.then(function () {
      BX.AIGenerator.updateTargetProductsCount();
    });
    BX.AIGenerator.initResultPreviewBlocks(document);
    BX.AIGenerator.initGenTypeFieldMap(document);
    BX.AIGenerator.initTextVolumeVisibility(document);
    BX.AIGenerator.initGenerationPromptTemplates();
    BX.AIGenerator.initCostEstimator(document);
    BX.AIGenerator.initPromptParams(document);
    BX.AIGenerator.initSeoMode(document);
    BX.AIGenerator.initSeoPipelineSelectors(document);
    BX.AIGenerator.initPropertyMapping(document);
    BX.AIGenerator.initPromptAutosave();
    BX.AIGenerator.initStyleCards();
    BX.AIGenerator.initBulkTable();
    BX.AIGenerator.initDashboard();
    BX.AIGenerator.initDocsTree();
    BX.AIGenerator.initGenerationWorkflow();
    BX.AIGenerator.initGenerationActions();
    BX.AIGenerator.initHistoryRows();
    BX.AIGenerator.initQueueList();
    BX.AIGenerator.initQueueStatusFilter();
    BX.AIGenerator.initQueueDetails();
    BX.AIGenerator.initQueueBulkActions();
    BX.AIGenerator.initQueueProductActions();
    BX.AIGenerator.initQueueDemo();
    if (document.querySelector("[data-ai-seo-billing-root]")) {
      BX.AIGenerator.initSeoBilling(document);
    }
    if (document.querySelector("[data-ai-seo-pro-access-embed]")) {
      BX.AIGenerator.initSeoBillingAccess(document, {
        accessRoot: document.querySelector("[data-ai-seo-pro-access-embed]"),
        onAccessLoaded: function (access) {
          window.__aiSeoProConfigured = BX.AIGenerator.isSeoProConfigured(access);
          window.__aiSeoRegistrationPending = BX.AIGenerator.isSeoProRegistrationPending(access);
          window.__aiSeoApiKeyConfigured = access.seo_api_key_configured === true;
          BX.AIGenerator.syncSeoProStep3Workspace();
          BX.AIGenerator.syncSeoProStatusBadge();
          BX.AIGenerator.syncGenerationActionsState();
        },
        onConfigured: function () {
          window.__aiSeoRegistrationPending = false;
          BX.AIGenerator.refreshProviderKeyState().then(function () {
            BX.AIGenerator.syncSeoProStep3Workspace();
            BX.AIGenerator.syncSeoProStatusBadge();
            BX.AIGenerator.syncGenerationActionsState();
            document.dispatchEvent(new CustomEvent("ai:settings-changed"));
          });
        }
      });
    }

    BX.AIGenerator.schedulePageLoadFinalize();
  });
})();
