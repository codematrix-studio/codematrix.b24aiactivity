<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\PromptCollection\PromptCollectionManager;

class PromptCollectionActions
{
    public const JOURNAL_ENTITY_TYPE = 'prompt_collection';

    public const ACTION_MAP = [
        'getPromptList' => [
            'params' => [
                'limit' => 'int',
                'offset' => 'int',
                'search' => 'string',
                'tags' => 'array',
            ],
        ],
        'getAllPromptTags' => [
            'params' => [],
        ],
    ];

    



    public function getPromptList(int $limit = 50, int $offset = 0, string $search = '', array $tags = []): array
    {
        try {
            $result = PromptCollectionManager::getInstance()->getPromptList(
                ['search' => $search, 'tags' => $tags],
                $limit,
                $offset,
            );
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => LangMsg::get('PROMPT_COLLECTION_ACTIONS_LIST_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }

        return [
            'success' => true,
            'items' => $result['items'],
            'total' => $result['total'],
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    
    public function getAllPromptTags(): array
    {
        return [
            'success' => true,
            'items' => PromptCollectionManager::getInstance()->getAllTags(),
        ];
    }
}
