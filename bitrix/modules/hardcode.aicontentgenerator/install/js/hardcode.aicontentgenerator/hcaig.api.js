(function () {
  "use strict";

  var cachedConfig = null;

  function readConfigFromDom() {
    var node = document.getElementById("hcaig-app-config");
    if (!node || !node.textContent) {
      return null;
    }
    try {
      return JSON.parse(node.textContent);
    } catch (error) {
      return null;
    }
  }

  function readConfigFromBody() {
    var body = document.body;
    if (!body) {
      return null;
    }
    var raw = body.getAttribute("data-hcaig-config");
    if (!raw) {
      return null;
    }
    try {
      return JSON.parse(raw);
    } catch (error) {
      return null;
    }
  }

  function mergeSharewareIntoConfig(config) {
    if (!config || config.shareware) {
      return config;
    }
    var sources = [readConfigFromDom(), readConfigFromBody()];
    for (var i = 0; i < sources.length; i++) {
      if (sources[i] && sources[i].shareware) {
        config.shareware = sources[i].shareware;
        break;
      }
    }
    return config;
  }

  function resolveConfig() {
    if (cachedConfig && cachedConfig.ajaxUrl) {
      return mergeSharewareIntoConfig(cachedConfig);
    }

    if (window.HCAIG_CONFIG && window.HCAIG_CONFIG.ajaxUrl) {
      cachedConfig = mergeSharewareIntoConfig(window.HCAIG_CONFIG);
      window.HCAIG_CONFIG = cachedConfig;
      return cachedConfig;
    }

    var fromDom = readConfigFromDom();
    if (fromDom && fromDom.ajaxUrl) {
      window.HCAIG_CONFIG = fromDom;
      cachedConfig = fromDom;
      return cachedConfig;
    }

    var fromBody = readConfigFromBody();
    if (fromBody && fromBody.ajaxUrl) {
      window.HCAIG_CONFIG = fromBody;
      cachedConfig = fromBody;
      return cachedConfig;
    }

    return null;
  }

  function parseJsonResponse(response) {
    return response.text().then(function (text) {
      var trimmed = (text || "").trim();
      if (!trimmed) {
        throw new Error("Пустой ответ сервера");
      }
      try {
        return JSON.parse(trimmed);
      } catch (error) {
        if (trimmed.indexOf("<!DOCTYPE") !== -1 || trimmed.indexOf("<html") !== -1) {
          throw new Error("Сервер вернул HTML вместо JSON. Проверьте установку модуля и авторизацию.");
        }
        throw new Error("Некорректный JSON-ответ сервера");
      }
    });
  }

  function apiRequest(action, payload) {
    var config = resolveConfig();
    if (!config || !config.ajaxUrl) {
      return Promise.reject(new Error("HCAIG_CONFIG не задан. Обновите страницу модуля."));
    }

    payload = payload || {};
    payload.action = action;
    payload.sessid = config.sessid;

    function appendFormValue(body, key, value) {
      if (value === undefined || value === null) {
        return;
      }
      if (Array.isArray(value)) {
        value.forEach(function (item) {
          if (item === undefined || item === null) {
            return;
          }
          body.append(key + "[]", item);
        });
        return;
      }
      if (typeof value === "object") {
        var isMapOfArrays = Object.keys(value).every(function (subKey) {
          return Array.isArray(value[subKey]);
        });
        if (isMapOfArrays) {
          Object.keys(value).forEach(function (subKey) {
            (value[subKey] || []).forEach(function (item) {
              if (item === undefined || item === null) {
                return;
              }
              body.append(key + "[" + subKey + "][]", item);
            });
          });
          return;
        }
        body.append(key, JSON.stringify(value));
        return;
      }
      body.append(key, value);
    }

    var body = new URLSearchParams();
    Object.keys(payload).forEach(function (key) {
      appendFormValue(body, key, payload[key]);
    });

    return fetch(config.ajaxUrl, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
      body: body.toString(),
      credentials: "same-origin"
    })
      .then(function (response) {
        return parseJsonResponse(response).then(function (json) {
          if (!response.ok && json && json.error) {
            throw new Error(json.error);
          }
          return json;
        });
      })
      .then(function (json) {
        if (!json || !json.success) {
          var message = (json && json.error) || "API error";
          var err = new Error(message);
          if (json && json.paymentRequired) {
            err.paymentRequired = true;
            err.billingUrl = json.billingUrl || "";
            err.wallet = json.wallet || null;
            err.deficitGen = json.deficitGen != null ? json.deficitGen : null;
            err.neededGen = json.neededGen != null ? json.neededGen : null;
            err.availableTotal = json.availableTotal != null ? json.availableTotal : null;
            err.suggestedOffer = json.suggestedOffer || null;
          }
          throw err;
        }
        return json.data;
      });
  }

  window.HCAIG_resolveConfig = resolveConfig;
  window.HCAIG_API = apiRequest;
})();
