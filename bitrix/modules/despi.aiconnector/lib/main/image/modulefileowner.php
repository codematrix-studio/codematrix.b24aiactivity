<?php


namespace Despi\Aiconnector\Main\Image;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\ModuleFileOwnerType;

final class ModuleFileOwner
{
    
    public const TTL_SECONDS = 86400;

    


    public function __construct(
        public readonly ModuleFileOwnerType $type,
        public readonly int $profileId = 0,
        public readonly int $ownerId = 0,
        public readonly ?EntityType $entityType = null,
        public readonly int $entityTypeId = 0,
        public readonly int $entityId = 0,
        public readonly string $runId = '',
        public readonly int $stepOrder = 0,
        public readonly ?DateTime $expiresAt = null,
        public readonly int $index = 0,
    ) {}

    





    public static function result(
        int $profileId,
        ?EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $runId,
        int $stepOrder,
        int $index,
    ): self {
        if ($profileId === 0 && $entityType === null) {
            return new self(
                type: ModuleFileOwnerType::Test,
                stepOrder: $stepOrder,
                expiresAt: self::expiresIn(self::TTL_SECONDS),
                index: $index,
            );
        }

        return new self(
            type: ModuleFileOwnerType::Result,
            profileId: $profileId,
            entityType: $entityType,
            entityTypeId: $entityTypeId,
            entityId: $entityId,
            runId: $runId,
            stepOrder: $stepOrder,
            index: $index,
        );
    }

    
    public static function snapshot(
        int $profileId,
        int $snapshotId,
        ?EntityType $entityType = null,
        int $entityTypeId = 0,
        int $entityId = 0,
    ): self {
        return new self(
            type: ModuleFileOwnerType::Snapshot,
            profileId: $profileId,
            ownerId: $snapshotId,
            entityType: $entityType,
            entityTypeId: $entityTypeId,
            entityId: $entityId,
        );
    }

    
    public static function static(int $profileId, int $stepOrder): self
    {
        return new self(
            type: ModuleFileOwnerType::Static,
            profileId: $profileId,
            stepOrder: $stepOrder,
        );
    }

    
    public static function test(): self
    {
        return new self(
            type: ModuleFileOwnerType::Test,
            expiresAt: self::expiresIn(self::TTL_SECONDS),
        );
    }

    
    public static function pending(): self
    {
        return new self(
            type: ModuleFileOwnerType::Pending,
            expiresAt: self::expiresIn(self::TTL_SECONDS),
        );
    }

    private static function expiresIn(int $seconds): DateTime
    {
        return DateTime::createFromTimestamp(time() + $seconds);
    }
}
