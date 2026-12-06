<?php


namespace Despi\Aiconnector\Main\Storage;

final class GenerationQueueFormat
{
    private const LINE_PREFIX = 'generation_line_';

    



    public const TAG_PREFIX = 'entity:';

    
    public const RESULT_KEY_ENTITY_MISSING = 'entity_missing';

    
    public static function lineIdFor(int $profileId): string
    {
        return self::LINE_PREFIX . $profileId;
    }

    
    public static function tagFor(int $entityId): string
    {
        return self::TAG_PREFIX . $entityId;
    }

    
    public static function entityIdFromTag(string $tag): ?int
    {
        if (!str_starts_with($tag, self::TAG_PREFIX)) {
            return null;
        }
        $idPart = substr($tag, strlen(self::TAG_PREFIX));
        if ($idPart === '' || !ctype_digit($idPart)) {
            return null;
        }
        $entityId = (int)$idPart;
        return $entityId > 0 ? $entityId : null;
    }
}
