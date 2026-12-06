<?php
namespace Mcp\Gateway\Controller;

use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Error;
use Mcp\Gateway\Controller\Filter\HmacAuth;
use Mcp\Gateway\Service\ActionRouter;
use Mcp\Gateway\Service\ActivityService;
use Mcp\Gateway\Service\CatalogReportService;
use Mcp\Gateway\Service\ElementService;
use Mcp\Gateway\Service\FileService;
use Mcp\Gateway\Service\IblockService;
use Mcp\Gateway\Service\OfferService;
use Mcp\Gateway\Service\OrderService;
use Mcp\Gateway\Service\PageService;
use Mcp\Gateway\Service\PriceGuard;
use Mcp\Gateway\Service\PriceService;
use Mcp\Gateway\Service\PriceTableService;
use Mcp\Gateway\Service\PropertyBulkService;
use Mcp\Gateway\Service\CharsetService;
use Mcp\Gateway\Service\RobotsService;
use Mcp\Gateway\Service\SectionService;
use Mcp\Gateway\Service\SecurityService;
use Mcp\Gateway\Service\SeoService;
use Mcp\Gateway\Service\StockService;

class Api extends Controller
{
    public function configureActions(): array
    {
        return [
            'execute' => [
                'prefilters' => [
                    new HmacAuth(),
                ],
                '-prefilters' => [
                    Authentication::class,
                    Csrf::class,
                ],
            ],
        ];
    }

