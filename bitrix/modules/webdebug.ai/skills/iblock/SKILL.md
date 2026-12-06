---
name: iblock
title: Инфоблоки в коде
description: Работа с инфоблоками Битрикса в коде: ORM и классическое API, фильтрация и сортировка, свойства, разделы, элементы, пользовательские поля, SEO и производительность.
group: Инфоблоки
---

# Инфоблоки в коде

Инфоблок — это структурированные динамические данные: новости, статьи,
справочники, каталоги. В коде с ним работают через два слоя API, и их нельзя
смешивать без понимания границ.

## Два слоя API

- **D7 ORM** — повседневное чтение и изменение элементов и разделов. Типы,
  поля, связи, объекты, коллекции, `getList()`/`query()`.
- **Классическое API** — инфраструктура: создание типов, инфоблоков, свойств,
  управление правами, поисковый индекс, ресайз изображений, копирование
  структуры.

ORM не заменяет классическое API. Создание структуры, права, поиск и
изображения остаются за `CIBlock*`.

Для работы подключите модуль:

```php
\Bitrix\Main\Loader::includeModule('iblock');
```

Если модуль ссылается на сгенерированные классы инфоблока, зависимость
оформляется в `include.php` модуля:

```php
return \Bitrix\Main\Loader::includeModule('iblock');
```

## Модель данных

- **Тип инфоблока** — группа инфоблоков, например `news` или `catalog`.
- **Инфоблок** — набор однотипных элементов, привязанный к сайтам.
- **Раздел** — иерархическая группа элементов.
- **Элемент** — запись: новость, товар, статья.
- **Свойство** — дополнительное поле элемента или раздела.

У объектов должны быть заполнены символьные коды:

- `CODE` инфоблока, свойств, разделов и элементов — для кода и ссылок;
- `API_CODE` инфоблока — для генерации ORM-классов.

`API_CODE` задаёт имя класса. Например, `API_CODE = News` даёт
`\Bitrix\Iblock\Elements\ElementNewsTable`. Класс создаётся при первом
обращении или после компиляции сущности.

Версия хранения свойств задаётся в `VERSION` инфоблока:

- `1` — значения в общей таблице;
- `2` — отдельные таблицы инфоблока, быстрее при большом количестве элементов.

Для `VERSION = 2` методы `PropertyTable::add/update/delete` не работают:
свойствами управляйте классическим API или административным разделом.

## Генерируемые ORM-классы

Для инфоблока с `API_CODE` доступны:

- `Element{ApiCode}Table` — таблица элементов;
- `EO_Element{ApiCode}` — объект элемента;
- `EO_Element{ApiCode}_Collection` — коллекция.

Для разделов класс зависит от `ID` инфоблока и создаётся через
`Bitrix\Iblock\Model\Section::compileEntityByIblock()`:

```php
$sectionClass = \Bitrix\Iblock\Model\Section::compileEntityByIblock('News');
```

Элементы компилируют через `IblockTable`:

```php
$entity = \Bitrix\Iblock\IblockTable::compileEntity('News');
$elementClass = $entity->getDataClass();
```

Не используйте `ElementTable` и `SectionTable` для работы со свойствами и UF:
это общие классы только с базовыми полями. Не переопределяйте `getMap()` в
наследнике сгенерированного класса: карта уже скомпилирована. Для вычисляемых
полей используйте `runtime`-поля.

## Свойства в ORM

Свойство с заполненным `CODE` становится полем элемента. В карту попадают
только свойства с кодом.

- Одиночное свойство — ссылка `PropertyReference`.
- Множественное — `PropertyOneToMany`.
- Значение — объект; значение получают через `getValue()`.
- Для списка `getValue()` возвращает `ID` варианта, а `getItem()->getValue()` —
  текст. `getItem()` работает, только если в `select` указано `ITEM`.
- Для файла `getValue()` — `ID` файла, `getDescription()` — описание.
- Для множественного свойства используйте `getAll()`.

