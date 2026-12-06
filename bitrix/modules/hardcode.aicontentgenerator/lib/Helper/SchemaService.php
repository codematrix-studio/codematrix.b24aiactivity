<?php

namespace Hardcode\AiContentGenerator\Helper;

use Bitrix\Main\Application;

class SchemaService
{
    /** @var array<string, string> */
    private const TABLES = [
        'hcaig_directory_label' => <<<'SQL'
CREATE TABLE IF NOT EXISTS hcaig_directory_label (
    ID INT(11) NOT NULL AUTO_INCREMENT,
    IBLOCK_ID INT(11) NOT NULL,
    PROPERTY_CODE VARCHAR(255) NOT NULL,
    LABEL_FIELD VARCHAR(128) NOT NULL DEFAULT 'UF_NAME',
    PRIMARY KEY (ID),
    UNIQUE KEY UX_HCAIG_DIRECTORY_LABEL (IBLOCK_ID, PROPERTY_CODE)
)
SQL,
    ];

    /** @var array<string, array<string, string>> */
    private const COLUMNS = [
        'hcaig_jobs' => [
            'SEO_BRIEF' => 'TEXT NULL',
            'SEO_MAX_WORDS' => 'INT(11) NOT NULL DEFAULT 400',
            'SEO_PIPELINE' => 'VARCHAR(64) NULL',
            'SEO_PIPELINE_VERSION' => 'INT(11) NULL',
            'EXTERNAL_BATCH_KEY' => 'VARCHAR(36) NULL',
            'PROVIDER' => 'VARCHAR(32) NULL',
            'TEMPERATURE' => 'DECIMAL(4,2) NULL',
            'MAX_TOKENS' => 'INT(11) NULL',
            'IS_PREVIEW' => "CHAR(1) NOT NULL DEFAULT 'N'",
        ],
        'hcaig_job_items' => [
            'EXTERNAL_KEY' => 'VARCHAR(36) NULL',
            'EXTERNAL_STATUS' => 'VARCHAR(32) NULL',
            'RETRY_COUNT' => 'INT(11) NOT NULL DEFAULT 0',
            'SEO_BILLING' => 'TEXT NULL',
            'GENERATED_CONTENT' => 'MEDIUMTEXT NULL',
        ],
        'hcaig_history' => [
            'PROVIDER' => 'VARCHAR(32) NULL',
            'GEN_CHARGED' => 'DECIMAL(12,4) NULL',
            'COST_USD' => 'DECIMAL(12,6) NULL',
            'COST_RUB' => 'DECIMAL(12,2) NULL',
        ],
    ];

    public static function ensureSchema(): void
    {
        $connection = Application::getConnection();

        foreach (self::TABLES as $table => $ddl) {
            if (!$connection->isTableExists($table)) {
                $connection->queryExecute($ddl);
            }
        }

        foreach (self::COLUMNS as $table => $columns) {
            if (!$connection->isTableExists($table)) {
                continue;
            }

            foreach ($columns as $name => $definition) {
                if (self::columnExists($table, $name)) {
                    continue;
                }

                $connection->queryExecute(
                    'ALTER TABLE ' . $table . ' ADD COLUMN ' . $name . ' ' . $definition
                );
            }
        }
    }

    private static function columnExists(string $table, string $columnName): bool
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $tableSql = $helper->forSql($table);
        $columnSql = $helper->forSql($columnName);
        $row = $connection->query(
            "SHOW COLUMNS FROM {$tableSql} LIKE '{$columnSql}'"
        )->fetch();

        return is_array($row);
    }
}
