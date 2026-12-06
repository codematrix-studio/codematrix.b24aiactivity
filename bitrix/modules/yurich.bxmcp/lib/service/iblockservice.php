<?php
namespace Mcp\Gateway\Service;

use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockProperty;
use CIBlockPropertyEnum;

class IblockService
{
    private const MODULE_ID = 'yurich.bxmcp';

    /**
     * Ensure the iblock module is loaded.
     */
    private static function checkModule(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed or enabled.');
        }
    }

    /**
     * Check if a specific infoblock is allowed for MCP access.
     */
    public static function isIblockAllowed(int $iblockId): bool
    {
        $allowed = Option::get(self::MODULE_ID, 'allowed_iblocks', '');
        $ids = array_filter(array_map('intval', explode(',', (string)$allowed)));

        // Nothing selected means nothing is open: the administrator opens infoblocks one by one
        return in_array($iblockId, $ids, true);
    }

    /**
     * Ids of the given elements that really live in this infoblock. Every action takes an
     * infoblock id that is checked against the allowed list, so an element id is only trusted
     * after this: otherwise an element of a closed infoblock could be reached through an open one.
     *
     * @param int[] $ids
     * @return array<int, true> id => true
     */
    public static function elementIdsInIblock(int $iblockId, array $ids): array
    {
        self::checkModule();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $res = \CIBlockElement::GetList(
                [],
                ['IBLOCK_ID' => $iblockId, '=ID' => $chunk],
                false,
                false,
                ['ID']
            );
            while ($row = $res->Fetch()) {
                $found[(int)$row['ID']] = true;
            }
        }

        return $found;
    }

    /** Refuse when the element is not in this infoblock (same message as for a missing one). */
    public static function assertElementInIblock(int $iblockId, int $elementId): void
    {
        if ($elementId <= 0 || !self::elementIdsInIblock($iblockId, [$elementId])) {
            throw new SystemException("Element #{$elementId} not found in infoblock #{$iblockId}.");
        }
    }

    /** Refuse when the section is not in this infoblock (same message as for a missing one). */
    public static function assertSectionInIblock(int $iblockId, int $sectionId): void
    {
        self::checkModule();
        $row = $sectionId > 0
            ? \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID'])->Fetch()
            : false;
        if (!$row) {
            throw new SystemException("Section #{$sectionId} not found in infoblock #{$iblockId}.");
        }
    }

    /**
     * Sections named in element or section fields (IBLOCK_SECTION_ID, IBLOCK_SECTION[]) must be
     * of the same infoblock.
     */
    public static function assertFieldSectionsInIblock(int $iblockId, array $fields): void
    {
        $ids = [];
        if (!empty($fields['IBLOCK_SECTION_ID'])) {
            $ids[] = (int)$fields['IBLOCK_SECTION_ID'];
        }
        foreach ((array)($fields['IBLOCK_SECTION'] ?? []) as $id) {
            if ((int)$id > 0) {
                $ids[] = (int)$id;
            }
        }
        foreach (array_unique($ids) as $id) {
            self::assertSectionInIblock($iblockId, $id);
        }
    }

    /**
     * Retrieve list of accessible infoblocks.
     *
     * @return array<int, array{id: int, name: string, code: string, type: string}>
     */
    public static function getIblocks(): array
    {
        self::checkModule();

        $allowed = Option::get(self::MODULE_ID, 'allowed_iblocks', '');
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$allowed))));
        if (empty($ids)) {
            return []; // nothing selected means nothing is open
        }

        $filter = ['ACTIVE' => 'Y', '@ID' => $ids];

        $cursor = IblockTable::getList([
            'select' => ['ID', 'NAME', 'CODE', 'IBLOCK_TYPE_ID'],
            'filter' => $filter,
            'order' => ['SORT' => 'ASC', 'NAME' => 'ASC']
        ]);

        $result = [];
        while ($row = $cursor->fetch()) {
            $result[] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'code' => (string)($row['CODE'] ?: ''),
                'type' => (string)$row['IBLOCK_TYPE_ID']
            ];
        }

        return $result;
    }

    /**
     * Introspect fields and user properties of an infoblock to build an AI-ready schema.
     *
     * @param int $iblockId Infoblock ID
     * @return array Structure containing fields, properties, and validation rules
     */
    public static function getIblockSchema(int $iblockId): array
    {
        self::checkModule();

        if (!self::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted by administrator.");
        }

        $iblock = IblockTable::getById($iblockId)->fetch();
        if (!$iblock) {
            throw new SystemException("Infoblock #{$iblockId} not found.");
        }

        // Standard 1C-Bitrix Element Fields
        $standardFields = [
            'NAME' => [
                'type' => 'string',
                'name' => 'Название элемента',
                'required' => true,
                'description' => 'Заголовок или имя элемента'
            ],
            'CODE' => [
                'type' => 'string',
                'name' => 'Символьный код (URL slug)',
                'required' => false,
                'description' => 'Латинский символьный код для ЧПУ'
            ],
            'ACTIVE' => [
                'type' => 'string',
                'name' => 'Активность (Y/N)',
                'default' => 'Y',
                'required' => false
            ],
            'ACTIVE_FROM' => [
                'type' => 'date',
                'name' => 'Дата начала активности',
                'required' => false,
                'format' => 'DD.MM.YYYY HH:MI:SS'
            ],
            'ACTIVE_TO' => [
                'type' => 'date',
                'name' => 'Дата окончания активности',
                'required' => false,
                'format' => 'DD.MM.YYYY HH:MI:SS'
            ],
            'PREVIEW_TEXT' => [
                'type' => 'text',
                'name' => 'Анонс (краткое описание)',
                'required' => false
            ],
            'PREVIEW_TEXT_TYPE' => [
                'type' => 'enum',
                'name' => 'Тип описания анонса',
                'choices' => ['text', 'html'],
                'default' => 'html'
            ],
            'DETAIL_TEXT' => [
                'type' => 'text',
                'name' => 'Детальное описание (полный текст)',
                'required' => false
            ],
            'DETAIL_TEXT_TYPE' => [
                'type' => 'enum',
                'name' => 'Тип детального описания',
                'choices' => ['text', 'html'],
                'default' => 'html'
            ],
            'SORT' => [
                'type' => 'number',
                'name' => 'Индекс сортировки',
                'default' => 500,
                'required' => false
            ],
            'IBLOCK_SECTION_ID' => [
                'type' => 'number',
                'name' => 'ID родительского раздела',
                'required' => false
            ]
        ];

        // Fetch user-defined properties via CIBlockProperty
        $propDb = CIBlockProperty::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']
        );

        $properties = [];
        $hiddenLeft = 0;
        while ($prop = $propDb->Fetch()) {
            if (HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                $hiddenLeft++; // hidden by the owner in the module settings
                continue;
            }
            $code = $prop['CODE'] ?: 'PROP_' . $prop['ID'];
            $propData = [
                'id' => (int)$prop['ID'],
                'code' => $code,
                'name' => (string)$prop['NAME'],
                'type' => (string)$prop['PROPERTY_TYPE'], // S: String, N: Number, L: List, F: File, E: Element, G: Section
                'required' => ($prop['IS_REQUIRED'] === 'Y'),
                'multiple' => ($prop['MULTIPLE'] === 'Y'),
                'default_value' => $prop['DEFAULT_VALUE'],
                'hint' => (string)($prop['HINT'] ?: '')
            ];

            // If property is of type List (L), load available choices
            if ($prop['PROPERTY_TYPE'] === 'L') {
                $enumDb = CIBlockPropertyEnum::GetList(
                    ['SORT' => 'ASC', 'VALUE' => 'ASC'],
                    ['PROPERTY_ID' => $prop['ID']]
                );
                $choices = [];
                while ($enum = $enumDb->Fetch()) {
                    $choices[] = [
                        'id' => (int)$enum['ID'],
                        'value' => (string)$enum['VALUE'],
                        'xml_id' => (string)$enum['XML_ID']
                    ];
                }
                $propData['choices'] = $choices;
            }

            $properties[$code] = $propData;
        }

        return [
            'iblock_id' => (int)$iblock['ID'],
            'name' => (string)$iblock['NAME'],
            'code' => (string)($iblock['CODE'] ?: ''),
            'type' => (string)$iblock['IBLOCK_TYPE_ID'],
            'fields' => $standardFields,
            'properties' => $properties,
        ] + ($hiddenLeft ? ['hidden_by_owner' => HiddenService::marker($hiddenLeft)] : []);
    }

    /**
     * Values of element-link (E) and section-link (G) properties among the properties about to be written:
     * each one must be an element (a section) of the property's linked infoblock, and the infoblock it
     * lives in must be open to the assistant (for a property without a linked infoblock: the infoblock of
     * the target). Otherwise a link would pull a record of a closed infoblock into an open one, where SEO
     * templates and components print its name and texts. Properties named by code or id; values as
     * Bitrix takes them (scalar, list, ['VALUE' => ...]); empty values clear the property and pass.
     *
     * @param array<string|int, mixed> $properties
     * @throws SystemException
     */
    public static function assertLinkValues(int $iblockId, array $properties): void
    {
        if (!$properties || !Loader::includeModule('iblock')) {
            return;
        }
        $props = [];
        $res = \Bitrix\Iblock\PropertyTable::getList([
            'select' => ['ID', 'CODE', 'NAME', 'PROPERTY_TYPE', 'LINK_IBLOCK_ID'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '@PROPERTY_TYPE' => ['E', 'G']],
        ]);
        while ($row = $res->fetch()) {
            $props[(string)$row['ID']] = $row;
            if ((string)$row['CODE'] !== '') {
                $props[mb_strtoupper((string)$row['CODE'])] = $row;
            }
        }
        if (!$props) {
            return;
        }
        foreach ($properties as $key => $value) {
            $prop = $props[(string)$key] ?? $props[mb_strtoupper((string)$key)] ?? null;
            if ($prop !== null) {
                self::assertLinkTargets($prop, self::linkValues($value, $prop));
            }
        }
    }

    /**
     * The targets of one E or G property must exist in its linked infoblock (or anywhere when it has
     * none) and lie in an infoblock open to the assistant.
     *
     * @param array{ID: mixed, CODE: mixed, NAME: mixed, PROPERTY_TYPE: mixed, LINK_IBLOCK_ID: mixed} $prop
     * @param int[] $ids
     * @throws SystemException
     */
    public static function assertLinkTargets(array $prop, array $ids): void
    {
        $type = strtoupper((string)$prop['PROPERTY_TYPE']);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        if (($type !== 'E' && $type !== 'G') || !$ids) {
            return;
        }
        $label = (string)$prop['CODE'] !== '' ? (string)$prop['CODE'] : (string)$prop['NAME'];
        $link = (int)$prop['LINK_IBLOCK_ID'];
        $what = $type === 'E' ? 'элемент' : 'раздел';
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $table = $type === 'E' ? \Bitrix\Iblock\ElementTable::class : \Bitrix\Iblock\SectionTable::class;
            $rows = $table::getList(['select' => ['ID', 'IBLOCK_ID'], 'filter' => ['@ID' => $chunk]]);
            while ($row = $rows->fetch()) {
                $found[(int)$row['ID']] = (int)$row['IBLOCK_ID'];
            }
        }
        foreach ($ids as $id) {
            $in = $found[$id] ?? 0;
            if ($in === 0 || ($link > 0 && $in !== $link)) {
                throw new SystemException(
                    "Свойство «{$label}» ссылается на " . ($type === 'E' ? 'элементы' : 'разделы')
                    . ($link > 0 ? " инфоблока #{$link}" : '') . ", а {$what} #{$id} " . ($in === 0 ? 'не найден' : "лежит в инфоблоке #{$in}")
                    . '. Ничего не изменено: укажите ' . ($type === 'E' ? 'элемент' : 'раздел') . ' из нужного инфоблока.'
                );
            }
            if (!self::isIblockAllowed($in)) {
                throw new SystemException(
                    "Свойство «{$label}» ссылается на {$what} #{$id} из инфоблока #{$in}, который закрыт для ассистента в настройках модуля. "
                    . 'Ничего не изменено: такую ссылку ставит администратор сайта в админке или открывает этот инфоблок ассистенту.'
                );
            }
        }
    }

    /** @return int[] ids among a property value as Bitrix takes it */
    private static function linkValues($value, array $prop): array
    {
        if (is_array($value)) {
            if (array_key_exists('VALUE', $value)) {
                return self::linkValues($value['VALUE'], $prop);
            }
            $out = [];
            foreach ($value as $v) {
                foreach (self::linkValues($v, $prop) as $id) {
                    $out[] = $id;
                }
            }

            return $out;
        }
        if ($value === null || $value === false || $value === '' || $value === 0 || $value === '0') {
            return [];
        }
        $text = trim((string)$value);
        if ($text === '') {
            return [];
        }
        if (!ctype_digit($text)) {
            $label = (string)$prop['CODE'] !== '' ? (string)$prop['CODE'] : (string)$prop['NAME'];
            throw new SystemException("Свойство «{$label}» хранит ссылку по номеру (ID), а не текст «" . mb_substr($text, 0, 50) . '». Ничего не изменено.');
        }

        return [(int)$text];
    }
}