```php
$element = $elementClass::query()
    ->setSelect(['ID', 'NAME', 'AUTHOR', 'SOURCE.ITEM', 'TAGS'])
    ->where('=CODE', 'news-1')
    ->setLimit(1)
    ->fetchObject()
;

if ($element) {
    $author = (string)$element->get('AUTHOR')?->getValue();
    $source = $element->get('SOURCE')?->getItem()?->getValue();

    foreach ($element->get('TAGS')->getAll() as $tag) {
        $tagValue = (string)$tag->getValue();
    }
}
```

Свойство не появится, если его нет в `select`. В `query()->where('CODE',
$value)` оператор по умолчанию `=`, а в массиве `filter` метода `getList()`
строковое поле без префикса даёт `LIKE`; для точного совпадения указывайте
`'=CODE'`. Фильтр по свойству-списку — `SOURCE.VALUE` или `SOURCE.ITEM`;
по дате — `EVENT_DATE.VALUE`.

### Нормализация значений свойств

Значения из инфоблока не всегда имеют одну форму. В шаблоне или `result_modifier.php`
приводите их к предсказуемому виду:

- HTML-свойство может быть строкой или массивом `['TEXT' => ...]`;
- поле с `~` содержит исходный HTML, без `~` — уже обработанное значение;
- множественное файловое свойство возвращает массив ID или массивов файлов;
- описание значения (`DESCRIPTION`) может хранить версию, дату или подпись.

```php
$html = $value;

if (is_array($html)) {
    $html = (string)($html['TEXT'] ?? '');
}
```

Для файлов получайте локальные пути через `CFile::GetFileArray()` и выводите
`/upload/...`, а не внешний URL. Если новое множественное свойство пустое,
допустим fallback на старое строковое свойство с URL.

HTML из свойства очищайте `CBXSanitizer` с минимальным набором тегов. Если
разметка историческая и содержит незакрытые теги, нормализуйте её до вывода,
а не храните «как получилось».

## Элементы через ORM

Создание:

```php
$element = $elementClass::createObject()
    ->setName('Новость')
    ->setCode('news-1')
    ->setActive(true)
    ->set('AUTHOR', 'Иван')
    ->addTo('TAGS', 'безопасность')
;

$result = $element->save();

if (!$result->isSuccess()) {
    // обработать ошибки
}
```

Правила:

- строки и числа — через `set()`;
- список — `ID` варианта, а не текст;
- множественные — `addTo()`; заменить все — `removeAll()` + `addTo()`;
- файлы — `\Bitrix\Iblock\ORM\PropertyValue($fileId, $description)` и
  `CFile::SaveFile()`;
- HTML — строку с разметкой, при пользовательском вводе очищать;
- справочник Highload — `UF_XML_ID`, а не `ID`;
- привязка к элементу — `ID` элемента; для множественной — `addTo()`.

Чтение, обновление:

```php
$element = $elementClass::query()
    ->where('=CODE', 'news-1')
    ->setLimit(1)
    ->fetchObject()
;

if ($element) {
    $element->setName('Новое название');
    $element->set('SEATS', 30);
    $element->save();
}
```

Статический `update($id, [...])` меняет только базовые поля. Свойства — только
через объект и `save()`.

Удаление:

```php
$element->delete();
\CIBlockElement::UpdateSearch($element->getId());
```

ORM удаляет свойства и сбрасывает тегированный кеш, но не обновляет
полнотекстовый поиск. Без `UpdateSearch()` элемент останется в поиске.

## Разделы через ORM

```php
$section = $sectionClass::createObject()
    ->setIblockId($iblockId)
    ->setName('Новости')
    ->setCode('news')
    ->setActive(true)
    ->save()
;
```

Для вложенного раздела — `setIblockSectionId($parentId)`. Для чтения родителя
добавьте `PARENT_SECTION` в `select`; без этого `getParentSection()` вернёт
`null`.

Пользовательские поля раздела (`UF_*`) читаются и записываются через объект:

```php
$section = $sectionClass::query()
    ->setSelect(['ID', 'NAME', 'UF_*'])
    ->where('=CODE', 'news')
    ->fetchObject()
;

$manager = $section?->get('UF_MANAGER');
```

`UF_*` — пользовательские поля, а не свойства инфоблока. Для элементов
используются свойства, для разделов — UF-поля.

Удаление раздела:

