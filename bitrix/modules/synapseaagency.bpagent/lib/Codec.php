<?php
/**
 * Кодек шаблонов бизнес-процессов: база <-> JSON.
 *
 * Это единственное место, где живут правила преобразования. Если они
 * разъедутся с клиентом, шаблоны начнут молча портиться, поэтому любое
 * изменение здесь должно быть отражено в module/API.md.
 *
 * Ключевые правила:
 *   - Children в JSON это массив, порядок значим, на запись ключи 0..n-1
 *   - отсутствующий ключ узла (Node, Activated, Children) остаётся отсутствующим
 *   - ключи Properties сохраняются по правилам PHP, без приведения "01" к 1
 *   - ничего не нормализуется сверх перечисленного
 */

namespace Synapsea\BpAgent;

class Codec
{
    /**
     * Порядок ключей, в котором узлы пишет визуальный редактор Битрикса.
     *
     * Справочно. Кодек этот порядок НЕ навязывает: у шаблонов, созданных
     * программно, ключи идут иначе, и приведение к канону ломает сравнение
     * через === и побайтовую сборку. Константа нужна только для новых
     * узлов, которые мы создаём сами.
     */
    private const NODE_KEY_ORDER = ['Type', 'Name', 'Activated', 'Node', 'Properties', 'Children'];

    /**
     * Типы корня, которые мы умеем разбирать.
     *
     * Третий, NodeWorkflowActivity, — узловой конструктор. В него сводятся
     * первые два через SequentialToNodeWorkflow и StateMachineToNodeWorkflow,
     * но топология у него другая: блоки лежат отдельно, а связи заданы
     * явным списком в свойствах корня. Пересчёт Children там не сохраняет
     * порядок, поэтому на запись он пока не поддержан.
     */
    public const KNOWN_ROOTS = [
        'SequentialWorkflowActivity',
        'StateMachineWorkflowActivity',
        'NodeWorkflowActivity',
    ];

    /** Корни, в которые мы готовы писать. */
    public const WRITABLE_ROOTS = [
        'SequentialWorkflowActivity',
        'StateMachineWorkflowActivity',
    ];

    // ---------------------------------------------------------- распаковка

    /**
     * Снять сжатие с колонки, не разбирая serialize.
     * Колонки сжаты zlib; встречаются и несжатые — портал решает это
     * через shouldUseCompression(), поэтому пробуем по очереди.
     */
    public static function inflate($raw): string
    {
        $raw = (string)Db::binary($raw);

        foreach ([
            static fn($d) => @gzuncompress($d),   // zlib-обёртка, обычный случай
            static fn($d) => @gzinflate($d),      // raw deflate
            static fn($d) => $d,                  // не сжато
        ] as $attempt) {
            $plain = $attempt($raw);
            if ($plain !== false) {
                return $plain;
            }
        }
        throw new \RuntimeException('не удалось распаковать колонку шаблона');
    }

    /**
     * Распаковать значение колонки b_bp_workflow_template.
     *
     * Тип параметра намеренно не сужен до string: PostgreSQL отдаёт bytea
     * потоком или hex-строкой, и приведение к байтам — часть распаковки.
     *
     * @param mixed $raw значение колонки, как его вернул драйвер
     */
    public static function decodeColumn($raw)
    {
        $raw = Db::binary($raw);

        if ($raw === null || $raw === '') {
            return null;
        }
        foreach ([
            static fn($d) => @gzuncompress($d),   // zlib-обёртка, обычный случай
            static fn($d) => @gzinflate($d),      // raw deflate
            static fn($d) => $d,                  // не сжато
        ] as $attempt) {
            $plain = $attempt($raw);
            if ($plain === false) {
                continue;
            }
            $value = @unserialize($plain, ['allowed_classes' => false]);
            if ($value !== false || $plain === 'b:0;') {
                return $value;
            }
        }
        throw new \RuntimeException('не удалось распаковать колонку шаблона');
    }

    /**
     * Повторяет WorkflowTemplate::toSerializedForm().
     * Уровень 9 обязателен: портал пишет gzcompress($buffer, 9), и на любом
     * другом уровне байты разойдутся при совпадающих данных. Пустое значение
     * портал кладёт как NULL, а не как сериализованный пустой массив.
     */
    public static function encodeColumn($value)
    {
        if (empty($value))
        {
            return null;
        }

        return gzcompress(serialize($value), 9);
    }

