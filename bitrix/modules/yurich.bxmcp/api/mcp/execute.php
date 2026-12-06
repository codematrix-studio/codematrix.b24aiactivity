<?php
/**
 * Thin entry point: the real code lives in the module (endpoints/execute.php), so updating the
 * module updates this endpoint too. Do not edit; it is replaced with the module.
 */
$mcpRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
foreach (['/local/modules/yurich.bxmcp/endpoints/execute.php', '/bitrix/modules/yurich.bxmcp/endpoints/execute.php'] as $mcpRel) {
    if (is_file($mcpRoot . $mcpRel)) {
        require $mcpRoot . $mcpRel;
        return;
    }
}
http_response_code(500);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['status' => 'error', 'message' => 'Module files not found: reinstall the module.'], JSON_UNESCAPED_UNICODE);
