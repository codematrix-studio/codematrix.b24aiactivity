<?php
/**
 * Direct HTTP endpoint for Bitrix MCP Gateway.
 *
 * Can be called directly as: POST /api/mcp/execute
 */
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);
// a server-to-server call: the session (and the author the module acts as) lives in this request only,
// no session cookie is sent back, so nobody can carry the authorisation into the administrative part
if (!defined('BX_SECURITY_SESSION_VIRTUAL')) {
    define('BX_SECURITY_SESSION_VIRTUAL', true);
}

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
use Mcp\Gateway\Service\AccessService;
use Mcp\Gateway\Service\ActionRouter;
use Mcp\Gateway\Service\ActivityService;
use Mcp\Gateway\Service\ActorService;
use Mcp\Gateway\Service\CatalogReportService;
use Mcp\Gateway\Service\DiscountService;
use Mcp\Gateway\Service\ElementService;
use Mcp\Gateway\Service\FileService;
use Mcp\Gateway\Service\FormService;
use Mcp\Gateway\Service\HlblockService;
use Mcp\Gateway\Service\IblockService;
use Mcp\Gateway\Service\MediaService;
use Mcp\Gateway\Service\OfferService;
use Mcp\Gateway\Service\OrderService;
use Mcp\Gateway\Service\PageService;
use Mcp\Gateway\Service\PriceService;
use Mcp\Gateway\Service\PriceTableService;
use Mcp\Gateway\Service\PropertyBulkService;
use Mcp\Gateway\Service\SchemaService;
use Mcp\Gateway\Service\SectionService;
use Mcp\Gateway\Service\SecurityService;
use Mcp\Gateway\Service\SeoService;
use Mcp\Gateway\Service\ShopSettingsService;
use Mcp\Gateway\Service\SiteService;
use Mcp\Gateway\Service\StockService;
use Mcp\Gateway\Service\UserService;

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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Nothing about the module or its version without a key: the service asks a signed ping for that
    http_response_code(405);
    header('Allow: POST');
    // plain ASCII and no module classes: the module is not loaded yet at this point
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed. Only POST is accepted.']);
    exit;
}

if (!Loader::includeModule('yurich.bxmcp')) {
    http_response_code(500);
    mcp_json_out(['status' => 'error', 'message' => 'Module yurich.bxmcp is not installed.']);
    exit;
}

$timestamp = (int)($_SERVER['HTTP_X_MCP_TIMESTAMP'] ?? 0);
$signature = (string)($_SERVER['HTTP_X_MCP_SIGNATURE'] ?? '');
$rawBody = (string)file_get_contents('php://input');

if (empty($timestamp) || empty($signature)) {
    http_response_code(401);
    mcp_json_out([
        'status' => 'error',
        'message' => 'Missing security headers: X-MCP-Timestamp and X-MCP-Signature.'
    ]);
    exit;
}

// Validate HMAC & Replay Attack
$validation = SecurityService::validateRequest($rawBody, $timestamp, $signature);
if (!$validation['valid']) {
    // one answer for every reason (no key, wrong address, old timestamp, repeat): the reason stays in the event log
    http_response_code(403);
    mcp_json_out(['status' => 'error', 'message' => 'Access denied.']);
    exit;
}

$payload = mcp_from_utf8(json_decode($rawBody, true));
if (!is_array($payload) || empty($payload['action'])) {
    http_response_code(400);
    mcp_json_out(['status' => 'error', 'message' => "Invalid JSON payload. 'action' is required."]);
    exit;
}

$action = (string)$payload['action'];
$params = (array)($payload['params'] ?? []);

// Changes carry the name of the service user "Ассистент bxmcp" (or the one chosen in the settings)
ActorService::actAsFor($action);

