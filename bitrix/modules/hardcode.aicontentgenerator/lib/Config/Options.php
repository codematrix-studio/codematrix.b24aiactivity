<?php

namespace Hardcode\AiContentGenerator\Config;

use COption;
use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class Options
{
    public const MODULE_ID = 'hardcode.aicontentgenerator';
    public const AGENT_BATCH_SIZE_MAX = 100;

    public static function normalizeAgentBatchSize(int $value): int
    {
        return max(1, min(self::AGENT_BATCH_SIZE_MAX, $value));
    }

    public static function getAgentBatchSize(): int
    {
        return self::normalizeAgentBatchSize(self::getInt('agent_batch_size', 20));
    }

    public static function get(string $name, $default = ''): string
    {
        return (string)COption::GetOptionString(self::MODULE_ID, $name, (string)$default);
    }

    public static function set(string $name, string $value): void
    {
        COption::SetOptionString(self::MODULE_ID, $name, $value);
    }

    public static function getInt(string $name, int $default = 0): int
    {
        return (int)self::get($name, (string)$default);
    }

    public static function getBool(string $name, bool $default = false): bool
    {
        return self::get($name, $default ? 'Y' : 'N') === 'Y';
    }

    public static function getGroupIds(string $name): array
    {
        $raw = self::get($name, '1');
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(array_map('intval', explode(',', $raw))));
    }

    public static function setGroupIds(string $name, array $groupIds): void
    {
        $groupIds = array_values(array_unique(array_filter(array_map('intval', $groupIds))));
        self::set($name, implode(',', $groupIds));
    }

    public static function getPageAccessAll(): array
    {
        $result = [];
        foreach (array_keys(Permission::PAGES) as $pageId) {
            $result[$pageId] = self::getGroupIds('page_access_' . $pageId);
        }

        return $result;
    }

    public static function getAll(): array
    {
        return [
            'openrouter_api_key_configured' => self::get('openrouter_api_key') !== '',
            'openrouter_allowed_groups' => self::getGroupIds('openrouter_allowed_groups'),
            'seo_pro_allowed_groups' => self::getGroupIds('seo_pro_allowed_groups'),
            'openrouter_token_limit' => self::getInt('openrouter_token_limit', 1000000),
            'openrouter_tokens_used' => self::getInt('openrouter_tokens_used', 0),
            'openrouter_history_days' => self::getInt('openrouter_history_days', 90),
            'openrouter_timeout' => self::getInt('openrouter_timeout', 45),
            'agent_enabled' => self::getBool('agent_enabled', true),
            'agent_interval' => self::getInt('agent_interval', 300),
            'agent_batch_size' => self::getAgentBatchSize(),
            'agent_max_jobs' => self::getInt('agent_max_jobs', 5),
            'agent_retry_count' => self::getInt('agent_retry_count', 2),
            'agent_retry_delay' => self::getInt('agent_retry_delay', 60),
            'agent_on_error' => self::get('agent_on_error', 'stop_item'),
            'module_access_groups' => self::getGroupIds('module_access_groups'),
            'page_access' => self::getPageAccessAll(),
            'default_product_filters' => self::get('default_product_filters', 'name'),
            'seo_api_base_url' => self::get('seo_api_base_url', 'https://api.bot-gena.ru'),
            'allow_internal_outbound_urls' => self::getBool('allow_internal_outbound_urls', false),
            'seo_api_key_configured' => self::get('seo_api_key') !== '',
            'instance_id' => ModuleLicense::getInstanceId(),
        ];
    }
}
