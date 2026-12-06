<?php



namespace Despi\Aiconnector\Core\Services\Files;




class ModuleFilesService
{
    private static ?self $instance = null;
    private string $moduleDir;
    private string $libDir;

    private function __construct()
    {
        
        $coreDir = dirname(__FILE__, 3);
        $this->libDir = dirname($coreDir);
        $this->moduleDir = dirname($this->libDir);
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        
        return self::$instance;
    }
    
    public function getModuleDir(): string
    {
        return $this->moduleDir;
    }

    public function getModuleCoreType(): string
    {
        return mb_strpos($this->moduleDir, '/local/modules/') !== false ? 'local' : 'bitrix';
    }
    
    public function getLibDir(): string
    {
        return $this->libDir;
    }
    
    public function getAdminAppsDir(string $appId = null): string
    {
        $adminAppsDir = $this->libDir . '/adminapps';
        
        if ($appId !== null) {
            return $adminAppsDir . '/' . $appId;
        }
        
        return $adminAppsDir;
    }
    
    public function getPagesDir(string $appId): string
    {
        return $this->getAdminAppsDir($appId) . '/pages';
    }
    
}
