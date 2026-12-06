<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\ToolError;

/**
 * Поиск и замена фразы по сайту: страницы, разделы, включаемые области.
 *
 * Сам ничего не пишет: собирает записи для пакетной правки (batch), а запись,
 * проверка каждой правки, копии и откат — те же, что у batch_apply.
 * В HTML фраза заменяется только в тексте: теги и атрибуты не трогаются.
 */
final class Replace
{
    public const WHERE = ['pages', 'sections', 'includes', 'files'];

    /** Сколько кандидатов смотреть в одном типе контента. */
    private const MAX_CANDIDATES = 1000;

    /**
     * @param string[] $where где искать: pages, sections, includes
     * @return array{items:array, preview:array, matches:int, truncated:bool, skipped:string[]}
     */
    public static function collect(Key $key, string $find, string $replace, array $where, int $onlyIblock, bool $matchCase, bool $wholeWord, int $max): array
    {
        if (mb_strlen($find) < 2) {
            throw new ToolError('Что искать — не короче двух знаков.');
        }
        if ($find === $replace) {
            throw new ToolError('Искомое и замена совпадают: менять нечего.');
        }
        if (preg_match('/[<>]/', $find . $replace) || strpos($find . $replace, '<?') !== false) {
            throw new ToolError('Поиск и замена — по тексту: знаки «<» и «>» в них недопустимы. Разметку правьте через content_check.');
        }
        $pattern = '~' . ($wholeWord ? '(?<![\p{L}\p{N}_])' : '') . preg_quote($find, '~') . ($wholeWord ? '(?![\p{L}\p{N}_])' : '') . '~u' . ($matchCase ? '' : 'i');
        $result = ['items' => [], 'preview' => [], 'matches' => 0, 'truncated' => false, 'skipped' => []];
        $add = static function (array $item, string $ref, array $counts, array $samples) use (&$result, $max): bool {
            if (count($result['items']) >= $max) {
                $result['truncated'] = true;
                return false;
            }
            $result['items'][] = $item;
            $result['matches'] += array_sum($counts);
            $result['preview'][] = ['target' => $ref, 'fields' => $counts, 'sample' => $samples];
            return true;
        };

        Loader::includeModule('iblock');
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $like = "'%" . $helper->forSql(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $find)) . "%'";

        if (in_array('pages', $where, true)) {
            foreach ($key->iblockIds() as $iblockId) {
                if (($onlyIblock > 0 && $iblockId !== $onlyIblock) || !$key->can($iblockId, Key::EDIT)) {
                    continue;
                }
                $fields = self::textFields($key, $iblockId);
                if (!$fields) {
                    continue;
                }
                $base = array_intersect(array_keys($fields), ['NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT']);
                $props = [];
                foreach ($fields as $code => $field) {
                    if ($field['property'] !== '') {
                        $props[] = "'" . $helper->forSql($field['property']) . "'";
                    }
                }
                $ids = [];
                if ($base) {
                    $or = implode(' OR ', array_map(static fn($c) => "e.{$c} LIKE {$like}", $base));
                    $rows = $connection->query('SELECT e.ID FROM b_iblock_element e WHERE e.IBLOCK_ID = ' . (int) $iblockId . " AND ({$or}) LIMIT " . self::MAX_CANDIDATES);
                    while ($row = $rows->fetch()) {
                        $ids[(int) $row['ID']] = true;
                    }
                }
                if ($props) {
                    $rows = $connection->query(
                        'SELECT DISTINCT ep.IBLOCK_ELEMENT_ID AS ID FROM b_iblock_element_property ep INNER JOIN b_iblock_property p ON p.ID = ep.IBLOCK_PROPERTY_ID'
                        . ' WHERE p.IBLOCK_ID = ' . (int) $iblockId . ' AND p.CODE IN (' . implode(',', $props) . ") AND ep.VALUE LIKE {$like} LIMIT " . self::MAX_CANDIDATES
                    );
                    while ($row = $rows->fetch()) {
                        $ids[(int) $row['ID']] = true;
                    }
                }
                if (count($ids) >= self::MAX_CANDIDATES) {
                    $result['skipped'][] = 'В типе контента № ' . $iblockId . ' совпадений больше ' . self::MAX_CANDIDATES . ': уточните фразу.';
                }
                ksort($ids);
                foreach (array_keys($ids) as $id) {
                    $element = Reader::element($id);
                    if ($element === null) {
                        continue;
                    }
                    [$changed, $counts, $samples] = self::apply((array) $element['VALUES'], $fields, $pattern, $replace);
                    if ($changed && !$add(['element_id' => $id, 'fields' => $changed], 'страница № ' . $id . ' «' . mb_substr((string) $element['VALUES']['NAME'], 0, 60) . '»', $counts, $samples)) {
                        break 2;
                    }
                }
            }
        }

