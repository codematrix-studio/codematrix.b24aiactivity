<?php


namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;

class EntityFieldActions
{
    public const ACTION_MAP = [
        'getEntityFields' => [
            'params' => [
                'entityType' => 'string',
                'entityId' => 'int',
            ],
        ],
        'getLinkedValues' => [
            'params' => [
                'entityType' => 'string',
                'entityId' => 'int',
                'propertyId' => 'string',
                'limit' => 'int',
                'offset' => 'int',
            ],
        ],
    ];

    private EntityGatewayFactory $entityGatewayFactory;

    public function __construct()
    {
        $this->entityGatewayFactory = new EntityGatewayFactory();
    }

    


    public function getEntityFields(string $entityType, int $entityId): array
    {
        $type = EntityType::from($entityType);
        $gateway = $this->entityGatewayFactory->create($type);
        $descriptors = $gateway->getFields($entityId);

        $filtered = $this->filterDescriptorsForType($type, $descriptors);

        return ['fields' => array_map(static fn(FieldDescriptor $d): array => $d->toArray(), $filtered)];
    }

    


    public function getLinkedValues(
        string $entityType,
        int $entityId,
        string $propertyId,
        int $limit = 10,
        int $offset = 0,
    ): array {
        $type = EntityType::from($entityType);
        $gateway = $this->entityGatewayFactory->create($type);
        return $gateway->getLinkedValues($entityId, $propertyId, $limit, $offset);
    }

    







    private function filterDescriptorsForType(EntityType $type, array $descriptors): array
    {
        if ($type !== EntityType::IblockSection) {
            return $descriptors;
        }
        return array_values(array_filter(
            $descriptors,
            static fn(FieldDescriptor $d): bool => $d->isFile === false,
        ));
    }
}
