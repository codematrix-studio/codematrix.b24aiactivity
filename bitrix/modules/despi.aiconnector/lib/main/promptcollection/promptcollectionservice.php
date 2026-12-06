<?php


namespace Despi\Aiconnector\Main\PromptCollection;

use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\ObjectNotFoundException;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PromptCollectionService
{
    private PromptCollectionRepo $repository;

    public function __construct(?PromptCollectionRepo $repository = null)
    {
        $this->repository = $repository ?? new PromptCollectionRepo();
    }

    



    public function createPrompt(array $params): array
    {
        $fields = $this->prepareFields($params, isCreate: true);
        $this->assertRequired($fields, ['NAME', 'PROMPT']);

        $now = new DateTime();
        $fields['CREATED_AT'] = $now;
        $fields['UPDATED_AT'] = $now;

        $id = $this->repository->add($fields);
        return $this->getPrompt($id);
    }

    



    public function updatePrompt(int $id, array $params): array
    {
        if ($id <= 0) {
            throw new ArgumentNullException('promptId');
        }

        $existing = $this->repository->findById($id);
        if ($existing === null) {
            throw new ObjectNotFoundException(
                LangMsg::get('PROMPT_COLLECTION_SERVICE_NOT_FOUND', ['#ID#' => (string)$id]),
            );
        }

        $fields = $this->prepareFields($params, isCreate: false);
        if ($fields === []) {
            return $this->getPrompt($id);
        }

        $fields['UPDATED_AT'] = new DateTime();
        $this->repository->update($id, $fields);

        return $this->getPrompt($id);
    }

    public function deletePrompt(int $id): bool
    {
        if ($id <= 0) {
            throw new ArgumentNullException('promptId');
        }
        $existing = $this->repository->findById($id);
        if ($existing === null) {
            throw new ObjectNotFoundException(
                LangMsg::get('PROMPT_COLLECTION_SERVICE_NOT_FOUND', ['#ID#' => (string)$id]),
            );
        }
        return $this->repository->delete($id);
    }

    
    public function getPrompt(int $id): array
    {
        $row = $this->repository->findById($id);
        if ($row === null) {
            throw new ObjectNotFoundException(
                LangMsg::get('PROMPT_COLLECTION_SERVICE_NOT_FOUND', ['#ID#' => (string)$id]),
            );
        }
        return $this->formatPrompt($row);
    }

    



    public function getPromptList(array $filter = [], int $limit = 50, int $offset = 0): array
    {
        $search = isset($filter['search']) ? trim($filter['search']) : '';
        $tags = $this->normalizeTags($filter['tags'] ?? []);

        
        $dbFilter = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $dbFilter = [
                'LOGIC' => 'OR',
                ['%=NAME' => $like],
                ['%=PURPOSE' => $like],
            ];
        }

        if ($tags === []) {
            $total = $this->repository->count($dbFilter);
            $rows = $this->repository->findAll($dbFilter, $limit, $offset);
            return [
                'items' => array_values(array_map([$this, 'formatPrompt'], $rows)),
                'total' => $total,
            ];
        }

        $allMatching = $this->repository->findAll($dbFilter);

        $filtered = [];
        foreach ($allMatching as $row) {
            $rowTags = $this->decodeTags($row['TAGS'] ?? null);
            if (array_intersect($tags, $rowTags) !== []) {
                $filtered[] = $row;
            }
        }
        $total = count($filtered);
        $page = array_slice($filtered, $offset > 0 ? $offset : 0, $limit > 0 ? $limit : null);

        return [
            'items' => array_map([$this, 'formatPrompt'], $page),
            'total' => $total,
        ];
    }

    
    public function getAllTags(): array
    {
        $rows = $this->repository->findAll();

        $collected = [];
        foreach ($rows as $row) {
            foreach ($this->decodeTags($row['TAGS'] ?? null) as $tag) {
                $collected[$tag] = true;
            }
        }
        $tags = array_keys($collected);
        sort($tags);
        return $tags;
    }

    



    private function prepareFields(array $params, bool $isCreate): array
    {
        $fields = [];

        if (array_key_exists('NAME', $params)) {
            $name = is_string($params['NAME']) ? trim($params['NAME']) : '';
            if ($name === '' && $isCreate) {
                throw new ArgumentNullException('NAME');
            }
            if ($name !== '') {
                $fields['NAME'] = $name;
            }
        }

        if (array_key_exists('PURPOSE', $params)) {
            $fields['PURPOSE'] = is_string($params['PURPOSE']) ? $params['PURPOSE'] : '';
        }

        if (array_key_exists('PROMPT', $params)) {
            $prompt = is_string($params['PROMPT']) ? $params['PROMPT'] : '';
            if ($prompt === '' && $isCreate) {
                throw new ArgumentNullException('PROMPT');
            }
            if ($prompt !== '') {
                $fields['PROMPT'] = $prompt;
            }
        }

        if (array_key_exists('TAGS', $params)) {
            $fields['TAGS'] = $this->normalizeTags($params['TAGS']);
        }

        return $fields;
    }

    



    private function assertRequired(array $fields, array $required): void
    {
        foreach ($required as $key) {
            if (!array_key_exists($key, $fields) || $fields[$key] === '' || $fields[$key] === null) {
                throw new ArgumentNullException($key);
            }
        }
    }

    



    private function normalizeTags(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach ($raw as $item) {
            if (!is_string($item) && !is_int($item)) {
                continue;
            }
            $tag = trim((string)$item);
            if ($tag === '') {
                continue;
            }
            $clean[$tag] = true;
        }
        return array_keys($clean);
    }

    



    private function decodeTags(mixed $raw): array
    {
        if (is_array($raw)) {
            return $this->normalizeTags($raw);
        }
        return [];
    }

    



    private function formatPrompt(array $row): array
    {
        $row['TAGS'] = $this->decodeTags($row['TAGS'] ?? null);
        $row['CREATED_AT'] = $this->formatDate($row['CREATED_AT'] ?? null);
        $row['UPDATED_AT'] = $this->formatDate($row['UPDATED_AT'] ?? null);
        return $row;
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value instanceof DateTime) {
            return $value->toString();
        }
        if (is_string($value) && $value !== '') {
            return $value;
        }
        return null;
    }
}
