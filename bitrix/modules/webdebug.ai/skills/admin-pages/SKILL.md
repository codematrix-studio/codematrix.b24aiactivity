---
name: admin-pages
title: Административные страницы
description: Разработка страниц админки 1С-Битрикс: списки CAdminList и CAdminUiList, фильтры, сортировка, навигация, вкладки, формы, действия и безопасность.
group: Битрикс
---

# Административные страницы

Страницы админки — серверный legacy-интерфейс Битрикса. Новые списки делай на
`CAdminUiList` (grid), формы — на `CAdminForm`, вкладки — на `CAdminTabControl`.
Не смешивай старый и новый API в одной странице.

## Когда применять

Нужно создать или доработать страницу в `/bitrix/admin/`: список, форму
редактирования, настройки модуля, массовые действия, экспорт, фильтр или
пагинацию.

## 1. Каркас страницы

```php
<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_before.php';

$moduleId = 'vendor.module';
$modulePath = getLocalPath('modules/'.$moduleId);

require_once $_SERVER['DOCUMENT_ROOT'].$modulePath.'/prolog.php';

Loc::loadMessages(__FILE__);
Loader::includeModule($moduleId);

/** @var CMain $APPLICATION */
global $APPLICATION;

if ($APPLICATION->GetGroupRight($moduleId) < 'R')
{
	$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$APPLICATION->SetTitle(Loc::getMessage('PAGE_TITLE'));

require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_after.php';

// Разметка страницы.

require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/epilog_admin.php';
```

Правила:

- `prolog_admin_before.php` подключается до любого вывода; `prolog.php` модуля
  задаёт `ADMIN_MODULE_NAME`.
- Права проверяй до чтения и изменения данных. `GetGroupRight()` возвращает
  `D`/`R`/`W`; при отказе — `$APPLICATION->AuthForm()`.
- `IsAdmin()` используй только для общеадминских операций, а не вместо прав
  модуля.
- Ошибки показывай через `CAdminMessage`, `ShowError()` или
  `$APPLICATION->ThrowException()`.
- Путь к своей папке админки бери из `$adminPage->getSelfFolderUrl()`, а не
  хардкодь `/bitrix/admin/`.
- Для страниц, открываемых в слайдере и публичном режиме, используй
  `$adminSidePanelHelper`: `editUrlToPublicPage()` для ссылок,
  `setDefaultQueryParams()` для формы, `isAjaxRequest()` и
  `sendSuccessResponse()` для AJAX-сохранения.

## 2. Автозагрузка классов

Классы админки зарегистрированы в legacy-автозагрузке главного модуля
(`main/include/autoload.php`):

| Классы | Файл |
| --- | --- |
| `CAdminList`, `CAdminListRow` | `interface/admin_list.php` |
| `CAdminUiList`, `CAdminUiListRow`, `CAdminUiResult`, `CAdminUiContextMenu`, `CAdminUiSorting` | `interface/admin_ui_list.php` |
| `CAdminFilter` | `interface/admin_filter.php` |
| `CAdminTabControl` | `interface/admin_tabcontrol.php` |
| `CAdminForm`, `CAdminFormSettings` | `interface/admin_form.php` |

Подключать `admin_ui_list.php` или `admin_list.php` вручную не нужно: после
`prolog_admin_before.php` класс загрузится сам. Ручной `require` допустим только
как обходной приём для нестандартного bootstrap.

## 3. Выбор API списка

- `CAdminUiList` — современный grid: AJAX-обновление, фильтр через
  `Bitrix\Main\Filter`, пользовательская сортировка, настройки колонок,
  массовые действия, экспорт. Новые списки делай на нём.
- `CAdminList` — старый табличный список. Допустим для простых страниц и
  сопровождения существующего кода, но новых возможностей grid у него нет.
- `CAdminUiList` наследует `CAdminList`, но фильтр, сортировка и навигация у
  них подключаются по-разному. Не смешивай `InitFilter()`/`CAdminFilter` с
  `AddFilter()`/`DisplayFilter()`.

## 4. Инициализация списка

```php
$tableId = 'vendor_module_list';
$sort = new CAdminUiSorting($tableId, 'ID', 'DESC');
$list = new CAdminUiList($tableId, $sort);

$by = mb_strtoupper($sort->getField());
$order = mb_strtoupper($sort->getOrder());
```

