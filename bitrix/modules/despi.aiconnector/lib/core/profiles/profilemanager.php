<?php


namespace Despi\Aiconnector\Core\Profiles;

use Bitrix\Main\InvalidOperationException;
use Bitrix\Main\ObjectNotFoundException;

use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;

class ProfileManager
{
    private const DEFAULT_PROFILE_ID = 1;

    private static ?self $instance = null;
    private ?int $activeProfileId = null;

    private function __clone() {}

    private function __construct() {}

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function setProfileId(int $profileId): void
    {
        $row = ProfileTable::getByPrimary($profileId, ['select' => ['ID', 'ACTIVE']])->fetch();
        if ($row === false) {
            throw new ObjectNotFoundException("Profile with ID {$profileId} not found");
        }
        $this->activeProfileId = $profileId;
    }

    public function getProfileId(): int
    {
        if ($this->activeProfileId !== null) {
            return $this->activeProfileId;
        }
        $this->activeProfileId = $this->getDefaultProfileId();
        return $this->activeProfileId;
    }

    public function isDefaultProfile(int $profileId): bool
    {
        return $profileId === $this->getDefaultProfileId();
    }

    





    public function profileExists(int $profileId): bool
    {
        if ($profileId <= 0) {
            return false;
        }
        $row = ProfileTable::getByPrimary($profileId, ['select' => ['ID']])->fetch();
        return $row !== false;
    }

    




    public function isProfileActive(int $profileId): bool
    {
        if ($profileId <= 0) {
            return false;
        }
        $row = ProfileTable::getByPrimary($profileId, ['select' => ['ID', 'ACTIVE']])->fetch();
        if ($row === false) {
            return false;
        }
        return ($row['ACTIVE'] ?? 'N') === 'Y';
    }

    public function getDefaultProfileId(): int
    {
        return self::DEFAULT_PROFILE_ID;
    }

    









    public function getActiveProfileList(): array
    {
        $rows = ProfileTable::getList([
            'filter' => ['=ACTIVE' => 'Y'],
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = $row;
        }
        return $out;
    }
}
