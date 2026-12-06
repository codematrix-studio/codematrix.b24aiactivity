<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlock;
use CIBlockElement;
use CIBlockSection;

/**
 * When a product or a section gets another address through our tools (a new symbolic code, another
 * section), the old address answers 301 to the new one, so links from search engines, ads and
 * bookmarks keep working.
 *
 * The addresses come from the infoblock's own URL templates, before and after the change; only
 * plain paths on this site are redirected (a template with a query string, an empty template or an
 * address outside the site is left alone and said so). A section takes its products and
 * subsections along when their addresses contain the section code; up to MAX_ITEMS addresses are
 * redirected per change, the rest is counted in `left_out`. The caller can switch it off with
 * `redirect_old_url` = false; undo of the change never makes redirects of its own.
 */
class UrlMoveService
{
    public const MAX_ITEMS = 200;

    /** Fields whose change moves an element or a section to another address. */
    private const MOVING_FIELDS = ['CODE', 'IBLOCK_SECTION_ID', 'IBLOCK_SECTION'];

    public static function enabled(array $params): bool
    {
        if (!array_key_exists('redirect_old_url', $params)) {
            return true;
        }
        $v = $params['redirect_old_url'];

        return !($v === false || $v === 0 || in_array(strtolower((string)$v), ['0', 'n', 'no', 'false', 'off'], true));
    }

    public static function touches(array $fields): bool
    {
        foreach (self::MOVING_FIELDS as $f) {
            if (array_key_exists($f, $fields)) {
                return true;
            }
        }

        return false;
    }

    /** A redirectable path: a plain path on this site, no query, no placeholders left. */
    private static function path(string $url): ?string
    {
        if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//') || strpbrk($url, "?#\r\n\t ") !== false) {
            return null;
        }