- Передавай объект сортировки в конструктор. Он читает выбор пользователя из
  настроек grid/session и сам подставляет `by`/`order`.
- Не читай `by` и `order` из запроса напрямую: пользовательская сортировка
  потеряется, а заголовки с `sort` перестанут работать.
- `CAdminUiSorting` берёт сортировку из `Bitrix\Main\Grid\Options`, а
  `CAdminSorting` — из запроса и сессии. Выбирай по типу списка.
- Выбранные колонки и сортировка grid также хранятся в
  `Bitrix\Main\Grid\Options($tableId)`; не дублируй их в своих опциях.

## 5. Фильтр

### 5.1. Новый список

```php
$filterFields = [
	[
		'id' => 'ID',
		'name' => 'ID',
		'type' => 'number',
		'filterable' => '=',
		'default' => true,
	],
	[
		'id' => 'TITLE',
		'name' => Loc::getMessage('TITLE'),
		'filterable' => '%',
		'quickSearch' => '%',
	],
	[
		'id' => 'ACTIVE',
		'name' => Loc::getMessage('ACTIVE'),
		'type' => 'list',
		'items' => ['Y' => Loc::getMessage('YES'), 'N' => Loc::getMessage('NO')],
		'filterable' => '=',
	],
];

$filter = [];
$list->AddFilter($filterFields, $filter);
```

- `AddFilter()` читает значения через `Bitrix\Main\Filter\Options($tableId)`:
  фильтр сохраняется в настройках пользователя, поддерживает presets и
  `quickSearch`.
- `filterable` — префикс условия ORM (`=`, `%`, `>`, `<`, `>=`, `<=` и т.п.).
  Без `filterable` поле в фильтр не попадёт.
- `quickSearch` включает быстрый поиск и связывает его с полем.
- `DisplayFilter($filterFields)` выводит панель фильтра. Вызывай её после
  `prolog_admin_after.php` и до `DisplayList()`.
- Для пользовательских полей используй
  `$USER_FIELD_MANAGER->AdminListAddFilterFieldsV2()` и
  `AdminListAddFilterV2()`, как в эталонных страницах каталога.

### 5.2. Старый список

```php
$filter = new CAdminFilter($tableId.'_filter', [
	Loc::getMessage('NAME'),
	Loc::getMessage('ACTIVE'),
]);

$list->InitFilter(['find_name', 'find_active']);
```

- `InitFilter()` работает с глобальными `find_*`, сохраняет фильтр через
  `CUserOptions` и поддерживает presets `CAdminFilter`.
- Разметка: `$filter->Begin()`, поля формы, `$filter->Buttons()`,
  `$filter->End()`.
- В новом grid этот путь не даёт связи с таблицей: фильтр не применится при
  AJAX-обновлении и не будет участвовать в `quickSearch`.

## 6. Колонки и строки

```php
$list->AddHeaders([
	['id' => 'ID', 'content' => 'ID', 'sort' => 'ID', 'default' => true],
	['id' => 'TITLE', 'content' => Loc::getMessage('TITLE'), 'sort' => 'TITLE', 'default' => true],
	['id' => 'ACTIVE', 'content' => Loc::getMessage('ACTIVE'), 'default' => true],
]);

$row = $list->AddRow($item['ID'], $item, $editUrl);
$row->AddViewField('ID', '<a href="'.$editUrl.'">'.(int)$item['ID'].'</a>');
$row->AddInputField('TITLE', ['size' => 40]);
$row->AddCheckField('ACTIVE');
```

- `sort` в заголовке связывает колонку с объектом сортировки; без него клик по
  заголовку не работает.
- `GetVisibleHeaderColumns()` возвращает выбранные пользователем колонки —
  используй их для `select`, чтобы не тянуть лишние поля.
- Методы строки: `AddViewField()`, `AddEditField()`, `AddInputField()`,
  `AddCheckField()`, `AddSelectField()`, `AddCalendarField()`,
  `AddMoneyField()`, `AddFileField()`, `AddActions()`.
