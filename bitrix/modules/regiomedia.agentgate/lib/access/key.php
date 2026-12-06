<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Access;

/**
 * Ключ агента и то, что ему разрешено.
 *
 * Уровни доступа к типу контента идут по нарастающей: чтение, черновики,
 * правка, публикация. Удаления нет ни на одном уровне.
 */
final class Key
{
    public const NONE = 'none';
    public const READ = 'read';       // смотреть
    public const DRAFT = 'draft';     // создавать новое неактивным и править свои черновики
    public const EDIT = 'edit';       // править существующее
    public const PUBLISH = 'publish'; // включать и выключать показ на сайте

    public const LEVELS = [self::NONE => 0, self::READ => 1, self::DRAFT => 2, self::EDIT => 3, self::PUBLISH => 4];

    /** Разделы: смотреть, править поля, менять строение — создавать, переносить, менять адрес. */
    public const STRUCTURE = 'structure';
    public const SECTION_LEVELS = [self::NONE => 0, self::READ => 1, self::EDIT => 2, self::STRUCTURE => 3];

    public int $id;
    public string $name;
    private array $rules;

    public function __construct(int $id, string $name, array $rules)
    {
        $this->id = $id;
        $this->name = $name;
        $profileId = (int) ($rules['profile'] ?? 0);
        if ($profileId > 0) {
            // права из профиля; свои у ключа — только адреса и вход по ключу в адресе
            $profile = \Regiomedia\AgentGate\Config::profiles()[$profileId] ?? null;
            $own = ['ips' => $rules['ips'] ?? [], 'url_key' => $rules['url_key'] ?? false];
            $rules = ($profile !== null ? (array) $profile['rules'] : ['iblocks' => []]) + [];
            $rules = $own + $rules;
            $rules['profile'] = $profileId;
            $this->profileMissing = $profile === null;
        }
        $this->rules = self::normalize($rules);
    }

    /** Профиль, из которого ключ берёт права; 0 — права свои. */
    public function profileId(): int
    {
        return $this->rules['profile'];
    }

    /** Профиль ключа удалён: прав у ключа нет, пока владелец не выберет другой. */
    public bool $profileMissing = false;

    public function level(int $iblockId): string
    {
        // права на инфоблок другого сайта установки не действуют
        if (!isset(\Regiomedia\AgentGate\Content\Schema::iblocks()[$iblockId])) {
            return self::NONE;
        }
        return $this->rules['iblocks'][$iblockId]['level'] ?? self::NONE;
    }

    public function can(int $iblockId, string $level): bool
    {
        return self::LEVELS[$this->level($iblockId)] >= self::LEVELS[$level];
    }

    /** Типы контента, доступные хотя бы на заданном уровне. @return int[] */
    public function iblockIds(string $level = self::READ): array
    {
        $ids = [];
        foreach (array_keys($this->rules['iblocks']) as $iblockId) {
            if ($this->can((int) $iblockId, $level)) {
                $ids[] = (int) $iblockId;
            }
        }
        return $ids;
    }

    /** Поля, которые ключу разрешено менять в этом типе контента. @return string[] */
    public function writableFields(int $iblockId): array
    {
        return $this->rules['iblocks'][$iblockId]['write'] ?? [];
    }

    public function writesPerDay(): int
    {
        return $this->rules['limits']['writes_per_day'];
    }

    public function requestsPerMinute(): int
    {
        return $this->rules['limits']['requests_per_minute'];
    }

    /** Доступ к разделам типа контента: none, read, edit или structure. */
    public function sections(int $iblockId): string
    {
        if ($this->level($iblockId) === self::NONE) {
            return self::NONE;
        }
        return $this->rules['iblocks'][$iblockId]['sections'] ?? self::NONE;
    }

    /** Типы контента, разделы которых ключу доступны. @return int[] */
    public function sectionIblocks(string $level = self::READ): array
    {
        $ids = [];
        foreach (array_keys($this->rules['iblocks']) as $iblockId) {
            if (self::SECTION_LEVELS[$this->sections((int) $iblockId)] >= self::SECTION_LEVELS[$level]) {
                $ids[] = (int) $iblockId;
            }
        }
        return $ids;
    }

    /** Можно ли ключу менять поля поиска страниц по адресу. */
    public function seoUrls(): bool
    {
        return $this->rules['seo_urls'];
    }

    /** Можно ли ключу ставить и снимать переадресации 301 с адреса на адрес. */
    public function redirects(): bool
    {
        return $this->rules['redirects'];
    }

    /** Начала адресов, для которых разрешено менять поля поиска; пусто — для любых. @return string[] */
    public function seoPrefixes(): array
    {
        return $this->rules['seo_prefixes'];
    }

    /** Сколько изменений ключ может прислать одним пакетом; 0 — массовая правка запрещена. */
    public function batchMax(): int
    {
        return $this->rules['batch_max'];
    }