        return rawurldecode($url);
    }

    private static function elementRow(int $iblockId, int $elementId): ?array
    {
        $row = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, '=ID' => $elementId],
            false,
            ['nTopCount' => 1],
            ['ID', 'IBLOCK_ID', 'CODE', 'XML_ID', 'EXTERNAL_ID', 'IBLOCK_SECTION_ID', 'DETAIL_PAGE_URL', 'NAME', 'ACTIVE']
        )->Fetch();

        return $row ?: null;
    }

    private static function sectionRow(int $iblockId, int $sectionId): ?array
    {
        $row = CIBlockSection::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId],
            false,
            ['ID', 'IBLOCK_ID', 'CODE', 'XML_ID', 'EXTERNAL_ID', 'IBLOCK_SECTION_ID', 'SECTION_PAGE_URL', 'NAME', 'ACTIVE']
        )->Fetch();

        return $row ?: null;
    }

    private static function elementUrl(array $row): string
    {
        $template = (string)($row['DETAIL_PAGE_URL'] ?? '');

        return $template === '' ? '' : (string)CIBlock::ReplaceDetailUrl($template, $row, true, 'E');
    }

    private static function sectionUrl(array $row, ?string $codePath = null): string
    {
        $template = (string)($row['SECTION_PAGE_URL'] ?? '');
        if ($template === '') {
            return '';
        }
        if ($codePath !== null) {
            $template = str_replace('#SECTION_CODE_PATH#', $codePath, $template);
        }

        return (string)CIBlock::ReplaceSectionUrl($template, $row, true, 'S');
    }

    /**
     * The addresses an element change may move: [key => path|null].
     *
     * @return array{urls: array<string, ?string>, left_out: int}
     */
    public static function snapshotElement(int $iblockId, int $elementId): array
    {
        $row = self::elementRow($iblockId, $elementId);

        return ['urls' => $row ? ["element:{$elementId}" => self::path(self::elementUrl($row))] : [], 'left_out' => 0];
    }

    /** The section, and its subsections and products whose addresses carry section codes. */
    public static function snapshotSection(int $iblockId, int $sectionId): array
    {
        $row = self::sectionRow($iblockId, $sectionId);
        if (!$row) {
            return ['urls' => [], 'left_out' => 0];
        }
        $urls = ["section:{$sectionId}" => self::path(self::sectionUrl($row))];
        $leftOut = 0;
        $ib = CIBlock::GetArrayByID($iblockId);
        $sectionTpl = (string)($ib['SECTION_PAGE_URL'] ?? '');
        $detailTpl = (string)($ib['DETAIL_PAGE_URL'] ?? '');

        if (str_contains($sectionTpl, '#SECTION_CODE_PATH#')) {
            $res = CIBlockSection::GetList(
                ['LEFT_MARGIN' => 'ASC'],
                ['IBLOCK_ID' => $iblockId, '>LEFT_MARGIN' => self::margin($iblockId, $sectionId, 'LEFT_MARGIN'), '<RIGHT_MARGIN' => self::margin($iblockId, $sectionId, 'RIGHT_MARGIN')],
                false,
                ['ID', 'IBLOCK_ID', 'CODE', 'XML_ID', 'EXTERNAL_ID', 'IBLOCK_SECTION_ID', 'SECTION_PAGE_URL']
            );
            while ($s = $res->Fetch()) {
                if (count($urls) >= self::MAX_ITEMS) {
                    $leftOut++;
                    continue;
                }
                $urls['section:' . $s['ID']] = self::path(self::sectionUrl($s));
            }
        }
        if (str_contains($detailTpl, '#SECTION_CODE#') || str_contains($detailTpl, '#SECTION_CODE_PATH#')) {
            $res = CIBlockElement::GetList(
                ['ID' => 'ASC'],
                ['IBLOCK_ID' => $iblockId, 'SECTION_ID' => $sectionId, 'INCLUDE_SUBSECTIONS' => 'Y'],
                false,
                false,
                ['ID', 'IBLOCK_ID', 'CODE', 'XML_ID', 'EXTERNAL_ID', 'IBLOCK_SECTION_ID', 'DETAIL_PAGE_URL']
            );
            while ($e = $res->Fetch()) {
                if (count($urls) >= self::MAX_ITEMS) {
                    $leftOut++;
                    continue;
                }
                $urls['element:' . $e['ID']] = self::path(self::elementUrl($e));
            }
        }

        return ['urls' => $urls, 'left_out' => $leftOut];
    }

    private static function margin(int $iblockId, int $sectionId, string $field): int
    {
        $r = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'])->Fetch();

        return (int)($r[$field] ?? 0);
    }

    /**
     * After the change: redirect every address that moved. Never throws: the change itself is
     * already saved, a redirect that cannot be made is reported instead.
     *
     * @return array{redirects: array, undo_steps: array, targets: string[]}
     */
    public static function follow(array $before, array $after): array
    {
        $moves = [];
        $kept = [];
        foreach ($before['urls'] as $key => $old) {
            $new = $after['urls'][$key] ?? null;
            if ($old === null || $new === null) {
                if ($old !== $new) {
                    $kept[] = $key;
                }
                continue;
            }
            if ($old !== $new) {
                $moves[] = [$old, $new];
            }
        }
        $out = ['redirects' => ['added' => [], 'left_out' => (int)$before['left_out']], 'undo_steps' => [], 'targets' => []];
        if ($kept) {
            $out['redirects']['not_redirected'] = $kept;
            $out['redirects']['note'] = 'Some addresses are not plain paths of this site (empty URL template or a query string): no redirect was made for them.';
        }
        if (!$moves) {
            return $out;
        }
        if (!RedirectService::allowed()) {
            $out['redirects']['disabled'] = true;
            $out['redirects']['old_addresses'] = array_map(static fn($m) => $m[0], $moves);
            $out['redirects']['note'] = trim('The old address does not redirect to the new one: redirects are disabled in the settings of the yurich.bxmcp module (tab "More options", "Redirects and robots.txt"). ' . ($out['redirects']['note'] ?? ''));

            return $out;
        }
        try {
            $done = RedirectService::followMove($moves);
        } catch (\Throwable $e) {
            $out['redirects']['error'] = 'The old address could not be redirected: ' . SecurityService::publicError($e);

            return $out;
        }
        $out['redirects'] = array_merge($out['redirects'], $done['report']);
        $out['undo_steps'] = $done['steps'];
        $out['targets'] = $done['targets'];

        return $out;
    }

    /**
     * Read-only forecast for the preview of update_element / update_section: the address now, the
     * address after the change, and how many products and subsections move along with a section.
     */
    public static function preview(array $params): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
        $kind = (string)($params['kind'] ?? '');
        $iblockId = (int)($params['iblock_id'] ?? 0);
        $id = (int)($params['id'] ?? 0);
        $fields = is_array($params['fields'] ?? null) ? $params['fields'] : [];
        if (!in_array($kind, ['element', 'section'], true) || $iblockId <= 0 || $id <= 0) {
            throw new SystemException("Parameters 'kind' (element or section), 'iblock_id' and 'id' are required.");
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        $answer = ['moves' => false, 'old_url' => null, 'new_url' => null, 'redirect' => false];
        if (!self::touches($fields)) {
            return $answer;
        }
        if ($kind === 'element') {
            IblockService::assertElementInIblock($iblockId, $id);
            $row = self::elementRow($iblockId, $id);
            $old = self::elementUrl($row);
            $next = $row;
            if (array_key_exists('CODE', $fields)) {
                $next['CODE'] = (string)$fields['CODE'];
            }
            if (array_key_exists('IBLOCK_SECTION_ID', $fields)) {
                $sid = (int)$fields['IBLOCK_SECTION_ID'];
                if ($sid > 0) {
                    IblockService::assertSectionInIblock($iblockId, $sid);
                }
                $next['IBLOCK_SECTION_ID'] = $sid ?: null;
            }
            $new = self::elementUrl($next);
            $answer['also_moves'] = ['sections' => 0, 'elements' => 0];
        } else {
            IblockService::assertSectionInIblock($iblockId, $id);
            $row = self::sectionRow($iblockId, $id);
            $old = self::sectionUrl($row);
            $code = array_key_exists('CODE', $fields) ? (string)$fields['CODE'] : (string)$row['CODE'];
            $parent = array_key_exists('IBLOCK_SECTION_ID', $fields) ? (int)$fields['IBLOCK_SECTION_ID'] : (int)$row['IBLOCK_SECTION_ID'];
            if ($parent > 0 && $parent !== (int)$row['IBLOCK_SECTION_ID']) {
                IblockService::assertSectionInIblock($iblockId, $parent);
            }
            $parentPath = $parent > 0 ? (string)CIBlockSection::getSectionCodePath($parent) : '';
            $next = ['CODE' => $code] + $row;
            $new = self::sectionUrl($next, trim($parentPath . '/' . rawurlencode($code), '/'));
            $subtree = self::snapshotSection($iblockId, $id);
            $answer['also_moves'] = [
                'sections' => count(array_filter(array_keys($subtree['urls']), static fn($k) => str_starts_with($k, 'section:'))) - 1,
                'elements' => count(array_filter(array_keys($subtree['urls']), static fn($k) => str_starts_with($k, 'element:'))),
                'left_out' => $subtree['left_out'],
            ];
        }
        $answer['old_url'] = $old;
        $answer['new_url'] = $new;
        $answer['moves'] = $old !== $new;
        $oldPath = self::path($old);
        $newPath = self::path($new);
        $answer['redirect'] = $answer['moves'] && $oldPath !== null && $newPath !== null;
        if ($answer['moves'] && !$answer['redirect']) {
            $answer['note'] = 'The address is not a plain path of this site (empty URL template or a query string): no redirect will be made.';
        } elseif ($answer['redirect'] && !RedirectService::allowed()) {
            $answer['redirect'] = false;
            $answer['redirects_disabled'] = true;
            $answer['note'] = 'Redirects are disabled in the settings of the yurich.bxmcp module (tab "More options", "Redirects and robots.txt"): the old address will not redirect to the new one.';
        }

        return $answer;
    }
}
