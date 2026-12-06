<?php


namespace Despi\Aiconnector\Core\Settings\Core;

use Bitrix\Main\Application;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;

class SettingsTableRepo
{
    


    public function add(array $data): int
    {
        $result = SettingsTable::add($data);
        if (!$result->isSuccess()) {
            throw new SystemException('Failed to add setting: ' . implode(', ', $result->getErrorMessages()));
        }
        return (int)$result->getId();
    }

    


    public function update(int $id, array $data): bool
    {
        $result = SettingsTable::update($id, $data);
        if (!$result->isSuccess()) {
            throw new SystemException('Failed to update setting: ' . implode(', ', $result->getErrorMessages()));
        }
        return true;
    }

    public function delete(int $id): bool
    {
        $result = SettingsTable::delete($id);
        if (!$result->isSuccess()) {
            throw new SystemException('Failed to delete setting: ' . implode(', ', $result->getErrorMessages()));
        }
        return true;
    }

    



    public function findAll(array $filter = []): array
    {
        $result = SettingsTable::getList([
            'filter' => $filter,
            'order' => ['ID' => 'ASC']
        ]);
        return $result->fetchAll();
    }

    


    public function findById(int $id): ?array
    {
        return SettingsTable::getById($id)->fetch() ?: null;
    }

    


    public function findByProfileIdAndCode(int $profileId, string $code): ?array
    {
        $result = SettingsTable::getList([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=CODE' => $code
            ],
            'select' => ['ID', 'VALUE', 'UPDATED_AT', 'MODIFIED_BY_USER_ID']
        ]);
        return $result->fetch() ?: null;
    }

    


    public function findAllByProfileId(int $profileId): array
    {
        $result = SettingsTable::getList([
            'filter' => ['=PROFILE_ID' => $profileId],
            'select' => ['CODE', 'VALUE']
        ]);
        return $result->fetchAll();
    }

    public function upsert(int $profileId, string $code, mixed $value, int $userId): bool
    {
        $existing = $this->findByProfileIdAndCode($profileId, $code);

        if ($existing) {
            $existingId = is_scalar($existing['ID']) ? (int)$existing['ID'] : 0;

            return $this->update($existingId, [
                'VALUE' => $value,
                'UPDATED_AT' => new DateTime(),
                'MODIFIED_BY_USER_ID' => $userId
            ]);
        }

        $this->add([
            'PROFILE_ID' => $profileId,
            'CODE' => $code,
            'VALUE' => $value,
            'UPDATED_AT' => new DateTime(),
            'MODIFIED_BY_USER_ID' => $userId
        ]);

        return true;
    }

    public function deleteByProfileId(int $profileId): bool
    {
        $settings = $this->findAll(['=PROFILE_ID' => $profileId]);

        foreach ($settings as $setting) {
            $settingId = is_scalar($setting['ID']) ? (int)$setting['ID'] : 0;
            $this->delete($settingId);
        }
        return true;
    }

    public function resetAutoIncrementIfEmpty(): void
    {
        $count = SettingsTable::getList([
            'count_total' => true,
            'limit' => 0,
        ])->getCount();

        if ($count === 0) {
            $tableName = SettingsTable::getTableName();
            
            $connection = Application::getConnection();
            $connection->queryExecute(
                "ALTER TABLE `{$tableName}` AUTO_INCREMENT = 1"
            );
        }
    }
}
