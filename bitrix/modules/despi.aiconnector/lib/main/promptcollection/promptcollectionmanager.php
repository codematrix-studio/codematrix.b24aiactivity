<?php


namespace Despi\Aiconnector\Main\PromptCollection;

class PromptCollectionManager
{
    private static ?self $instance = null;
    private PromptCollectionService $service;

    private function __clone() {}

    private function __construct()
    {
        $this->service = new PromptCollectionService();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    



    public function addPrompt(array $params): array
    {
        return $this->service->createPrompt($params);
    }

    



    public function updatePrompt(int $id, array $params): array
    {
        return $this->service->updatePrompt($id, $params);
    }

    public function deletePrompt(int $id): bool
    {
        return $this->service->deletePrompt($id);
    }

    
    public function getPrompt(int $id): array
    {
        return $this->service->getPrompt($id);
    }

    



    public function getPromptList(array $filter = [], int $limit = 50, int $offset = 0): array
    {
        return $this->service->getPromptList($filter, $limit, $offset);
    }

    
    public function getAllTags(): array
    {
        return $this->service->getAllTags();
    }
}