    public function executeAction(): ?array
    {
        $raw = (string)file_get_contents('php://input');
        $payload = json_decode($raw, true);

        if (!is_array($payload) || empty($payload['action'])) {
            $this->addError(new Error("Invalid request payload. 'action' is required.", 400));
            return null;
        }

        $action = (string)$payload['action'];
        $params = (array)($payload['params'] ?? []);
        \Mcp\Gateway\Service\ActorService::actAsFor($action);

        try {
            switch ($action) {
                case 'ping':
                    return [
                        'status' => 'pong',
                        'timestamp' => time(),
                        'bitrix_version' => defined('SM_VERSION') ? SM_VERSION : 'unknown',
                        'php_version' => PHP_VERSION,
                        'module' => 'yurich.bxmcp',
                        // the active sites of this installation: a purchase in the service covers a
                        // number of them, as a licence of 1C-Bitrix covers a number of sites
                        'sites' => CharsetService::toService(RobotsService::installSites()),
                    ];

                case 'get_iblocks':
                    return IblockService::getIblocks();

                case 'get_iblock_schema':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return IblockService::getIblockSchema((int)$params['iblock_id']);

                // Elements
                case 'create_element':
                    if (empty($params['iblock_id']) || empty($params['fields'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'fields' are required", 400));
                        return null;
                    }
                    return ElementService::createElement(
                        (int)$params['iblock_id'],
                        (array)$params['fields'],
                        (array)($params['properties'] ?? []),
                        true,
                        isset($params['active']) ? (bool)$params['active'] : null
                    );

                case 'get_element':
                    if (empty($params['iblock_id']) || empty($params['element_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'element_id' are required", 400));
                        return null;
                    }
                    return ElementService::getElement((int)$params['iblock_id'], (int)$params['element_id']);

                case 'update_element':
                    if (empty($params['iblock_id']) || empty($params['element_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'element_id' are required", 400));
                        return null;
                    }
                    return ElementService::updateElement(
                        (int)$params['iblock_id'],
                        (int)$params['element_id'],
                        (array)($params['fields'] ?? []),
                        (array)($params['properties'] ?? []),
                        ['redirect_old_url' => $params['redirect_old_url'] ?? true]
                    );

                case 'delete_element':
                    if (empty($params['iblock_id']) || empty($params['element_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'element_id' are required", 400));
                        return null;
                    }
                    return ElementService::deleteElement((int)$params['iblock_id'], (int)$params['element_id']);

                case 'list_elements':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return ElementService::listElements(
                        (int)$params['iblock_id'],
                        (array)($params['filter'] ?? []),
                        (int)($params['limit'] ?? 20),
                        (int)($params['page'] ?? 1)
                    );

                // Quick E-Commerce Price Update
                case 'update_price':
                    if (empty($params['iblock_id']) || !isset($params['price']) || empty($params['product'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'product', and 'price' are required", 400));
                        return null;
                    }
                    return PriceService::updatePrice(
                        (int)$params['iblock_id'],
                        $params['product'],
                        (float)$params['price'],
                        // no currency: the one the price is stored in
                        isset($params['currency']) && (string)$params['currency'] !== '' ? (string)$params['currency'] : null,
                        !empty($params['include_suspicious'])
                    );

                case 'bulk_update_prices':
                    if (empty($params['iblock_id']) || empty($params['mode']) || !isset($params['value']) || !is_numeric($params['value'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'mode' and numeric 'value' are required", 400));
                        return null;
                    }
                    return PriceService::bulkUpdatePrices(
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

                // Stock
                case 'get_stock':
                    if (empty($params['iblock_id']) || empty($params['product'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'product' are required", 400));
                        return null;
                    }
                    return StockService::getStock((int)$params['iblock_id'], $params['product']);

                case 'set_stock':
                    if (empty($params['iblock_id']) || empty($params['product']) || !isset($params['quantity']) || !is_numeric($params['quantity'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'product' and numeric 'quantity' are required", 400));
                        return null;
                    }
                    return StockService::setStock(
                        (int)$params['iblock_id'],
                        $params['product'],
                        (float)$params['quantity']
                    );

                // Trade offers (SKU)
                case 'list_offers':
                    if (empty($params['iblock_id']) || empty($params['product'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'product' are required", 400));
                        return null;
                    }
                    return OfferService::listOffers((int)$params['iblock_id'], $params['product']);

                case 'update_offer':
                    if (empty($params['iblock_id']) || empty($params['product']) || empty($params['offer_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'product' and 'offer_id' are required", 400));
                        return null;
                    }
                    if ((isset($params['price']) && !is_numeric($params['price'])) || (isset($params['quantity']) && !is_numeric($params['quantity']))) {
                        $this->addError(new Error("Parameters 'price' and 'quantity' must be numeric", 400));
                        return null;
                    }
                    return OfferService::updateOffer(
                        (int)$params['iblock_id'],
                        $params['product'],
                        (int)$params['offer_id'],
                        isset($params['price']) ? (float)$params['price'] : null,
                        isset($params['quantity']) ? (float)$params['quantity'] : null,
                        isset($params['currency']) && is_scalar($params['currency']) && (string)$params['currency'] !== '' ? (string)$params['currency'] : null,
                        !empty($params['include_suspicious'])
                    );

                // SEO templates
                case 'update_seo':
                    if (empty($params['iblock_id']) || empty($params['target']) || empty($params['target_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'target' and 'target_id' are required", 400));
                        return null;
                    }
                    return SeoService::updateSeo(
                        (int)$params['iblock_id'],
                        (string)$params['target'],
                        (int)$params['target_id'],
                        (array)($params['seo'] ?? [])
                    );

                // Activity & sort
                case 'set_element_active':
                    if (empty($params['iblock_id']) || empty($params['element_ids']) || !is_array($params['element_ids'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'element_ids' (array) are required", 400));
                        return null;
                    }
                    return ActivityService::setElementActive(
                        (int)$params['iblock_id'],
                        (array)$params['element_ids'],
                        isset($params['active']) ? (string)$params['active'] : null,
                        isset($params['sort']) ? (int)$params['sort'] : null,
                        ($params['dry_run'] ?? true) !== false
                    );

                // Orders (read + status change only)
                case 'list_orders':
                    return OrderService::listOrders(
                        isset($params['status_id']) ? (string)$params['status_id'] : null,
                        isset($params['date_from']) ? (string)$params['date_from'] : null,
                        isset($params['date_to']) ? (string)$params['date_to'] : null,
                        (int)($params['limit'] ?? 20),
                        (int)($params['page'] ?? 1)
                    );

                case 'get_order':
                    if (empty($params['order_id'])) {
                        $this->addError(new Error("Parameter 'order_id' is required", 400));
                        return null;
                    }
                    return OrderService::getOrder((int)$params['order_id']);

                case 'change_order_status':
                    if (empty($params['order_id']) || empty($params['status_id'])) {
                        $this->addError(new Error("Parameters 'order_id' and 'status_id' are required", 400));
                        return null;
                    }
                    return OrderService::changeOrderStatus((int)$params['order_id'], (string)$params['status_id']);

                // Pages & Text Replacement
                case 'get_page_content':
                    if (empty($params['path'])) {
                        $this->addError(new Error("Parameter 'path' is required", 400));
                        return null;
                    }
                    return PageService::getPageContent((string)$params['path']);

                case 'update_page_content':
                    if (empty($params['path']) || !isset($params['content'])) {
                        $this->addError(new Error("Parameters 'path' and 'content' are required", 400));
                        return null;
                    }
                    return PageService::updatePageContent((string)$params['path'], (string)$params['content'], $params['restore_tag'] ?? null);

                case 'replace_page_text':
                    if (empty($params['path']) || !isset($params['old_text']) || !isset($params['new_text'])) {
                        $this->addError(new Error("Parameters 'path', 'old_text', and 'new_text' are required", 400));
                        return null;
                    }
                    return PageService::replacePageText(
                        (string)$params['path'],
                        (string)$params['old_text'],
                        (string)$params['new_text'],
                        !empty($params['replace_all'])
                    );

                case 'find_and_replace_text':
                    if (!isset($params['old_text']) || !isset($params['new_text'])) {
                        $this->addError(new Error("Parameters 'old_text' and 'new_text' are required", 400));
                        return null;
                    }
                    return PageService::findAndReplaceText(
                        (string)$params['old_text'],
                        (string)$params['new_text'],
                        isset($params['iblock_id']) ? (int)$params['iblock_id'] : null,
                        ($params['dry_run'] ?? true) !== false,
                        $params['properties'] ?? null,
                        ($params['include_areas'] ?? true) !== false,
                        !empty($params['pages'])
                    );

                // Sections
                case 'list_sections':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return SectionService::listSections(
                        (int)$params['iblock_id'],
                        isset($params['parent_id']) ? (int)$params['parent_id'] : null,
                        !empty($params['as_tree'])
                    );

                case 'get_section':
                    if (empty($params['iblock_id']) || empty($params['section_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'section_id' are required", 400));
                        return null;
                    }
                    return SectionService::getSection((int)$params['iblock_id'], (int)$params['section_id']);

                case 'create_section':
                    if (empty($params['iblock_id']) || empty($params['fields'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'fields' are required", 400));
                        return null;
                    }
                    return SectionService::createSection((int)$params['iblock_id'], (array)$params['fields']);

                case 'update_section':
                    if (empty($params['iblock_id']) || empty($params['section_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'section_id' are required", 400));
                        return null;
                    }
                    return SectionService::updateSection(
                        (int)$params['iblock_id'],
                        (int)$params['section_id'],
                        (array)($params['fields'] ?? []),
                        ['redirect_old_url' => $params['redirect_old_url'] ?? true]
                    );

                case 'delete_section':
                    if (empty($params['iblock_id']) || empty($params['section_id'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'section_id' are required", 400));
                        return null;
                    }
                    return SectionService::deleteSection(
                        (int)$params['iblock_id'],
                        (int)$params['section_id'],
                        !empty($params['delete_elements'])
                    );

                // Read-only reports: catalog health, duplicates, tables for export
                case 'catalog_health':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return CatalogReportService::catalogHealth(
                        (int)$params['iblock_id'],
                        isset($params['section_id']) ? (int)$params['section_id'] : null,
                        (array)($params['checks'] ?? []),
                        (int)($params['limit'] ?? 20),
                        (int)($params['page'] ?? 1),
                        (int)($params['after_id'] ?? 0)
                    );

                case 'find_duplicates':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return CatalogReportService::findDuplicates(
                        (int)$params['iblock_id'],
                        (array)($params['by'] ?? []),
                        isset($params['section_id']) ? (int)$params['section_id'] : null,
                        !empty($params['active_only']),
                        isset($params['article_property']) ? (string)$params['article_property'] : null,
                        (int)($params['limit'] ?? 20),
                        (int)($params['page'] ?? 1)
                    );

                case 'export_products':
                    if (empty($params['iblock_id'])) {
                        $this->addError(new Error("Parameter 'iblock_id' is required", 400));
                        return null;
                    }
                    return CatalogReportService::exportProducts(
                        (int)$params['iblock_id'],
                        isset($params['section_id']) ? (int)$params['section_id'] : null,
                        isset($params['active']) ? (string)$params['active'] : null,
                        isset($params['article_property']) ? (string)$params['article_property'] : null,
                        (int)($params['limit'] ?? 100),
                        (int)($params['page'] ?? 1)
                    );

                case 'export_orders':
                    return OrderService::exportOrders(
                        isset($params['date_from']) ? (string)$params['date_from'] : null,
                        isset($params['date_to']) ? (string)$params['date_to'] : null,
                        isset($params['status_id']) ? (string)$params['status_id'] : null,
                        (int)($params['limit'] ?? 100),
                        (int)($params['page'] ?? 1)
                    );

                // Guarded bulk changes: preview with four lists, then the same plan applied (see BulkGuard)
                case 'bulk_change_order_status':
                    if (empty($params['status_id'])) {
                        $this->addError(new Error("Parameter 'status_id' (the new status) is required", 400));
                        return null;
                    }
                    return OrderService::bulkChangeStatus(
                        (array)($params['order_ids'] ?? []),
                        (array)($params['filter'] ?? []),
                        (string)$params['status_id'],
                        !empty($params['include_suspicious']),
                        ($params['dry_run'] ?? true) !== false,
                        isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
                    );

                case 'restore_order_statuses':
                    if (empty($params['items']) || !is_array($params['items'])) {
                        $this->addError(new Error("Parameter 'items' is required", 400));
                        return null;
                    }
                    return OrderService::restoreOrderStatuses((array)$params['items']);

                case 'bulk_update_properties':
                    if (empty($params['iblock_id']) || empty($params['operation']) || !is_array($params['operation'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'operation' are required", 400));
                        return null;
                    }
                    return PropertyBulkService::bulkUpdate(
                        (int)$params['iblock_id'],
                        isset($params['section_id']) ? (int)$params['section_id'] : null,
                        (array)($params['element_ids'] ?? []),
                        (array)$params['operation'],
                        (int)($params['after_id'] ?? 0),
                        !empty($params['include_suspicious']),
                        ($params['dry_run'] ?? true) !== false,
                        isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
                    );

                case 'restore_properties':
                    if (empty($params['iblock_id']) || empty($params['property_id']) || empty($params['items']) || !is_array($params['items'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'property_id' and 'items' are required", 400));
                        return null;
                    }
                    return PropertyBulkService::restoreProperties((int)$params['iblock_id'], (int)$params['property_id'], (array)$params['items'], $params['tag'] ?? null);

                case 'apply_price_table':
                    if (empty($params['iblock_id']) || empty($params['key_type']) || empty($params['rows']) || !is_array($params['rows'])) {
                        $this->addError(new Error("Parameters 'iblock_id', 'key_type' and 'rows' are required", 400));
                        return null;
                    }
                    return PriceTableService::apply(
                        (int)$params['iblock_id'],
                        (string)$params['key_type'],
                        (array)$params['rows'],
                        (string)($params['currency'] ?? 'RUB'),
                        isset($params['article_property']) ? (string)$params['article_property'] : null,
                        !empty($params['include_suspicious']),
                        ($params['dry_run'] ?? true) !== false,
                        isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
                    );

                case 'restore_stock':
                    if (empty($params['iblock_id']) || empty($params['items']) || !is_array($params['items'])) {
                        $this->addError(new Error("Parameters 'iblock_id' and 'items' are required", 400));
                        return null;
                    }
                    return PriceTableService::restoreStock((int)$params['iblock_id'], (array)$params['items']);

                // Files
                case 'upload_file':
                    if (empty($params['source'])) {
                        $this->addError(new Error("Parameter 'source' is required", 400));
                        return null;
                    }
                    return FileService::uploadFile(
                        (string)$params['source'],
                        (string)($params['description'] ?? '')
                    );

                default:
                    if (ActionRouter::handles($action)) {
                        return ActionRouter::dispatch($action, $params);
                    }
                    $this->addError(new Error("Unknown MCP action: '{$action}'", 404));
                    return null;
            }
        } catch (\Throwable $e) {
            // only the module's own messages leave the site; SQL, paths and the like stay in the event log
            $this->addError(new Error(SecurityService::publicError($e), 500));
            return null;
        } finally {
            // this route runs in the site's ordinary session: the author is signed out before the answer leaves
            \Mcp\Gateway\Service\ActorService::release();
        }
    }
}
