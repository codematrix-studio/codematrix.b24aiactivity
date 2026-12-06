<?php

namespace Hardcode\AiContentGenerator\Service;

use Hardcode\AiContentGenerator\Agent\QueueAgent;
use Hardcode\AiContentGenerator\Config\Options;

class AgentService
{
    public const AGENT_NAME = '\\Hardcode\\AiContentGenerator\\Agent\\QueueAgent::run();';

    public static function ensureRegistered(): void
    {
        if (!self::canUseAgents()) {
            return;
        }

        $agent = self::findAgent();
        if ($agent) {
            self::syncFromOptions();

            return;
        }

        \CAgent::AddAgent(
            self::AGENT_NAME,
            Options::MODULE_ID,
            'N',
            self::getInterval(),
            '',
            self::isActive() ? 'Y' : 'N',
            ConvertTimeStamp(time() + 60, 'FULL')
        );
    }

    public static function syncFromOptions(): void
    {
        if (!self::canUseAgents()) {
            return;
        }

        $agent = self::findAgent();
        if (!$agent) {
            self::ensureRegistered();

            return;
        }

        \CAgent::Update((int)$agent['ID'], [
            'AGENT_INTERVAL' => self::getInterval(),
            'ACTIVE' => self::isActive() ? 'Y' : 'N',
        ]);
    }

    public static function wakeAgent(): void
    {
        if (!self::canUseAgents() || !self::isActive()) {
            return;
        }

        $agent = self::findAgent();
        if (!$agent) {
            self::ensureRegistered();

            return;
        }

        \CAgent::Update((int)$agent['ID'], [
            'ACTIVE' => 'Y',
            'NEXT_EXEC' => ConvertTimeStamp(time(), 'FULL'),
        ]);
    }

    public static function runOnce(): void
    {
        if (!self::isActive()) {
            return;
        }

        QueueAgent::run();
    }

    private static function getInterval(): int
    {
        return max(60, Options::getInt('agent_interval', 300));
    }

    private static function isActive(): bool
    {
        return Options::getBool('agent_enabled', true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findAgent(): ?array
    {
        if (!self::canUseAgents()) {
            return null;
        }

        $rs = \CAgent::GetList(
            ['ID' => 'ASC'],
            [
                'MODULE_ID' => Options::MODULE_ID,
                'NAME' => self::AGENT_NAME,
            ]
        );

        $agent = $rs->Fetch();

        return is_array($agent) ? $agent : null;
    }

    private static function canUseAgents(): bool
    {
        return class_exists(\CAgent::class);
    }
}
