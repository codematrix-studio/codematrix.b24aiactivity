<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Config\Option;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\IO\File;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Security\Random;

Loc::loadMessages(__FILE__);

class yurich_bxmcp extends CModule
{
    public const MODULE_ID = 'yurich.bxmcp';
    public $MODULE_ID = 'yurich.bxmcp';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;

    public function __construct()
    {
        $arModuleVersion = [];
        include(__DIR__ . '/version.php');

        $this->MODULE_VERSION = $arModuleVersion['VERSION'] ?? '1.0.0';
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'] ?? '2026-10-21';
        $this->MODULE_NAME = Loc::getMessage('MCP_GATEWAY_MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('MCP_GATEWAY_MODULE_DESC');
        $this->PARTNER_NAME = Loc::getMessage('MCP_GATEWAY_PARTNER_NAME');
        $this->PARTNER_URI = 'https://yurich.dev';
    }

    public function DoInstall()
    {
        global $APPLICATION;

        if (PHP_VERSION_ID < 80200) {
            $APPLICATION->ThrowException(Loc::getMessage('MCP_ERR_PHP_VERSION', ['#VERSION#' => PHP_VERSION]));
            return false;
        }
        if (!CheckVersion(ModuleManager::getVersion('main'), '20.0.0')) {
            $APPLICATION->ThrowException(Loc::getMessage('MCP_ERR_MAIN_VERSION'));
            return false;
        }

        ModuleManager::registerModule($this->MODULE_ID);

        // Generate initial secure 64-character HMAC secret key
        $existingSecret = Option::get($this->MODULE_ID, 'secret_key', '');
        if (empty($existingSecret)) {
            $newSecret = bin2hex(random_bytes(32));
            Option::set($this->MODULE_ID, 'secret_key', $newSecret);
            Option::set($this->MODULE_ID, 'replay_window', '60');
            Option::set($this->MODULE_ID, 'log_enabled', 'Y');
        }

        $this->InstallFiles();

        // The service user whose name the assistant's changes carry
        try {
            if (\Bitrix\Main\Loader::includeModule($this->MODULE_ID)) {
                \Mcp\Gateway\Service\ActorService::ensureAssistantUser();
            }
        } catch (\Throwable $e) {
            // created on the first change instead
        }

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('MCP_INSTALL_TITLE'),
            __DIR__ . '/step.php'
        );
        return true;
    }

    public function DoUninstall()
    {
        global $APPLICATION, $step;

        $step = (int)$step;
        if ($step < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('MCP_UNINSTALL_TITLE'),
                __DIR__ . '/unstep1.php'
            );
        } elseif ($step === 2) {
            $saveData = ($_REQUEST['savedata'] ?? 'N') === 'Y';
            if (!$saveData) {
                // nothing of the module stays active: its service user is switched off with the settings
                try {
                    if (\Bitrix\Main\Loader::includeModule($this->MODULE_ID)) {
                        \Mcp\Gateway\Service\ActorService::deactivateAssistantUser();
                    }
                } catch (\Throwable $e) {
                    // the settings are removed anyway; the user has no groups and no known password
                }
                try {
                    if (\Bitrix\Main\Loader::includeModule($this->MODULE_ID)) {
                        \Mcp\Gateway\Service\RedirectService::uninstall();
                    }
                } catch (\Throwable $e) {
                    // nothing of the redirects stays active: the handler goes with the module
                }
                // which user the module created stays known, so a reinstall takes it back and never a
                // stranger's account with the same login
                $mark = (string)Option::get($this->MODULE_ID, 'assistant_user_mark', '');
                Option::delete($this->MODULE_ID);
                if ((int)$mark > 0) {
                    Option::set($this->MODULE_ID, 'assistant_user_mark', $mark);
                }
            }

            $this->UnInstallFiles();
            ModuleManager::unRegisterModule($this->MODULE_ID);

            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('MCP_UNINSTALLED_TITLE'),
                __DIR__ . '/unstep2.php'
            );
        }
        return true;
    }

    public function InstallFiles()
    {
        $docRoot = $_SERVER['DOCUMENT_ROOT'];

        // Copy standalone API endpoint /api/mcp/execute.php
        $targetDir = $docRoot . '/api/mcp';
        if (!Directory::isDirectoryExists($targetDir)) {
            Directory::createDirectory($targetDir);
        }
        CopyDirFiles(__DIR__ . '/../api/mcp', $targetDir, true, true);

        // Copy route file to /local/routes/ if local directory exists
        $localRoutes = $docRoot . '/local/routes';
        if (Directory::isDirectoryExists($localRoutes)) {
            CopyDirFiles(__DIR__ . '/routes', $localRoutes, true, true);
        }

        return true;
    }

    public function UnInstallFiles()
    {
        $docRoot = $_SERVER['DOCUMENT_ROOT'];

        // Remove only the files this module installed, never whole folders that may hold the owner's files
        foreach (['execute.php', 'pair.php'] as $file) {
            $installed = $docRoot . '/api/mcp/' . $file;
            $shipped = __DIR__ . '/../api/mcp/' . $file;
            if (is_file($installed) && is_file($shipped) && md5_file($installed) === md5_file($shipped)) {
                @unlink($installed);
            } elseif (is_file($installed)) {
                // Edited by the owner (or from another version): keep a copy aside instead of deleting silently
                @rename($installed, $installed . '.mcp_removed_' . date('Ymd_His'));
            }
        }
        // Folders go only when empty
        @rmdir($docRoot . '/api/mcp');
        @rmdir($docRoot . '/api');

        // Remove the route file only if it is still the one we installed
        $routeFile = $docRoot . '/local/routes/api.php';
        if (is_file($routeFile) && md5_file($routeFile) === md5_file(__DIR__ . '/routes/api.php')) {
            @unlink($routeFile);
        }
        return true;
    }
}
