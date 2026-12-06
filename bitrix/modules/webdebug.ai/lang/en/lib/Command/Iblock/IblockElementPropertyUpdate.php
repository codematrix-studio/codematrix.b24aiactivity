<?php

$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_TITLE'] = 'Set element property values';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_DESCRIPTION'] = 'Sets several property values in one call with type, multiple, and description support. An empty value list clears the property.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_PARAM_ELEMENT_ID'] = 'Element ID.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_PARAM_PROPERTY'] = 'Object keyed by the property code from `iblock:property.list`; the value is a scalar or an array of values.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_READ'] = 'First read the properties via `iblock:property.list`: code, `PROPERTY_TYPE`, `USER_TYPE`, `MULTIPLE`, and `WITH_DESCRIPTION`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_VALUES'] = 'Pass a scalar for a single value and an array for a multiple property. A list item may be an object `{value, description}`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_REFERENCES'] = 'For `L` pass the list option ID, for `E` and `G` the element and section IDs, for `F` the file ID.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_HTML'] = 'For HTML pass `{TEXT, TYPE}` where `TYPE` is `text` or `html`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_MONEY'] = 'For the Money type pass `{AMOUNT, CURRENCY}`, for example `{AMOUNT: "1990.00", CURRENCY: "RUB"}`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_DESCRIPTION'] = 'A description is available only with `WITH_DESCRIPTION=Y` and is not supported for `L` and `G` types.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_HINT_CLEAR'] = 'An empty array in a property value clears it.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_TEXT_EXAMPLE_VALUE'] = 'Title';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_MODULE'] = 'The iblock module is unavailable.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_ELEMENT_ID'] = 'Element ID is missing.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_ELEMENT_NOT_FOUND'] = 'Element #ID# was not found or cannot be changed.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_PROPERTY_UPDATE_ERROR_NO_PROPERTIES'] = 'No properties passed.';
