(function (window, document) {
  "use strict";

  const script = document.currentScript;
  const match = script?.src.match(/\/bitrix\/js\/([^/]+)\//);

  window.WdAi = window.WdAi || {};
  if (match) {
    window.WdAi.moduleId = match[1];
  }
})(window, document);