- `\CIBlockSection::Delete($id)` удаляет раздел, подразделы, элементы и
  обновляет индексы;
- `$section->delete()` удаляет только раздел, оставляя дочерние данные без
  привязки к дереву и в поиске.

## Фильтрация и сортировка

Фильтры двух слоёв API несовместимы. В `CIBlockElement::GetList()` это
ассоциативный массив с префиксами операторов, в ORM — `where()` или массив
`filter`. Не переносите ключи одного формата в другой.

### D7 ORM (`query()` и `getList()`)

`getList()` принимает параметры одним массивом, `query()` строит цепочку:

```php
$elements = $elementClass::getList([
    'select' => ['ID', 'NAME', 'SEATS'],
    'filter' => ['=ACTIVE' => 'Y', '>=SEATS.VALUE' => 1],
    'order' => ['SORT' => 'ASC'],
    'limit' => 10,
])->fetchCollection();

$query = $elementClass::query()
    ->setSelect(['ID', 'NAME'])
    ->where('ACTIVE', true)
    ->setOrder(['DATE_CREATE' => 'DESC'])
    ->setLimit(10)
;
```

- В `query()->where('CODE', $value)` оператор по умолчанию `=`.
- В массиве `filter` строковое поле без префикса даёт `LIKE`. Для точного
  совпадения указывайте `'=CODE'`.
- Префиксы массива: `=`, `!`, `<`, `<=`, `>`, `>=`, `><` (диапазон), `%`,
  `!%`, `?`, `!?`.
- В `query()` оператор передаётся отдельным аргументом либо через `whereIn()`,
  `whereBetween()`, `whereLike()`, `whereNull()`, `whereNotNull()`,
  `whereColumn()`, `whereNotIn()`.

```php
$elements = $elementClass::query()
    ->setSelect(['ID', 'NAME'])
    ->where('ACTIVE', true)
    ->whereIn('IBLOCK_SECTION_ID', $sectionIds)
    ->where('SORT', '<=', 500)
    ->whereLike('NAME', 'Новости%')
    ->fetchCollection()
;
```

Логика `OR` задаётся вложенным фильтром:

```php
use Bitrix\Main\ORM\Query\Query;

$elements = $elementClass::query()
    ->where('ACTIVE', true)
    ->where(Query::filter()
        ->logic('or')
        ->where('=CODE', 'news')
        ->whereLike('NAME', 'Новости%')
    )
    ->fetchCollection()
;
```

#### Свойства

Свойство участвует в фильтре через `.VALUE`. Для списка `.VALUE` — `ID`
варианта, а текст доступен через связь `.ITEM`, например `.ITEM.VALUE`.
Условие по самому свойству без `.VALUE` не сработает.

```php
$events = $elementClass::query()
    ->setSelect(['ID', 'NAME', 'SEATS_LIMIT', 'FORMAT.ITEM'])
    ->where('ACTIVE', true)
    ->where('SEATS_LIMIT.VALUE', '>', 0)
    ->where('FORMAT.VALUE', $formatId)
    ->setOrder(['EVENT_DATE.VALUE' => 'ASC'])
    ->fetchCollection()
;
```

- Одиночное и множественное свойство фильтруются одинаково: по `.VALUE`.
- Дата и время хранятся строкой `Y-m-d H:i:s`; сравнивайте и сортируйте в этом
  же формате, а не в формате сайта.
- Несколько условий по одному множественному свойству применяются к одной
  строке значения. «Есть и `new`, и `sale`» так не выразить: соберите `ID`
  отдельными запросами или проверьте значения в PHP.
- Каждое свойство в `select` и `filter` добавляет `JOIN`. Несколько
  множественных свойств размножают строки — используйте `setDistinct()` или
  `fetchCollection()`, которая собирает объекты по первичному ключу.
- `setLimit()` ограничивает строки SQL-результата вместе со связанными
  значениями. Для множественных свойств сначала выбирайте элементы, затем
  значения отдельным запросом.

#### Активность, права и разделы

`where('ACTIVE', true)` проверяет только флаг. Даты активности, права и
документооборот ORM не учитывает. Если элемент должен быть скрыт по расписанию,
добавьте условия:

