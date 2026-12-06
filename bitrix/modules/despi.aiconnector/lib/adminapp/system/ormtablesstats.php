<?php



namespace Despi\Aiconnector\AdminApp\System;

use Bitrix\Main\Application;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\Type\Date;
use Despi\Aiconnector\Orm\Crud\Crud;
use Despi\Aiconnector\Orm\Crud\Registry;
use Despi\Aiconnector\Orm\Crud\TableConfig;




final class OrmTablesStats
{
    
    private const DATE_FIELD_PRIORITY = ['CREATED_AT', 'DATE_CREATE', 'TIMESTAMP_X'];

    


    public static function collect(int $profileId): array
    {
        $result = [];
        foreach (Registry::listBases() as $base) {
            $result[] = self::collectOne($base, $profileId);
        }

        return $result;
    }

    


    private static function collectOne(string $base, int $profileId): array
    {
        $item = [
            'base' => $base,
            'dbTable' => '',
            'profileScoped' => false,
            'rows' => null,
            'sizeBytes' => null,
            'lastAt' => null,
        ];

        try {
            $config = TableConfig::of($base);
            
            $tableFqn = $config->tableFqn;
            $item['dbTable'] = $tableFqn::getTableName();
            $item['profileScoped'] = $config->profileScoped;
        } catch (\Throwable) {
            return $item;
        }

        $filter = $config->profileScoped ? [Crud::PROFILE_FILTER_COLUMN => $profileId] : [];

        try {
            $item['rows'] = (int) $tableFqn::getCount($filter);
        } catch (\Throwable) {
            $item['rows'] = null;
        }

        try {
            $item['sizeBytes'] = self::tableSize($item['dbTable']);
        } catch (\Throwable) {
            $item['sizeBytes'] = null;
        }

        try {
            $item['lastAt'] = self::lastAt($base, $config, $tableFqn, $filter);
        } catch (\Throwable) {
            $item['lastAt'] = null;
        }

        return $item;
    }

    


    private static function tableSize(string $dbTable): ?int
    {
        if ($dbTable === '') {
            return null;
        }

        $connection = Application::getConnection();
        if (!$connection instanceof \Bitrix\Main\DB\Connection) {
            return null;
        }
        $helper = $connection->getSqlHelper();
        $row = $connection->query(
            'SELECT DATA_LENGTH + INDEX_LENGTH AS SIZE_BYTES FROM information_schema.TABLES'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $helper->forSql($dbTable) . "'"
        )->fetch();

        if (!is_array($row) || !isset($row['SIZE_BYTES']) || !is_numeric($row['SIZE_BYTES'])) {
            return null;
        }

        return (int) $row['SIZE_BYTES'];
    }

    





    private static function lastAt(string $base, TableConfig $config, string $tableFqn, array $filter): ?string
    {
        $dateField = self::dateField($config);
        if ($dateField === null) {
            return null;
        }

        $primary = constant(Registry::getConfigClass($base) . '::PRIMARY_KEY');
        if (!is_string($primary) || $primary === '') {
            return null;
        }

        $row = $tableFqn::getList([
            'select' => [$dateField],
            'filter' => $filter,
            'order' => [$primary => 'DESC'],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        $value = $row[$dateField] ?? null;
        if ($value instanceof Date) {
            return date('c', $value->getTimestamp());
        }

        return null;
    }

    private static function dateField(TableConfig $config): ?string
    {
        $dateFields = [];
        foreach ($config->fieldTypes as $id => $type) {
            if ($type === 'datetime') {
                $dateFields[] = $id;
            }
        }

        foreach (self::DATE_FIELD_PRIORITY as $preferred) {
            if (in_array($preferred, $dateFields, true)) {
                return $preferred;
            }
        }

        return $dateFields[0] ?? null;
    }
}
