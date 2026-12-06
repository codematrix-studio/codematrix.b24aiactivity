<?php

$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_TITLE'] = 'Iblock elements';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_DESCRIPTION'] = 'Returns iblock elements using a legacy CIBlockElement::GetList filter, order and selected fields. Conditions for fields, properties, sections, dates and catalog data are supported.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_IBLOCK_ID'] = 'Iblock ID.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_FILTER'] = 'Filter array following legacy CIBlockElement::GetList rules. `IBLOCK_ID` and `CHECK_PERMISSIONS` are forced.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_ORDER'] = 'Order in `field => ASC|DESC` form. Defaults to `ID => ASC`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_SELECT'] = 'Fields to select. Element fields, `PROPERTY_*` and `CATALOG_GROUP_*` are supported; all element fields are returned by default.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_LIMIT'] = 'Maximum number of records, from 1 to 500. Defaults to 10.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_PARAM_OFFSET'] = 'Selection offset from the beginning.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_FILTER'] = 'Use the legacy CIBlockElement::GetList filter: fields, `!`, `<`, `<=`, `>`, `>=`, `%`, `?` prefixes, value arrays and nested `LOGIC` conditions.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_SKILL'] = 'Load the `iblock` skill via `ai:skill` for complex selections.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_ORDER'] = 'The default order is `ID => ASC`; products can be sorted by `SORT`, `NAME`, `PROPERTY_<CODE>` and legacy `CATALOG_*` fields.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_SELECT'] = 'Use `select` to return only the needed fields; `ID` and `IBLOCK_ID` are added automatically.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_LIMIT'] = 'Always set `limit` and `offset` for large iblocks.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_HINT_PROPERTIES'] = 'Properties are not returned by default: add `PROPERTY_*` to `select` or use `element.get` and `element.property.list`.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_MODULE'] = 'The information block module is unavailable.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_IBLOCK_NOT_FOUND'] = 'Iblock #ID# was not found or access is denied.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_LIST'] = 'Failed to get elements.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_ORDER'] = 'Invalid sort field or direction.';
$MESS['WD_AI_COMMAND_IBLOCK_IBLOCK_ELEMENT_LIST_ERROR_SELECT'] = 'Invalid field in the `select` parameter.';