```php
use Bitrix\Main\ORM\Query\Query;

$now = new \Bitrix\Main\Type\DateTime();

$elements = $elementClass::query()
    ->where('ACTIVE', true)
    ->where(Query::filter()->logic('or')
        ->whereNull('ACTIVE_FROM')
        ->where('<=ACTIVE_FROM', $now)
    )
    ->where(Query::filter()->logic('or')
        ->whereNull('ACTIVE_TO')
        ->where('>=ACTIVE_TO', $now)
    )
    ->fetchCollection()
;
```

Раздел задаётся полем `IBLOCK_SECTION_ID`; для нескольких разделов —
`whereIn()`. Подразделы ORM сам не раскрывает: соберите `ID` дочерних разделов
через `SectionTable` и передайте в `whereIn()`.

#### Сортировка, страницы и количество

```php
$query = $elementClass::query()
    ->setSelect(['ID', 'NAME'])
    ->where('ACTIVE', true)
    ->setOrder(['SORT' => 'ASC', 'ID' => 'DESC'])
    ->setLimit(20)
    ->setOffset(40)
;

$items = $query->fetchCollection();
$total = $elementClass::getCount(['=ACTIVE' => 'Y']);
```

`setOrder()` принимает массив «поле => `ASC`/`DESC`», `addOrder()` добавляет
поле к текущей сортировке. Сортировка по свойству — `EVENT_DATE.VALUE`; по
индексу варианта списка — `FORMAT.ITEM.SORT`.

`getCount()` выполняет отдельный `COUNT`-запрос. `countTotal(true)` у `query()`
заставляет посчитать общее число записей и отдать его через `getCount()` у
результата; для страницы обычно достаточно статического `getCount()` с тем же
фильтром.

### Классическое API (`CIBlockElement::GetList()`)

Команда `iblock:element.list` принимает `filter` и `order` в формате
`CIBlockElement::GetList()`. `IBLOCK_ID` и `CHECK_PERMISSIONS = Y` команда
задаёт принудительно и удаляет эти ключи из пользовательского фильтра.

#### Синтаксис фильтра

Фильтр — ассоциативный массив «поле => значение». Несколько условий
объединяются по `AND`. Оператор ставится перед именем поля:

- `!ПОЛЕ` — не равно;
- `<ПОЛЕ`, `<=ПОЛЕ`, `>ПОЛЕ`, `>=ПОЛЕ` — сравнение;
- `><ПОЛЕ` — между двумя значениями;
- `%ПОЛЕ` — подстрока;
- `?ПОЛЕ` — поиск подстроки в свойстве;
- `!%ПОЛЕ` — не содержит подстроку.

Значения:

- скаляр — одно значение;
- массив — несколько значений, объединённых по `OR` внутри поля;
- `false` — пустое значение;
- `""` — не фильтровать по полю.

Для `OR` используется вложенный массив с `LOGIC => OR`; вложенность не
ограничена:

```json
{
  "IBLOCK_ID": 14,
  "ACTIVE": "Y",
  [
    {"LOGIC": "OR"},
    {"NAME": "%набор%"},
    {"PROPERTY_ARTICLE": "%набор%"}
  ]
}
```

#### Поля элемента

- `ID`, `ACTIVE`, `SORT`, `NAME`, `CODE`, `TAGS`, `XML_ID`, `EXTERNAL_ID`;
- `PREVIEW_TEXT`, `PREVIEW_PICTURE`, `DETAIL_TEXT`, `DETAIL_PICTURE`;
- `DATE_CREATE`, `TIMESTAMP_X`, `CREATED_BY`, `MODIFIED_BY`;
- `DATE_ACTIVE_FROM`, `DATE_ACTIVE_TO`, `ACTIVE_DATE`;
- `IBLOCK_ID`, `IBLOCK_CODE`, `IBLOCK_TYPE`, `IBLOCK_ACTIVE`,
  `IBLOCK_SITE_ID`;
- `WF_STATUS_ID`, `WF_STATUS`, `WF_COMMENTS`, `WF_NEW`.

`ACTIVE = Y` не учитывает даты активности: для элементов, активных по
расписанию, добавьте `ACTIVE_DATE => "Y"`. `ACTIVE => ""` отключает фильтр по
активности, `ACTIVE => "N"` оставляет только неактивные.

