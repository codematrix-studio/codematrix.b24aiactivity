<?php

namespace Bestrank\BusinessAiHelper\Controller;

use Bestrank\BusinessAiHelper\Helpers\Options;
use Bestrank\BusinessAiHelper\Model;
use Bitrix\Main;
use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\CurrentUser;

class ModelProfile extends Main\Engine\Controller
{
    public function configureActions(): array
    {
        $deletePrefilters = [
            'prefilters' => [
                new ActionFilter\Authentication(),
                new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                new ActionFilter\Csrf(),
            ],
        ];

        return [
            'delete' => $deletePrefilters,
            'deleteList' => $deletePrefilters,
        ];
    }

    /**
     * @param int $id
     * @return void
     */
    public function deleteAction(int $id): void
    {

        $this->assertCanManageProfiles();

        if ($id <= 0) {
            return;
        }

        $deleteResult = Model\ModelProfileTable::delete($id);
        if (!$deleteResult->isSuccess()) {
            $this->addErrors($deleteResult->getErrors());
        }
    }

    /**
     * @param array $ids
     * @return void
     */
    public function deleteListAction(array $ids): void
    {
        $this->assertCanManageProfiles();

        foreach ($this->normalizeIds($ids) as $id) {
            $deleteResult = Model\ModelProfileTable::delete($id);
            if (!$deleteResult->isSuccess()) {
                $this->addErrors($deleteResult->getErrors());
            }
        }
    }

    private function assertCanManageProfiles(): void
    {
        global $APPLICATION;

        if (!Main\Loader::includeModule(Options::getModuleId())) {
            throw new Main\AccessDeniedException();
        }

        if ($APPLICATION->GetGroupRight(Options::getModuleId()) >= 'W') {
            return;
        }

        if (CurrentUser::get()->isAdmin()) {
            return;
        }

        throw new Main\AccessDeniedException();
    }

    /**
     * @param array $ids
     * @return int[]
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
                continue;
            }

            $intId = (int)$id;
            if ($intId > 0) {
                $normalized[$intId] = $intId;
            }
        }

        return array_values($normalized);
    }
}
