<?php



namespace Despi\Aiconnector\Main\Services;

use Despi\Aiconnector\Main\Dto\FilterConfig;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\IblockFieldPlace;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Filter\Condition\ConditionGroup;
use Despi\Aiconnector\Main\Filter\Condition\FilterCondition;
use Despi\Aiconnector\Main\Filter\Condition\Operator;
use Despi\Aiconnector\Main\Filter\EntityFilterInterface;
use Despi\Aiconnector\Main\Filter\FilterFactory;
use Despi\Aiconnector\Main\Filter\SectionFilterBuilder;
use Despi\Aiconnector\Main\Filter\SectionParentFilterBuilder;
use Despi\Aiconnector\Main\Iblock\Element\PropertyRegistry;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Iblock\EntityGatewayInterface;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\LinkedValuesReader;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

class DataSourceService
{
    private const FILTERABLE_TYPES = [
        IblockFieldTypes::String,
        IblockFieldTypes::Integer,
        IblockFieldTypes::Double,
        IblockFieldTypes::Date,
        IblockFieldTypes::DateTime,
        IblockFieldTypes::List,
        IblockFieldTypes::IblockElementBinding,
        IblockFieldTypes::HlblockElementBinding,
    ];

    








    private const ELEMENT_FIELDS_EXCLUDED_FROM_FILTER = ['IBLOCK_SECTION_ID'];

    private ?EntityType $entityType = null;
    private ?FilterConfig $filterConfig = null;
    private ?EntityFilterInterface $filter = null;
    private ?EntityGatewayInterface $entityGateway = null;
    private EntityGatewayFactory $entityGatewayFactory;
    private ?PropertyRegistry $propertyRegistry = null;
    private ?LinkedValuesReader $linkedValuesReader = null;

    public function __construct(?EntityGatewayFactory $entityGatewayFactory = null)
    {
        $this->entityGatewayFactory = $entityGatewayFactory ?? new EntityGatewayFactory();
    }

    public function resolveEntityType(): EntityType
    {
        if ($this->entityType === null) {
            $this->entityType = EntityType::tryFrom(GeneralSettings::getEntityType())
                ?? EntityType::IblockElement;
        }
        return $this->entityType;
    }

    public function resolveEntitySourceId(): int
    {
        $entityType = $this->resolveEntityType();
        return match ($entityType) {
            EntityType::IblockElement,
            EntityType::IblockSection => GeneralSettings::getSourceEntityId(),
            EntityType::HlblockElement => throw new \LogicException(
                "Source entity ID for entity type '{$entityType->value}' is not implemented yet"
            ),
        };
    }

    public function buildFilterConfig(): FilterConfig
    {
        if ($this->filterConfig !== null) {
            return $this->filterConfig;
        }

        $entityType = $this->resolveEntityType();
        $entitySourceId = $this->resolveEntitySourceId();

        [$conditions, $seoConditions] = $this->buildConditions($entitySourceId);
        $sectionFilter = $this->buildSectionFilter($entitySourceId);

        $this->filterConfig = new FilterConfig(
            entityType: $entityType,
            entityId: $entitySourceId,
            conditions: $conditions,
            seoConditions: $seoConditions,
            sectionFilter: $sectionFilter,
        );

        return $this->filterConfig;
    }

    public function isCatchCreate(): bool
    {
        return GeneralSettings::isCatchCreate();
    }

    public function isCatchUpdate(): bool
    {
        return GeneralSettings::isCatchUpdate();
    }

    


    public function getMatchingIds(int $limit = 0, int $offset = 0): array
    {
        return $this->getFilter()->getMatchingIds($this->buildFilterConfig(), $limit, $offset);
    }

    public function countMatching(): int
    {
        return $this->getFilter()->countMatching($this->buildFilterConfig());
    }

    public function matches(int $entityId): bool
    {
        return $this->getFilter()->matches($this->buildFilterConfig(), $entityId);
    }

    



    public function loadElements(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $this->resolveEntityType();
        $entitySourceId = $this->resolveEntitySourceId();
        $snapshots = $this->getEntityGateway()->getSnapshotsBatch($entitySourceId, $ids);

        $result = [];
        foreach ($snapshots as $id => $snapshot) {
            $result[$id] = $snapshot->toFlatArray();
        }
        return $result;
    }

    


    public function loadMatchingElements(int $limit = 0): array
    {
        $ids = $this->getMatchingIds($limit);
        if (empty($ids)) {
            return [];
        }
        return $this->loadElements($ids);
    }

    private function getFilter(): EntityFilterInterface
    {
        if ($this->filter === null) {
            $this->filter = FilterFactory::create($this->resolveEntityType());
        }
        return $this->filter;
    }

