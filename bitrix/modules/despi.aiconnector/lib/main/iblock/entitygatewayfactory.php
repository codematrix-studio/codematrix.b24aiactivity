<?php


namespace Despi\Aiconnector\Main\Iblock;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Iblock\Element\ElementGateway;
use Despi\Aiconnector\Main\Iblock\Section\SectionGateway;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class EntityGatewayFactory
{
    public function create(EntityType $entityType): EntityGatewayInterface
    {
        return match ($entityType) {
            EntityType::IblockElement => new ElementGateway(),
            EntityType::IblockSection => new SectionGateway(),
            EntityType::HlblockElement => throw new \LogicException(
                LangMsg::get('IBLOCK_GATEWAY_NOT_IMPLEMENTED_FOR_TYPE', ['#TYPE#' => $entityType->value]),
            ),
        };
    }
}
