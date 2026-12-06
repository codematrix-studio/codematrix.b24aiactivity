<?php

$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_TITLE'] = 'Дерево документации';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_DESCRIPTION'] = 'Возвращает справочник разделов и статей документации Bitrix Framework: `id` раздела ? `{title, items, size}`, где `items` ? `id` статьи ? `Название (X.X Kb)`. Размеры указаны в килобайтах. Если передан `section`, возвращается только этот раздел.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_PARAM_SECTION'] = 'ID или название раздела; без значения возвращаются все разделы.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_ERROR_SECTION_NOT_FOUND'] = 'Раздел не найден: #SECTION#';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_TREE'] = '`tree` ? объект: ключ ? `id` раздела, значение ? `title`, `items` и суммарный `size`; в `items` ключ ? `id` статьи, значение ? название с размером в скобках.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_CHOOSE'] = 'Выбери `id` нужной статьи и загрузи её через `docs:get`.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_HINT_NO_CONTENT'] = 'В дереве нет текста статей: его возвращает `docs:get`.';
$MESS['WD_AI_COMMAND_DOCS_DOCS_TREE_ERROR_NOT_INSTALLED'] = 'Документация не установлена.';