    private function getEntityGateway(): EntityGatewayInterface
    {
        if ($this->entityGateway === null) {
            $this->entityGateway = $this->entityGatewayFactory->create($this->resolveEntityType());
        }
        return $this->entityGateway;
    }

    private function getPropertyRegistry(): PropertyRegistry
    {
        if ($this->propertyRegistry === null) {
            $this->propertyRegistry = new PropertyRegistry();
        }
        return $this->propertyRegistry;
    }

    private function getLinkedValuesReader(): LinkedValuesReader
    {
        if ($this->linkedValuesReader === null) {
            $this->linkedValuesReader = new LinkedValuesReader();
        }
        return $this->linkedValuesReader;
    }

    





    private function readSectionIds(): array
    {
        $val = GeneralSettings::getSectionIds();

        $result = [];
        foreach ($val as $item) {
            if (!is_array($item) && !is_object($item)) {
                continue;
            }
            $row = is_object($item) ? (array)$item : $item;

            $id = 0;
            if (isset($row['ID']) && is_numeric($row['ID'])) {
                $id = (int)$row['ID'];
            }
            if ($id <= 0) {
                continue;
            }

            $withSubsections = isset($row['WITH_SUBSECTIONS'])
                && in_array($row['WITH_SUBSECTIONS'], ['Y', true, 1, '1'], true);

            $result[] = ['id' => $id, 'withSubsections' => $withSubsections];
        }

        return $result;
    }

    


    private function buildConditions(int $entitySourceId): array
    {
        [$mainGroup, $seoGroup] = $this->parseFilterFields($entitySourceId);

        if ($mainGroup !== null && $mainGroup->isEmpty()) {
            $mainGroup = null;
        }
        if ($seoGroup !== null && $seoGroup->isEmpty()) {
            $seoGroup = null;
        }

        return [$mainGroup, $seoGroup];
    }

    









    private function parseFilterFields(int $entitySourceId): array
    {
        $raw = GeneralSettings::getFilterFieldsBx();
        if (empty($raw)) {
            return [null, null];
        }

        $complexValue = $raw['complex_value'] ?? null;
        if (!is_array($complexValue) || empty($complexValue)) {
            return [null, null];
        }

        $descriptors = $this->indexDescriptorsById($entitySourceId);

        $mainGroup = new ConditionGroup('AND');
        $seoGroup = new ConditionGroup('AND');

        foreach ($complexValue as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = $item['value'] ?? null;
            if (!is_array($row)) {
                continue;
            }

            
            $parsed = $this->parseOneFilterRow($row, $descriptors, $entitySourceId);
            if ($parsed === null) {
                continue;
            }

            [$descriptor, $condition] = $parsed;

            if ($descriptor->place === IblockFieldPlace::Seo) {
                $seoGroup->addCondition($condition);
            } else {
                $mainGroup->addCondition($condition);
            }
        }

        return [
            $mainGroup->isEmpty() ? null : $mainGroup,
            $seoGroup->isEmpty() ? null : $seoGroup,
        ];
    }

    


    private function indexDescriptorsById(int $entitySourceId): array
    {
        $index = [];
        foreach ($this->getEntityGateway()->getFields($entitySourceId) as $descriptor) {
            $index[$descriptor->id] = $descriptor;
        }
        return $index;
    }

    




    private function parseOneFilterRow(array $row, array $descriptors, int $entitySourceId): ?array
    {
        $bx = $row['bx'] ?? null;
        $conditionName = $row['condition'] ?? null;

        if (!is_array($bx) && !is_object($bx)) {
            return null;
        }
        if (!is_string($conditionName)) {
            return null;
        }

        $bxArr = is_object($bx) ? (array)$bx : $bx;
        $fieldId = (string)($bxArr['id'] ?? '');
        if ($fieldId === '') {
            return null;
        }

        $descriptor = $descriptors[$fieldId] ?? null;
        if ($descriptor === null) {
            return null;
        }
        if (!in_array($descriptor->type, self::FILTERABLE_TYPES, true)) {
            return null;
        }
        if (
            $this->resolveEntityType() === EntityType::IblockElement
            && in_array($descriptor->id, self::ELEMENT_FIELDS_EXCLUDED_FROM_FILTER, true)
        ) {
            return null;
        }

        $operator = Operator::fromSettingsCondition($conditionName);
        $rawValue = $row['value'] ?? null;

        
        
        
        if ($this->isEmptyFilterValue($rawValue)) {
            $operator = $operator->forEmptyValue();
        }

        $field = $this->buildFilterFieldKey($descriptor);

        if (!$operator->needsValue()) {
            return [$descriptor, new FilterCondition($field, $operator)];
        }

        $value = $this->normalizeValue(
            $descriptor,
            $rawValue,
            $operator,
            $entitySourceId,
        );

        
        
        if ($value === null) {
            return null;
        }
        if (($operator === Operator::In || $operator === Operator::Range) && $value === []) {
            return null;
        }

        return [$descriptor, new FilterCondition($field, $operator, $value)];
    }

    



