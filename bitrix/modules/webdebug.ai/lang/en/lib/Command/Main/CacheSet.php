<?php

$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_TITLE'] = 'Cache management';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_DESCRIPTION'] = 'Enables or disables component cache, managed cache and composite site separately. Composite supports off, standard and auto modes. Use only in extreme cases and only for diagnostics; restore caching after the check.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_COMPONENT_CACHE'] = 'Component cache: true — enable, false — disable.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_MANAGED_CACHE'] = 'Managed cache: true — enable, false — disable.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_PARAM_COMPOSITE_CACHE'] = 'Composite site: off — disable, standard — regular composite, auto — auto composite.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_WARNING'] = 'Disabling cache reduces performance and can greatly increase site load. Use only for diagnostics and enable caching back immediately.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_TYPES'] = 'Each type can be changed separately: `component_cache`, `managed_cache`, `composite_cache`.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_COMPOSITE'] = 'For `composite_cache` use `off`, `standard` or `auto`. Auto composite enables FRAME_MODE and AUTO_UPDATE.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_HINT_RESTORE'] = 'The result contains the state before and after the change so the previous settings can be restored.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_ACCESS'] = 'Insufficient permissions to manage caching.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_EMPTY'] = 'Specify at least one parameter: component_cache, managed_cache or composite_cache.';
$MESS['WD_AI_COMMAND_MAIN_CACHE_SET_ERROR_COMPOSITE'] = 'Invalid composite mode. Allowed values are off, standard and auto.';
