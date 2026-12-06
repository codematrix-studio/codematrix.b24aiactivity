<?php

declare(strict_types=1);

namespace WD\AI;

$moduleId = basename(__DIR__);
$optionVariable = str_replace('.', '_', $moduleId).'_default_option';
$$optionVariable = [
	'api_base_url' => '/wd-ai/',
];
