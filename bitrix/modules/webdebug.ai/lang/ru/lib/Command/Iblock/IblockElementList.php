<?php

$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_TITLE'] = 'Элементы инфоблока';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_DESCRIPTION'] = 'Возвращает элементы инфоблока с фильтром, сортировкой и выбором полей в формате старого CIBlockElement::GetList. Поддерживаются условия по полям, свойствам, разделам, датам и каталогу.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_IBLOCK_ID'] = 'Идентификатор инфоблока.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_FILTER'] = 'Массив фильтра по правилам старого CIBlockElement::GetList. `IBLOCK_ID` и `CHECK_PERMISSIONS` задаются принудительно.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_ORDER'] = 'Сортировка в формате `поле => ASC|DESC`. По умолчанию `ID => ASC`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_SELECT'] = 'Поля выборки. Можно указать поля элемента, `PROPERTY_*` и `CATALOG_GROUP_*`; по умолчанию возвращаются все поля элемента.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_LIMIT'] = 'Максимальное число записей, от 1 до 500. По умолчанию 10.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_OFFSET'] = 'Смещение выборки от начала.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_FILTER'] = 'Используй старый фильтр CIBlockElement::GetList: поля, префиксы `!`, `<`, `<=`, `>`, `>=`, `%`, `?`, массивы значений и вложенные условия с `LOGIC`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_SKILL'] = 'Для сложных выборок загрузи навык `iblock` через `ai:skill`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_ORDER'] = 'По умолчанию сортировка `ID => ASC`; для товаров можно сортировать по `SORT`, `NAME`, `PROPERTY_<CODE>` и старым полям `CATALOG_*`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_SELECT'] = 'Указывай `select`, чтобы вернуть только нужные поля; `ID` и `IBLOCK_ID` добавляются автоматически.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_LIMIT'] = 'Для больших инфоблоков всегда указывай `limit` и `offset`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_PROPERTIES'] = 'Свойства не возвращаются по умолчанию: укажи `PROPERTY_*` в `select` или используй `element.get` и `element.property.list`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_MODULE'] = 'Модуль инфоблоков недоступен.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_IBLOCK_NOT_FOUND'] = 'Инфоблок #ID# не найден или нет доступа.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_LIST'] = 'Не удалось получить элементы.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_ORDER'] = 'Недопустимое поле или направление сортировки.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_SELECT'] = 'Недопустимое поле в параметре `select`.';
