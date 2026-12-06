<?php

$moduleId = str_replace('_', '.', basename(__FILE__, '.php'));
require $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/'.$moduleId.'/admin/'.basename(__FILE__);
