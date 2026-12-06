<?php


namespace Despi\Aiconnector\Main\Filter;


interface EntityFilterInterface
{
    


    public function getMatchingIds(FilterConfig $config, int $limit = 0, int $offset = 0): array;

    public function countMatching(FilterConfig $config): int;

    public function matches(FilterConfig $config, int $entityId): bool;
}
