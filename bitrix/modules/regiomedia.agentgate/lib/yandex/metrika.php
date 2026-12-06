<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

/**
 * Яндекс Метрика: поведение посетителей на страницах, отдельно для всех и для пришедших из поиска.
 *
 * Отчёты строятся по странице входа (ym:s:startURLPath): так видно, что делают
 * люди, которые пришли именно на эту страницу, — то, на что влияют её title,
 * description и текст.
 */
final class Metrika
{
    public const BASE = 'https://api-metrika.yandex.net';

    private const METRICS = ['ym:s:visits', 'ym:s:users', 'ym:s:bounceRate', 'ym:s:pageDepth', 'ym:s:avgVisitDurationSeconds'];

    /** Переходы из поисковых систем. */
    private const ORGANIC = "ym:s:trafficSource=='organic'";

    /** @return array<int, array{id:int, name:string, site:string}> */
    public static function counters(): array
    {
        $data = Api::get(self::BASE . '/management/v1/counters', ['per_page' => 1000], 600);
        return array_values((array) ($data['counters'] ?? []));
    }

    /**
     * Показатели одной страницы входа за период: все визиты и визиты из поиска.
     *
     * @param string $path путь страницы: /catalog/item/
     */
    public static function page(string $path, string $date1, string $date2): array
    {
        $filter = "ym:s:startURLPath=='" . self::escape($path) . "'";
        return [
            'all' => self::totals($filter, $date1, $date2),
            'search' => self::totals($filter . ' AND ' . self::ORGANIC, $date1, $date2),
        ];
    }

    /**
     * Страницы входа из поиска: сколько визитов, отказы, глубина, время.
     *
     * @return array<int, array{path:string, visits:int, users:int, bounce_percent:float, depth:float, seconds:int}>
     */
    public static function searchLandings(string $date1, string $date2, int $limit, string $sort = 'visits'): array
    {
        $data = self::report([
            'dimensions' => 'ym:s:startURLPath',
            'metrics' => implode(',', self::METRICS),
            'filters' => self::ORGANIC,
            'sort' => $sort === 'bounce' ? '-ym:s:bounceRate' : '-ym:s:visits',
            'limit' => max(1, min(500, $limit)),
        ], $date1, $date2);
        $rows = [];
        foreach ((array) ($data['data'] ?? []) as $row) {
            $rows[] = ['path' => (string) ($row['dimensions'][0]['name'] ?? '')] + self::values((array) ($row['metrics'] ?? []));
        }
        return ['sampled' => !empty($data['sampled']), 'rows' => $rows];
    }

    private static function totals(string $filter, string $date1, string $date2): array
    {
        $data = self::report(['metrics' => implode(',', self::METRICS), 'filters' => $filter], $date1, $date2);
        return self::values((array) ($data['totals'] ?? []));
    }

    private static function values(array $metrics): array
    {
        return [
            'visits' => (int) round((float) ($metrics[0] ?? 0)),
            'users' => (int) round((float) ($metrics[1] ?? 0)),
            'bounce_percent' => round((float) ($metrics[2] ?? 0), 1),
            'depth' => round((float) ($metrics[3] ?? 0), 2),
            'seconds' => (int) round((float) ($metrics[4] ?? 0)),
        ];
    }

    private static function report(array $params, string $date1, string $date2): array
    {
        Connection::token();
        $counter = Connection::counter();
        if ($counter === '') {
            throw new YandexError('В админке не выбран счётчик Метрики. Владелец выбирает его на странице «Яндекс».', 'no_counter');
        }
        return Api::get(self::BASE . '/stat/v1/data', $params + [
            'ids' => $counter,
            'date1' => $date1,
            'date2' => $date2,
            'accuracy' => 'full',
            'lang' => 'ru',
        ], 3 * 3600);
    }

    /** Значение в фильтре Метрики берётся в одинарные кавычки; кавычку и обратную черту экранируем. */
    private static function escape(string $value): string
    {
        return addcslashes($value, "'\\");
    }
}
