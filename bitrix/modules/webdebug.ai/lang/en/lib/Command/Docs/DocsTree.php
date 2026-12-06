<?php

$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_TITLE'] = 'Documentation tree';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_DESCRIPTION'] = 'Returns a reference of Bitrix Framework documentation sections and articles: section `id` → `{title, items, size}`, where `items` maps an article `id` to `Title (X.X Kb)`. Sizes are in kilobytes. If `section` is passed, only that section is returned.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_PARAM_SECTION'] = 'Section ID or title; without a value all sections are returned.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_ERROR_SECTION_NOT_FOUND'] = 'Section not found: #SECTION#';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_TREE'] = '`tree` is an object: the key is the section `id`, the value contains `title`, `items` and the total `size`; each `items` entry has an article `id` key with the title and size in parentheses.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_CHOOSE'] = 'Choose the `id` of an article and load it with `docs:get`.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_NO_CONTENT'] = 'The tree contains no article text: use `docs:get` for that.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_ERROR_NOT_INSTALLED'] = 'Documentation is not installed.';