- Значения, переданные в `AddRow()`, выводятся как текст и экранируются
  (`htmlspecialcharsbx`). Если в ячейке нужен HTML — ссылка, иконка, бейдж,
  `&mdash;` — задай поле через `$row->AddViewField('FIELD', $html)` или
  `$row->AddEditField()`, иначе разметка появится на странице как текст.
- Значения для `AddRow()` не экранируй заранее: список экранирует их сам.
  Двойное экранирование даёт `&amp;quot;` и видимые HTML-сущности.
- `AddViewField()` и `AddEditField()` принимают HTML. Данные из БД и запроса
  внутри этого HTML экранируй `htmlspecialcharsbx()`; готовый HTML передавай
  осознанно.

## 7. Пагинация

### 7.1. D7 и `PageNavigation`

```php
$nav = $list->getPageNavigation($tableId.'_nav');

$result = ItemTable::getList([
	'select' => $select,
	'filter' => $filter,
	'order' => [$by => $order],
	'offset' => $nav->getOffset(),
	'limit' => $nav->getLimit(),
	'count_total' => true,
]);

$nav->setRecordCount($result->getCount());
$list->setNavigation($nav, Loc::getMessage('NAV_TITLE'));
```

- `getPageNavigation()` учитывает страницу из сессии для AJAX-запросов grid.
- `setNavigation()` сам подключает `bitrix:main.pagenavigation` с шаблоном
  `grid` и передаёт `TABLE_ID` и `POST`. Вручную этот компонент не вызывай.
- После `setNavigation()` используй `$nav->getOffset()`/`getLimit()` в запросе;
  иначе таблица и навигация разойдутся.

### 7.2. Legacy `CAdminResult`

```php
$rows = new CAdminUiResult($dbResult, $tableId);
$rows->NavStart();
$list->SetNavigationParams($rows, ['BASE_LINK' => $listUrl]);
```

Старый путь допустим для `CAdminList`/`CAdminResult`. Не собирай `NavText()`
вручную и не передавай пустой шаблон компонента пагинации: в AJAX-режиме
переходы по страницам отвалятся.

## 8. Действия и массовые операции

```php
if ($list->EditAction())
{
	foreach ($list->GetEditFields() as $id => $fields)
	{
		// валидация, транзакция, обновление
		// при ошибке: $list->AddUpdateError($message, $id);
	}
}

$ids = $list->GroupAction();
if (!empty($ids) && is_array($ids))
{
	$action = $list->GetAction();
	// выполнить действие; при ошибке: $list->AddGroupError($message);
}
```

- `EditAction()` срабатывает только для POST с `action_button_<table>`,
  массивом `FIELDS` и валидным `sessid`.
- `GroupAction()` сам проверяет `sessid` и возвращает ID; `GetAction()` —
  выбранное действие, `IsGroupActionToAll()` — режим «для всех».
- Массовые действия описывай через `AddGroupActionTable()`; кнопки и ссылки —
  через `AddAdminContextMenu()` / `SetContextMenu()`.
- Используй `ActionRedirect()`, `ActionPost()`, `ActionDoGroup()` для перехода
  после действия; не собирай URL вручную.
- Для перерисовки grid после кастомного AJAX используй
  `ActionAjaxPostGrid()`.
- Ошибки записывай в `AddUpdateError()`, `AddGroupError()`,
  `AddActionSuccessMessage()`; после изменения делай redirect.

## 9. `CheckListMode()`

Вызывай `$list->CheckListMode()` до `prolog_admin_after.php` и до `DisplayList()`.
Метод объявлен в `CAdminList` (`interface/admin_list.php`) и наследуется
`CAdminUiList`. Он обрабатывает служебные режимы страницы:

- обычный режим — ничего не делает;
- AJAX-режим (`mode=list`/`frame`) — отдаёт разметку списка и завершает запрос;
- режим экспорта (`mode=excel`) — отдаёт Excel-файл.

Без `CheckListMode()` AJAX-обновление грида, сортировка и переходы по страницам
без перезагрузки не обрабатываются. Порядок:

```php
// действия, контекстное меню, права
$list->CheckListMode();

require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_after.php';

$list->DisplayFilter($filterFields);
$list->DisplayList();
```

## 10. Вкладки

