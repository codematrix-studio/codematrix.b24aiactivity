<?php

namespace Bestrank\BusinessAiHelper\Controller;

use Bestrank\BusinessAiHelper\Connector\Connector;
use Bestrank\BusinessAiHelper\Helper\ModuleAccess;
use Bestrank\BusinessAiHelper\Model\PromptTable;
use Bitrix\Main;
use Bitrix\Main\Engine\ActionFilter;

class Prompt extends Main\Engine\Controller
{
    public function configureActions(): array
    {
        $secured = [
            'prefilters' => [
                new ActionFilter\Authentication(),
                new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                new ActionFilter\Csrf(),
            ],
        ];

        return [
            'delete' => $secured,
            'deleteList' => $secured,
        ];
    }

    public function deleteAction(int $id): void
    {
        ModuleAccess::assertCanManage();

        $deleteResult = PromptTable::delete($id);
        if (!$deleteResult->isSuccess()) {
            $this->addErrors($deleteResult->getErrors());
        }
    }

    public function deleteListAction(array $ids): void
    {
        ModuleAccess::assertCanManage();

        foreach ($ids as $id) {
            $deleteResult = PromptTable::delete((int)$id);
            if (!$deleteResult->isSuccess()) {
                $this->addErrors($deleteResult->getErrors());
            }
        }
    }

    public function getExamplesAction(int $modelId): array
    {
        $connector = Connector::getConnector($modelId);
        $templates = $connector->getExamplesTemplates();
        foreach ($templates as &$template) {
            $schema = Main\Web\Json::decode($template['example_schema']);
            $template['example_schema'] = Main\Web\Json::encode(
                $schema,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        }

        return $templates;
    }
}
