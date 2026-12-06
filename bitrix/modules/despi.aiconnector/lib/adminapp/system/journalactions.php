<?php



namespace Despi\Aiconnector\AdminApp\System;

use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class JournalActions
{
    public const ACTION_MAP = [
        'clearJournal' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
    ];



    


    public function clearJournal(): array
    {
        $profileId = ProfileManager::getInstance()->getProfileId();

        try {
            JournalManager::getInstance()->clearForProfile($profileId);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => LangMsg::get('JOURNAL_ACTIONS_CLEAR_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }

        return ['success' => true];
    }
}