```php
$tabs = [
	['DIV' => 'edit1', 'TAB' => Loc::getMessage('TAB_MAIN'), 'TITLE' => Loc::getMessage('TAB_MAIN_TITLE')],
	['DIV' => 'edit2', 'TAB' => Loc::getMessage('TAB_EXTRA'), 'TITLE' => Loc::getMessage('TAB_EXTRA_TITLE')],
];

$tabControl = new CAdminTabControl('vendor_module_edit', $tabs);

$tabControl->Begin(['FORM_ACTION' => $formAction]);

$tabControl->BeginNextTab();
// поля первой вкладки

$tabControl->BeginNextTab();
// поля второй вкладки

$tabControl->Buttons(['back_url' => $listUrl]);
$tabControl->End();
```

- `Begin()` открывает форму и рисует вкладки; `BeginNextTab()` закрывает
  предыдущую и открывает следующую; `Buttons()` выводит кнопки; `End()`
  закрывает форму.
- Скрытые поля (`sessid`, `lang`, `ID`, `Update`, `return_url`) добавляй после
  `Begin()` и до `BeginNextTab()`; в `CAdminForm` для этого есть
  `BeginPrologContent()`/`EndPrologContent()` и
  `BeginEpilogContent()`/`EndEpilogContent()`.
- `SetSelectedTab()` выбирает активную вкладку после сохранения или ошибки.

## 11. Формы

```php
$form = new CAdminForm('vendor_module_edit', $tabs);
$form->SetShowSettings(false);

$form->BeginPrologContent();
echo bitrix_sessid_post();
$form->EndPrologContent();

$form->Begin(['FORM_ACTION' => $formAction]);
$form->BeginNextFormTab();

$form->AddEditField('TITLE', Loc::getMessage('TITLE'), true, ['size' => 50], $values['TITLE']);
$form->AddCheckBoxField('ACTIVE', Loc::getMessage('ACTIVE'), false, 'Y', $values['ACTIVE']);
$form->AddDropDownField('GROUP_ID', Loc::getMessage('GROUP'), true, $groups, $values['GROUP_ID']);

$form->Buttons(['back_url' => $listUrl]);
$form->Show();
```

- `CAdminForm` — надстройка над `CAdminTabControl`: сама хранит значения полей
  и умеет autosave.
- Методы: `AddTextField()`, `AddEditField()`, `AddDropDownField()`,
  `AddCheckBoxField()`, `AddCalendarField()`, `AddFileField()`,
  `AddViewField()`, `AddSection()`, `AddFieldGroup()`.
- Значения из БД передавай через `SetFieldsValues()` или в параметрах полей;
  при ошибке валидации показывай `CAdminMessage` с `TYPE=ERROR`.
- Сохраняй только при POST, `check_bitrix_sessid()` и наличии права `W`.
  После сохранения — redirect на список или повторное открытие формы.
- Для пользовательских вкладок используй `CAdminFormSettings`;
  `SetShowSettings(false)` скрывает блок настроек формы.

### UI-компоненты продукта

Для страниц в стиле административного раздела можно использовать штатные
расширения и компоненты:

- `Bitrix\Main\UI\Extension::load()` — `ui.buttons`, `ui.forms`,
  `ui.dialogs.messagebox`, `main.sidepanel`;
- `main.ui.grid` — таблица с сортировкой, навигацией и настройками колонок;
- `main.ui.filter` — фильтр, связанный с таблицей по общему `GRID_ID`.

`main.ui.grid` не читает базу сам: страница готовит `COLUMNS`, `ROWS`,
`SORT`, `NAV_OBJECT` и передаёт `AJAX_MODE`. Сортировку и фильтр из запроса
проверяйте по allowlist. Текстовые ячейки экранируйте через
`HtmlFilter::encode()`; для сортировки с повторами добавляйте вторым полем
`ID`. `main.ui.filter` передавайте тот же `GRID_ID`, иначе таблица не
обновится.

`ui.buttons` и `ui.forms` дают классы `ui-btn` и `ui-ctl`; боковая панель
открывается через `BX.SidePanel.Instance`, подтверждения — через
`BX.UI.Dialogs.MessageBox`. Данные в DOM вставляйте через `textContent`.

