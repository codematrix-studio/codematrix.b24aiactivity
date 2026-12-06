<?php

global $APPLICATION, $moduleId, $basePath, $cssPath, $appBaseUrl, $ajaxUrl, $sessid, $pages, $currentPage, $hcaigStandalone, $hcaigAdminPage;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\ModuleManager;
use Bitrix\Main\Page\Asset;

IncludeModuleLangFile(__FILE__);

$moduleId = 'hardcode.aicontentgenerator';
$assetVersion = ModuleManager::isModuleInstalled($moduleId)
    ? (string)ModuleManager::getVersion($moduleId)
    : '';
$assetQuery = $assetVersion !== '' ? ('?v=' . rawurlencode($assetVersion)) : '';
$basePath = '/bitrix/js/' . $moduleId . '/';
$cssPath = '/bitrix/css/' . $moduleId . '/';
$appBaseUrl = '/bitrix/tools/' . $moduleId . '/app.php';
$ajaxUrl = '/bitrix/tools/' . $moduleId . '/ajax.php';
$sessid = bitrix_sessid();

if (!function_exists('hcaig_seo_billing_app_url')) {
    function hcaig_seo_billing_app_url(?string $lang = null): string
    {
        return \Hardcode\AiContentGenerator\Helper\BillingPageUrl::app($lang);
    }
}

$currentPage = $currentPage ?? ($hcaigAdminPage ?? 'dashboard');

if (empty($hcaigStandalone)) {
    Asset::getInstance()->addCss($cssPath . 'style.css' . $assetQuery);
    Asset::getInstance()->addJs($basePath . 'ai.generator.js' . $assetQuery);
    if (($currentPage ?? '') === 'dashboard') {
        Asset::getInstance()->addJs($basePath . 'vendor/hammer.min.js' . $assetQuery);
        Asset::getInstance()->addJs($basePath . 'vendor/chart.umd.min.js' . $assetQuery);
        Asset::getInstance()->addJs($basePath . 'vendor/chartjs-plugin-zoom.min.js' . $assetQuery);
    }
    $APPLICATION->SetAdditionalCSS($cssPath . 'style.css' . $assetQuery);
    \CJSCore::Init(['ajax']);
}

$currentPage = $currentPage ?? 'dashboard';
$pages = [
    'dashboard' => ['title' => GetMessage('HCAIG_PAGE_DASHBOARD'), 'file' => 'hardcode_aicontentgenerator_dashboard.php'],
    'seo' => ['title' => GetMessage('HCAIG_PAGE_SEO'), 'file' => 'hardcode_aicontentgenerator_seo.php'],
    'queue' => ['title' => GetMessage('HCAIG_PAGE_QUEUE'), 'file' => 'hardcode_aicontentgenerator_queue.php'],
    'settings' => ['title' => GetMessage('HCAIG_PAGE_SETTINGS'), 'file' => 'hardcode_aicontentgenerator_settings.php'],
    'docs' => ['title' => GetMessage('HCAIG_PAGE_DOCS'), 'file' => 'hardcode_aicontentgenerator_docs.php'],
    'seo_billing' => ['title' => GetMessage('HCAIG_PAGE_SEO_BILLING'), 'file' => 'hardcode_aicontentgenerator_seo_billing.php'],
];
