<?php

namespace Hardcode\AiContentGenerator\Agent;

use Bitrix\Main\Loader;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\License\ModuleLicense;
use Hardcode\AiContentGenerator\Service\GenerationService;
use Hardcode\AiContentGenerator\Service\QueueService;
use Hardcode\AiContentGenerator\Service\SeoJobProcessor;

class QueueAgent
{
    public static function run(): string
    {
        $moduleStatus = ModuleLicense::includeShareware();
        if (
            $moduleStatus === Loader::MODULE_NOT_FOUND
            || $moduleStatus === Loader::MODULE_DEMO_EXPIRED
            || ModuleLicense::isDemoProductLimitReached()
        ) {
            return '\\Hardcode\\AiContentGenerator\\Agent\\QueueAgent::run();';
        }

        if (!Options::getBool('agent_enabled', true)) {
            return '\\Hardcode\\AiContentGenerator\\Agent\\QueueAgent::run();';
        }

        SeoJobProcessor::tick();

        $maxJobs = Options::getInt('agent_max_jobs', 5);
        if (QueueService::getRunningJobsCount() >= $maxJobs) {
            return '\\Hardcode\\AiContentGenerator\\Agent\\QueueAgent::run();';
        }

        $batchSize = Options::getAgentBatchSize();
        $items = QueueService::getPendingItems($batchSize);

        foreach ($items as $item) {
            GenerationService::processItem($item);
        }

        return '\\Hardcode\\AiContentGenerator\\Agent\\QueueAgent::run();';
    }
}
