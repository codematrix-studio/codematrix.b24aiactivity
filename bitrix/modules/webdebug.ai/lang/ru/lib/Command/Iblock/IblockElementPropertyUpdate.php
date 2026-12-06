<?php

$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_TITLE'] = 'Задать значения свойств элемента';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_DESCRIPTION'] = 'Устанавливает значения нескольких свойств за один вызов с учётом типа, множественности и описания. Пустой список значений очищает свойство.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_PARAM_ELEMENT_ID'] = 'Идентификатор элемента.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_PARAM_PROPERTY'] = 'Объект, где ключ — код свойства из `iblock:property.list`, значение — скаляр или массив значений.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_READ'] = 'Сначала получи свойства через `iblock:property.list`: код, `PROPERTY_TYPE`, `USER_TYPE`, `MULTIPLE` и `WITH_DESCRIPTION`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_VALUES'] = 'Для одного значения передавай скаляр, для множественного — массив значений. Элемент списка может быть объектом `{value, description}`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_REFERENCES'] = 'Для `L` передавай ID варианта списка, для `E` и `G` — ID элемента и раздела, для `F` — ID файла.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_HTML'] = 'Для HTML передавай `{TEXT, TYPE}`, где `TYPE` — `text` или `html`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_MONEY'] = 'Для типа Money передавай `{AMOUNT, CURRENCY}`, например `{AMOUNT: "1990.00", CURRENCY: "RUB"}`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_DESCRIPTION'] = 'Описание доступно только при `WITH_DESCRIPTION=Y` и не поддерживается для типов `L` и `G`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_CLEAR'] = 'Пустой массив в значении свойства очищает его значение.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_TEXT_EXAMPLE_VALUE'] = 'Заголовок';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_MODULE'] = 'Модуль инфоблоков недоступен.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_ELEMENT_ID'] = 'Не указан идентификатор элемента.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_ELEMENT_NOT_FOUND'] = 'Элемент #ID# не найден или нет прав на изменение.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_NO_PROPERTIES'] = 'Не передано ни одного свойства.';
