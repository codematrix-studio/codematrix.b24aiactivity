<?php

$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_TITLE'] = 'Изменить остаток на складе';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_DESCRIPTION'] = 'Устанавливает количество товара на одном или нескольких складах.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_PRODUCT_ID'] = 'Идентификатор товара (элемента инфоблока).';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_STORE_ID'] = 'Идентификатор склада.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_AMOUNT'] = 'Количество на складе.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_STORES'] = 'Склады смотри в `catalog:store.list`.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_ONE_STORE'] = 'Для одного склада передай `store_id` и `amount`. Если `amount` не передан, будет записано значение 0.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_CREATE'] = 'Для товара без остатка запись будет создана.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_MODULE'] = 'Модуль каталога недоступен.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_PRODUCT'] = 'Товар #ID# не найден или нет доступа.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_RIGHTS'] = 'Недостаточно прав для изменения остатков.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_READ'] = 'Не удалось прочитать остаток на складе.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_UPDATE'] = 'Не удалось изменить остаток на складе.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_STORES'] = 'Несколько остатков за один вызов: `store_id`, `amount`.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_STORE_ID'] = 'Не указан склад.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_BATCH'] = 'Для нескольких складов передай `stores[]`; каждый элемент — `store_id`, `amount`. При ошибке уже обработанные склады остаются изменёнными.';
