<?php

$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_TITLE'] = 'Module options';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_DESCRIPTION'] = 'Returns options of one or several modules grouped by module as name — value pairs.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_PARAM_MODULE_ID'] = 'Module code or an array of codes. In the debug form, list modules one per line, for example main and catalog.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_PARAM_PREFIX'] = 'Filter by option name prefix.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_PARAM_NAMES'] = 'Exact option names.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_PARAM_SITE_ID'] = 'Site ID for site-specific options.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_HINT_MODULES'] = '`module_id` accepts a single code or an array of codes; the result is grouped by module, and a module without options is returned as an empty object.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_HINT_SITE_ID'] = '`site_id` limits the options to a specific site.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_HINT_FILTERS'] = '`prefix` and `names` narrow the result; without them all options of the selected modules are returned.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_HINT_SECRETS'] = 'Secrets and keys are not returned in options.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_ERROR_MODULE'] = 'Module is not specified.';
$MESS['WD_AI_COMMAND_MAIN_OPTION_LIST_ERROR_ACCESS'] = 'Insufficient permissions to read module options.';