    private function isEmptyFilterValue(mixed $value): bool
    {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            if ($value === []) {
                return true;
            }
            if (!array_key_exists('id', $value)) {
                return false;
            }
            $value = $value['id'];
        }
        if ($value === null) {
            return true;
        }
        return is_string($value) && trim($value) === '';
    }

    private function buildFilterFieldKey(FieldDescriptor $descriptor): string
    {
        if ($descriptor->place === IblockFieldPlace::Property) {
            
            
            
            return $this->resolveEntityType() === EntityType::IblockSection
                ? $descriptor->id
                : 'PROPERTY_' . $descriptor->id;
        }
        return $descriptor->id;
    }

    





    private function normalizeValue(
        FieldDescriptor $descriptor,
        mixed $rawValue,
        Operator $operator,
        int $entitySourceId,
    ): mixed {
        if ($operator === Operator::In || $operator === Operator::Range) {
            $list = is_array($rawValue) ? $rawValue : [$rawValue];
            $normalized = [];
            foreach ($list as $one) {
                $normalized[] = $this->normalizeScalar($descriptor, $one, $entitySourceId);
            }
            return array_values(array_filter($normalized, static fn($v): bool => $v !== null));
        }

        return $this->normalizeScalar($descriptor, $rawValue, $entitySourceId);
    }

    private function normalizeScalar(FieldDescriptor $descriptor, mixed $value, int $entitySourceId): mixed
    {
        $extracted = $this->extractIdValue($value);

        return match ($descriptor->type) {
            IblockFieldTypes::Integer => $this->castIntOrNull($extracted),
            IblockFieldTypes::Double => $this->castFloatOrNull($extracted),
            IblockFieldTypes::List => $this->castIntOrNull($extracted),
            IblockFieldTypes::IblockElementBinding => $this->castIntOrNull($extracted),
            IblockFieldTypes::HlblockElementBinding => $this->resolveHlblockXmlId($descriptor, $extracted, $entitySourceId),
            default => is_scalar($extracted) ? (string) $extracted : '',
        };
    }

    private function extractIdValue(mixed $value): mixed
    {
        if (is_object($value)) {
            return isset($value->id) ? $value->id : null;
        }
        if (is_array($value) && array_key_exists('id', $value)) {
            return $value['id'];
        }
        return $value;
    }

    private function castIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return is_numeric($value) ? (int) $value : null;
    }

    private function castFloatOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return is_numeric($value) ? (float) $value : null;
    }

    private function resolveHlblockXmlId(FieldDescriptor $descriptor, mixed $rawId, int $entitySourceId): ?string
    {
        $hlbRecordId = $this->castIntOrNull($rawId);
        if ($hlbRecordId === null || $hlbRecordId <= 0) {
            return null;
        }

        $tableName = $this->resolveDirectoryTableName($descriptor, $entitySourceId);
        if ($tableName === '') {
            return null;
        }

        return $this->getLinkedValuesReader()->resolveHlblockXmlIdByTableName($tableName, $hlbRecordId);
    }

    private function resolveDirectoryTableName(FieldDescriptor $descriptor, int $entitySourceId): string
    {
        $prop = $this->getPropertyRegistry()->findByIdent($entitySourceId, $descriptor->id);
        if ($prop === null) {
            return '';
        }

        $settings = $prop['USER_TYPE_SETTINGS_LIST'] ?? $prop['USER_TYPE_SETTINGS'] ?? [];
        if (is_string($settings)) {
            $settings = unserialize($settings, ['allowed_classes' => false]);
            if (!is_array($settings)) {
                $settings = [];
            }
        }
        if (!is_array($settings)) {
            return '';
        }

        $table = $settings['TABLE_NAME'] ?? '';
        return is_string($table) ? $table : '';
    }

    












    private function buildSectionFilter(int $entitySourceId): ?array
    {
        $entityType = $this->resolveEntityType();
        if ($entityType !== EntityType::IblockElement && $entityType !== EntityType::IblockSection) {
            return null;
        }
        $sections = $this->readSectionIds();
        if ($sections === [] || $entitySourceId <= 0) {
            return null;
        }
        if ($entityType === EntityType::IblockSection) {
            return (new SectionParentFilterBuilder())->build($entitySourceId, $sections);
        }
        return (new SectionFilterBuilder())->build($entitySourceId, $sections);
    }
}
