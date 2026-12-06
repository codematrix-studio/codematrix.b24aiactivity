<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Включаемые области: файлы с текстом, которые сайт вставляет в шаблон
 * (телефон, адрес, условия доставки, тексты в шапке и подвале).
 *
 * Файл делится на куски: текст и PHP-блоки. Агенту можно менять только текст;
 * PHP-блоки остаются байт в байт — это проверяется повторным разбором уже
 * готового файла перед записью. Новый PHP-код в текст не попадёт: «<?» и «?>»
 * в правке запрещены.
 */
final class Includes
{
    /** Папки по умолчанию, от корня сайта шлюза. */
    public const DEFAULT_DIRS = ['include'];

    private const EXTENSIONS = ['php', 'html', 'htm'];
    private const MAX_BYTES = 262144;
    private const MAX_FILES = 500;
    private const MAX_DEPTH = 4;

    /** Корень сайта шлюза: каталог документов плюс папка сайта. */
    public static function siteRoot(): string
    {
        $siteId = Config::siteId();
        $root = rtrim((string) (\Bitrix\Main\SiteTable::getDocumentRoot($siteId) ?: $_SERVER['DOCUMENT_ROOT']), '/');
        $site = \Bitrix\Main\SiteTable::getList(['select' => ['DIR'], 'filter' => ['=LID' => $siteId], 'limit' => 1])->fetch();
        $dir = trim((string) ($site['DIR'] ?? '/'), '/');
        return $root . ($dir !== '' ? '/' . $dir : '');
    }

    /** Вид файлов: включаемые области или страницы-файлы (свои папки в настройках, по умолчанию выключены). */
    public const INCLUDE = 'include';
    public const PAGE = 'page';

    /** Папки от корня сайта: из настроек модуля или по умолчанию. */
    public static function dirs(string $kind = self::INCLUDE): array
    {
        $dirs = [];
        $setting = $kind === self::PAGE ? Config::get('page_dirs', '') : Config::get('include_dirs', implode("\n", self::DEFAULT_DIRS));
        foreach (preg_split('/[\s,;]+/', $setting, -1, PREG_SPLIT_NO_EMPTY) as $dir) {
            $dir = trim(str_replace('\\', '/', $dir), '/');
            // только папки внутри сайта, без переходов вверх и без служебных каталогов
            if ($dir !== '' && !preg_match('~(^|/)\.~', $dir) && !preg_match('~^(bitrix|upload|local)(/|$)~i', $dir) && preg_match('~^[\w\-/]+$~u', $dir)) {
                $dirs[] = $dir;
            }
        }
        return array_values(array_unique($dirs));
    }