#### Свойства

- `PROPERTY_<CODE>` — значение свойства;
- `PROPERTY_<CODE>_VALUE` — текстовое значение списка;
- `PROPERTY_<CODE>_ENUM_ID` — `ID` варианта списка;
- `PROPERTY_<CODE>.<FIELD>` — поле связанного элемента;
- `PROPERTY_<CODE>.PROPERTY_<CODE2>` — свойство связанного элемента.

Для списка `PROPERTY_COLOR => 12` означает `ID` варианта, а
`PROPERTY_COLOR_VALUE => "Красный"` — текст. Для справочника `directory`
фильтр идёт по `UF_XML_ID`. Массив значений в одном ключе означает «любое из»;
чтобы потребовать несколько значений одновременно, используйте отдельные
вложенные условия с `LOGIC => AND`.

#### Разделы и даты

- `SECTION_ID` — раздел с учётом дополнительных привязок;
- `IBLOCK_SECTION_ID` — только основной раздел;
- `SECTION_CODE` — по символьному коду;
- `INCLUDE_SUBSECTIONS => "Y"` — включить подразделы;
- `SECTION_ACTIVE => "Y"`, `SECTION_GLOBAL_ACTIVE => "Y"` — активность
  раздела и его родителей;
- `DATE_ACTIVE_FROM`, `DATE_ACTIVE_TO`, `DATE_CREATE`, `TIMESTAMP_X`;
- `DATE_MODIFY_FROM`, `DATE_MODIFY_TO` — границы изменения.

`SECTION_ID => false` выбирает элементы без раздела. Пустая дата также
проверяется через `false`.

#### Поля каталога

В старом фильтре работают устаревшие ключи каталога:

- `CATALOG_AVAILABLE`, `CATALOG_QUANTITY`, `CATALOG_WEIGHT`;
- `CATALOG_PRICE_SCALE_<ID_ТИПА_ЦЕНЫ>`;
- `CATALOG_STORE_AMOUNT_<ID_СКЛАДА>`;
- `CATALOG_BUNDLE`, `CATALOG_TYPE`;
- `CATALOG_CATALOG_GROUP_ID_<N>`, `CATALOG_SHOP_QUANTITY_<N>`.

```json
{
  "ACTIVE": "Y",
  ">CATALOG_QUANTITY": 0,
  ">=CATALOG_PRICE_SCALE_1": 1000,
  "<=CATALOG_PRICE_SCALE_1": 5000
}
```

Ключи `CATALOG_***` нового формата здесь не используются.

#### Выборка, сортировка и страницы

`select` ограничивает набор полей; `ID` и `IBLOCK_ID` добавляются
автоматически. Свойства и цены выбираются как `PROPERTY_<CODE>`,
`PROPERTY_<CODE>_VALUE`, `PROPERTY_<CODE>.<FIELD>` и
`CATALOG_GROUP_<ID_ТИПА_ЦЕНЫ>`.

`order` — объект «поле => направление»: `ASC`, `DESC`, `nulls,asc`,
`asc,nulls`, `nulls,desc`, `desc,nulls`. Сортировать можно по полям элемента,
`PROPERTY_<CODE>`, `PROPERTYSORT_<CODE>`, полям связанных элементов, полям
каталога, `HAS_PREVIEW_PICTURE`, `HAS_DETAIL_PICTURE`, `RAND`. По умолчанию
используется `ID ASC`. Чтобы сохранить заданный порядок `ID`, передайте массив
`ID` и в `filter`, и в `order`.

`limit` преобразуется в `nTopCount`, `offset` — в `nOffset` (работает вместе с
`limit`). `total` считается отдельным запросом и может быть дорогим.

#### Ограничения

- Используется только `CIBlockElement::GetList()`; ORM-фильтры сюда не
  переносятся.
- Каждое свойство в фильтре — дополнительный `JOIN`; несколько свойств могут
  быть тяжёлыми.
- Для больших каталогов задавайте `limit` и `offset`.
- Свойства не возвращаются в `items` команды; используйте
  `iblock:element.get` или `iblock:element.property.list`.