    /** Можно ли ключу загружать картинки. */
    public function media(): bool
    {
        return $this->rules['media'];
    }

    /** Читать данные Вебмастера и Метрики: запросы, проблемы сайта, поведение на страницах. */
    public function yandex(): bool
    {
        return $this->rules['yandex'];
    }

    /** Каталог: цены, остатки, предложения, аудит карточек — по типам контента, доступным на чтение. */
    public function catalog(): bool
    {
        return $this->rules['catalog'];
    }

    /** Продажи: аналитика по заказам без персональных данных. */
    public function sales(): bool
    {
        return $this->rules['sales'];
    }

    /** Правила корзины и бонусные программы: только чтение, без покупателей. */
    public function promo(): bool
    {
        return $this->rules['promo'];
    }

    /** Включаемые области: none — нет, read — смотреть, edit — править текст. */
    public function includes(): string
    {
        return $this->rules['includes'];
    }

    /** Страницы-файлы (папки — в настройках модуля): none, read, edit. */
    public function pages(): string
    {
        return $this->rules['pages'];
    }

    /** Почтовые шаблоны: none, read, edit. */
    public function mail(): string
    {
        return $this->rules['mail'];
    }

    /** Служебные сведения: обмен с 1С, журнал событий, агенты, доставки и оплаты, robots, поиск по сайту, веб-формы (только числа). */
    public function diagnostics(): bool
    {
        return $this->rules['diagnostics'];
    }

    /** Сбрасывать кэш страницы по адресу и кэш инфоблока. */
    public function cache(): bool
    {
        return $this->rules['cache'];
    }

    /** Тексты веб-форм (название, кнопка, вопросы, варианты): none, read, edit. Заявки — никогда. */
    public function forms(): string
    {
        return $this->rules['forms'];
    }

    /** Ставить пересборку карты сайта модуля SEO. */
    public function sitemap(): bool
    {
        return $this->rules['sitemap'];
    }

    /** Типы цен, которые ключу разрешено менять; пусто — цены не меняет. */
    public function priceTypes(): array
    {
        return $this->rules['catalog'] ? $this->rules['prices']['types'] : [];
    }

    /** Наибольшее изменение цены за одну правку, процентов. */
    public function priceMaxChange(): int
    {
        return $this->rules['prices']['max_change'];
    }

    /** Менять правила корзины: включать, выключать, сроки, размер скидки — в пределах потолка. */
    public function promoWrite(): bool
    {
        return $this->rules['promo'] && $this->rules['promo_write']['on'];
    }

    /** Наибольшая скидка в процентах, которую ключ может задать правилу. */
    public function promoMaxPercent(): int
    {
        return $this->rules['promo_write']['max_percent'];
    }

    /** Закупочные цены и маржа: коммерческая тайна, отдельное право. */
    public function margin(): bool
    {
        return $this->rules['margin'];
    }

    /** Отправлять страницы на переобход в Вебмастере: тратит суточную квоту сайта. */
    public function recrawl(): bool
    {
        return $this->rules['recrawl'];
    }

    /** Адреса, с которых ключ принимается; пусто — с любых. @return string[] */
    public function ips(): array
    {
        return $this->rules['ips'];
    }

    /**
     * Что можно вставлять в текст страницы кодом.
     *
     * @return array{embeds:bool, embed_hosts:string[], scripts:bool, script_hosts:string[], inline_js:bool, forms:bool, legacy_all:bool}
     */
    public function codeRights(): array
    {
        return $this->rules['code'];
    }

    /**
     * Принимать ли ключ из адреса запроса (?key=…). Нужно программам, которые
     * подключают сервер только по адресу и не умеют заголовки. Ключ в адресе
     * попадает в журналы веб-сервера, поэтому по умолчанию выключено.
     */
    public function urlKey(): bool
    {
        return $this->rules['url_key'];
    }

    public function rules(): array
    {
        return $this->rules;
    }

    /** Сайты, с которых по умолчанию можно встраивать видео, карты и музыку. */
    public const EMBED_HOSTS = ['youtube.com', 'youtube-nocookie.com', 'rutube.ru', 'vk.com', 'vkvideo.ru', 'vk.ru', 'dzen.ru', 'yandex.ru', 'music.yandex.ru'];