    /**
     * SHA-256 для ETag под If-Match.
     *
     * Считается по РАСПАКОВАННЫМ байтам, и это принципиально. Сжатый слой
     * невоспроизводим: разные сборки zlib при одном и том же уровне 9 дают
     * вывод, отличающийся на десятки байт. Проверено на боевых шаблонах —
     * три крупнейших из 31 не совпали, при том что заголовок 78da говорит
     * об уровне 9 в обоих случаях.
     *
     * Если считать хэш по колонке как она лежит в базе, ETag начнёт меняться
     * от одного лишь чтения-записи без правок, и If-Match будет отдавать 409
     * на ровном месте. Распакованный serialize стабилен.
     */
    public static function hash(array $columns): string
    {
        $parts = [];
        foreach (['TEMPLATE', 'VARIABLES', 'PARAMETERS', 'CONSTANTS'] as $key)
        {
            $raw = $columns[$key] ?? null;
            $parts[] = $raw === null ? '' : self::inflate($raw);
        }

        return hash('sha256', implode('|', $parts));
    }

    // ---------------------------------------------------- PHP-дерево -> JSON

    /**
     * Дерево из базы в вид, пригодный для json_encode.
     * Children превращается в список, остальное сохраняется как есть.
     */
    public static function treeToJson($tree): array
    {
        $out = [];
        foreach (self::intKeysSorted($tree) as $k) {
            $out[] = self::nodeToJson($tree[$k]);
        }
        return $out;
    }

