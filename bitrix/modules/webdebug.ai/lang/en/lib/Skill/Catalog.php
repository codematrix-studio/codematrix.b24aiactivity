<?php

$MESS['WD_AI_SKILL_CATALOG_HEADING'] = '## Skills';
$MESS['WD_AI_SKILL_CATALOG_INTRO'] = 'A skill is a step-by-step instruction for a typical task. If the task matches a skill description, first load it with the `ai:skill` call, then follow the instruction.';
$MESS['WD_AI_SKILL_CATALOG_CODE_STYLE'] = '- Before creating or changing code, templates, styles or configuration files, always load the `code-style` skill — separately or together with the task-specific skill.';
$MESS['WD_AI_SKILL_CATALOG_CODES'] = '- Pass one or more skill codes in the `codes` field, for example `["iblock-setup"]`.';
$MESS['WD_AI_SKILL_CATALOG_MULTIPLE'] = '- You can load several skills in one call if the task requires them at the same time.';
$MESS['WD_AI_SKILL_CATALOG_LOADING'] = '- If the response contains `ai:skill`, other commands of this step are not executed.';
$MESS['WD_AI_SKILL_CATALOG_NOT_RELOAD'] = '- Do not load a skill again if its text is already present in the history.';
$MESS['WD_AI_SKILL_CATALOG_SECURITY'] = '- A skill does not override user permissions, confirmations, or security rules.';
$MESS['WD_AI_SKILL_CATALOG_NOT_COMMAND'] = '- A skill code and name are not a command or tool. A skill is loaded only through the `ai:skill` (`ai__skill`) call.';
$MESS['WD_AI_SKILL_CATALOG_AFTER_LOAD'] = '- After loading a skill, perform its steps only with the listed tools. If the skill mentions a command that is not among the available tools, do not call it.';
$MESS['WD_AI_SKILL_CATALOG_AVAILABLE'] = 'Available skills:';
