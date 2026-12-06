<?php

$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_TITLE'] = 'Update store stock';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_DESCRIPTION'] = 'Sets the product quantity at one or several stores.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_PRODUCT_ID'] = 'Product ID (iblock element).';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_STORE_ID'] = 'Store ID.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_AMOUNT'] = 'Quantity at the store.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_STORES'] = 'See stores in `catalog:store.list`.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_ONE_STORE'] = 'Pass `store_id` and `amount` for one store. If `amount` is omitted, the value 0 is written.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_CREATE'] = 'For a product without a stock record, one will be created.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_MODULE'] = 'The catalog module is unavailable.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_PRODUCT'] = 'Product #ID# was not found or access is denied.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_RIGHTS'] = 'Insufficient permissions to update stock.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_READ'] = 'Failed to read the store stock.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_UPDATE'] = 'Failed to update the store stock.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_PARAM_STORES'] = 'Several stock amounts in one call: `store_id`, `amount`.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_ERROR_STORE_ID'] = 'Store ID is missing.';
$MESS['WD_AI_COMMAND_CATALOG_STORE_QUANTITY_UPDATE_HINT_BATCH'] = 'Pass `stores[]` for several stores; each item contains `store_id` and `amount`. If an error occurs, stores already processed remain changed.';
