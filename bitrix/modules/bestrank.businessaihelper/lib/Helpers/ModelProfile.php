<?php

namespace Bestrank\BusinessAiHelper\Helpers;

use \Bestrank\BusinessAiHelper\Model\ModelProfileTable;

class ModelProfile
{
    public static function getAllModelProfiles(): array
    {
        $result = ModelProfileTable::query()
            ->setSelect(['*'])
            ->fetchAll();
        if ($result)
            return $result;
        else
            return [];
    }

    public static function getModelProfileById(int $promptId): array
    {
        $result = ModelProfileTable::query()
            ->where('ID', $promptId)
            ->setSelect(['*'])
            ->fetch();
        if ($result)
            return $result;
        else
            return [];
    }

    public static function getModelProfilesByProvider($selectedProvider = '*'): array
    {
        $arModels = ModelProfileTable::query()
            ->where('PROVIDER', $selectedProvider)
            ->setSelect(['ID', 'TITLE'])
            ->fetchAll();
        foreach ($arModels as $arModel) {
            $result[$arModel['ID']] = $arModel['TITLE'];
        }


        if ($result)
            return $result;
        else
            return [];
    }


}