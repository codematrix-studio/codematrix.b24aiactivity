<?php

$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_TITLE'] = 'Изменить цену товара';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_DESCRIPTION'] = 'Устанавливает цену товара для одного или нескольких типов цен.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRODUCT_ID'] = 'Идентификатор товара (элемента инфоблока).';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICE_TYPE_ID'] = 'Идентификатор типа цены.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICE'] = 'Новая цена.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_CURRENCY'] = 'Валюта. По умолчанию — базовая валюта.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_TYPES'] = 'Типы цен смотри в `catalog:price-type.list`.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_CREATE'] = 'Если цены с таким типом ещё нет, она будет создана.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_CURRENCY'] = '`currency` по умолчанию — базовая валюта магазина.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_MODULE'] = 'Модуль каталога недоступен.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_PRODUCT'] = 'Товар #ID# не найден или нет доступа.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_RIGHTS'] = 'Недостаточно прав для изменения цены.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_UPDATE'] = 'Не удалось изменить цену.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_CURRENCY'] = 'Не указана валюта.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_ADD'] = 'Не удалось создать цену.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICES'] = 'Несколько цен за один вызов: `price_type_id`, `price`, `currency`.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_PRICE_TYPE_ID'] = 'Не указан тип цены.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_BATCH'] = '`prices[]` обновляет несколько типов цен одним вызовом.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_REQUIRED'] = 'Обязательно передай `price_type_id` и `price` — на верхнем уровне или в элементах `prices[]`. Если `price` не передан, будет записано значение 0.';
