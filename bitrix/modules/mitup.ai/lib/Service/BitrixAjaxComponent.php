<?php
namespace Mitup\Ai\Service;
use \Bitrix\Main\Engine\Response\ContentArea\ContentAreaInterface;
use \Bitrix\Main\Engine\Response\ContentArea\DataSectionInterface;

class BitrixAjaxComponent implements ContentAreaInterface, DataSectionInterface
{
    private string $componentName;
    private string $componentTemplate;
    private array $componentParams;

    public function __construct(string $componentName, string $componentTemplate = '', array $componentParams = [])
    {
        $this->componentName = $componentName;
        $this->componentTemplate = $componentTemplate;
        $this->componentParams = $componentParams;
    }

    public function getHtml(): string
    {
        global $APPLICATION;

        $APPLICATION->RestartBuffer();

        $APPLICATION->IncludeComponent(
            $this->componentName,
            $this->componentTemplate,
            $this->componentParams,
        );

        return $APPLICATION->EndBufferContentMan();
    }

    public function getSectionName(): string
    {
        return '';
    }

    public function getSectionData(): array
    {
        return [];
    }
}
