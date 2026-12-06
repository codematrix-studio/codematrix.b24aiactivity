<?php


namespace Despi\Aiconnector\Main\Filter;


class IblockElementFilter implements EntityFilterInterface
{
    public function getMatchingIds(FilterConfig $config, int $limit = 0, int $offset = 0): array
    {
        \Bitrix\Main\Loader::includeModule('iblock');

        $filter = $this->buildFilter($config);
        if ($filter === null) {
            return [];
        }

        $offset = max(0, $offset);
        $limit = max(0, $limit);

        if ($offset > 0 && $limit > 0) {
            $navParams = ['nTopCount' => $offset + $limit];
        } elseif ($limit > 0) {
            $navParams = ['nTopCount' => $limit];
        } else {
            $navParams = false;
        }

        $ids = [];
        
        $result = \CIBlockElement::GetList(
            ['ID' => 'ASC'],
            $filter,
            false,
            $navParams,
            ['ID'],
        );
        while ($row = $result->Fetch()) {
            $ids[] = (int)$row['ID'];
        }

        if ($offset > 0) {
            return array_slice($ids, $offset, $limit > 0 ? $limit : null);
        }

        return $ids;
    }

    public function countMatching(FilterConfig $config): int
    {
        \Bitrix\Main\Loader::includeModule('iblock');

        $filter = $this->buildFilter($config);
        if ($filter === null) {
            return 0;
        }

        
        $count = \CIBlockElement::GetList(
            [],
            $filter,
            [],
        );

        return $count;
    }

    public function matches(FilterConfig $config, int $entityId): bool
    {
        \Bitrix\Main\Loader::includeModule('iblock');

        $filter = $this->buildFilter($config);
        if ($filter === null) {
            return false;
        }

        
        
        
        
        $allowedIds = $this->normalizeIdFilter($filter['=ID'] ?? null);
        if ($allowedIds !== null && !in_array($entityId, $allowedIds, true)) {
            return false;
        }

        $filter['=ID'] = $entityId;

        
        $result = \CIBlockElement::GetList(
            [],
            $filter,
            false,
            ['nTopCount' => 1],
            ['ID'],
        );

        return $result->Fetch() !== false;
    }

    





    private function buildFilter(FilterConfig $config): ?array
    {
        $filter = ['IBLOCK_ID' => $config->entityId];

        if ($config->conditions !== null && !$config->conditions->isEmpty()) {
            $filter = array_merge($filter, $config->conditions->toBitrixFilter());
        }

        if ($config->sectionFilter !== null && $config->sectionFilter !== []) {
            $filter = array_merge($filter, $config->sectionFilter);
        }

        if ($config->seoConditions !== null && !$config->seoConditions->isEmpty()) {
            $seoIds = (new SeoConditionResolver(SeoConditionResolver::ENTITY_ELEMENT))
                ->resolve($config->entityId, $config->seoConditions);
            if ($seoIds === []) {
                return null;
            }

            
            
            $existingIds = $this->normalizeIdFilter($filter['=ID'] ?? null);
            if ($existingIds !== null) {
                $seoIds = array_values(array_intersect($seoIds, $existingIds));
                if ($seoIds === []) {
                    return null;
                }
            }

            $filter['=ID'] = $seoIds;
        }

        return $filter;
    }

    





    private function normalizeIdFilter(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        $values = is_array($value) ? $value : [$value];

        $ids = [];
        foreach ($values as $item) {
            if (is_scalar($item)) {
                $ids[] = (int)$item;
            }
        }

        return $ids;
    }
}
