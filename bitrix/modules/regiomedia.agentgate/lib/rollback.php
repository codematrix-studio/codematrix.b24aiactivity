<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate;

use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Content\Includes;
use Regiomedia\AgentGate\Content\Reader;
use Regiomedia\AgentGate\Content\Redirects;
use Regiomedia\AgentGate\Content\Sections;
use Regiomedia\AgentGate\Content\UrlSeo;
use Regiomedia\AgentGate\Content\Writer;
use Regiomedia\AgentGate\Model\BackupTable;

/**
 * Откат по копии: страницы, раздела или полей поиска по адресу.
 * Перед откатом снимается новая копия, поэтому откат тоже можно откатить.
 */
final class Rollback
{
    /** Чья это копия. У копий прежних версий модуля пометки нет — это страницы. */
    public static function target(array $backup): string
    {
        return (string) ($backup['TARGET'] ?: BackupTable::ELEMENT);
    }

    /** Копии пакета, от последней к первой. */
    public static function batchRows(string $batch): array
    {
        if ($batch === '') {
            return [];
        }
        return BackupTable::getList(['filter' => ['=BATCH' => $batch], 'order' => ['ID' => 'DESC'], 'limit' => 1000])->fetchAll();
    }

    /**
     * Откатывает пакет целиком, в обратном порядке. Копии, снятые при откате,
     * получают свою метку пакета: откат пакета тоже откатывается разом.
     *
     * @return array{batch:string, done:int, failed:string[], first:int}
     */
    public static function applyBatch(string $batch, ?Key $key): array
    {
        $result = ['batch' => Journal::newBatch(), 'done' => 0, 'failed' => [], 'first' => 0];
        $previous = Journal::$batch;
        Journal::$batch = $result['batch'];
        try {
            foreach (self::batchRows($batch) as $row) {
                try {
                    $done = self::apply($row, $key);
                    $result['done']++;
                    $result['first'] = $result['first'] ?: $done['backup'];
                } catch (ToolError $e) {
                    $result['failed'][] = $e->getMessage();
                }
            }
        } finally {
            Journal::$batch = $previous;
        }
        return $result;
    }

    /**
     * Возвращает состояние из копии.
     *
     * @param callable|null $adjust правка снимка перед применением: (снимок, текущее состояние) => снимок
     * @return array{backup:int, iblock:int, element:int, what:string, version:string}
     */
    public static function apply(array $backup, ?Key $key, ?callable $adjust = null): array
    {
        $snapshot = json_decode((string) $backup['DATA'], true);
        if (!is_array($snapshot)) {
            throw new ToolError('Копия повреждена, вернуть по ней ничего нельзя.');
        }
        switch (self::target($backup)) {
            case BackupTable::SECTION:
                $current = Sections::get((int) $backup['ELEMENT_ID']);
                if ($current === null) {
                    throw new ToolError('Раздела № ' . (int) $backup['ELEMENT_ID'] . ' на сайте больше нет.');
                }
                // откат не даёт ключу больше, чем правка: адрес, место в дереве и включённость —
                // только с правом «менять строение»
                if ($key !== null && $key->sections((int) $current['IBLOCK_ID']) !== Key::STRUCTURE) {
                    unset($snapshot['ACTIVE'], $snapshot['VALUES']['CODE'], $snapshot['VALUES']['PARENT_ID']);
                }
                if ($adjust !== null) {
                    $snapshot = $adjust($snapshot, $current);
                }
                // картинки, которые откат заменит, и включённость, если копия её помнит, тоже сохраняем
                $newBackup = Journal::store($key, BackupTable::SECTION, $current['IBLOCK_ID'], $current['ID'], BackupTable::ROLLBACK, Sections::snapshot($current, array_keys((array) ($snapshot['FILES'] ?? [])), array_key_exists('ACTIVE', $snapshot)));
                Sections::restore($snapshot, $key !== null ? $key->id : 0);
                $fresh = Sections::afterWrite($current['ID'], (array) $snapshot['VALUES']);
                return ['backup' => $newBackup, 'iblock' => $current['IBLOCK_ID'], 'element' => 0, 'what' => 'раздел № ' . $current['ID'], 'version' => (string) ($fresh['VERSION'] ?? '')];

            case BackupTable::REDIRECT:
                if ($key !== null && (!$key->redirects() || !Config::redirectsEnabled())) {
                    throw new ToolError('Переадресации этому ключу менять не разрешено.', true);
                }
                if ((string) ($snapshot['SITE_ID'] ?? '') !== Config::siteId()) {
                    throw new ToolError('Копия переадресации снята для другого сайта шлюза: вернуть её нельзя.');
                }
                $from = (string) $snapshot['FROM'];
                $now = Redirects::snapshot($from);
                $newBackup = Journal::store($key, BackupTable::REDIRECT, 0, (int) ((Redirects::rule($from) ?? [])['ID'] ?? 0), BackupTable::ROLLBACK, $now);
                Redirects::restore($from, isset($snapshot['RULE']) ? (array) $snapshot['RULE'] : null);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => 'переадресация с ' . $from, 'version' => ''];

            case BackupTable::INCLUDE:
                $kind = (string) ($snapshot['KIND'] ?? Includes::INCLUDE);
                if ($key !== null && ($kind === Includes::PAGE ? $key->pages() : $key->includes()) !== Key::EDIT) {
                    throw new ToolError('Эти файлы этому ключу менять не разрешено.', true);
                }
                $file = Includes::get((string) ($snapshot['PATH'] ?? ''), $kind);
                $newBackup = Journal::store($key, BackupTable::INCLUDE, 0, 0, BackupTable::ROLLBACK, Includes::snapshot($file));
                Includes::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => ($kind === Includes::PAGE ? 'страница-файл ' : 'включаемая область ') . $file['path'], 'version' => Includes::get($file['path'], $kind)['version']];

