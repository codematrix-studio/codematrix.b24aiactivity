<?php


namespace Despi\Aiconnector\Core\Journal;

use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\Core\JournalService;

class JournalManager
{
    private static ?self $instance = null;
    private JournalService $service;

    private function __clone() {}

    private function __construct()
    {
        $this->service = new JournalService();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    


    public function log(
        int $profileId,
        string $entityType,
        ?int $entityId,
        string|JournalAction $action,
        array $payload = [],
        ?int $userId = null
    ): int {
        return $this->service->log($profileId, $entityType, $entityId, $action, $payload, $userId);
    }

    



    public function query(array $filter, int $limit = 50, int $offset = 0): array
    {
        return $this->service->query($filter, $limit, $offset);
    }

    public function clearForProfile(int $profileId): bool
    {
        return $this->service->clearForProfile($profileId);
    }

    public function deleteForEntity(string $entityType, int $entityId): bool
    {
        return $this->service->deleteForEntity($entityType, $entityId);
    }
}
