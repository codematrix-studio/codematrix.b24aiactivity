<?php

$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_TITLE'] = 'Update product price';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_DESCRIPTION'] = 'Sets the product price for one or several price types.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRODUCT_ID'] = 'Product ID (iblock element).';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICE_TYPE_ID'] = 'Price type ID.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICE'] = 'New price.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_CURRENCY'] = 'Currency. Base currency by default.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_TYPES'] = 'See price types in `catalog:price-type.list`.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_CREATE'] = 'If a price with this type does not exist yet, it will be created.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_CURRENCY'] = '`currency` defaults to the store base currency.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_MODULE'] = 'The catalog module is unavailable.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_PRODUCT'] = 'Product #ID# was not found or access is denied.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_RIGHTS'] = 'Insufficient permissions to update the price.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_UPDATE'] = 'Failed to update the price.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_CURRENCY'] = 'Currency is not specified.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_ADD'] = 'Failed to create the price.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_PARAM_PRICES'] = 'Several prices in one call: `price_type_id`, `price`, `currency`.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_ERROR_PRICE_TYPE_ID'] = 'Price type ID is missing.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_BATCH'] = '`prices[]` updates several price types in one call.';
$MESS['WD_AI_COMMAND_CATALOG_PRICE_UPDATE_HINT_REQUIRED'] = 'Always pass `price_type_id` and `price`, either at the top level or in `prices[]` items. If `price` is omitted, the value 0 is written.';