    /**
     * Узел в вид для JSON.
     *
     * Ключи идут в том порядке, в каком лежат в исходнике. Переставлять их
     * нельзя, хотя соблазн есть: для PHP это массив-словарь, и логика от
     * порядка не зависит. Но сравнение через === учитывает порядок, а
     * serialize пишет ключи подряд, поэтому любая перестановка ломает и
     * самопроверку, и побайтовое сравнение.
     *
     * На боевом портале это разошлось на 260 шаблонах из 2584: написанные
     * в редакторе идут в порядке Type, Name, Activated, Node, Properties,
     * Children, а созданные программно роботы — в своём.
     */
    private static function nodeToJson(array $node): array
    {
        $out = [];
        foreach ($node as $key => $value) {
            if ($key === 'Children' && is_array($value)) {
                $out['Children'] = self::treeToJson($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    // ---------------------------------------------------- JSON -> PHP-дерево

    /**
     * Обратное преобразование. $renumbered считает узлы, у которых пришлось
     * чинить нумерацию детей — попадает в отчёт о записи.
     */
    public static function treeFromJson(array $list, int &$renumbered = 0): array
    {
        $out = [];
        foreach (array_values($list) as $i => $node) {
            if (!is_array($node)) {
                throw new \InvalidArgumentException('узел дерева должен быть объектом');
            }
            $out[$i] = self::nodeFromJson($node, $renumbered);
        }
        return $out;
    }

    private static function nodeFromJson(array $node, int &$renumbered): array
    {
        if (!isset($node['Type']) || !is_string($node['Type']) || $node['Type'] === '') {
            throw new \InvalidArgumentException('узел должен содержать строковый Type');
        }
        $out = [];
        foreach ($node as $key => $value) {
            if ($key === 'Children') {
                if (!is_array($value)) {
                    throw new \InvalidArgumentException('Children должен быть массивом');
                }
                $before = array_keys($value);
                $out['Children'] = self::treeFromJson(array_values($value), $renumbered);
                if ($before !== array_keys($out['Children'])) {
                    $renumbered++;
                }
            } elseif ($key === 'Properties') {
                if (!is_array($value)) {
                    throw new \InvalidArgumentException('Properties должен быть объектом или массивом');
                }
                $out['Properties'] = $value;
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    // ---------------------------------------------------------- самопроверка

    /**
     * Упаковать и распаковать обратно, сравнив с исходным деревом.
     * Ловит весь класс ошибок конвертации до того, как они доедут до базы.
     */
    // ---------------------------------------------------------- обход и осмотр

    /**
     * Число узлов. Считается на лету, чтобы клиент понимал масштаб
     * до загрузки: крупные шаблоны доходят до 1100 узлов.
     */
    public static function countNodes($tree): int
    {
        $count = 0;
        foreach ((array)$tree as $node) {
            if (!is_array($node)) {
                continue;
            }
            $count++;
            if (!empty($node['Children'])) {
                $count += self::countNodes($node['Children']);
            }
        }

        return $count;
    }

    /**
     * Диалект шаблона. Считается на портале, чтобы клиент не выводил его
     * сам и не ошибся: новые узлы обязаны наследовать диалект файла,
     * иначе шаблон становится смесью двух форматов.
     */
    public static function dialect($tree): array
    {
        $nodes = [];
        $collect = static function ($subtree, int $depth) use (&$collect, &$nodes) {
            $max = $depth;
            foreach ((array)$subtree as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $nodes[] = $node;
                if (!empty($node['Children'])) {
                    $max = max($max, $collect($node['Children'], $depth + 1));
                }
            }

            return $max;
        };
        $depth = $collect($tree, 0);

        $rootType = $tree[0]['Type'] ?? null;
        $blob = json_encode($tree, JSON_UNESCAPED_UNICODE) ?: '';

        $suffix = preg_match_all('/\{=\w+:\w+_(?:printable|friendly)\}/u', $blob);
        $arrow = preg_match_all('/>\s*(?:printable|friendly)\s*\}/u', $blob);

        return [
            'root_type' => $rootType,
            'root_kind' => match ($rootType) {
                'SequentialWorkflowActivity' => 'sequential',
                'StateMachineWorkflowActivity' => 'state_machine',
                'NodeWorkflowActivity' => 'nodes',
                default => 'unknown',
            },
            'is_state_machine' => $rootType === 'StateMachineWorkflowActivity',
            'writable' => in_array($rootType, self::WRITABLE_ROOTS, true),
            'has_node_key' => (bool)array_filter($nodes, static fn($n) => array_key_exists('Node', $n)),
            'has_activated_key' => (bool)array_filter($nodes, static fn($n) => array_key_exists('Activated', $n)),
            'modifier_style' => $suffix > $arrow ? 'suffix' : 'arrow',
            'node_count' => count($nodes),
            'max_depth' => $depth,
        ];
    }

    /**
     * Узел по пути вида /0/0/6. Возвращает null, если пути нет.
     */
    public static function at($tree, string $path): ?array
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn($s) => $s !== ''));
        if (!$segments) {
            return null;
        }

        $node = null;
        $level = (array)$tree;

        foreach ($segments as $segment) {
            if (!is_numeric($segment) || !isset($level[(int)$segment])) {
                return null;
            }
            $node = $level[(int)$segment];
            if (!is_array($node)) {
                return null;
            }
            $level = (array)($node['Children'] ?? []);
        }

        return $node;
    }

    /** Узел в вид для JSON. Обёртка над приватным nodeToJson. */
    public static function nodeToJsonPublic(array $node): array
    {
        return self::nodeToJson($node);
    }

    /**
     * Поиск узлов на стороне портала.
     *
     * Возвращает все совпадения, а не первое. Именно так ломается правка:
     * путь из одного шаблона применяется к другому, где указывает не туда,
     * и всё проходит «успешно».
     */
    public static function find($tree, array $criteria): array
    {
        $matches = [];

        $walk = static function ($subtree, string $prefix) use (&$walk, &$matches, $criteria) {
            foreach ((array)$subtree as $index => $node) {
                if (!is_array($node)) {
                    continue;
                }

                $path = $prefix . '/' . $index;
                $title = (string)($node['Properties']['Title'] ?? '');
                $ok = true;

                if (!empty($criteria['type']) && ($node['Type'] ?? '') !== $criteria['type']) {
                    $ok = false;
                }
                if ($ok && !empty($criteria['name']) && ($node['Name'] ?? '') !== $criteria['name']) {
                    $ok = false;
                }
                if ($ok && !empty($criteria['title'])
                    && mb_stripos($title, (string)$criteria['title']) === false) {
                    $ok = false;
                }
                if ($ok && !empty($criteria['contains'])) {
                    $blob = json_encode($node['Properties'] ?? [], JSON_UNESCAPED_UNICODE) ?: '';
                    if (mb_stripos($blob, (string)$criteria['contains']) === false) {
                        $ok = false;
                    }
                }

                if ($ok) {
                    $matches[] = [
                        'path' => $path,
                        'type' => $node['Type'] ?? null,
                        'name' => $node['Name'] ?? null,
                        'title' => $title !== '' ? $title : null,
                        'activated' => $node['Activated'] ?? null,
                        'children' => count((array)($node['Children'] ?? [])),
                    ];
                }

                if (!empty($node['Children'])) {
                    $walk($node['Children'], $path);
                }
            }
        };

        $walk($tree, '');

        return $matches;
    }

    /**
     * Раздел (переменные, константы, параметры) из JSON.
     * Пустой объект превращается в пустой массив: портал кладёт такое
     * в колонку как NULL, а различать {} и [] не нужно.
     */
    public static function sectionFromJson($value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('раздел должен быть объектом или массивом; для очистки передайте {} или []');
        }

        // json_decode(..., true) уже восстанавливает канонические int-ключи.
        // "01", "00" и числа вне диапазона int остаются строками.
        return $value;
    }

    /** Число активити, у которых изменился исполняемый PHP. */
    public static function countCodeChanges(array $before, array $after): int
    {
        return count(self::changedCodeActivities($before, $after));
    }

    /**
     * Самопроверка упаковки: собрать, развернуть обратно, сравнить.
     * Дешёвая проверка, которая ловит весь класс ошибок преобразования
     * до того, как они попадут в базу.
     *
     * Работает для любого раздела, не только для дерева.
     */
    public static function roundtripOk($value): bool
    {
        if ($value === null || $value === []) {
            return true;
        }

        return self::decodeColumn(self::encodeColumn($value)) === $value;
    }

    // ---------------------------------------------------------- вспомогательное

    private static function intKeysSorted($arr): array
    {
        $keys = array_keys((array)$arr);
        usort($keys, static fn($a, $b) => (int)$a <=> (int)$b);
        return $keys;
    }

    /**
     * Список активити, у которых изменился ExecuteCode.
     * Нужен, чтобы отличать правку логики от правки исполняемого PHP:
     * второе требует отдельного права templates:write_code.
     *
     * Сравнение идёт по пути в дереве, а не по имени активити. Имя в
     * шаблонах Битрикса уникально, но узел без имени — нет: пустое, null и
     * отсутствующее Name дают один и тот же ключ, и два безымянных блока
     * кода схлопываются в один. Ключ без права на код мог этим воспользоваться:
     * прислать дерево, где один безымянный блок несёт новый PHP, а второй —
     * прежний, и словарь сошёлся бы. Путь уникален всегда.
     *
     * Положение блока и цепочка его предков — часть границы доступа:
     * включение выключенного PHP или перенос его в исполняемую ветку
     * требует того же права, что изменение текста. Консервативно это
     * относится и к перенумерации детей перед существующим блоком PHP.
     */
    public static function changedCodeActivities(array $before, array $after): array
    {
        // Типы PHP-классов нечувствительны к регистру. Проверяем все
        // вложенные массивы: сторонние контейнеры могут хранить узлы
        // внутри Properties. Неизвестный тип с ExecuteCode тоже требует
        // права на код, даже если загрузчик затем отклонит такой узел.
        $collect = static function (array $tree, string $path, array $ancestors, &$acc) use (&$collect) {
            $type = $tree['Type'] ?? null;
            $properties = $tree['Properties'] ?? null;
            if (is_string($type)) {
                $ancestors[] = [strtolower($type), $tree['Name'] ?? null, $tree['Activated'] ?? 'Y', $tree['Properties'] ?? null];
            }
            if (is_string($type) && (strcasecmp($type, 'CodeActivity') === 0
                || (is_array($properties) && array_key_exists('ExecuteCode', $properties)))) {
                $name = $tree['Name'] ?? '';
                $acc[] = [
                    'path' => $path,
                    'label' => is_string($name) && $name !== '' ? $name : '(без имени) ' . $path,
                    'code' => serialize([$path, $ancestors, strtolower($type), $properties['ExecuteCode'] ?? '']),
                ];
            }
            foreach ($tree as $index => $value) {
                if (is_array($value)) {
                    $segment = str_replace(['~', '/'], ['~0', '~1'], (string)$index);
                    $collect($value, $path . '/' . $segment, $ancestors, $acc);
                }
            }
        };

        $a = [];
        $b = [];
        $collect($before, '', [], $a);
        $collect($after, '', [], $b);

        $codesA = array_column($a, 'code');
        $codesB = array_column($b, 'code');
        sort($codesA);
        sort($codesB);

        if ($codesA === $codesB) {
            return [];
        }

        $byPath = static function (array $items): array {
            $out = [];
            foreach ($items as $item) {
                $out[$item['path']] = $item;
            }

            return $out;
        };

        $a = $byPath($a);
        $b = $byPath($b);

        $changed = [];
        foreach ($b as $path => $item) {
            if (!array_key_exists($path, $a) || $a[$path]['code'] !== $item['code']) {
                $changed[] = $item['label'];
            }
        }
        foreach ($a as $path => $item) {
            if (!array_key_exists($path, $b)) {
                $changed[] = $item['label'];   // активити с кодом удалили — тоже правка кода
            }
        }

        return array_values(array_unique($changed));
    }
}
