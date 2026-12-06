<?php

$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_TITLE'] = 'Site template assignment';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_DESCRIPTION'] = 'Assigns or removes a site template rule by condition: default, folder or URL parameter. Rules with path or url can be deleted; the default condition cannot be deleted, only replaced with another template.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_SITE_ID'] = 'Site ID, for example s1. Required parameter.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_TEMPLATE'] = 'Existing site template ID. Required for action=set.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_ACTION'] = 'Action: set — assign the template, delete — remove rules for path or url.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_CONDITION'] = 'Condition type: default — no condition, path — folder, url — URL parameter.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_PATH'] = 'Folder for the path condition. Slash is optional; files are not supported.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_URL_PARAM'] = 'GET parameter name for the url condition.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_PARAM_URL_VALUE'] = 'GET parameter value for the url condition.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_ACTION'] = '`action=set` assigns the template, `action=delete` removes rules for the path or url condition.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_SITE'] = 'The site is required: public files are created in the context of a specific site.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_PATH'] = 'For path specify a folder only. The path is normalized to `/promo/`.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_URL'] = 'For url pass `url_param` and `url_value`; the condition is built as in Bitrix.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_DUPLICATES'] = 'If the site has several rules with the same condition, one rule with the new template remains and the other duplicates are deleted.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_HINT_OTHER_CONDITIONS'] = 'Rules of other types (groups, period, PHP and others) are not changed.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_ACCESS'] = 'Insufficient permissions to change site templates.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SITE'] = 'Site ID is not specified.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SITE_NOT_FOUND'] = 'Site #SITE_ID# was not found.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_TEMPLATE'] = 'Template `#TEMPLATE#` was not found.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_CONDITION'] = 'Unknown or invalid condition type.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_ACTION'] = 'Unknown action.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_DELETE_DEFAULT'] = 'The default condition cannot be deleted: assign another template instead.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_PATH'] = 'Specify a valid folder for the path condition.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_URL'] = 'For the url condition specify `url_param` and `url_value`.';
$MESS['WD_AI_COMMAND_MAIN_SITE_TEMPLATE_SET_ERROR_SAVE'] = 'Failed to save the template assignment: #ERROR#';