- Множественные свойства в выборке могут давать дубли строк.

## Классическое API

### Тип инфоблока

Создание типа — только классическим API, иначе не будет названий на языках:

```php
$type = new \CIBlockType();
$typeId = $type->Add([
    'ID' => 'news',
    'SECTIONS' => 'Y',
    'LANG' => [
        'ru' => [
            'NAME' => 'Новости',
            'SECTION_NAME' => 'Раздел',
            'ELEMENT_NAME' => 'Новость',
        ],
    ],
]);
```

### Инфоблок

`CIBlock::Add()` создаёт полноценный инфоблок. Обязательны `IBLOCK_TYPE_ID`,
`NAME`, `LID` (сайты) и `API_CODE` для ORM. `GROUP_ID` задаёт простые права:
`CIBlockRights::PUBLIC_READ`, `CIBlockRights::EDIT_ACCESS`.

```php
$iblock = new \CIBlock();
$iblockId = $iblock->Add([
    'IBLOCK_TYPE_ID' => 'news',
    'NAME' => 'Новости',
    'CODE' => 'news',
    'API_CODE' => 'News',
    'ACTIVE' => 'Y',
    'LID' => ['s1'],
    'GROUP_ID' => [2 => \CIBlockRights::PUBLIC_READ],
]);
```

`IblockTable::add()` создаёт только базовую запись и не заменяет
`CIBlock::Add()`.

### Свойства

Создание и изменение — `CIBlockProperty::Add/Update/Delete`; для всех свойств
обязателен `CODE`, иначе ORM не увидит поле. Для `VERSION = 2` это
единственный корректный способ управления свойствами.

Базовые типы:

- `S` — строка;
- `N` — число;
- `L` — список;
- `F` — файл;
- `E` — привязка к элементу;
- `G` — привязка к разделу.

Пользовательский тип задаётся `USER_TYPE` (`DateTime`, `HTML`, `directory`,
`UserID` и т. д.). Для списка варианты добавляются через
`CIBlockPropertyEnum::Add()` с уникальным `XML_ID`.

### Разделы и элементы

Если нужны события, поисковый индекс, SEO и ресайз изображений, используйте
классические `CIBlockSection::Add/Update` и `CIBlockElement::Add/Update`.
ORM удобнее для повседневного чтения и точечных изменений, но не заменяет
эту полноту.

## Пользовательские поля разделов

Пользовательские поля (`UF_*`) — универсальный механизм, а не свойства
инфоблока. Для разделов инфоблока `ENTITY_ID` имеет вид
`IBLOCK_<ID>_SECTION`; код поля обязательно начинается с `UF_`.

Создание и изменение:

- описание — `\Bitrix\Main\UserFieldTable`;
- создание/обновление/удаление — `CUserTypeEntity`;
- варианты списка — `CUserFieldEnum::SetEnumValues()`;
- значения раздела — через объект раздела и `set('UF_*', ...)` или
  `CIBlockSection::Update()`.

`CUserTypeManager::Update()` записывает только значения UF и не вызывает
события раздела, не проверяет обязательность и не обновляет поиск. Если нужны
события и индекс, передавайте `UF_*` в `CIBlockSection::Update()`.

## Права, активность и поиск

ORM не проверяет права, даты активности и документооборот. `where('ACTIVE',
true)` проверяет только флаг. Если элемент скрыт по дате или правам, добавьте
условия по `ACTIVE_FROM`/`ACTIVE_TO` и проверку прав.

Для проверки прав используйте `CIBlockElementRights`, `CIBlockSectionRights`,
`CIBlockRights` или классические `CIBlock*` с `CHECK_PERMISSIONS`. Для
публичной выдачи компоненты уже учитывают права и даты.

ORM при сохранении обновляет тегированный кеш инфоблока и фасетный индекс, но
не делает:

- полнотекстовый поиск — вызывайте `CIBlockElement::UpdateSearch()`;
- SEO-шаблоны и символьные коды — задавайте сами или через
  `CIBlockElement::Add/Update`;
- ресайз изображений — `CFile::ResizeImage()`.

## SEO-свойства

