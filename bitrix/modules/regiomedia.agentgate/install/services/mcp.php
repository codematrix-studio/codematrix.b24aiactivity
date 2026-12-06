<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.
// Адрес MCP «Агентского шлюза». Ни сессий, ни статистики, ни проверки прав посетителя:
// вход только по ключу агента.
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('STOP_STATISTICS', true);
define('NOT_CHECK_PERMISSIONS', true);
define('DisableEventsCheck', true);
define('PUBLIC_AJAX_MODE', true);
define('BX_SECURITY_SESSION_VIRTUAL', true);

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (!\Bitrix\Main\Loader::includeModule('regiomedia.agentgate')) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"jsonrpc":"2.0","error":{"code":5030,"message":"Module is not installed"}}';
    exit;
}

\Regiomedia\AgentGate\Mcp\Server::run();
