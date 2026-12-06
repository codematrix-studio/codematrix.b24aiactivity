<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Yandex;

/**
 * Готовые подсказки, что поправить, по данным Вебмастера и Метрики.
 *
 * Правила простые и проверяемые: модуль показывает, где смотреть, а что
 * переписать — решает агент или человек. Каждая подсказка несёт данные, по
 * которым она появилась, и следующий шаг.
 */
final class Hints
{
    /** Ниже этого числа показов за неделю запрос не берём: случайные колебания. */
    private const MIN_SHOWS = 30;

    /** Ниже этого числа визитов из поиска за 4 недели страницу не берём. */
    private const MIN_VISITS = 20;

    /** Доля отказов из поиска, начиная с которой страница попадает в подсказки. */
    private const BOUNCE_LIMIT = 35.0;

    private const PER_KIND = 10;

    /** Проблемы, которые агент может закрыть правкой контента сам. */
    private const OWN_WORK = ['DOCUMENTS_MISSING_DESCRIPTION', 'DOCUMENTS_MISSING_TITLE', 'DUPLICATE_CONTENT_ATTRS', 'DUPLICATE_PAGES', 'NON_WORKING_VIDEO', 'URL_ALERT_4XX'];

    private const SEVERITY_ORDER = ['FATAL' => 1, 'CRITICAL' => 2, 'POSSIBLE_PROBLEM' => 3, 'RECOMMENDATION' => 4];

    /**
     * @return array{hints: array<int, array>, unavailable: array<string, string>}
     */
    public static function build(): array
    {
        $hints = [];
        $unavailable = [];

        try {
            foreach (Webmaster::diagnostics() as $problem) {
                if ($problem['state'] !== 'PRESENT') {
                    continue;
                }
                [$what, $next] = Webmaster::PROBLEMS[$problem['code']] ?? ['Проблема ' . $problem['code'] . ' по данным Вебмастера.', 'Подробности — в Вебмастере, раздел «Диагностика».'];
                $hints[] = [
                    'kind' => 'site_problem',
                    'priority' => self::SEVERITY_ORDER[$problem['severity']] ?? 4,
                    'title' => $what,
                    'detail' => 'Вебмастер: ' . (Webmaster::SEVERITY[$problem['severity']] ?? $problem['severity']) . ', код ' . $problem['code'] . '.',
                    'agent_can_fix' => in_array($problem['code'], self::OWN_WORK, true),
                    'next_step' => $next,
                ];
            }
        } catch (YandexError $e) {
            $unavailable['webmaster_diagnostics'] = $e->getMessage();
        }

        try {
            $queries = Webmaster::popularQueries('TOTAL_SHOWS', '', '', 'ALL', 500, 0)['queries'];
            $lowCtr = [];
            $nearTop = [];
            foreach ($queries as $q) {
                $position = $q['avg_show_position'];
                if ($q['shows'] < self::MIN_SHOWS || $position === null) {
                    continue;
                }
                $expected = self::expectedCtr($position);
                if ($position <= 10 && $q['ctr_percent'] < $expected / 2) {
                    $lowCtr[] = $q + ['expected_ctr_percent' => $expected];
                } elseif ($position > 10 && $position <= 20) {
                    $nearTop[] = $q;
                }
            }
            foreach (array_slice($lowCtr, 0, self::PER_KIND) as $q) {
                $hints[] = [
                    'kind' => 'low_ctr',
                    'priority' => 2,
                    'title' => '«' . $q['query'] . '»: показывается высоко, а кликают редко',
                    'detail' => 'За неделю ' . $q['shows'] . ' показов на средней позиции ' . $q['avg_show_position'] . ', кликов ' . $q['clicks'] . ' (' . $q['ctr_percent'] . ' %; на такой позиции обычно от ' . $q['expected_ctr_percent'] . ' %).',
                    'agent_can_fix' => true,
                    'next_step' => 'Найдите страницу, которая отвечает на этот запрос (content_list, page_inspect), и перепишите её title и description так, чтобы из сниппета было видно ответ на запрос. После правки — yandex_recrawl, через 1–2 недели сравните yandex_queries.',
                    'data' => $q,
                ];
            }
            foreach (array_slice($nearTop, 0, self::PER_KIND) as $q) {
                $hints[] = [
                    'kind' => 'near_top',
                    'priority' => 3,
                    'title' => '«' . $q['query'] . '»: в шаге от первой десятки',
                    'detail' => 'За неделю ' . $q['shows'] . ' показов на средней позиции ' . $q['avg_show_position'] . '.',
                    'agent_can_fix' => true,
                    'next_step' => 'Найдите страницу под этот запрос и усильте её: заголовок H1 и текст, отвечающий на запрос прямо, подзаголовки, ответы на частые вопросы. Не набивайте ключевые слова.',
                    'data' => $q,
                ];
            }
        } catch (YandexError $e) {
            $unavailable['webmaster_queries'] = $e->getMessage();
        }

        try {
            $date2 = date('Y-m-d', strtotime('-1 day'));
            $date1 = date('Y-m-d', strtotime('-28 days'));
            $landings = Metrika::searchLandings($date1, $date2, 200)['rows'];
            $bouncy = array_filter($landings, static fn(array $row): bool => $row['visits'] >= self::MIN_VISITS && $row['bounce_percent'] >= self::BOUNCE_LIMIT);
            foreach (array_slice(array_values($bouncy), 0, self::PER_KIND) as $row) {
                $hints[] = [
                    'kind' => 'search_bounce',
                    'priority' => 3,
                    'title' => $row['path'] . ': из поиска приходят и сразу уходят',
                    'detail' => 'За 4 недели ' . $row['visits'] . ' визитов из поиска, отказов ' . $row['bounce_percent'] . ' %, в среднем ' . $row['seconds'] . ' с на сайте.',
                    'agent_can_fix' => true,
                    'next_step' => 'Откройте страницу (page_inspect, content_get): отвечает ли первый экран на то, что обещают title и description? Если нет — поправьте начало текста или сниппет. Запросы к странице смотрите в yandex_queries.',
                    'data' => $row,
                ];
            }
        } catch (YandexError $e) {
            $unavailable['metrika'] = $e->getMessage();
        }

        usort($hints, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);
        return ['hints' => $hints, 'unavailable' => $unavailable];
    }

    /**
     * Ориентир кликабельности по средней позиции показа, в процентах. Грубый и нарочно
     * заниженный: подсказка нужна только там, где отставание явное.
     */
    public static function expectedCtr(float $position): float
    {
        if ($position <= 1.5) {
            return 15.0;
        }
        if ($position <= 3) {
            return 8.0;
        }
        if ($position <= 5) {
            return 4.0;
        }
        return 2.0;
    }
}
