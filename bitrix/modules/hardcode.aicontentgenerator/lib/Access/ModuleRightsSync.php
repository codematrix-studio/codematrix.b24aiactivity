<?php

namespace Hardcode\AiContentGenerator\Access;

use Bitrix\Main\Application;
use Hardcode\AiContentGenerator\Config\Options;

class ModuleRightsSync
{
    public static function syncFromOptions(): void
    {
        $connection = Application::getConnection();
        $moduleId = Options::MODULE_ID;
        $groupIds = Options::getGroupIds('module_access_groups');

        $connection->query(
            "DELETE FROM b_module_group WHERE MODULE_ID = '" . $connection->getSqlHelper()->forSql($moduleId) . "' AND G_ACCESS = 'R'"
        );

        foreach ($groupIds as $groupId) {
            if ($groupId <= 0) {
                continue;
            }

            $existing = $connection->query(
                "SELECT G_ACCESS FROM b_module_group WHERE MODULE_ID = '"
                . $connection->getSqlHelper()->forSql($moduleId)
                . "' AND GROUP_ID = " . (int)$groupId
            )->fetch();

            if ($existing !== false && (string)$existing['G_ACCESS'] === 'W') {
                continue;
            }

            if ($existing !== false) {
                $connection->query(
                    "UPDATE b_module_group SET G_ACCESS = 'R' WHERE MODULE_ID = '"
                    . $connection->getSqlHelper()->forSql($moduleId)
                    . "' AND GROUP_ID = " . (int)$groupId
                );
                continue;
            }

            $connection->query(
                "INSERT INTO b_module_group (MODULE_ID, GROUP_ID, G_ACCESS) VALUES ('"
                . $connection->getSqlHelper()->forSql($moduleId)
                . "', "
                . (int)$groupId
                . ", 'R')"
            );
        }
    }
}
