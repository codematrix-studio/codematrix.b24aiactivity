<?php
/**
 * One-click pairing endpoint: hands the HMAC secret to the gateway against a one-time code.
 *
 * POST /api/mcp/pair.php  {"token": "..."}
 */
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

// Locate bitrix prolog
$prologPaths = [
    $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php',
];

$loaded = false;
foreach ($prologPaths as $path) {
    if (file_exists($path)) {
        require_once($path);
        $loaded = true;
        break;
    }
}

if (!$loaded) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['status' => 'error', 'message' => 'Unable to locate Bitrix kernel prolog.'], JSON_UNESCAPED_UNICODE);
    exit;
}

use Bitrix\Main\Loader;
use Mcp\Gateway\Service\PairingService;
use Mcp\Gateway\Service\SecurityService;

header('Content-Type: application/json; charset=UTF-8');

// The service talks UTF-8; a windows-1251 site gets converted at this border (CharsetService).
function mcp_from_utf8($value)
{
    return \Mcp\Gateway\Service\CharsetService::fromService($value);
}

function mcp_json_out(array $response): void
{
    \Mcp\Gateway\Service\CharsetService::jsonOut($response);
}

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    mcp_json_out(['status' => 'error', 'message' => 'Only POST is accepted.']);
    exit;
}

if (!Loader::includeModule('yurich.bxmcp')) {
    http_response_code(500);
    mcp_json_out(['status' => 'error', 'message' => 'Module yurich.bxmcp is not installed.']);
    exit;
}

$input = json_decode((string)file_get_contents('php://input'), true);
$token = is_array($input) ? (string)($input['token'] ?? '') : '';
if ($token === '' || strlen($token) > 128) {
    http_response_code(400);
    mcp_json_out(['status' => 'error', 'message' => 'Pairing code is required.']);
    exit;
}

try {
    mcp_json_out(['status' => 'success', 'data' => PairingService::redeem($token)]);
} catch (\Bitrix\Main\SystemException $e) {
    // the module's own short messages ("Wrong pairing code."); a database or file system exception is a
    // SystemException too, so its text is replaced with a neutral line and kept in the event log
    http_response_code(403);
    mcp_json_out(['status' => 'error', 'message' => SecurityService::publicError($e)]);
} catch (\Throwable $e) {
    http_response_code(500);
    mcp_json_out(['status' => 'error', 'message' => 'Pairing failed. Press "Connect" in the module settings again.']);
}
