<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");
if ($filePath = \Bitrix\Main\Loader::getLocal('modules/bestrank.businessaihelper/admin/'.basename(__FILE__)))
    require_once($filePath);