    /**
     * Файлы включаемых областей.
     *
     * @return array<int, array{path:string, size:int, changed:string, text_parts:int, code_parts:int, preview:string}>
     */
    public static function list(string $folder = '', string $kind = self::INCLUDE): array
    {
        $root = self::siteRoot();
        $result = [];
        foreach (self::dirs($kind) as $dir) {
            $base = realpath($root . '/' . $dir);
            if ($base === false || !is_dir($base)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
            $it->setMaxDepth(self::MAX_DEPTH);
            foreach ($it as $file) {
                if (!$file->isFile() || $file->isLink() || !in_array(strtolower($file->getExtension()), self::EXTENSIONS, true) || ($kind === self::PAGE && strpos($file->getFilename(), '.') === 0)) {
                    continue;
                }
                $path = '/' . ltrim(substr($file->getPathname(), strlen($root)), '/');
                if ($folder !== '' && strpos($path, '/' . trim($folder, '/') . '/') !== 0) {
                    continue;
                }
                if ($file->getSize() > self::MAX_BYTES) {
                    continue;
                }
                $parts = self::parse((string) file_get_contents($file->getPathname()));
                $texts = array_filter($parts, static fn($p) => $p['kind'] === 'text' && trim($p['text']) !== '');
                $first = $texts ? trim(strip_tags(reset($texts)['text'])) : '';
                $result[] = [
                    'path' => $path,
                    'size' => (int) $file->getSize(),
                    'changed' => date('Y-m-d H:i', (int) $file->getMTime()),
                    'text_parts' => count($texts),
                    'code_parts' => count(array_filter($parts, static fn($p) => $p['kind'] === 'code')),
                    'preview' => mb_substr((string) preg_replace('/\s+/u', ' ', $first), 0, 120),
                ];
                if (count($result) >= self::MAX_FILES) {
                    break 2;
                }
            }
        }
        usort($result, static fn($a, $b) => strcmp($a['path'], $b['path']));
        return $result;
    }

    /**
     * Файл по пути от корня сайта, с проверкой, что он внутри разрешённых папок.
     *
     * @return array{path:string, file:string, content:string, version:string, parts:array}
     */
    public static function get(string $path, string $kind = self::INCLUDE): array
    {
        $path = '/' . ltrim(trim(str_replace('\\', '/', $path)), '/');
        if ($path === '/' || strpos($path, "\0") !== false || preg_match('~(^|/)\.\.?(/|$)~', $path)) {
            throw new ToolError('Путь к включаемой области задан неверно. Список — includes_list.');
        }
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            throw new ToolError('Включаемая область — файл .php или .html. Список — includes_list.');
        }
        $root = self::siteRoot();
        $real = realpath($root . $path);
        if ($real === false || !is_file($real) || is_link($root . $path)) {
            throw new ToolError('Файла ' . $path . ' нет. Список — includes_list.');
        }
        $inside = false;
        foreach (self::dirs($kind) as $dir) {
            $base = realpath($root . '/' . $dir);
            if ($base !== false && strpos($real, $base . '/') === 0) {
                $inside = true;
                break;
            }
        }
        if (!$inside) {
            $dirs = self::dirs($kind);
            throw new ToolError('Файл ' . $path . ' вне разрешённых папок (' . ($dirs ? implode(', ', array_map(static fn($d) => '/' . $d . '/', $dirs)) : 'папки не заданы') . '). Папки задаёт владелец в настройках шлюза.', true);
        }
        if (filesize($real) > self::MAX_BYTES) {
            throw new ToolError('Файл ' . $path . ' больше ' . (self::MAX_BYTES / 1024) . ' КБ: это не включаемая область.');
        }
        $content = (string) file_get_contents($real);
        return ['path' => $path, 'file' => $real, 'content' => $content, 'version' => substr(sha1($content), 0, 16), 'parts' => self::parse($content), 'kind' => $kind];
    }

