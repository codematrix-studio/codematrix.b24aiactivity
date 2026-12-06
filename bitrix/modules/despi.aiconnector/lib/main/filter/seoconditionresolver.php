<?php


namespace Despi\Aiconnector\Main\Filter;

use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\InheritedPropertyTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Filter\Condition\ConditionGroup;
use Despi\Aiconnector\Main\Filter\Condition\FilterCondition;
use Despi\Aiconnector\Main\Filter\Condition\Operator;

class SeoConditionResolver
{
    public const ENTITY_ELEMENT = 'E';
    public const ENTITY_SECTION = 'S';

    private string $entityType;

    


    public function __construct(string $entityType)
    {
        if ($entityType !== self::ENTITY_ELEMENT && $entityType !== self::ENTITY_SECTION) {
            throw new \InvalidArgumentException("Unknown SEO entity type: {$entityType}");
        }
        $this->entityType = $entityType;
    }

    





    public function resolve(int $iblockId, ConditionGroup $group): array
    {
        Loader::includeModule('iblock');

        $sets = [];
        foreach ($group->getItems() as $item) {
            if (!$item instanceof FilterCondition) {
                continue;
            }
            $sets[] = $this->resolveCondition($iblockId, $item);
        }

        if ($sets === []) {
            return [];
        }

        if ($group->getLogic() === 'OR') {
            $merged = [];
            foreach ($sets as $set) {
                foreach ($set as $id) {
                    $merged[$id] = true;
                }
            }
            return array_keys($merged);
        }

        $intersection = $sets[0];
        for ($i = 1, $n = count($sets); $i < $n; $i++) {
            $intersection = array_values(array_intersect($intersection, $sets[$i]));
            if ($intersection === []) {
                return [];
            }
        }
        return $intersection;
    }

    


    private function resolveCondition(int $iblockId, FilterCondition $condition): array
    {
        $code = $condition->field;
        $value = $condition->value;
        $isBlank = $value === null || (is_string($value) && trim($value) === '');
        $stringValue = is_scalar($value) ? (string) $value : '';

        return match ($condition->operator) {
            Operator::Empty => $this->exclude($iblockId, $this->fetchFilledIds($iblockId, $code)),
            Operator::NotEmpty => $this->fetchFilledIds($iblockId, $code),
            Operator::Equal => $isBlank
                ? $this->exclude($iblockId, $this->fetchFilledIds($iblockId, $code))
                : $this->fetchTemplateIds($iblockId, $code, ['=TEMPLATE' => $stringValue]),
            Operator::NotEqual => $isBlank
                ? $this->fetchFilledIds($iblockId, $code)
                : $this->exclude($iblockId, $this->fetchTemplateIds($iblockId, $code, ['=TEMPLATE' => $stringValue])),
            Operator::Contains => $this->fetchTemplateIds($iblockId, $code, ['%TEMPLATE' => $stringValue]),
            Operator::NotContains => $this->exclude(
                $iblockId,
                $this->fetchTemplateIds($iblockId, $code, ['%TEMPLATE' => $stringValue]),
            ),
            default => [],
        };
    }

    




    private function fetchFilledIds(int $iblockId, string $code): array
    {
        return $this->fetchTemplateIds($iblockId, $code, ['!=TEMPLATE' => '']);
    }

    





    private function exclude(int $iblockId, array $excludedIds): array
    {
        $excluded = array_flip($excludedIds);
        $result = [];
        foreach ($this->fetchAllEntityIds($iblockId) as $id) {
            if (!isset($excluded[$id])) {
                $result[] = $id;
            }
        }
        return $result;
    }

    





    private function fetchTemplateIds(int $iblockId, string $code, array $templateFilter): array
    {
        $rs = InheritedPropertyTable::getList([
            'select' => ['ENTITY_ID'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ENTITY_TYPE' => $this->entityType,
                '=CODE' => $code,
            ] + $templateFilter,
        ]);

        $ids = [];
        while ($row = $rs->fetch()) {
            $entityId = $this->toId($row['ENTITY_ID'] ?? null);
            if ($entityId > 0) {
                $ids[$entityId] = true;
            }
        }
        return array_keys($ids);
    }

    


    private function fetchAllEntityIds(int $iblockId): array
    {
        $query = [
            'select' => ['ID'],
            'filter' => ['=IBLOCK_ID' => $iblockId],
        ];

        $rs = match ($this->entityType) {
            self::ENTITY_SECTION => SectionTable::getList($query),
            default => ElementTable::getList($query),
        };

        $ids = [];
        while ($row = $rs->fetch()) {
            $id = $this->toId($row['ID'] ?? null);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    private function toId(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
