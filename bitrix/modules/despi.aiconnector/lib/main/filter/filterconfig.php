<?php


namespace Despi\Aiconnector\Main\Filter;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Filter\Condition\ConditionGroup;

class FilterConfig
{
    


    public function __construct(
        public readonly EntityType $entityType,
        public readonly int $entityId,
        public readonly ?ConditionGroup $conditions = null,
        public readonly ?ConditionGroup $seoConditions = null,
        public readonly ?array $sectionFilter = null,
    ) {}

    


    public static function fromArray(array $data): self
    {
        return new self(
            entityType: EntityType::from($data['entity_type']),
            entityId: $data['entity_id'],
            conditions: isset($data['conditions']) ? ConditionGroup::fromArray($data['conditions']) : null,
            seoConditions: isset($data['seo_conditions']) ? ConditionGroup::fromArray($data['seo_conditions']) : null,
            sectionFilter: $data['section_filter'] ?? null,
        );
    }
}
