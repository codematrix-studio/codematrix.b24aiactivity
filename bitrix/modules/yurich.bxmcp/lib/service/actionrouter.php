<?php
namespace Mcp\Gateway\Service;

/**
 * Actions that both entry points serve: the standalone endpoint /api/mcp/execute.php (the one the
 * service calls) and the routed controller /api/mcp/execute. Each action here takes its parameters
 * as one array and checks them in its own service, so one list is enough for both. Since 1.12.0
 * new actions go here only; before, they were added to the controller alone and the endpoint the
 * service calls answered "not found".
 */
final class ActionRouter
{
    public static function handles(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    /** @return mixed the action's answer */
    public static function dispatch(string $action, array $params)
    {
        switch ($action) {
            // Analytics and buyers (read only, behind the orders switch)
            case 'sales_report':
                return AnalyticsService::salesReport($params);
            case 'top_products':
                return AnalyticsService::topProducts($params);
            case 'abandoned_carts':
                return AnalyticsService::abandonedCarts($params);
            case 'search_misses':
                return AnalyticsService::searchMisses($params);
            case 'stock_forecast':
                return AnalyticsService::stockForecast($params);
            case 'bought_together':
                return AnalyticsService::boughtTogether($params);
            case 'find_customers':
                return CustomerService::findCustomers($params);
            case 'get_customer':
                return CustomerService::getCustomer($params);
            case 'customer_segments':
                return CustomerService::customerSegments($params);
            case 'find_order':
                return CustomerService::findOrder($params);
            case 'payment_link':
                return CustomerService::paymentLink($params);
            // Orders by phone and the goods of an order
            case 'create_order':
                return OrderEditService::createOrder($params);
            case 'update_order_items':
                return OrderEditService::updateOrderItems($params);
            // Warehouses and trade parameters
            case 'list_stores':
                return StoreService::listStores();
            case 'get_store_stock':
                return StoreService::getStoreStock($params);
            case 'set_store_stock':
                return StoreService::setStoreStock($params);
            case 'get_product_params':
                return StoreService::getProductParams($params);
            case 'update_product_params':
                return StoreService::updateProductParams($params);
            case 'bulk_update_product_params':
                return StoreService::bulkUpdateProductParams($params);
            case 'restore_product_params':
                return StoreService::restoreProductParams($params);
            // robots.txt, sitemaps, redirects
            case 'get_robots':
                return RobotsService::getRobots($params);
            case 'update_robots':
                return RobotsService::updateRobots($params);
            case 'list_sitemaps':
                return RobotsService::listSitemaps();
            case 'regenerate_sitemap':
                return RobotsService::regenerateSitemap($params);
            case 'list_redirects':
                return RedirectService::listRedirects($params);
            case 'set_redirects':
                return RedirectService::setRedirects($params);
            case 'delete_redirects':
                return RedirectService::deleteRedirects($params);
            // 1.14.0: price protection and checks before creating a product
            case 'check_price':
                if (empty($params['iblock_id']) || !isset($params['price']) || !is_numeric($params['price']) || empty($params['product'])) {
                    self::required("'iblock_id', 'product' and numeric 'price'");
                }
                return PriceGuard::checkPrice(
                    (int)$params['iblock_id'],
                    $params['product'],
                    (float)$params['price'],
                    isset($params['currency']) && (string)$params['currency'] !== '' ? (string)$params['currency'] : null,
                    isset($params['offer_id']) ? (int)$params['offer_id'] : null
                );
            case 'check_new_element':
                if (empty($params['iblock_id']) || empty($params['fields'])) {
                    self::required("'iblock_id' and 'fields'");
                }
                return CatalogReportService::checkNewElement(
                    (int)$params['iblock_id'],
                    (array)$params['fields'],
                    (array)($params['properties'] ?? []),
                    isset($params['active']) ? (bool)$params['active'] : null
                );
            // 1.14.0: supplier price list, discount effect, merchandising
            case 'reconcile_price_table':
                if (empty($params['iblock_id']) || empty($params['key_type']) || empty($params['rows']) || !is_array($params['rows'])) {
                    self::required("'iblock_id', 'key_type' and 'rows'");
                }
                return PriceTableService::reconcile(
                    (int)$params['iblock_id'],
                    (string)$params['key_type'],
                    (array)$params['rows'],
                    (string)($params['currency'] ?? 'RUB'),
                    isset($params['article_property']) ? (string)$params['article_property'] : null,
                    (float)($params['threshold_percent'] ?? 10),
                    isset($params['section_id']) ? (int)$params['section_id'] : null,
                    ($params['check_missing'] ?? true) !== false
                );
            case 'discount_effect':
                return AnalyticsService::discountEffect($params);
            case 'merchandising_plan':
                return MerchandisingService::plan($params);
            case 'bulk_set_sort':
                return MerchandisingService::bulkSetSort(
                    (int)($params['iblock_id'] ?? 0),
                    (array)($params['items'] ?? []),
                    !empty($params['include_suspicious']),
                    ($params['dry_run'] ?? true) !== false,
                    isset($params['expected_plan']) ? (string)$params['expected_plan'] : null
                );
            case 'restore_sort':
                return MerchandisingService::restoreSort((int)($params['iblock_id'] ?? 0), (array)($params['items'] ?? []));
            // f114-h
            case 'get_smart_filter':
                return SmartFilterService::getSmartFilter($params);
            case 'merge_property_values':
                return PropertyCleanupService::merge($params);
            case 'property_value_groups':
                return PropertyCleanupService::audit($params);
            case 'restore_property_merge':
                return PropertyCleanupService::restore($params);
            case 'restore_smart_filter':
                return SmartFilterService::restoreSmartFilter($params);
            case 'set_smart_filter':
                return SmartFilterService::setSmartFilter($params);
            // f114-e
            case 'add_order_comment':
                return OrderCommentService::addComment($params);
            case 'catalog_changes':
                return SiteWatchService::catalogChanges($params);
            case 'mail_log':
                return SiteWatchService::mailLog($params);
            case 'restore_order_comment':
                return OrderCommentService::restoreComment($params);
            case 'site_health':
                return SiteWatchService::siteHealth($params);
            // f114-f
            case 'create_mailing_draft':
                return \Mcp\Gateway\Service\MailingService::createMailingDraft($params);
            case 'delete_mailing_draft':
                return \Mcp\Gateway\Service\MailingService::deleteMailingDraft($params);
            case 'delete_review_reply':
                return \Mcp\Gateway\Service\ReviewService::deleteReviewReply($params);
            case 'list_banners':
                return \Mcp\Gateway\Service\BannerService::listBanners($params);
            case 'list_mail_templates':
                return \Mcp\Gateway\Service\MailTemplateService::listMailTemplates($params);
            case 'list_mailings':
                return \Mcp\Gateway\Service\MailingService::listMailings($params);
            case 'list_reviews':
                return \Mcp\Gateway\Service\ReviewService::listReviews($params);
            case 'moderate_reviews':
                return \Mcp\Gateway\Service\ReviewService::moderateReviews($params);
            case 'reply_review':
                return \Mcp\Gateway\Service\ReviewService::replyReview($params);
            case 'restore_mail_template':
                return \Mcp\Gateway\Service\MailTemplateService::restoreMailTemplate($params);
            case 'restore_review_reply':
                return \Mcp\Gateway\Service\ReviewService::restoreReviewReply($params);
            case 'update_banners':
                return \Mcp\Gateway\Service\BannerService::updateBanners($params);
            case 'update_mail_template':
                return \Mcp\Gateway\Service\MailTemplateService::updateMailTemplate($params);
            // f114-g
            case 'list_include_areas':
                return \Mcp\Gateway\Service\IncludeAreaService::listAreas($params);
            case 'update_include_area':
                return \Mcp\Gateway\Service\IncludeAreaService::updateArea($params);
            // f114-d
            case 'add_search_tags':
                return SearchTagService::addTags($params);
            case 'privacy_audit_data':
                return SeoAuditService::privacyAuditData($params);
            case 'restore_search_tags':
                return SearchTagService::restoreTags($params);
            case 'search_miss_plan':
                return SearchTagService::plan($params);
            case 'seo_audit_data':
                return SeoAuditService::seoAuditData($params);
            case 'url_change':
                return UrlMoveService::preview($params);
        }
        throw new \Bitrix\Main\SystemException('Unknown MCP action.');
    }

    private static function fail(string $message): void
    {
        throw new \Bitrix\Main\SystemException($message);
    }

    /** A missing parameter is told to the caller: SystemException passes SecurityService::publicError */
    private static function required(string $what): void
    {
        throw new \Bitrix\Main\SystemException("Parameters {$what} are required");
    }

    private const ACTIONS = [
        'sales_report', 'top_products', 'abandoned_carts', 'search_misses', 'stock_forecast', 'bought_together',
        'find_customers', 'get_customer', 'customer_segments', 'find_order', 'payment_link',
        'create_order', 'update_order_items',
        'list_stores', 'get_store_stock', 'set_store_stock', 'get_product_params', 'update_product_params',
        'bulk_update_product_params', 'restore_product_params',
        'get_robots', 'update_robots', 'list_sitemaps', 'regenerate_sitemap',
        'list_redirects', 'set_redirects', 'delete_redirects',
        // 1.14.0
        'check_price', 'check_new_element',
        'reconcile_price_table', 'discount_effect', 'merchandising_plan', 'bulk_set_sort', 'restore_sort',
        'get_smart_filter', 'merge_property_values', 'property_value_groups', 'restore_property_merge', 'restore_smart_filter', 'set_smart_filter',
        'add_order_comment', 'catalog_changes', 'mail_log', 'restore_order_comment', 'site_health',
        'create_mailing_draft', 'delete_mailing_draft', 'delete_review_reply', 'list_banners', 'list_mail_templates', 'list_mailings', 'list_reviews', 'moderate_reviews', 'reply_review', 'restore_mail_template', 'restore_review_reply', 'update_banners', 'update_mail_template',
        'list_include_areas', 'update_include_area',
        'add_search_tags', 'privacy_audit_data', 'restore_search_tags', 'search_miss_plan', 'seo_audit_data', 'url_change',
    ];
}
