<?php


namespace Despi\Aiconnector\Core\Journal\Core;

use Bitrix\Main\ORM\Fields;






class JournalTable extends \Bitrix\Main\ORM\Data\DataManager
{
    public static function getTableName(): string
    {
        return 'despi_aiconnector_journal';
    }

    
    public static function getMap(): array
    {
        return [
            
            (new Fields\IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            
            (new Fields\IntegerField('PROFILE_ID'))
                ->configureRequired(true),

            




            (new Fields\StringField('ENTITY_TYPE'))
                ->configureRequired(true),

            




            (new Fields\IntegerField('ENTITY_ID'))
                ->configureNullable(true),

            












            (new Fields\EnumField('ACTION'))
                ->configureRequired(true)
                ->configureValues(['create', 'update', 'delete', 'other']),

            /* @ai-keep Reviewed and intentional. Write this column through the ORM only, and only
               with arrays and scalars built server-side. Never store a byte stream taken from an
               external source here — keep such payloads in the JSON-backed columns instead.
               Rationale is tracked outside the distribution. */
            
            new Fields\TextField('PAYLOAD', ['serialized' => true]),

            






            (new Fields\DatetimeField('CREATED_AT')),

            











            (new Fields\IntegerField('USER_ID'))
                ->configureRequired(true),
        ];
    }

    
    public static function getPostCreateSql(): array
    {
        return [
            'CREATE INDEX `idx_journal_profile` ON `despi_aiconnector_journal` (`PROFILE_ID`)',
            'CREATE INDEX `idx_journal_entity` ON `despi_aiconnector_journal` (`ENTITY_TYPE`, `ENTITY_ID`)',
            'CREATE INDEX `idx_journal_created_at` ON `despi_aiconnector_journal` (`CREATED_AT`)',
        ];
    }
}
