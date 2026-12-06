<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\SeoExternalService;

class SystemService
{
    /**
     * @return array<string, mixed>
     */
    public static function getDbStatus(): array
    {
        $connection = Application::getConnection();
        $tables = ['hcaig_jobs', 'hcaig_job_items', 'hcaig_history', 'hcaig_property_map'];
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = [
                'exists' => $connection->isTableExists($table),
                'rows' => 0,
            ];
            if (!$counts[$table]['exists']) {
                continue;
            }
            try {
                $counts[$table]['rows'] = (int)($connection->query(
                    'SELECT COUNT(*) CNT FROM ' . $table
                )->fetch()['CNT'] ?? 0);
            } catch (\Throwable) {
                $counts[$table]['rows'] = -1;
            }
        }

        $version = '';
        $versionFile = dirname(__DIR__, 2) . '/install/version.php';
        if (is_file($versionFile)) {
            $arModuleVersion = [];
            include $versionFile;
            $version = (string)($arModuleVersion['VERSION'] ?? '');
        }

        return [
            'tables' => $counts,
            'moduleVersion' => $version,
            'openrouterKeyConfigured' => Options::get('openrouter_api_key') !== '',
            'seoProConfigured' => SeoExternalService::isConfigured(),
            'agentEnabled' => Options::getBool('agent_enabled', true),
            'shareware' => ModuleLicense::getSharewareInfo(),
        ];
    }
}