    /**
     * Права на код в тексте. Прежняя единая галочка raw_html — это «можно всё
     * с любых адресов»; так ключи прежних версий работают как раньше.
     */
    private static function normalizeCode(array $rules): array
    {
        if (!isset($rules['code']) && !empty($rules['raw_html'])) {
            return ['embeds' => true, 'embed_hosts' => ['*'], 'scripts' => true, 'script_hosts' => ['*'], 'inline_js' => true, 'forms' => true, 'legacy_all' => true];
        }
        $code = (array) ($rules['code'] ?? []);
        $hosts = static function ($list, array $default): array {
            if ($list === null) {
                return $default;
            }
            $clean = [];
            foreach ((array) $list as $host) {
                $host = mb_strtolower(trim((string) $host));
                $host = (string) preg_replace('~^(https?:)?//~', '', $host);
                $host = (string) preg_replace('~[/:].*$~', '', $host);
                if ($host === '*' || preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host)) {
                    $clean[] = $host;
                }
            }
            return array_values(array_unique($clean));
        };
        return [
            'embeds' => !empty($code['embeds']),
            'embed_hosts' => $hosts($code['embed_hosts'] ?? null, self::EMBED_HOSTS),
            'scripts' => !empty($code['scripts']),
            'script_hosts' => $hosts($code['script_hosts'] ?? null, []),
            'inline_js' => !empty($code['inline_js']),
            'forms' => !empty($code['forms']),
            'legacy_all' => !empty($code['legacy_all']),
        ];
    }

    /** Приводит правила к полному виду: всё, что не указано, запрещено. */
    public static function normalize(array $rules): array
    {
        $iblocks = [];
        foreach ((array) ($rules['iblocks'] ?? []) as $iblockId => $rule) {
            $iblockId = (int) $iblockId;
            $level = (string) ($rule['level'] ?? self::NONE);
            if ($iblockId <= 0 || !isset(self::LEVELS[$level]) || $level === self::NONE) {
                continue;
            }
            $write = [];
            foreach ((array) ($rule['write'] ?? []) as $code) {
                if (is_string($code) && preg_match('/^[A-Z0-9_]{1,80}$/', $code)) {
                    $write[] = $code;
                }
            }
            $sections = (string) ($rule['sections'] ?? self::NONE);
            $iblocks[$iblockId] = [
                'level' => $level,
                'write' => array_values(array_unique($write)),
                'sections' => in_array($sections, [self::READ, self::EDIT, self::STRUCTURE], true) ? $sections : self::NONE,
            ];
        }

        $ips = [];
        foreach ((array) ($rules['ips'] ?? []) as $ip) {
            $ip = trim((string) $ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                $ips[] = $ip;
            }
        }

        return [
            'iblocks' => $iblocks,
            'limits' => [
                'writes_per_day' => max(0, min(100000, (int) ($rules['limits']['writes_per_day'] ?? 200))),
                'requests_per_minute' => max(1, min(6000, (int) ($rules['limits']['requests_per_minute'] ?? 60))),
            ],
            'ips' => array_values(array_unique($ips)),
            'code' => self::normalizeCode($rules),
            'profile' => max(0, (int) ($rules['profile'] ?? 0)),
            'url_key' => !empty($rules['url_key']),
            'seo_urls' => !empty($rules['seo_urls']),
            'seo_prefixes' => array_values(array_filter(array_map(
                static fn($prefix) => is_string($prefix) && $prefix !== '' && $prefix[0] === '/' ? mb_substr($prefix, 0, 200) : '',
                (array) ($rules['seo_prefixes'] ?? [])
            ), 'strlen')),
            'media' => !empty($rules['media']),
            'redirects' => !empty($rules['redirects']),
            'batch_max' => max(0, min(500, (int) ($rules['batch_max'] ?? 0))),
            'yandex' => !empty($rules['yandex']),
            // переобход без чтения данных Яндекса не даём: агенту нужно видеть квоту и итог
            'recrawl' => !empty($rules['recrawl']) && !empty($rules['yandex']),
            'catalog' => !empty($rules['catalog']),
            'sales' => !empty($rules['sales']),
            'promo' => !empty($rules['promo']),
            'promo_write' => [
                'on' => !empty($rules['promo']) && !empty(((array) ($rules['promo_write'] ?? []))['on']),
                'max_percent' => max(1, min(100, (int) (((array) ($rules['promo_write'] ?? []))['max_percent'] ?? 30))),
            ],
            'includes' => in_array($rules['includes'] ?? '', [self::READ, self::EDIT], true) ? $rules['includes'] : self::NONE,
            'pages' => in_array($rules['pages'] ?? '', [self::READ, self::EDIT], true) ? $rules['pages'] : self::NONE,
            'mail' => in_array($rules['mail'] ?? '', [self::READ, self::EDIT], true) ? $rules['mail'] : self::NONE,
            'diagnostics' => !empty($rules['diagnostics']),
            'cache' => !empty($rules['cache']),
            'forms' => in_array($rules['forms'] ?? '', [self::READ, self::EDIT], true) ? $rules['forms'] : self::NONE,
            'sitemap' => !empty($rules['sitemap']),
            'prices' => [
                'types' => !empty($rules['catalog']) ? array_values(array_unique(array_filter(array_map('intval', (array) (((array) ($rules['prices'] ?? []))['types'] ?? []))))) : [],
                'max_change' => max(1, min(100, (int) (((array) ($rules['prices'] ?? []))['max_change'] ?? 20))),
            ],
            // маржа без каталога или продаж смысла не имеет
            'margin' => !empty($rules['margin']) && (!empty($rules['catalog']) || !empty($rules['sales'])),
        ];
    }
}