    /**
     * Куски файла: текст и PHP-блоки, по разбору самого PHP.
     *
     * @return array<int, array{kind:string, text:string}> ключи — номера кусков с 1
     */
    public static function parse(string $content): array
    {
        $parts = [];
        $add = static function (string $kind, string $text) use (&$parts): void {
            $last = array_key_last($parts);
            if ($last !== null && $parts[$last]['kind'] === $kind) {
                $parts[$last]['text'] .= $text;
            } else {
                $parts[] = ['kind' => $kind, 'text' => $text];
            }
        };
        foreach (token_get_all($content) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $add('text', $token[1]);
            } else {
                $add('code', is_array($token) ? $token[1] : $token);
            }
        }
        $numbered = [];
        foreach ($parts as $i => $part) {
            $numbered[$i + 1] = $part;
        }
        return $numbered;
    }

    /** Можно ли разбирать этот файл надёжно: короткие теги «<?» без включённого short_open_tag PHP примет за текст. */
    public static function parseable(string $content): bool
    {
        return (bool) ini_get('short_open_tag') || !preg_match('/<\?(?!php\b|=|xml\b)/i', $content);
    }

    /** Файл для агента: текстовые куски целиком, PHP — коротко, только для понимания, где что. */
    public static function view(array $file): array
    {
        $parts = [];
        foreach ($file['parts'] as $n => $part) {
            if ($part['kind'] === 'text') {
                $parts[] = ['n' => $n, 'kind' => 'text', 'text' => $part['text']];
            } else {
                $code = trim((string) preg_replace('/\s+/u', ' ', $part['text']));
                $parts[] = ['n' => $n, 'kind' => 'php', 'note' => 'PHP-код, ' . mb_strlen($part['text']) . ' знаков: шлюз его не меняет', 'starts_with' => mb_substr($code, 0, 160)];
            }
        }
        return [
            'path' => $file['path'],
            'version' => $file['version'],
            'parts' => $parts,
            'editable' => self::parseable($file['content']),
            'how' => 'Меняются только куски kind=text: в ' . (($file['kind'] ?? self::INCLUDE) === self::PAGE ? 'page_file_check' : 'include_check') . ' передайте parts — {"номер куска": "новый текст"}. Текст — HTML, без «<?» и «?>».',
        ];
    }

    /**
     * Проверка правки текстовых кусков. Ничего не меняет.
     *
     * @param array<int|string, mixed> $input номер куска => новый текст
     * @return array{errors:string[], warnings:string[], changes:array, unchanged:array, write:array, content:string}
     */
    public static function plan(Key $key, array $file, array $input): array
    {
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'unchanged' => [], 'write' => [], 'content' => ''];
        if (!self::parseable($file['content'])) {
            $plan['errors'][] = 'В файле короткие теги PHP «<?», а на сервере они выключены: шлюз не может надёжно отделить текст от кода. Править этот файл агенту нельзя.';
            return $plan;
        }
        if (!$input) {
            $plan['errors'][] = 'Передайте parts — номера текстовых кусков и новый текст.';
            return $plan;
        }
        $parts = $file['parts'];
        foreach ($input as $n => $text) {
            $n = (int) $n;
            if (!isset($parts[$n])) {
                $plan['errors'][] = "Куска № {$n} в файле нет.";
                continue;
            }
            if ($parts[$n]['kind'] !== 'text') {
                $plan['errors'][] = "Кусок № {$n} — PHP-код: его шлюз не меняет.";
                continue;
            }
            if (!is_string($text)) {
                $plan['errors'][] = "Кусок № {$n}: ожидается строка.";
                continue;
            }
            if (strpos($text, '<?') !== false || strpos($text, '?>') !== false || stripos($text, '<%') !== false) {
                $plan['errors'][] = "Кусок № {$n}: «<?», «?>» и «<%» в тексте недопустимы — PHP-код через шлюз не пишется.";
                continue;
            }
            foreach (Sanitizer::problems($text, $key, $parts[$n]['text']) as $problem) {
                $plan['errors'][] = "Кусок № {$n}: {$problem}";
            }
            if ($text === $parts[$n]['text']) {
                $plan['unchanged'][] = $n;
                continue;
            }
            $plan['changes'][] = ['part' => $n, 'before' => mb_substr($parts[$n]['text'], 0, 300), 'after' => mb_substr($text, 0, 300)];
            $plan['write'][$n] = $text;
            if (trim($text) === '' && trim($parts[$n]['text']) !== '') {
                $plan['warnings'][] = "Кусок № {$n} станет пустым: текст на сайте пропадёт.";
            }
        }
        if ($plan['errors'] || !$plan['write']) {
            return $plan;
        }
        $content = self::assemble($parts, $plan['write']);
        // код файла после правки должен совпасть с прежним байт в байт
        $before = array_values(array_map(static fn($p) => $p['text'], array_filter($parts, static fn($p) => $p['kind'] === 'code')));
        $after = array_values(array_map(static fn($p) => $p['text'], array_filter(self::parse($content), static fn($p) => $p['kind'] === 'code')));
        if ($before !== $after) {
            $plan['errors'][] = 'После правки PHP-код файла изменился бы. Такая правка не принимается: проверьте, нет ли в тексте символов, которые PHP считает началом кода.';
            return $plan;
        }
        $plan['content'] = $content;
        return $plan;
    }

    private static function assemble(array $parts, array $write): string
    {
        $content = '';
        foreach ($parts as $n => $part) {
            $content .= $write[$n] ?? $part['text'];
        }
        return $content;
    }

    /** Записывает файл целиком через временный файл рядом: сайт не увидит половину правки. */
    public static function save(array $file, string $content): void
    {
        $tmp = $file['file'] . '.agentgate-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content, LOCK_EX) !== strlen($content)) {
            @unlink($tmp);
            throw new ToolError('Не удалось записать файл ' . $file['path'] . ': нет прав на запись в папку.');
        }
        @chmod($tmp, fileperms($file['file']) & 0777);
        if (!rename($tmp, $file['file'])) {
            @unlink($tmp);
            throw new ToolError('Не удалось заменить файл ' . $file['path'] . '.');
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file['file'], true);
        }
    }

    /** Состояние для копии: путь и содержимое файла целиком. */
    public static function snapshot(array $file): array
    {
        return ['SITE_ID' => Config::siteId(), 'PATH' => $file['path'], 'KIND' => $file['kind'] ?? self::INCLUDE, 'CONTENT' => $file['content']];
    }

    /** Возвращает файл из копии. */
    public static function restore(array $snapshot): void
    {
        if ((string) ($snapshot['SITE_ID'] ?? '') !== Config::siteId()) {
            throw new ToolError('Копия включаемой области снята для другого сайта шлюза: вернуть её нельзя.');
        }
        $file = self::get((string) $snapshot['PATH'], (string) ($snapshot['KIND'] ?? self::INCLUDE));
        self::save($file, (string) $snapshot['CONTENT']);
    }
}