Документация: `ui/main-ui-grid`, `ui/main-ui-filter`, `ui/main-sidepanel`,
`ui/dialogs-messagebox`, `ui/ui-buttons`, `ui/ui-forms`.

## 12. Безопасность админ-страниц

- Права модуля: `GetGroupRight($moduleId)`; при отказе `AuthForm()`. Для
  действий с объектами дополнительно проверяй право на объект (IDOR).
- CSRF: `bitrix_sessid_post()` в формах и `check_bitrix_sessid()` до любого
  изменения. Штатные `EditAction()`/`GroupAction()` проверяют sessid сами, но
  только при правильных полях формы.
- Изменяющие действия — POST. GET допустим для навигации, фильтра и экспорта.
- Входные данные валидируй: ID — `(int)`, списки — allowlist, не перекладывай
  `$_POST` целиком в `Add`/`Update`.
- Вывод экранируй `htmlspecialcharsbx()`; в JS — `CUtil::JSEscape()`.
- Файлы — только `CFile::SaveFile()` с проверкой типа и размера.
- `LocalRedirect()` — только на локальный путь, без `//` и внешних URL.
- Секреты не выводи в HTML, JS и логи. Подробнее — раздел «Безопасность»
  навыка `code-style`.

## 13. Частые ошибки

- Нет `CheckListMode()` — не работают AJAX-обновление, сортировка и пагинация.
- Ручной `bitrix:main.pagenavigation` с пустым шаблоном и `NavText()` — таблица
  не связана с навигацией; используй `setNavigation()`/`SetNavigationParams()`.
- Ручной `CAdminFilter` и `find_*` в новом grid — фильтр не сохраняется,
  `quickSearch` не работает, при AJAX-обновлении фильтр теряется.
- Чтение `by`/`order` из запроса — игнорируется пользовательская сортировка;
  используй `CAdminUiSorting`/`CAdminSorting`.
- Ручное подключение `admin_ui_list.php` — класс и так в автозагрузке.
- Смешивание `CAdminList` и `CAdminUiList` API в одной странице.
- Заголовок без `sort` — клик по колонке не сортирует.
- HTML-ссылка или `&mdash;` переданы в `AddRow()` и выводятся как текст;
  для HTML используй `AddViewField()`/`AddEditField()`.
- Значения для `AddRow()` экранированы заранее — на странице видны
  HTML-сущности (`&amp;quot;`, `&amp;mdash;`).
- `filterable` не задан — поле фильтра молча игнорируется.
- Действие без проверки прав/sessid или без POST.
- `DisplayList()` до `prolog_admin_after.php` или до `CheckListMode()`.

## 14. Эталонные страницы

| Что смотреть | Файл |
| --- | --- |
| Новый grid-список, фильтр, сортировка, навигация | `catalog/admin/cat_store_list.php` |
| Grid-список пользователей, массовые действия | `main/admin/user_admin.php` |
| Старый список с D7-навигацией | `mail/admin/mail_log.php` |
| Старый список с `CAdminFilter` | `security/admin/security_iprule_list.php` |
| Форма на `CAdminForm` | `catalog/admin/round_edit.php`, `catalog/admin/cat_discount_edit.php` |
| Многотабличная форма и вкладки | `iblock/admin/iblock_section_edit.php` |
| Настройки модуля на вкладках | `catalog/options.php` |

Пути указаны от `/bitrix/modules/`; установленные копии лежат в
`/bitrix/admin/`.

## 15. Чек-лист

- Каркас: `prolog_admin_before.php`, права, `prolog_admin_after.php`,
  `epilog_admin.php`.
- Список: `CAdminUiList` + `CAdminUiSorting`, `AddFilter()`, `AddHeaders()`,
  `setNavigation()`, `CheckListMode()`, `DisplayFilter()`, `DisplayList()`.
- Колонки: `sort` указан, `GetVisibleHeaderColumns()` используется в `select`.
- Сортировка и фильтр читаются через штатные объекты, а не из `$_GET`.
- Действия: POST, sessid, права, транзакция, сообщения об ошибках, redirect.
- Формы: `bitrix_sessid_post()`, `CAdminForm`, `Buttons()`, валидация.
- Вывод экранирован, секреты не выводятся.
