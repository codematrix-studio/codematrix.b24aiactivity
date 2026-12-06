<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Mcp;

use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Ресурсы и шаблоны запросов MCP.
 *
 * Ресурсы — то, что программа агента может открыть сама и держать под рукой:
 * правила и стиль сайта, права ключа, страница. Шаблоны запросов — готовые
 * задачи, которые человек выбирает в программе: «статья в стиле сайта» и т. п.
 * Права проверяются теми же инструментами, что и при обычной работе.
 */
final class Catalog
{
    public const SCHEME = 'agentgate://';

    private Key $key;
    private Tools $tools;

    public function __construct(Key $key)
    {
        $this->key = $key;
        $this->tools = new Tools($key);
    }

    // ---------- ресурсы ----------

    public function resources(): array
    {
        $list = [
            ['uri' => self::SCHEME . 'site/access', 'name' => 'access', 'title' => 'Что разрешено этому ключу', 'description' => 'Права ключа, лимиты и их остаток — то же, что инструмент site_info.', 'mimeType' => 'application/json'],
            ['uri' => self::SCHEME . 'site/rules', 'name' => 'rules', 'title' => 'Правила и тон сайта', 'description' => 'Правила сайта, тон и стоп-фразы владельца.', 'mimeType' => 'text/markdown'],
        ];
        if ($this->tools->has('site_style')) {
            $list[] = ['uri' => self::SCHEME . 'site/style', 'name' => 'style', 'title' => 'Как писать на этом сайте', 'description' => 'Сводка по стилю: как оформлены опубликованные тексты, образцы, профиль вёрстки — то же, что инструмент site_style.', 'mimeType' => 'application/json'];
        }
        return $list;
    }

    public function templates(): array
    {
        if (!$this->tools->has('content_get')) {
            return [];
        }
        return [
            ['uriTemplate' => self::SCHEME . 'page/{element_id}', 'name' => 'page', 'title' => 'Страница сайта', 'description' => 'Все поля страницы в Markdown, где это возможно без потерь.', 'mimeType' => 'application/json'],
            ['uriTemplate' => self::SCHEME . 'block/{code}', 'name' => 'block', 'title' => 'Блок темы', 'description' => 'Образец разрешённого блока темы — то же, что block_get.', 'mimeType' => 'application/json'],
            ['uriTemplate' => self::SCHEME . 'style/{iblock_id}', 'name' => 'style_by_type', 'title' => 'Стиль типа контента', 'description' => 'Сводка по стилю одного типа контента.', 'mimeType' => 'application/json'],
        ];
    }