try {
    switch ($action) {
        case 'ping':
            // the module version is told to a signed request only
            $arModuleVersion = [];
            $versionFile = (string)Loader::getLocal('modules/yurich.bxmcp/install/version.php');
            if ($versionFile !== '' && is_file($versionFile)) {
                include $versionFile;
            }
            $data = [
                'status' => 'pong',
                'timestamp' => time(),
                'bitrix_version' => defined('SM_VERSION') ? SM_VERSION : 'unknown',
                'php_version' => PHP_VERSION,
                'module' => 'yurich.bxmcp',
                'module_version' => (string)($arModuleVersion['VERSION'] ?? ''),
                // the active sites of this installation: a purchase in the service covers a number of them
                'sites' => \Mcp\Gateway\Service\RobotsService::installSites(),
            ];
            break;

        case 'get_iblocks':
            $data = IblockService::getIblocks();
            break;

        case 'get_iblock_schema':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = IblockService::getIblockSchema((int)$params['iblock_id']);
            break;

        // Elements
        case 'create_element':
            if (empty($params['iblock_id']) || empty($params['fields'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'fields' are required"]);
                exit;
            }
            $data = ElementService::createElement(
                (int)$params['iblock_id'],
                (array)$params['fields'],
                (array)($params['properties'] ?? []),
                true,
                isset($params['active']) ? (bool)$params['active'] : null
            );
            break;

        case 'get_element':
            if (empty($params['iblock_id']) || empty($params['element_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'element_id' are required"]);
                exit;
            }
            $data = ElementService::getElement((int)$params['iblock_id'], (int)$params['element_id']);
            break;

        case 'update_element':
            if (empty($params['iblock_id']) || empty($params['element_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'element_id' are required"]);
                exit;
            }
            $data = ElementService::updateElement(
                (int)$params['iblock_id'],
                (int)$params['element_id'],
                (array)($params['fields'] ?? []),
                (array)($params['properties'] ?? []),
                ['redirect_old_url' => $params['redirect_old_url'] ?? true]
            );
            break;

        case 'delete_element':
            if (empty($params['iblock_id']) || empty($params['element_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'element_id' are required"]);
                exit;
            }
            $data = ElementService::deleteElement((int)$params['iblock_id'], (int)$params['element_id']);
            break;

        case 'list_elements':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = ElementService::listElements(
                (int)$params['iblock_id'],
                (array)($params['filter'] ?? []),
                (int)($params['limit'] ?? 20),
                (int)($params['page'] ?? 1)
            );
            break;

        // E-Commerce Price Update
        case 'update_price':
            if (empty($params['iblock_id']) || !isset($params['price']) || empty($params['product'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'product', and 'price' are required"]);
                exit;
            }
            $data = PriceService::updatePrice(
                (int)$params['iblock_id'],
                $params['product'],
                (float)$params['price'],
                isset($params['currency']) && is_scalar($params['currency']) && (string)$params['currency'] !== '' ? (string)$params['currency'] : null,
                !empty($params['include_suspicious'])
            );
            break;

        case 'restore_prices':
            if (empty($params['iblock_id']) || empty($params['items']) || !is_array($params['items'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'items' are required"]);
                exit;
            }
            $data = PriceService::restorePrices((int)$params['iblock_id'], (array)$params['items'], $params['tag'] ?? null);
            break;

        case 'bulk_update_prices':
            if (empty($params['iblock_id']) || empty($params['mode']) || !isset($params['value']) || !is_numeric($params['value'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'mode' and numeric 'value' are required"]);
                exit;
            }
            $data = PriceService::bulkUpdatePrices(
                (int)$params['iblock_id'],
                isset($params['section_id']) ? (int)$params['section_id'] : null,
                (array)($params['product_ids'] ?? []),
                (string)$params['mode'],
                (float)$params['value'],
                (float)($params['round_to'] ?? 0),
                (string)($params['round_direction'] ?? 'nearest'),
                ($params['dry_run'] ?? true) !== false,
                (string)($params['currency'] ?? 'RUB'),
                array_intersect_key($params, array_flip(['price_type', 'source', 'markup_percent', 'delta', 'round_ending', 'include_suspicious', 'expected_plan']))
            );
            break;

        // Stock
        case 'get_stock':
            if (empty($params['iblock_id']) || empty($params['product'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'product' are required"]);
                exit;
            }
            $data = StockService::getStock((int)$params['iblock_id'], $params['product']);
            break;

        case 'set_stock':
            if (empty($params['iblock_id']) || empty($params['product']) || !isset($params['quantity']) || !is_numeric($params['quantity'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'product' and numeric 'quantity' are required"]);
                exit;
            }
            $data = StockService::setStock((int)$params['iblock_id'], $params['product'], (float)$params['quantity']);
            break;

        // Trade offers (SKU)
        case 'list_offers':
            if (empty($params['iblock_id']) || empty($params['product'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'product' are required"]);
                exit;
            }
            $data = OfferService::listOffers((int)$params['iblock_id'], $params['product']);
            break;

        case 'update_offer':
            if (empty($params['iblock_id']) || empty($params['product']) || empty($params['offer_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'product' and 'offer_id' are required"]);
                exit;
            }
            if ((isset($params['price']) && !is_numeric($params['price'])) || (isset($params['quantity']) && !is_numeric($params['quantity']))) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'price' and 'quantity' must be numeric"]);
                exit;
            }
            $data = OfferService::updateOffer(
                (int)$params['iblock_id'],
                $params['product'],
                (int)$params['offer_id'],
                isset($params['price']) ? (float)$params['price'] : null,
                isset($params['quantity']) ? (float)$params['quantity'] : null,
                isset($params['currency']) && is_scalar($params['currency']) && (string)$params['currency'] !== '' ? (string)$params['currency'] : null,
                !empty($params['include_suspicious'])
            );
            break;

        // SEO templates
        case 'update_seo':
            if (empty($params['iblock_id']) || empty($params['target']) || empty($params['target_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'target' and 'target_id' are required"]);
                exit;
            }
            $data = SeoService::updateSeo(
                (int)$params['iblock_id'],
                (string)$params['target'],
                (int)$params['target_id'],
                (array)($params['seo'] ?? [])
            );
            break;

        // Activity & sort
        case 'set_element_active':
            if (empty($params['iblock_id']) || empty($params['element_ids']) || !is_array($params['element_ids'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'element_ids' (array) are required"]);
                exit;
            }
            $data = ActivityService::setElementActive(
                (int)$params['iblock_id'],
                (array)$params['element_ids'],
                isset($params['active']) ? (string)$params['active'] : null,
                isset($params['sort']) ? (int)$params['sort'] : null,
                ($params['dry_run'] ?? true) !== false
            );
            break;

        // Orders (read + status change only)
        case 'list_orders':
            $data = OrderService::listOrders(
                isset($params['status_id']) ? (string)$params['status_id'] : null,
                isset($params['date_from']) ? (string)$params['date_from'] : null,
                isset($params['date_to']) ? (string)$params['date_to'] : null,
                (int)($params['limit'] ?? 20),
                (int)($params['page'] ?? 1)
            );
            break;

        case 'get_order':
            if (empty($params['order_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'order_id' is required"]);
                exit;
            }
            $data = OrderService::getOrder((int)$params['order_id']);
            break;

        case 'update_order':
            $data = OrderService::updateOrder($params);
            break;

        case 'list_discounts':
            $data = DiscountService::listDiscounts($params);
            break;

        case 'get_discount':
            $data = DiscountService::getDiscount($params);
            break;

        case 'create_discount':
            $data = DiscountService::createDiscount($params);
            break;

        case 'set_discount_active':
            $data = DiscountService::setDiscountActive($params);
            break;

        case 'create_coupons':
            $data = DiscountService::createCoupons($params);
            break;

        case 'set_coupons_active':
            $data = DiscountService::setCouponsActive($params);
            break;

        case 'change_order_status':
            if (empty($params['order_id']) || empty($params['status_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'order_id' and 'status_id' are required"]);
                exit;
            }
            $data = OrderService::changeOrderStatus((int)$params['order_id'], (string)$params['status_id']);
            break;

        case 'list_forms':
            $data = FormService::listForms();
            break;

        case 'list_form_results':
            if (empty($params['form_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'form_id' is required"]);
                exit;
            }
            $data = FormService::listResults(
                (int)$params['form_id'],
                isset($params['status_id']) ? (string)$params['status_id'] : null,
                isset($params['date_from']) ? (string)$params['date_from'] : null,
                isset($params['date_to']) ? (string)$params['date_to'] : null,
                (int)($params['limit'] ?? 20),
                (int)($params['page'] ?? 1)
            );
            break;

        case 'get_form_result':
            if (empty($params['result_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'result_id' is required"]);
                exit;
            }
            $data = FormService::getResult((int)$params['result_id']);
            break;

        case 'set_form_result_status':
            if (empty($params['result_id']) || empty($params['status_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'result_id' and 'status_id' are required"]);
                exit;
            }
            $data = FormService::setResultStatus((int)$params['result_id'], (string)$params['status_id']);
            break;

        // Pages & Content Replacement
        case 'get_page_content':
            if (empty($params['path'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'path' is required"]);
                exit;
            }
            $data = PageService::getPageContent((string)$params['path']);
            break;

        case 'update_page_content':
            if (empty($params['path']) || !isset($params['content'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'path' and 'content' are required"]);
                exit;
            }
            $data = PageService::updatePageContent((string)$params['path'], (string)$params['content'], $params['restore_tag'] ?? null);
            break;

        case 'replace_page_text':
            if (empty($params['path']) || !isset($params['old_text']) || !isset($params['new_text'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'path', 'old_text', and 'new_text' are required"]);
                exit;
            }
            $data = PageService::replacePageText(
                (string)$params['path'],
                (string)$params['old_text'],
                (string)$params['new_text'],
                !empty($params['replace_all'])
            );
            break;

        case 'find_and_replace_text':
            if (!isset($params['old_text']) || !isset($params['new_text'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'old_text' and 'new_text' are required"]);
                exit;
            }
            $data = PageService::findAndReplaceText(
                (string)$params['old_text'],
                (string)$params['new_text'],
                isset($params['iblock_id']) ? (int)$params['iblock_id'] : null,
                ($params['dry_run'] ?? true) !== false,
                $params['properties'] ?? null,
                ($params['include_areas'] ?? true) !== false,
                !empty($params['pages'])
            );
            break;

        // Structure of infoblocks (beta, no undo; every call is a preview unless dry_run=false)
        case 'create_iblock':
            $data = SchemaService::createIblock($params);
            break;

        case 'create_iblock_property':
            $data = SchemaService::createProperty($params);
            break;

        case 'update_iblock_property':
            $data = SchemaService::updateProperty($params);
            break;

        case 'add_property_enum_values':
            $data = SchemaService::addEnumValues($params);
            break;

        // Users, groups and access to infoblocks (off by default; changes are previews unless dry_run=false)
        case 'list_groups':
            $data = UserService::listGroups();
            break;

        case 'list_users':
            $data = UserService::listUsers($params);
            break;

        case 'get_user':
            $data = UserService::getUser($params);
            break;

        case 'get_user_schema':
            $data = UserService::getUserSchema();
            break;

        case 'update_user':
            $data = UserService::updateUser($params);
            break;

        case 'get_group_access':
            $data = AccessService::getGroupAccess($params);
            break;

        case 'set_file_rights':
            $data = AccessService::setFileRights($params);
            break;

        case 'set_media_rights':
            $data = AccessService::setMediaRights($params);
            break;

        case 'set_module_rights':
            $data = AccessService::setModuleRights($params);
            break;

        case 'set_iblocks_rights':
            $data = AccessService::setIblocksRights($params);
            break;

        case 'apply_access_role':
            $data = AccessService::applyRole($params);
            break;

        case 'get_iblock_rights':
            $data = UserService::getIblockRights($params);
            break;

        case 'create_user':
            $data = UserService::createUser($params);
            break;

        case 'create_users':
            $data = UserService::createUsers($params);
            break;

        case 'create_group':
            $data = UserService::createGroup($params);
            break;

        case 'set_group_active':
            $data = UserService::setGroupActive($params);
            break;

        case 'set_user_groups':
            $data = UserService::setUserGroups($params);
            break;

        case 'set_user_active':
            $data = UserService::setUserActive($params);
            break;

        case 'send_password_link':
            $data = UserService::sendPasswordLink($params);
            break;

        case 'set_iblock_rights':
            $data = UserService::setIblockRights($params);
            break;

        // Sections
        case 'list_sections':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = SectionService::listSections(
                (int)$params['iblock_id'],
                isset($params['parent_id']) ? (int)$params['parent_id'] : null,
                !empty($params['as_tree'])
            );
            break;

        case 'get_section':
            if (empty($params['iblock_id']) || empty($params['section_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'section_id' are required"]);
                exit;
            }
            $data = SectionService::getSection((int)$params['iblock_id'], (int)$params['section_id']);
            break;

        case 'create_section':
            if (empty($params['iblock_id']) || empty($params['fields'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'fields' are required"]);
                exit;
            }
            $data = SectionService::createSection((int)$params['iblock_id'], (array)$params['fields']);
            break;

        case 'update_section':
            if (empty($params['iblock_id']) || empty($params['section_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'section_id' are required"]);
                exit;
            }
            $data = SectionService::updateSection(
                (int)$params['iblock_id'],
                (int)$params['section_id'],
                (array)($params['fields'] ?? []),
                ['redirect_old_url' => $params['redirect_old_url'] ?? true]
            );
            break;

        case 'delete_section':
            if (empty($params['iblock_id']) || empty($params['section_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'section_id' are required"]);
                exit;
            }
            $data = SectionService::deleteSection(
                (int)$params['iblock_id'],
                (int)$params['section_id'],
                !empty($params['delete_elements'])
            );
            break;

        // Read-only reports: catalog health, duplicates, tables for export
        case 'catalog_health':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = CatalogReportService::catalogHealth(
                (int)$params['iblock_id'],
                isset($params['section_id']) ? (int)$params['section_id'] : null,
                (array)($params['checks'] ?? []),
                (int)($params['limit'] ?? 20),
                (int)($params['page'] ?? 1),
                (int)($params['after_id'] ?? 0)
            );
            break;

        case 'find_duplicates':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = CatalogReportService::findDuplicates(
                (int)$params['iblock_id'],
                (array)($params['by'] ?? []),
                isset($params['section_id']) ? (int)$params['section_id'] : null,
                !empty($params['active_only']),
                isset($params['article_property']) ? (string)$params['article_property'] : null,
                (int)($params['limit'] ?? 20),
                (int)($params['page'] ?? 1)
            );
            break;

        case 'export_products':
            if (empty($params['iblock_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'iblock_id' is required"]);
                exit;
            }
            $data = CatalogReportService::exportProducts(
                (int)$params['iblock_id'],
                isset($params['section_id']) ? (int)$params['section_id'] : null,
                isset($params['active']) ? (string)$params['active'] : null,
                isset($params['article_property']) ? (string)$params['article_property'] : null,
                (int)($params['limit'] ?? 100),
                (int)($params['page'] ?? 1)
            );
            break;

        case 'export_orders':
            $data = OrderService::exportOrders(
                isset($params['date_from']) ? (string)$params['date_from'] : null,
                isset($params['date_to']) ? (string)$params['date_to'] : null,
                isset($params['status_id']) ? (string)$params['status_id'] : null,
                (int)($params['limit'] ?? 100),
                (int)($params['page'] ?? 1)
            );
            break;

        // Guarded bulk changes: preview with four lists, then the same plan applied (see BulkGuard)
        case 'bulk_change_order_status':
            if (empty($params['status_id'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'status_id' (the new status) is required"]);
                exit;
            }
            $data = OrderService::bulkChangeStatus(
                (array)($params['order_ids'] ?? []),
                (array)($params['filter'] ?? []),
                (string)$params['status_id'],
                !empty($params['include_suspicious']),
                ($params['dry_run'] ?? true) !== false,
                isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
            );
            break;

        case 'restore_order_statuses':
            if (empty($params['items']) || !is_array($params['items'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'items' is required"]);
                exit;
            }
            $data = OrderService::restoreOrderStatuses((array)$params['items']);
            break;

        case 'bulk_update_properties':
            if (empty($params['iblock_id']) || empty($params['operation']) || !is_array($params['operation'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'operation' are required"]);
                exit;
            }
            $data = PropertyBulkService::bulkUpdate(
                (int)$params['iblock_id'],
                isset($params['section_id']) ? (int)$params['section_id'] : null,
                (array)($params['element_ids'] ?? []),
                (array)$params['operation'],
                (int)($params['after_id'] ?? 0),
                !empty($params['include_suspicious']),
                ($params['dry_run'] ?? true) !== false,
                isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
            );
            break;

        case 'restore_properties':
            if (empty($params['iblock_id']) || empty($params['property_id']) || empty($params['items']) || !is_array($params['items'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'property_id' and 'items' are required"]);
                exit;
            }
            $data = PropertyBulkService::restoreProperties((int)$params['iblock_id'], (int)$params['property_id'], (array)$params['items'], $params['tag'] ?? null);
            break;

        case 'apply_price_table':
            if (empty($params['iblock_id']) || empty($params['key_type']) || empty($params['rows']) || !is_array($params['rows'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id', 'key_type' and 'rows' are required"]);
                exit;
            }
            $data = PriceTableService::apply(
                (int)$params['iblock_id'],
                (string)$params['key_type'],
                (array)$params['rows'],
                (string)($params['currency'] ?? 'RUB'),
                isset($params['article_property']) ? (string)$params['article_property'] : null,
                !empty($params['include_suspicious']),
                ($params['dry_run'] ?? true) !== false,
                isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
            );
            break;

        case 'restore_stock':
            if (empty($params['iblock_id']) || empty($params['items']) || !is_array($params['items'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameters 'iblock_id' and 'items' are required"]);
                exit;
            }
            $data = PriceTableService::restoreStock((int)$params['iblock_id'], (array)$params['items']);
            break;

        // Files
        case 'clear_cache':
            $data = SiteService::clearCache($params);
            break;

        case 'get_menu':
            $data = SiteService::getMenu($params);
            break;

        case 'update_menu':
            $data = SiteService::updateMenu($params);
            break;

        case 'restore_menu':
            $data = SiteService::restoreMenu($params);
            break;

        case 'create_page':
            $data = SiteService::createPage($params);
            break;

        case 'remove_created_page':
            $data = SiteService::removeCreatedPage($params);
            break;

        case 'list_media':
            $data = MediaService::listMedia($params);
            break;

        case 'create_media_collection':
            $data = MediaService::createMediaCollection($params);
            break;

        case 'add_media_file':
            $data = MediaService::addMediaFile($params);
            break;

        case 'remove_media':
            $data = MediaService::removeMedia($params);
            break;

        case 'update_element_images':
            $data = MediaService::updateElementImages($params);
            break;

        case 'list_hlblocks':
            $data = HlblockService::listHlblocks();
            break;

        case 'list_hl_rows':
            $data = HlblockService::listRows($params);
            break;

        case 'create_hl_row':
            $data = HlblockService::createRow($params);
            break;

        case 'update_hl_row':
            $data = HlblockService::updateRow($params);
            break;

        case 'delete_hl_row':
            $data = HlblockService::deleteRow($params);
            break;

        case 'get_shop_settings':
            $data = ShopSettingsService::getShopSettings($params);
            break;

        case 'upload_file':
            if (empty($params['source'])) {
                http_response_code(400);
                mcp_json_out(['status' => 'error', 'message' => "Parameter 'source' is required"]);
                exit;
            }
            $data = FileService::uploadFile((string)$params['source'], (string)($params['description'] ?? ''));
            break;

        default:
            if (ActionRouter::handles($action)) {
                $data = ActionRouter::dispatch($action, $params);
                break;
            }
            http_response_code(404);
            mcp_json_out(['status' => 'error', 'message' => "Action '{$action}' not found"]);
            exit;
    }

    mcp_json_out(['status' => 'success', 'data' => $data]);

} catch (\Throwable $e) {
    // only the module's own messages leave the site; SQL, paths and the like stay in the event log
    http_response_code(500);
    mcp_json_out(['status' => 'error', 'message' => SecurityService::publicError($e)]);
}
