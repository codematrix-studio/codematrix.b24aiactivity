<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Shared\Cache;

use Bitrix\Main\Composite\Helper;
use Bitrix\Main\Composite\Page;

/**
 * Точечный сброс страницы из кэша композита.
 *
 * Нужен, когда модуль дописывает в страницу своё содержимое (например, вопросы
 * и ответы) и это содержимое изменилось: без сброса композит продолжает отдавать
 * старую копию страницы. Проверено на стенде 11.11.2026, ядро 26.150.
 */
final class PageCache
{
    /**
     * Удаляет страницу из кэша композита для всех доменов сайта.
     *
     * @param string $url адрес страницы без домена, например /catalog/shoes/item/
     * @return int сколько копий удалено
     */
    public static function dropByUrl(string $url): int
    {
        if (!class_exists(Helper::class) || !Helper::isOn()) {
            return 0;
        }

        $dropped = 0;
        foreach (self::hosts() as $host) {
            try {
                $page = Page::createFromCacheKey(Helper::convertUriToPath($url, $host));
                if ($page->exists()) {
                    $page->delete();
                    $dropped++;
                }
            } catch (\Throwable $e) {
                // сбой сброса кэша не должен мешать основному действию
            }
        }

        return $dropped;
    }

    /**
     * Домены, для которых композит хранит копии страниц. Ядро в разных версиях
     * отдаёт их то значениями, то ключами массива, поэтому берём и то и другое.
     *
     * @return string[]
     */
    private static function hosts(): array
    {
        $hosts = [];
        foreach ((array) Helper::getDomains() as $key => $value) {
            foreach ([$key, $value] as $candidate) {
                if (is_string($candidate) && strpos($candidate, '.') !== false) {
                    $hosts[$candidate] = true;
                }
            }
        }

        return array_keys($hosts);
    }
}
