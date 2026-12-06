<?php
namespace Mitup\Ai\Service;

use \Bitrix\Main\Engine\Response\HtmlContent;
use Mitup\Ai\Service\BitrixAjaxComponent;

class AjaxComponent extends HtmlContent
{
    public function __construct(
        $componentName,
        $componentTemplate = '',
        array $componentParams = [],
        array $additionalResponseParams = []
    ) {
        $componentArea = new BitrixAjaxComponent(
            $componentName,
            $componentTemplate,
            $componentParams
        );

        parent::__construct($componentArea, self::STATUS_SUCCESS, null, $additionalResponseParams);
    }
}
