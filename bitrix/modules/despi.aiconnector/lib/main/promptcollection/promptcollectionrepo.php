<?php


namespace Despi\Aiconnector\Main\PromptCollection;

use Bitrix\Main\SystemException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PromptCollectionRepo
{
    
    public function add(array $data): int
    {
        $result = PromptCollectionTable::add($data);
        if (!$result->isSuccess()) {
            throw new SystemException(LangMsg::get(
                'PROMPT_COLLECTION_REPO_ADD_ERROR',
                ['#MESSAGE#' => implode(', ', $result->getErrorMessages())],
            ));
        }
        return (int)$result->getId();
    }

    
    public function update(int $id, array $data): bool
    {
        $result = PromptCollectionTable::update($id, $data);
        if (!$result->isSuccess()) {
            throw new SystemException(LangMsg::get(
                'PROMPT_COLLECTION_REPO_UPDATE_ERROR',
                ['#MESSAGE#' => implode(', ', $result->getErrorMessages())],
            ));
        }
        return true;
    }

    public function delete(int $id): bool
    {
        $result = PromptCollectionTable::delete($id);
        if (!$result->isSuccess()) {
            throw new SystemException(LangMsg::get(
                'PROMPT_COLLECTION_REPO_DELETE_ERROR',
                ['#MESSAGE#' => implode(', ', $result->getErrorMessages())],
            ));
        }
        return true;
    }

    
    public function findById(int $id): ?array
    {
        $row = PromptCollectionTable::getById($id)->fetch();
        return is_array($row) ? $row : null;
    }

    




    public function findAll(array $filter = [], int $limit = 0, int $offset = 0, array $order = ['UPDATED_AT' => 'DESC', 'ID' => 'DESC']): array
    {
        $params = [
            'filter' => $filter,
            'order' => $order,
        ];
        if ($limit > 0) {
            $params['limit'] = $limit;
            $params['offset'] = max($offset, 0);
        }
        return PromptCollectionTable::getList($params)->fetchAll();
    }

    
    public function count(array $filter = []): int
    {
        return (int)PromptCollectionTable::getCount($filter);
    }
}
