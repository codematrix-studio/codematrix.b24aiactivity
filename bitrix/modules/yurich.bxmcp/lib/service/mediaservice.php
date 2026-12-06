<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CFile;
use CIBlockElement;
use CIBlockProperty;

/**
 * Pictures and files: the media library (collections and their files) and the picture gallery
 * of an infoblock element (a multiple file property such as MORE_PHOTO).
 *
 * Files come by URL or as Base64 through FileService (public addresses only, checked types).
 * A file added by the assistant can be taken back; a file removed from a gallery is deleted by
 * Bitrix for good, and the preview says so.
 *
 * Every change is a preview unless dry_run=false.
 */
class MediaService
{
    private const MAX_ITEMS = 100;
    private const MAX_FILES = 10;
    private const KEEP = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => 4, 'size' => 0];

    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function fileman(): void
    {
        if (!Loader::includeModule('fileman')) {
            throw new SystemException('The "Site structure" module (fileman) is not installed: there is no media library on this site.');
        }
    }

    private static function text($value, string $name, int $max, bool $required): string
    {
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($value === '' && $required) {
            throw new SystemException("'{$name}' is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new SystemException("'{$name}' is longer than {$max} characters.");
        }
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x1F]/', $value)) {
            throw new SystemException("'{$name}': plain text only.");
        }
        return $value;
    }

    /** @return array<int, array> every active collection by id */
    private static function collections(): array
    {
        self::fileman();
        $out = [];
        foreach ((array)\CMedialibCollection::GetList(['arFilter' => ['ACTIVE' => 'Y']]) as $row) {
            $out[(int)$row['ID']] = $row;
        }
        return $out;
    }

    private static function collection(int $id): array
    {
        $all = self::collections();
        if ($id < 1 || !isset($all[$id])) {
            throw new SystemException("Collection #{$id} of the media library not found.");
        }
        return $all[$id];
    }

    // ---------------------------------------------------------- media library

    /** The collections of the media library, or the files of one collection. Reading only. */
    public static function listMedia(array $params): array
    {
        self::fileman();
        $collections = self::collections();
        $id = (int)($params['collection_id'] ?? 0);
        if ($id === 0) {
            global $DB;
            $counts = [];
            $res = $DB->Query('SELECT COLLECTION_ID, COUNT(*) AS CNT FROM b_medialib_collection_item GROUP BY COLLECTION_ID');
            while ($row = $res->Fetch()) {
                $counts[(int)$row['COLLECTION_ID']] = (int)$row['CNT'];
            }
            $out = [];
            foreach ($collections as $cid => $col) {
                $out[] = [
                    'collection_id' => $cid,
                    'name' => (string)$col['NAME'],
                    'parent_id' => (int)($col['PARENT_ID'] ?? 0),
                    'files' => $counts[$cid] ?? 0,
                ];
            }
            return ['collections' => $out, 'total' => count($out)];
        }

        $col = self::collection($id);
        $items = (array)\CMedialibItem::GetList(['arCollections' => [$id]]);
        $out = [];
        foreach (array_slice($items, 0, self::MAX_ITEMS) as $item) {
            $out[] = [
                'item_id' => (int)$item['ID'],
                'name' => (string)$item['NAME'],
                'description' => (string)($item['DESCRIPTION'] ?? ''),
                'url' => (string)($item['PATH'] ?? ''),
                'file_id' => (int)$item['SOURCE_ID'],
                'size' => (int)($item['FILE_SIZE'] ?? 0),
                'width' => (int)($item['WIDTH'] ?? 0),
                'height' => (int)($item['HEIGHT'] ?? 0),
                'content_type' => (string)($item['CONTENT_TYPE'] ?? ''),
            ];
        }

        return [
            'collection' => ['collection_id' => $id, 'name' => (string)$col['NAME']],
            'files' => $out,
            'total' => count($items),
            'shown' => count($out),
        ];
    }

    /** A new collection (a folder of the media library) for pictures. */
    public static function createMediaCollection(array $params): array
    {
        self::fileman();
        $name = self::text($params['name'] ?? '', 'name', 255, true);
        $parentId = (int)($params['parent_id'] ?? 0);
        $type = '';
        if ($parentId > 0) {
            $type = (string)(self::collection($parentId)['ML_TYPE'] ?? '');
        } else {
            global $DB;
            $row = $DB->Query("SELECT ID FROM b_medialib_type WHERE CODE='image'")->Fetch();
            $type = $row ? (string)$row['ID'] : '';
        }
        foreach (self::collections() as $col) {
            if ((int)($col['PARENT_ID'] ?? 0) === $parentId && mb_strtolower((string)$col['NAME']) === mb_strtolower($name)) {
                throw new SystemException("Collection «{$name}» already exists here: #{$col['ID']}.");
            }
        }
        $plan = ['name' => $name, 'parent_id' => $parentId];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $plan];
        }
        $id = (int)\CMedialibCollection::Edit(['arFields' => [
            'NAME' => $name,
            'DESCRIPTION' => 'Создана ИИ-ассистентом через модуль bxmcp.',
            'ACTIVE' => 'Y',
            'PARENT_ID' => $parentId,
            'ML_TYPE' => $type,
            'KEYWORDS' => '',
            'OWNER_ID' => 0,
        ]]);
        if ($id < 1) {
            throw new SystemException('Bitrix did not create the collection.');
        }

        return [
            'dry_run' => false,
            'message' => "Collection #{$id} «{$name}» created",
            'collection' => ['collection_id' => $id] + $plan,
            'undo' => UndoService::make(
                [['action' => 'remove_media', 'params' => ['collection_id' => $id, 'tag' => UndoService::tag('remove_media', ['collection', $id])]]],
                ["media_collection:{$id}"]
            ),
        ];
    }

    /** Put a file (by URL or Base64) into a collection of the media library. */
    public static function addMediaFile(array $params): array
    {
        self::fileman();
        $col = self::collection((int)($params['collection_id'] ?? 0));
        $colId = (int)$col['ID'];
        $source = $params['source'] ?? '';
        if (!is_string($source) || trim($source) === '' || is_numeric($source)) {
            throw new SystemException("'source' is required: a public URL of the file or a Base64 data URI.");
        }
        $name = self::text($params['name'] ?? '', 'name', 255, false);
        $description = self::text($params['description'] ?? '', 'description', 1000, false);
        $plan = [
            'collection' => ['collection_id' => $colId, 'name' => (string)$col['NAME']],
            'name' => $name !== '' ? $name : 'the name of the file',
            'from' => str_starts_with(trim($source), 'data:') ? 'a file sent in the request' : mb_substr(trim($source), 0, 200),
        ];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_add' => $plan, 'note' => 'The file is downloaded and checked when the change is applied.'];
        }

        $file = FileService::prepareFile(trim($source), $description);
        if (!is_array($file) || empty($file['tmp_name'])) {
            throw new SystemException('The file could not be read from this source.');
        }
        if (!\CMedialib::CheckFileExtention((string)$file['name'])) {
            throw new SystemException("Files of this type are not kept in the media library: {$file['name']}.");
        }
        $saved = \CMedialibItem::Edit([
            'file' => $file,
            'arFields' => [
                'NAME' => $name !== '' ? $name : (string)$file['name'],
                'DESCRIPTION' => $description,
                'KEYWORDS' => '',
            ],
            'arCollections' => [$colId],
        ]);
        if (!is_array($saved) || empty($saved['ID'])) {
            throw new SystemException('Bitrix did not save the file in the media library.');
        }
        $itemId = (int)$saved['ID'];

        return [
            'dry_run' => false,
            'message' => "File «{$saved['NAME']}» added to collection «{$col['NAME']}»",
            'file' => [
                'item_id' => $itemId,
                'name' => (string)$saved['NAME'],
                'url' => (string)($saved['PATH'] ?? ''),
                'file_id' => (int)($saved['SOURCE_ID'] ?? 0),
            ],
            'undo' => UndoService::make(
                [['action' => 'remove_media', 'params' => ['item_id' => $itemId, 'tag' => UndoService::tag('remove_media', ['item', $itemId])]]],
                ["media_item:{$itemId}"]
            ),
        ];
    }

    /**
     * Undo of the two actions above: a file added by the assistant, or a collection it created
     * (only while the collection is still empty).
     */
    public static function removeMedia(array $params): array
    {
        self::fileman();
        global $DB;
        if (!empty($params['item_id'])) {
            $itemId = (int)$params['item_id'];
            // only a file this module added: the tag cannot be made for any other item
            UndoService::assertTag('remove_media', ['item', $itemId], $params['tag'] ?? null);
            $DB->Query('DELETE FROM b_medialib_collection_item WHERE ITEM_ID=' . $itemId);
            \CMedialibItem::DeleteEmpty();
            return ['removed' => true, 'message' => "File #{$itemId} is taken out of the media library."];
        }
        $colId = (int)($params['collection_id'] ?? 0);
        UndoService::assertTag('remove_media', ['collection', $colId], $params['tag'] ?? null);
        $col = self::collection($colId);
        if (\CMedialibItem::GetList(['arCollections' => [$colId]])) {
            throw new SystemException("Collection «{$col['NAME']}» has files now: it is not removed.");
        }
        foreach (self::collections() as $other) {
            if ((int)($other['PARENT_ID'] ?? 0) === $colId) {
                throw new SystemException("Collection «{$col['NAME']}» has collections inside: it is not removed.");
            }
        }
        \CMedialibCollection::Delete($colId, false);

        return ['removed' => true, 'message' => "The empty collection «{$col['NAME']}» is removed."];
    }

    // --------------------------------------------------- gallery of an element

    /** @return array{0: array, 1: array<int, int>} the property row, and value id => file id */
    private static function gallery(int $iblockId, int $elementId, string $code): array
    {
        HiddenService::assertVisible($iblockId, [$code]);
        $prop = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code, 'PROPERTY_TYPE' => 'F'])->Fetch();
        if (!$prop) {
            $codes = [];
            $res = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'PROPERTY_TYPE' => 'F', 'ACTIVE' => 'Y']);
            while ($p = $res->Fetch()) {
                $codes[] = $p['CODE'] . ($p['MULTIPLE'] === 'Y' ? ' (gallery)' : ' (one file)');
            }
            throw new SystemException("Infoblock #{$iblockId} has no file property '{$code}'. File properties: " . ($codes ? implode(', ', $codes) : 'none') . '.');
        }
        if ($prop['MULTIPLE'] !== 'Y') {
            throw new SystemException("Property '{$code}' holds one file: set it with bitrix_update_element.");
        }
        $files = [];
        $res = CIBlockElement::GetProperty($iblockId, $elementId, ['sort' => 'asc', 'id' => 'asc'], ['CODE' => $code]);
        while ($row = $res->Fetch()) {
            if ((int)$row['VALUE'] > 0) {
                $files[(int)$row['PROPERTY_VALUE_ID']] = (int)$row['VALUE'];
            }
        }
        return [$prop, $files];
    }

    private static function describeFiles(array $fileIds): array
    {
        $out = [];
        foreach ($fileIds as $fileId) {
            $info = CFile::GetByID($fileId)->Fetch();
            $out[] = [
                'file_id' => (int)$fileId,
                'url' => (string)CFile::GetPath($fileId),
                'name' => (string)($info['ORIGINAL_NAME'] ?? $info['FILE_NAME'] ?? ''),
                'width' => (int)($info['WIDTH'] ?? 0),
                'height' => (int)($info['HEIGHT'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * The picture gallery of an element: add files and take files out without touching the rest.
     * `add` is a list of URLs or Base64 data URIs, `remove_file_ids` the ids of files to take out.
     * With neither it only shows the gallery.
     */
    public static function updateElementImages(array $params): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('The iblock module is not installed.');
        }
        $iblockId = (int)($params['iblock_id'] ?? 0);
        $elementId = (int)($params['element_id'] ?? 0);
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        IblockService::assertElementInIblock($iblockId, $elementId);
        $code = trim((string)($params['property'] ?? 'MORE_PHOTO'));
        if (!preg_match('/^[A-Za-z0-9_]{1,50}$/', $code)) {
            throw new SystemException("'property' is the code of a file property, for example MORE_PHOTO.");
        }
        [, $current] = self::gallery($iblockId, $elementId, $code);

        $add = $params['add'] ?? [];
        if (!is_array($add) || array_values($add) !== $add) {
            throw new SystemException("'add' must be a list of file sources (URLs or Base64 data URIs).");
        }
        if (count($add) > self::MAX_FILES) {
            throw new SystemException('No more than ' . self::MAX_FILES . ' files at once.');
        }
        foreach ($add as $source) {
            if (!is_string($source) || trim($source) === '' || is_numeric($source)) {
                throw new SystemException("'add' holds public URLs of files or Base64 data URIs.");
            }
        }
        $remove = $params['remove_file_ids'] ?? [];
        if (!is_array($remove) || array_values($remove) !== $remove) {
            throw new SystemException("'remove_file_ids' must be a list of file ids from the gallery.");
        }
        $remove = array_values(array_unique(array_map('intval', $remove)));
        foreach ($remove as $fileId) {
            if (!in_array($fileId, $current, true)) {
                throw new SystemException("File #{$fileId} is not in the gallery '{$code}' of this element.");
            }
        }

        $result = [
            'iblock_id' => $iblockId,
            'element_id' => $elementId,
            'property' => $code,
            'gallery_now' => self::describeFiles(array_values($current)),
        ];
        if (!$add && !$remove) {
            return $result + ['dry_run' => true, 'message' => 'The gallery as it is: give add or remove_file_ids to change it.'];
        }
        $result += [
            'will_add' => count($add),
            'will_remove' => self::describeFiles($remove),
        ];
        $warnings = [];
        if ($remove) {
            $warnings[] = 'Files taken out of a gallery are deleted from the site: this part cannot be undone.';
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true, 'warnings' => $warnings, 'note' => 'New files are downloaded and checked when the change is applied.'];
        }

        // everything new is read first: a bad source refuses the whole change
        $files = [];
        foreach ($add as $n => $source) {
            $file = FileService::prepareFile(trim($source));
            if (!is_array($file) || empty($file['tmp_name'])) {
                throw new SystemException('File #' . ($n + 1) . ' could not be read, nothing is changed.');
            }
            if (!CFile::IsImage((string)$file['name'], (string)($file['type'] ?? ''))) {
                throw new SystemException('File #' . ($n + 1) . " is not a picture ({$file['name']}), nothing is changed.");
            }
            $files[] = $file;
        }
        // a multiple file property is rewritten as a whole: the files that stay are passed as "keep"
        $values = [];
        foreach ($current as $valueId => $fileId) {
            $values[$valueId] = ['VALUE' => in_array($fileId, $remove, true) ? ['del' => 'Y'] : self::KEEP];
        }
        foreach ($files as $n => $file) {
            $values['n' . $n] = ['VALUE' => $file];
        }
        CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [$code => $values]);
        ElementService::clearIblockTaggedCache($iblockId);

        [, $after] = self::gallery($iblockId, $elementId, $code);
        $added = array_values(array_diff($after, $current));
        $out = $result + [
            'dry_run' => false,
            'message' => "Gallery '{$code}' of element #{$elementId}: " . count($added) . ' added, ' . count($remove) . ' removed',
            'gallery_after' => self::describeFiles(array_values($after)),
            'warnings' => $warnings,
        ];
        if ($added) {
            $out['undo'] = UndoService::make(
                [['action' => 'update_element_images', 'params' => [
                    'iblock_id' => $iblockId, 'element_id' => $elementId, 'property' => $code,
                    'remove_file_ids' => $added, 'dry_run' => false,
                ]]],
                ["element:{$elementId}:{$code}"],
                $remove ? ['removed files are deleted for good'] : []
            );
        }

        return $out;
    }
}
