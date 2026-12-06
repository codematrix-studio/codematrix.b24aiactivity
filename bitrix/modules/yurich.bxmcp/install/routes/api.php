<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Routing\RoutingConfigurator;

// The controller by its class: the module id differs between builds, the class does not. The module
// registers the autoload of its classes when it is included.
Loader::includeModule('yurich.bxmcp');

return function (RoutingConfigurator $routes) {
    $routes->post('/api/mcp/execute', [\Mcp\Gateway\Controller\Api::class, 'execute']);
};