        if (in_array('sections', $where, true) && !$result['truncated']) {
            foreach ($key->sectionIblocks(Key::EDIT) as $iblockId) {
                if ($onlyIblock > 0 && $iblockId !== $onlyIblock) {
                    continue;
                }
                $rows = $connection->query('SELECT ID FROM b_iblock_section WHERE IBLOCK_ID = ' . (int) $iblockId . " AND (NAME LIKE {$like} OR DESCRIPTION LIKE {$like}) ORDER BY ID LIMIT " . self::MAX_CANDIDATES);
                while ($row = $rows->fetch()) {
                    $section = Sections::get((int) $row['ID']);
                    if ($section === null) {
                        continue;
                    }
                    $fields = ['NAME' => ['type' => 'string'], 'DESCRIPTION' => ['type' => 'html']];
                    [$changed, $counts, $samples] = self::apply((array) $section['VALUES'], $fields, $pattern, $replace);
                    if ($changed && !$add(['section_id' => (int) $row['ID'], 'fields' => $changed], 'раздел № ' . $row['ID'] . ' «' . mb_substr((string) $section['VALUES']['NAME'], 0, 60) . '»', $counts, $samples)) {
                        break 2;
                    }
                }
            }
        }

        foreach ([['includes', Includes::INCLUDE, $key->includes(), 'include', 'включаемая область '], ['files', Includes::PAGE, $key->pages(), 'page_file', 'страница-файл ']] as [$scope, $kind, $level, $itemKey, $label]) {
        if (in_array($scope, $where, true) && !$result['truncated'] && $level === Key::EDIT && $onlyIblock === 0) {
            foreach (Includes::list('', $kind) as $info) {
                $file = Includes::get($info['path'], $kind);
                if (!Includes::parseable($file['content'])) {
                    continue;
                }
                $values = [];
                $fields = [];
                foreach ($file['parts'] as $n => $part) {
                    if ($part['kind'] === 'text') {
                        $values[(string) $n] = $part['text'];
                        $fields[(string) $n] = ['type' => 'html'];
                    }
                }
                [$changed, $counts, $samples] = self::apply($values, $fields, $pattern, $replace);
                if ($changed && !$add([$itemKey => $file['path'], 'fields' => $changed], $label . $file['path'], $counts, $samples)) {
                    break 2;
                }
            }
        }
        }
        return $result;
    }

    /** Текстовые поля типа контента, которые ключу разрешено менять. */
    private static function textFields(Key $key, int $iblockId): array
    {
        $writable = array_flip($key->writableFields($iblockId));
        $fields = [];
        foreach (Schema::fields($iblockId) as $code => $field) {
            if (isset($writable[$code]) && !$field['readonly'] && !$field['multiple'] && in_array($field['type'], ['string', 'html'], true) && strpos($code, 'SEO_') !== 0 && $code !== 'CODE') {
                $fields[$code] = $field;
            }
        }
        return $fields;
    }

    /**
     * Замена в значениях полей.
     *
     * @return array{0:array, 1:array, 2:array} новые значения изменённых полей, число замен по полям, примеры «было → стало»
     */
    private static function apply(array $values, array $fields, string $pattern, string $replace): array
    {
        $changed = [];
        $counts = [];
        $samples = [];
        foreach ($fields as $code => $field) {
            $value = $values[$code] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }
            $count = 0;
            if (($field['type'] ?? 'string') === 'html') {
                // только текст между тегами
                $pieces = preg_split('/(<[^>]*>)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
                foreach ($pieces as $i => $piece) {
                    if ($i % 2 === 0 && $piece !== '') {
                        $pieces[$i] = (string) preg_replace($pattern, self::literal($replace), $piece, -1, $n);
                        $count += $n;
                    }
                }
                $new = implode('', $pieces);
            } else {
                $new = (string) preg_replace($pattern, self::literal($replace), $value, -1, $count);
            }
            if ($count > 0 && $new !== $value) {
                $changed[$code] = $new;
                $counts[$code] = $count;
                if (count($samples) < 2) {
                    $samples[] = self::sample($value, $new, $pattern);
                }
            }
        }
        return [$changed, $counts, $samples];
    }

    /** Строка замены для preg_replace: без подстановок $1 и \1. */
    private static function literal(string $text): string
    {
        return str_replace(['\\', '$'], ['\\\\', '\\$'], $text);
    }

    /** «…было…» → «…стало…» вокруг первого совпадения, без тегов. */
    private static function sample(string $before, string $after, string $pattern): string
    {
        $plainBefore = (string) preg_replace('/\s+/u', ' ', strip_tags($before));
        $plainAfter = (string) preg_replace('/\s+/u', ' ', strip_tags($after));
        if (!preg_match($pattern, $plainBefore, $m, PREG_OFFSET_CAPTURE)) {
            return mb_substr($plainAfter, 0, 120);
        }
        $start = max(0, mb_strlen(substr($plainBefore, 0, $m[0][1])) - 40);
        return '«…' . mb_substr($plainBefore, $start, 100) . '…» → «…' . mb_substr($plainAfter, $start, 100) . '…»';
    }
}
