<?php

namespace Bestrank\BusinessAiHelper\Helpers;
use \Bestrank\BusinessAiHelper\Model\PromptTable;
class Prompts
{
    public static function getAllPrompts():array
    {
        $result = PromptTable::query()
            ->setSelect(['*'])
            ->fetchAll();
        if ($result)
            return $result;
        else
            return [];
    }

    public static function getPromptById(int $promptId):array
    {
        $result = PromptTable::query()
            ->where('ID', $promptId)
            ->setSelect(['*'])
            ->fetch();
        if ($result)
            return $result;
        else
            return [];
    }

    public static function getPromptByIds(array $promptIds):array
    {
        $result = PromptTable::query()
            ->whereIn('ID', $promptIds)
            ->setSelect(['*'])
            ->fetchAll();
        if ($result)
            return $result;
        else
            return [];
    }

    public static function getPromptsByModels(array $modelIds):array
    {
        $result = PromptTable::query()
            ->whereIn('MODEL_ID', $modelIds)
            ->setSelect(['*'])
            ->fetchAll();
        if ($result)
            return $result;
        else
            return [];
    }

}