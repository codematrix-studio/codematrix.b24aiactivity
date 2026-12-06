<?php

namespace Hardcode\AiContentGenerator\Event;

use Bitrix\Main\Page\Asset;
use Hardcode\AiContentGenerator\License\ModuleLicense;

class PartnerModulesAdmin
{
    public static function onEpilog(): void
    {
        global $APPLICATION;

        if (!is_object($APPLICATION) || $APPLICATION->GetCurPage() !== '/bitrix/admin/partner_modules.php') {
            return;
        }

        if (ModuleLicense::isInstallWizardContext()) {
            return;
        }

        if (!defined(ModuleLicense::DEMO_CONSTANT) || constant(ModuleLicense::DEMO_CONSTANT) !== 'Y') {
            return;
        }

        $expiresAt = ModuleLicense::getDemoExpiresAtFromInstallDate();
        $dateLabel = '';
        if ($expiresAt !== null && function_exists('ConvertTimeStamp')) {
            $dateLabel = (string)ConvertTimeStamp($expiresAt, 'SHORT');
        }

        $config = [
            'moduleId' => ModuleLicense::MODULE_ID,
            'buyUrl' => ModuleLicense::MARKETPLACE_BUY_URL,
            'dateLabel' => $dateLabel,
            'demoEnded' => ModuleLicense::isDemoExpired(),
            'demoEndedText' => 'Демо период закончился',
            'buyText' => 'Купить',
            'dateToHeader' => 'Обновления до',
        ];

        Asset::getInstance()->addString(
            '<script>(function(){'
            . 'var cfg=' . json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
            . 'if(document.querySelector("[data-hcaig-partner-demo=\'1\']")){return;}'
            . 'var tables=document.querySelectorAll("table.adm-list-table, table.internal");'
            . 'tables.forEach(function(table){'
            . 'var headers=table.querySelectorAll("thead th, tr.adm-list-table-header th");'
            . 'var dateIdx=-1;'
            . 'headers.forEach(function(th,idx){'
            . 'if((th.textContent||"").indexOf(cfg.dateToHeader)!==-1){dateIdx=idx;}'
            . '});'
            . 'if(dateIdx<0){return;}'
            . 'table.querySelectorAll("tbody tr").forEach(function(row){'
            . 'if((row.textContent||"").indexOf(cfg.moduleId)===-1){return;}'
            . 'var cell=row.querySelectorAll("td")[dateIdx];'
            . 'if(!cell||cell.querySelector("a[href*=\'tobasket\']")){return;}'
            . 'cell.setAttribute("data-hcaig-partner-demo","1");'
            . 'while(cell.firstChild){cell.removeChild(cell.firstChild);}'
            . 'if(cfg.demoEnded){cell.appendChild(document.createTextNode(cfg.demoEndedText+" "));}'
            . 'else if(cfg.dateLabel){cell.appendChild(document.createTextNode(cfg.dateLabel+" "));}'
            . 'var link=document.createElement("a");'
            . 'link.href=cfg.buyUrl;'
            . 'link.target="_blank";'
            . 'link.rel="noopener noreferrer";'
            . 'link.textContent=cfg.buyText;'
            . 'cell.appendChild(link);'
            . '});'
            . '});'
            . '})();</script>',
            false,
            \Bitrix\Main\Page\AssetLocation::AFTER_JS
        );
    }
}