    /** @return array{uri:string, mimeType:string, text:string} */
    public function read(string $uri): array
    {
        if (strpos($uri, self::SCHEME) !== 0) {
            throw new ToolError('Нет такого ресурса: ' . $uri);
        }
        $path = substr($uri, strlen(self::SCHEME));
        $json = static fn(array $data): string => (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($path === 'site/access') {
            return ['uri' => $uri, 'mimeType' => 'application/json', 'text' => $json($this->tools->call('site_info', []))];
        }
        if ($path === 'site/rules') {
            $style = \Regiomedia\AgentGate\Content\Style::class;
            $text = "# Правила сайта " . Config::host() . "\n\n" . (Config::siteRules() !== '' ? Config::siteRules() : 'Владелец сайта правил не задал.')
                . "\n\n## Тон\n\n" . (Config::get('style_tone') !== '' ? Config::get('style_tone') : 'Владелец тон не описал: ориентируйтесь на образцовые страницы из site_style.')
                . "\n\n## Стоп-фразы\n\n" . implode("\n", array_map(static fn(string $p) => '- ' . $p, $style::stopPhrases()));
            return ['uri' => $uri, 'mimeType' => 'text/markdown', 'text' => $text];
        }
        if ($path === 'site/style') {
            return ['uri' => $uri, 'mimeType' => 'application/json', 'text' => $json($this->tools->call('site_style', []))];
        }
        if (preg_match('~^style/(\d+)$~', $path, $m)) {
            return ['uri' => $uri, 'mimeType' => 'application/json', 'text' => $json($this->tools->call('site_style', ['iblock_id' => (int) $m[1]]))];
        }
        if (preg_match('~^block/([a-z0-9-]+)$~', $path, $m)) {
            return ['uri' => $uri, 'mimeType' => 'application/json', 'text' => $json($this->tools->call('block_get', ['code' => $m[1]]))];
        }
        if (preg_match('~^page/(\d+)$~', $path, $m)) {
            return ['uri' => $uri, 'mimeType' => 'application/json', 'text' => $json($this->tools->call('content_get', ['element_id' => (int) $m[1], 'format' => 'markdown']))];
        }
        throw new ToolError('Нет такого ресурса: ' . $uri);
    }

    // ---------- шаблоны запросов ----------

    public function prompts(): array
    {
        $all = [
            'write_article' => [
                'title' => 'Статья в стиле сайта',
                'description' => 'Новая страница черновиком: по образцам сайта, его тону и оформлению.',
                'arguments' => [
                    ['name' => 'iblock_id', 'description' => 'Номер типа контента (из site_info), например блог или новости.', 'required' => true],
                    ['name' => 'topic', 'description' => 'О чём статья.', 'required' => true],
                    ['name' => 'notes', 'description' => 'Что обязательно сказать, источники, ограничения.', 'required' => false],
                ],
                'needs' => 'content_create_draft',
            ],
            'section_seo' => [
                'title' => 'SEO раздела',
                'description' => 'Title, description и H1 раздела по тому, что на нём есть и что ищут.',
                'arguments' => [['name' => 'section_id', 'description' => 'Номер раздела.', 'required' => true]],
                'needs' => 'section_update',
            ],
            'yandex_review' => [
                'title' => 'Разбор подсказок Яндекса',
                'description' => 'Что поправить на сайте по данным Вебмастера и Метрики, по порядку пользы.',
                'arguments' => [],
                'needs' => 'yandex_hints',
            ],
            'sales_review' => [
                'title' => 'Разбор продаж за месяц',
                'description' => 'Как шли продажи, что растёт и падает, где теряются деньги — с выводами и шагами.',
                'arguments' => [['name' => 'month', 'description' => 'Месяц ГГГГ-ММ; по умолчанию — прошлый.', 'required' => false]],
                'needs' => 'sales_summary',
            ],
            'stock_check' => [
                'title' => 'Что заканчивается и что лежит',
                'description' => 'Ходовые товары, которых нет в наличии, и товары, которые лежат без продаж.',
                'arguments' => [],
                'needs' => 'sales_products',
            ],
            'promo_review' => [
                'title' => 'Разбор скидок и бонусов',
                'description' => 'Какие правила корзины и бонусы работают, какие забыты или мешают друг другу — с предложениями, что поправить.',
                'arguments' => [],
                'needs' => 'promo_audit',
            ],
            'cards_audit' => [
                'title' => 'Карточки с пробелами',
                'description' => 'Товары без цены, картинки, описания, раздела — по приоритету продаж.',
                'arguments' => [],
                'needs' => 'catalog_audit',
            ],
            'page_audit' => [
                'title' => 'Аудит страницы',
                'description' => 'Что не так со страницей: поля поиска, текст, оформление относительно остального сайта.',
                'arguments' => [['name' => 'url', 'description' => 'Адрес страницы этого сайта, например /blog/statya/.', 'required' => true]],
                'needs' => 'page_inspect',
            ],
        ];
        $list = [];
        foreach ($all as $name => $prompt) {
            if ($this->tools->has($prompt['needs'])) {
                $list[$name] = ['name' => $name, 'title' => $prompt['title'], 'description' => $prompt['description'], 'arguments' => $prompt['arguments']];
            }
        }
        return $list;
    }

    /** @return array{description:string, messages:array} */
    public function prompt(string $name, array $arguments): array
    {
        $prompts = $this->prompts();
        if (!isset($prompts[$name])) {
            throw new ToolError('Нет такого шаблона запроса или он не разрешён ключу: ' . $name);
        }
        foreach ($prompts[$name]['arguments'] as $argument) {
            if ($argument['required'] && trim((string) ($arguments[$argument['name']] ?? '')) === '') {
                throw new ToolError('Не хватает аргумента ' . $argument['name'] . ': ' . $argument['description']);
            }
        }
        $arg = static fn(string $key): string => trim((string) ($arguments[$key] ?? ''));
        switch ($name) {
            case 'write_article':
                $text = 'Напиши новую страницу для типа контента № ' . (int) $arg('iblock_id') . ' на тему: «' . $arg('topic') . '».'
                    . ($arg('notes') !== '' ? "\nОбязательно учти: " . $arg('notes') : '')
                    . "\n\nКак работать:\n"
                    . "1. Вызови site_style с iblock_id " . (int) $arg('iblock_id') . ": там тон и правила владельца, стоп-фразы, как оформлены тексты и образцовые страницы.\n"
                    . "2. Открой одну-две образцовые страницы через content_get с format: \"markdown\" и держись их строения, длины и тона.\n"
                    . "3. Пиши в Markdown, без h1 в тексте (он у страницы уже есть), без своих классов и стилей. Каждое предложение должно сообщать что-то по делу — без вводных «для объёма» и без стоп-фраз.\n"
                    . "4. Заполни название, текст и, если разрешено, анонс и поля поиска. Проверь через content_check с format: \"markdown\" и исправь всё, о чём он предупредил.\n"
                    . "5. Создай черновик через content_create_draft. Опубликует человек.\n"
                    . "6. В конце коротко скажи, что получилось, и дай номер черновика.";
                break;
            case 'section_seo':
                $text = 'Подбери поля поиска для раздела № ' . (int) $arg('section_id') . ".\n\n"
                    . "1. Прочитай раздел через section_get и посмотри, что страница отдаёт сейчас, через page_inspect по его адресу.\n"
                    . "2. Посмотри, что лежит в разделе (content_list с section_id), — поля должны описывать именно это.\n"
                    . ($this->tools->has('yandex_queries') ? "3. Найди запросы из Яндекса про этот раздел: yandex_queries с contains — словами из названия.\n" : "3. Данных Яндекса у этого ключа нет: опирайся на содержимое раздела.\n")
                    . "4. Предложи SEO_TITLE (до 60–70 знаков), SEO_DESCRIPTION (120–180 знаков) и SEO_H1 в тоне сайта (site_style) и проверь через section_check.\n"
                    . "5. Покажи предложение человеку и записывай через section_update только после его согласия.";
                break;
            case 'yandex_review':
                $text = "Разбери, что поправить на сайте по данным Яндекса.\n\n"
                    . "1. Вызови yandex_hints. Отдели то, что правится контентом, от задач владельца сайта (сервер, robots.txt, шаблон).\n"
                    . "2. По каждой подсказке-правке найди страницу и проверь её через page_inspect.\n"
                    . "3. Расставь по пользе: сначала то, что затрагивает больше показов и визитов.\n"
                    . "4. Дай список: что поправить, на какой странице, почему, и что передать владельцу. Ничего не записывай без согласия человека.";
                break;
            case 'sales_review':
                $month = preg_match('/^\d{4}-\d{2}$/', $arg('month')) ? $arg('month') : date('Y-m', strtotime('first day of last month'));
                $from = $month . '-01';
                $to = date('Y-m-t', strtotime($from));
                $text = "Разбери продажи магазина за {$month} ({$from} — {$to}).\n\n"
                    . "1. sales_summary за этот месяц с шагом week, и за предыдущий месяц — для сравнения.\n"
                    . "2. sales_products: top за месяц и falling — что просело относительно прошлого месяца.\n"
                    . "3. sales_funnel: сколько заказов отменено и на какую сумму брошены корзины, какие товары бросают.\n"
                    . "4. sales_customers: доля вернувшихся покупателей.\n"
                    . ($this->tools->has('sales_margin') ? "5. sales_margin: где прибыль, а где оборот без прибыли.\n" : '')
                    . "\nДай короткий отчёт: главные цифры и их изменение, три-пять наблюдений с объяснением и что сделать на следующей неделе. Цифры — только из ответов инструментов, без догадок.";
                break;
            case 'stock_check':
                $text = "Проверь, что заканчивается и что лежит без движения.\n\n"
                    . "1. sales_products с mode out_of_stock за 30 дней — продавалось, а сейчас нет в наличии: это упущенные продажи.\n"
                    . "2. sales_products с mode top — у самых продаваемых проверь остаток через catalog_product; мало — предупреди.\n"
                    . "3. sales_products с mode dead за 90 дней — есть остаток, но не продаётся.\n"
                    . "\nДай три списка: срочно заказать, следить, разобраться почему не продаётся (цена, карточка, видимость).";
                break;
            case 'cards_audit':
                $text = "Найди карточки товаров с пробелами и расставь их по важности.\n\n"
                    . "1. catalog_audit — сколько и каких пробелов.\n"
                    . ($this->tools->has('sales_products') ? "2. sales_products с mode top за 90 дней — пробелы у продающихся товаров важнее.\n" : '')
                    . "\nДай список: что поправить в первую очередь. Описания и картинки можно править через content_check и content_update, если ключу разрешено; цены и остатки — только человек в админке.";
                break;
            case 'promo_review':
                $text = "Разбери скидки и бонусную программу магазина.\n\n"
                    . "1. promo_audit за 90 дней: что включено зря, что не срабатывает, что складывается, какие правила срабатывают чаще всего.\n"
                    . "2. По каждому подозрительному правилу — promo_rule_get: условия словами и сколько заказов с ним прошло.\n"
                    . ($this->tools->has('bonus_rules') ? "3. bonus_rules и bonus_summary за 90 дней: за что начисляются бонусы, сколько можно ими оплатить, сколько на руках и сколько сгорает.\n" : '')
                    . ($this->tools->has('sales_summary') ? "4. sales_summary за тот же период — чтобы сравнить заказы со скидкой со всеми заказами.\n" : '')
                    . "\nДай короткий отчёт: что работает, что сломано или забыто, что противоречит друг другу, и список правок для человека в админке. Сам ничего не меняй — менять правила агент не может. Цифры — только из ответов инструментов.";
                break;
            default: // page_audit
                $text = 'Проведи аудит страницы ' . $arg('url') . " этого сайта.\n\n"
                    . "1. page_inspect по адресу: код ответа, title, description, H1, canonical, robots.\n"
                    . "2. Найди её в контенте (content_list с query по названию) и открой через content_get с format: \"markdown\".\n"
                    . "3. Сравни с тем, как написаны тексты сайта (site_style): длина, заголовки, оформление, тон, стоп-фразы.\n"
                    . "4. Дай список проблем по важности и для каждой — как исправить. Ничего не записывай без согласия человека.";
        }
        return [
            'description' => $prompts[$name]['description'],
            'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]],
        ];
    }
}