            case BackupTable::PRICE:
                $product = (int) $backup['ELEMENT_ID'];
                if ($key !== null) {
                    \Regiomedia\AgentGate\Content\Prices::requireRight($key, (int) ($snapshot['TYPE'] ?? 0), $product);
                }
                $newBackup = Journal::store($key, BackupTable::PRICE, (int) $backup['IBLOCK_ID'], $product, BackupTable::ROLLBACK, \Regiomedia\AgentGate\Content\Prices::snapshot($product, (int) ($snapshot['TYPE'] ?? 0)));
                \Regiomedia\AgentGate\Content\Prices::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => (int) $backup['IBLOCK_ID'], 'element' => $product, 'what' => 'цена товара № ' . $product, 'version' => ''];

            case BackupTable::MAIL:
                if ($key !== null && $key->mail() !== Key::EDIT) {
                    throw new ToolError('Почтовые шаблоны этому ключу менять не разрешено.', true);
                }
                if ((string) ($snapshot['SITE_ID'] ?? '') !== Config::siteId()) {
                    throw new ToolError('Копия шаблона снята для другого сайта шлюза: вернуть её нельзя.');
                }
                $template = \Regiomedia\AgentGate\Content\MailTemplates::get((int) ($snapshot['ID'] ?? 0));
                $newBackup = Journal::store($key, BackupTable::MAIL, 0, $template['id'], BackupTable::ROLLBACK, \Regiomedia\AgentGate\Content\MailTemplates::snapshot($template));
                \Regiomedia\AgentGate\Content\MailTemplates::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => 'почтовый шаблон № ' . $template['id'], 'version' => ''];

            case BackupTable::FORM:
                if ($key !== null && $key->forms() !== Key::EDIT) {
                    throw new ToolError('Веб-формы этому ключу менять не разрешено.', true);
                }
                if ((string) ($snapshot['SITE_ID'] ?? '') !== Config::siteId()) {
                    throw new ToolError('Копия формы снята для другого сайта шлюза: вернуть её нельзя.');
                }
                $form = \Regiomedia\AgentGate\Content\WebForms::get((int) ($snapshot['ID'] ?? 0));
                $newBackup = Journal::store($key, BackupTable::FORM, 0, $form['id'], BackupTable::ROLLBACK, \Regiomedia\AgentGate\Content\WebForms::snapshot($form));
                \Regiomedia\AgentGate\Content\WebForms::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => 'веб-форма № ' . $form['id'], 'version' => \Regiomedia\AgentGate\Content\WebForms::get($form['id'])['version']];

            case BackupTable::COUPON:
                if ($key !== null && !$key->promoWrite()) {
                    throw new ToolError('Купоны этому ключу выдавать не разрешено.', true);
                }
                \Regiomedia\AgentGate\Content\PromoWrite::couponRestore($snapshot);
                return ['backup' => 0, 'iblock' => 0, 'element' => 0, 'what' => 'купоны выключены: ' . count((array) ($snapshot['COUPONS'] ?? [])), 'version' => ''];

            case BackupTable::DISCOUNT:
                $ruleId = (int) $backup['ELEMENT_ID'];
                if ($key !== null && !$key->promoWrite()) {
                    throw new ToolError('Правила корзины этому ключу менять не разрешено.', true);
                }
                $newBackup = Journal::store($key, BackupTable::DISCOUNT, 0, $ruleId, BackupTable::ROLLBACK, \Regiomedia\AgentGate\Content\PromoWrite::snapshot($ruleId));
                \Regiomedia\AgentGate\Content\PromoWrite::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => 'правило корзины № ' . $ruleId, 'version' => ''];

            case BackupTable::SEO:
                if ($key !== null) {
                    self::requireSeoPath($key, (string) ($snapshot['SITE_ID'] ?? ''), (string) ($snapshot['PATH'] ?? ''));
                }
                $current = UrlSeo::state((string) $snapshot['SITE_ID'], (string) $snapshot['PATH']);
                $newBackup = Journal::store($key, BackupTable::SEO, 0, $current['ID'], BackupTable::ROLLBACK, ['SITE_ID' => $current['SITE_ID'], 'PATH' => $current['PATH'], 'VALUES' => $current['VALUES']]);
                UrlSeo::restore($snapshot);
                return ['backup' => $newBackup, 'iblock' => 0, 'element' => 0, 'what' => 'поля поиска страницы ' . $snapshot['PATH'], 'version' => UrlSeo::state((string) $snapshot['SITE_ID'], (string) $snapshot['PATH'])['VERSION']];

            default:
                $current = Reader::element((int) $backup['ELEMENT_ID']);
                if ($current === null) {
                    throw new ToolError('Страницы № ' . (int) $backup['ELEMENT_ID'] . ' на сайте больше нет.');
                }
                if ($key !== null) {
                    $snapshot = self::limitElement($snapshot, $current, $key);
                }
                if ($adjust !== null) {
                    $snapshot = $adjust($snapshot, $current);
                }
                // картинки, которые откат заменит, тоже сохраняем
                $newBackup = Journal::backup($key, $current, BackupTable::ROLLBACK, array_keys((array) ($snapshot['FILES'] ?? [])));
                Writer::restore($snapshot);
                $fresh = Reader::afterWrite($current['ID'], (array) ($snapshot['VALUES'] ?? []));
                return ['backup' => $newBackup, 'iblock' => $current['IBLOCK_ID'], 'element' => $current['ID'], 'what' => 'страница № ' . $current['ID'], 'version' => (string) ($fresh['VERSION'] ?? '')];
        }
    }

    /**
     * Копия страницы в пределах прав ключа: только поля, которые ключу разрешено менять,
     * и показ на сайте — только с правом публикации. Остальное откат не трогает.
     */
    private static function limitElement(array $snapshot, array $current, Key $key): array
    {
        $iblockId = (int) $current['IBLOCK_ID'];
        $allowed = array_flip($key->writableFields($iblockId));
        $snapshot['VALUES'] = array_intersect_key((array) ($snapshot['VALUES'] ?? []), $allowed);
        $snapshot['FILES'] = array_intersect_key((array) ($snapshot['FILES'] ?? []), $allowed);
        if (!$key->can($iblockId, Key::PUBLISH)) {
            $snapshot['ACTIVE'] = (bool) $current['ACTIVE'];
        }
        return $snapshot;
    }

    /** Поля поиска по адресу: тот же сайт и разрешённое ключу начало адреса. */
    private static function requireSeoPath(Key $key, string $siteId, string $path): void
    {
        if (!$key->seoUrls()) {
            throw new ToolError('Этому ключу поля поиска по адресу менять не разрешено.', true);
        }
        if ($siteId !== '' && $siteId !== Config::siteId()) {
            throw new ToolError('Копия снята для другого сайта шлюза: вернуть её нельзя.', true);
        }
        $prefixes = $key->seoPrefixes();
        if (!$prefixes) {
            return;
        }
        foreach ($prefixes as $prefix) {
            if ($path === $prefix || strncmp($path, $prefix, strlen($prefix)) === 0) {
                return;
            }
        }
        throw new ToolError('Адрес ' . $path . ' вне разрешённых ключу начал адресов: ' . implode(', ', $prefixes) . '.', true);
    }
}
