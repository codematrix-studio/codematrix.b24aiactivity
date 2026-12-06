<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Карты сайта модуля SEO: список и пересборка.
 *
 * Сами карты (что в них входит, куда пишутся файлы) настраивает человек в
 * «Маркетинг» → «Поисковая оптимизация» → «Настройка sitemap.xml». Агент только
 * ставит пересборку в очередь штатным заданием модуля SEO: оно идёт по шагам
 * агентами Битрикса и не держит запрос. Чаще раза в час одну карту не пересобираем:
 * на большом каталоге это заметная нагрузка.
 */
final class Sitemaps
{
    public const MIN_INTERVAL = 3600;

    public static function available(): bool
    {
        return Loader::includeModule('seo')
            && Application::getConnection()->isTableExists('b_seo_sitemap')
            && class_exists(\Bitrix\Seo\Sitemap\Job::class)
            && method_exists(\Bitrix\Seo\Sitemap\Job::class, 'markToRegenerate');
    }

    /** Карты сайта шлюза с состоянием пересборки. */
    public static function list(): array
    {
        if (!Loader::includeModule('seo') || !Application::getConnection()->isTableExists('b_seo_sitemap')) {
            return [];
        }
        $connection = Application::getConnection();
        $site = "'" . $connection->getSqlHelper()->forSql(Config::siteId()) . "'";
        $jobs = [];
        if ($connection->isTableExists('b_seo_sitemap_job')) {
            foreach ($connection->query('SELECT SITEMAP_ID, STATUS, STEP, STATUS_MESSAGE, RUNNING, DATE_MODIFY FROM b_seo_sitemap_job')->fetchAll() as $job) {
                $jobs[(int) $job['SITEMAP_ID']] = $job;
            }
        }
        $list = [];
        foreach ($connection->query("SELECT ID, NAME, ACTIVE, DATE_RUN, SETTINGS FROM b_seo_sitemap WHERE SITE_ID = {$site} ORDER BY ID")->fetchAll() as $row) {
            $id = (int) $row['ID'];
            $settings = @unserialize((string) $row['SETTINGS'], ['allowed_classes' => false]);
            $item = [
                'id' => $id,
                'name' => (string) $row['NAME'],
                'active' => $row['ACTIVE'] === 'Y',
                'file' => is_array($settings) && !empty($settings['FILENAME_INDEX']) ? '/' . ltrim((string) $settings['FILENAME_INDEX'], '/') : '',
                'last_run' => self::time($row['DATE_RUN']),
            ];
            if (isset($jobs[$id])) {
                $job = $jobs[$id];
                $item['rebuild'] = [
                    'state' => ['R' => 'в очереди', 'P' => 'идёт', 'F' => 'завершается', 'E' => 'ошибка'][(string) $job['STATUS']] ?? (string) $job['STATUS'],
                    'progress_percent' => max(0, min(100, (int) $job['STEP'])),
                    'message' => mb_substr(trim(strip_tags((string) $job['STATUS_MESSAGE'])), 0, 200),
                    'updated' => self::time($job['DATE_MODIFY']),
                ];
            }
            $list[$id] = $item;
        }
        return $list;
    }

    /** Ставит пересборку карты в очередь. */
    public static function rebuild(int $id): array
    {
        if (!self::available()) {
            throw new ToolError('Пересборка карты сайта недоступна: нет модуля «Поисковая оптимизация» или он старой версии без фоновой пересборки. Пересоберите карту вручную: «Маркетинг» → «Поисковая оптимизация» → «Настройка sitemap.xml».');
        }
        $maps = self::list();
        $map = $maps[$id] ?? null;
        if (!$map) {
            throw new ToolError('Карты сайта № ' . $id . ' у сайта шлюза нет. Список — sitemaps_list.');
        }
        if (!$map['active']) {
            throw new ToolError('Карта «' . $map['name'] . '» выключена. Включает её человек в настройках sitemap.xml.');
        }
        if (isset($map['rebuild']) && $map['rebuild']['state'] !== 'ошибка') {
            return ['queued' => false, 'sitemap' => $map, 'message' => 'Пересборка этой карты уже идёт: ' . $map['rebuild']['state'] . ', ' . $map['rebuild']['progress_percent'] . '%.'];
        }
        if ($map['last_run'] !== '' && strtotime($map['last_run']) > time() - self::MIN_INTERVAL) {
            throw new ToolError('Карта «' . $map['name'] . '» пересобиралась в ' . $map['last_run'] . ': чаще раза в час шлюз её не пересобирает.');
        }
        if (!\Bitrix\Seo\Sitemap\Job::markToRegenerate($id)) {
            throw new ToolError('Модуль SEO не принял задание на пересборку карты № ' . $id . '.');
        }
        return ['queued' => true, 'sitemap' => self::list()[$id] ?? $map, 'message' => 'Пересборка поставлена в очередь. Её выполняют агенты сайта по шагам, начнётся примерно через минуту; ход — sitemaps_list.'];
    }

    private static function time($value): string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i');
        }
        $value = trim((string) $value);
        return $value === '' ? '' : date('Y-m-d H:i', (int) strtotime($value));
    }
}
