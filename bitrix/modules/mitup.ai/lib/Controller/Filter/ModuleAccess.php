<?php

namespace Mitup\Ai\Controller\Filter;

use Bitrix\Main\Engine\ActionFilter\Base;
use Bitrix\Main\Error;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bitrix\Main\Localization\Loc;

class ModuleAccess extends Base
{
    private const MODULE_ID = 'mitup.ai';

    /** @var string Минимальный уровень: R или W */
    private string $minRight;

    public function __construct(string $minRight = 'W')
    {
        parent::__construct();
        $this->minRight = $minRight === 'R' ? 'R' : 'W';
        Loc::loadMessages(__FILE__);
    }

    public function onBeforeAction(Event $event): ?EventResult
    {
        global $APPLICATION;

        $right = (string)$APPLICATION->GetGroupRight(self::MODULE_ID);
        if (!$this->isGranted($right, $this->minRight)) {
            $this->addError(new Error(
                Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'ACCESS_DENIED'
            ));

            return new EventResult(EventResult::ERROR, null, null, $this);
        }

        return null;
    }

    private function isGranted(string $actual, string $required): bool
    {
        $levels = ['D' => 0, 'R' => 1, 'W' => 2];

        return ($levels[$actual] ?? 0) >= ($levels[$required] ?? 2);
    }
}