SEO-поля (`ELEMENT_META_TITLE`, `SECTION_META_TITLE` и т. п.) не хранятся как
обычные свойства. Они вычисляются по шаблонам с наследованием
`инфоблок → раздел → элемент`.

Управление — `Bitrix\Iblock\InheritedProperty`:

```php
$templates = new InheritedProperty\ElementTemplates($iblockId, $elementId);
$templates->set(['ELEMENT_META_TITLE' => '{=this.NAME} — Новости']);

$values = new InheritedProperty\ElementValues($iblockId, $elementId);
$seo = $values->getValues();
```

После изменения шаблона вызывайте `clearValues()` у соответствующего
`IblockValues`/`SectionValues`/`ElementValues`. ORM `save()` не поддерживает
`IPROPERTY_TEMPLATES`; для шаблонов при создании используйте классический
`CIBlockElement::Add()`.

## Связи и модули

Связь сущности модуля с элементом инфоблока оформляется через ORM `Reference`:

```php
(new Reference(
    'EVENT',
    \Bitrix\Iblock\Elements\ElementEventsTable::class,
    Join::on('this.EVENT_ID', 'ref.ID')
));
```

`Reference` не добавляет колонку. Если модуль зависит от `iblock`, подключите
его в `include.php`.

## Производительность

- Указывайте в `select` только нужные поля и свойства.
- Не делайте запросы в цикле: связи `Reference` или один запрос по списку ID.
- В классическом `CIBlockElement::GetList()` без пагинации используйте
  `nTopCount` (один запрос), а не `nPageSize` (COUNT + SELECT).
- Для точного фильтра указывайте `=`, иначе получите `LIKE`.
- Для больших таблиц проверяйте индексы по `IBLOCK_ID`, `ACTIVE`, `CODE`,
  `SORT`.
- Для `VERSION = 2` следите за количеством свойств: слишком много свойств
  усложняет таблицу.
- Кеш данных связывайте с тегом `iblock_id_<ID>`; после изменения инфоблока
  тег сбрасывается.
- В компонентах ограничивайте `$arResult` через `SetResultCacheKeys()`.
- `Fetch()` быстрее `GetNext()`, но `GetNext()` сам приводит ссылки и данные к
  безопасному виду.

## Частые ошибки

- Не подключён модуль `iblock`.
- У инфоблока нет `API_CODE` — класс `Element{ApiCode}Table` не найден.
- Используется `ElementTable` вместо класса конкретного инфоблока.
- Свойство не указано в `select` — `get()` возвращает `null`.
- Для списка берут `getValue()` вместо `getItem()->getValue()`.
- Для множественного свойства используют `set()` вместо `addTo()`.
- Дату записывают в формате сайта, а ORM хранит строку как есть; нужен
  `Y-m-d H:i:s`.
- `update()` используют для свойств, хотя он меняет только базовые поля.
- ORM-удаление раздела оставляет дочерние данные.
- После ORM-удаления элемента не вызывают `UpdateSearch()`.
- Для `VERSION = 2` пытаются менять свойства через `PropertyTable`.
- Забывают `clearValues()` после изменения SEO-шаблонов.
- Считают, что ORM проверяет права и даты активности.

## Где смотреть

- `skills/framework-docs/main/pages/modules/iblocks/overview.md`
- `skills/framework-docs/main/pages/modules/iblocks/architecture.md`
- `skills/framework-docs/main/pages/modules/iblocks/api.md`
- `skills/framework-docs/main/pages/modules/iblocks/performance.md`
- `bitrix/modules/iblock/lib/iblocktable.php` — `compileEntity()`;
- `bitrix/modules/iblock/lib/model/section.php` —
  `compileEntityByIblock()`;
- `bitrix/modules/iblock/lib/orm/` — версии хранения и `PropertyValue`;
- `bitrix/modules/iblock/lib/inheritedproperty/` — SEO-шаблоны;
- `bitrix/modules/iblock/lib/property/` — типы свойств;
- `bitrix/modules/iblock/classes/` — классическое API `CIBlock*`.

Для товаров, цен, складов и торговых предложений дополнительно используйте
навык `catalog-setup`; для Highload-справочников — `highloadblock`.
