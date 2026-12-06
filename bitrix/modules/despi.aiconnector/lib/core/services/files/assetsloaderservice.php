<?php



namespace Despi\Aiconnector\Core\Services\Files;

use Bitrix\Main\Application;
use \Bitrix\Main\Page\Asset;

class AssetsLoaderService
{
	private ModuleFilesService $moduleFiles;
	private string $assetsDir;
	private string $targetAssetsDir;
	private string $relativeTargetAssetsDir;
	
	private array $log = [];

	public function __construct(string $appId)
	{
		$this->log[] = "Constructor initialized with appId: {$appId}";
		$this->moduleFiles = ModuleFilesService::getInstance();
		$this->assetsDir = $this->moduleFiles->getModuleDir() . '/assets/' . $appId . '/';

		$this->relativeTargetAssetsDir = '/' . $this->moduleFiles->getModuleCoreType() . '/js/' . 'despi.aiconnector' . '/assets/' . $appId . '/';

		$this->targetAssetsDir = Application::getDocumentRoot() . $this->relativeTargetAssetsDir;
		$this->log[] = "Target assets directory set to: {$this->targetAssetsDir}";

		$this->checkAssets();
	}

	private function checkAssets(): void
	{
		$this->log[] = "Checking assets...";
		if (!is_dir($this->targetAssetsDir)) {
			$this->log[] = "Target assets directory does not exist, creating...";
			if (!mkdir($this->targetAssetsDir, 0775, true)) {
				$this->log[] = "Failed to create target assets directory";
				throw new \Exception('Failed to create target assets directory');
			}
			$this->log[] = "Target assets directory created successfully";
		}

		if (!is_dir($this->assetsDir)) {
			$this->log[] = "Assets directory not found at {$this->assetsDir}";
			throw new \Exception('Assets directory not found');
		}

		
		$jsFiles = glob($this->assetsDir . '*.js');
		if (empty($jsFiles)) {
			$this->log[] = "No JS files found in assets directory";
			throw new \Exception('No JS files found in assets directory');
		}
		$this->log[] = "Found " . count($jsFiles) . " JS files";

		
		$cssFiles = glob($this->assetsDir . '*.css');
		if (empty($cssFiles)) {
			$this->log[] = "No CSS files found in assets directory";
			throw new \Exception('No CSS files found in assets directory');
		}
		$this->log[] = "Found " . count($cssFiles) . " CSS files";

		
		$needUpdate = false;
		
		
		foreach ($jsFiles as $sourceFile) {
			$fileName = basename($sourceFile);
			$targetFile = $this->targetAssetsDir . $fileName;
			
			if (!file_exists($targetFile) || filemtime($sourceFile) > filemtime($targetFile)) {
				$this->log[] = "JS file {$fileName} needs updating";
				$needUpdate = true;
				break;
			}
		}
		
		
		if (!$needUpdate) {
			foreach ($cssFiles as $sourceFile) {
				$fileName = basename($sourceFile);
				$targetFile = $this->targetAssetsDir . $fileName;
				
				if (!file_exists($targetFile) || filemtime($sourceFile) > filemtime($targetFile)) {
					$this->log[] = "CSS file {$fileName} needs updating";
					$needUpdate = true;
					break;
				}
			}
		}

		
		if ($needUpdate) {
			$this->log[] = "Assets need updating, initiating copy process";
			$this->copyAssets();
		} else {
			$this->log[] = "All assets are up to date, no copying needed";
		}
	}

	private function copyAssets(): void
	{
		$this->log[] = "Starting assets copy process";
		
		$jsFiles = glob($this->targetAssetsDir . '*.js') ?: [];
		$jsFilesCount = count($jsFiles);
		foreach ($jsFiles as $file) {
			if (is_file($file)) {
				unlink($file);
				$this->log[] = "Deleted JS file: {$file}";
			} else {
				$this->log[] = "Failed to delete JS file: {$file} (not a file)";
			}
		}
		$this->log[] = "Deleted {$jsFilesCount} existing JS files";

		
		$cssFiles = glob($this->targetAssetsDir . '*.css') ?: [];
		$cssFilesCount = count($cssFiles);
		foreach ($cssFiles as $file) {
			if (is_file($file)) {
				unlink($file);
				$this->log[] = "Deleted CSS file: {$file}";
			} else {
				$this->log[] = "Failed to delete CSS file: {$file} (not a file)";
			}
		}
		$this->log[] = "Deleted {$cssFilesCount} existing CSS files";

		
		$sourceJsFiles = glob($this->assetsDir . '*.js') ?: [];
		foreach ($sourceJsFiles as $sourceFile) {
			$fileName = basename($sourceFile);
			$targetFile = $this->targetAssetsDir . $fileName;
			
			if(CopyDirFiles($sourceFile, $targetFile)) {
				$this->log[] = "Copied JS file: {$fileName}";
			} else {
				$this->log[] = "Failed to copy JS file: {$fileName}";
			}
		}
		
		
		$sourceCssFiles = glob($this->assetsDir . '*.css') ?: [];
		foreach ($sourceCssFiles as $sourceFile) {
			$fileName = basename($sourceFile);
			$targetFile = $this->targetAssetsDir . $fileName;
			
			if(CopyDirFiles($sourceFile, $targetFile)) {
				$this->log[] = "Copied CSS file: {$fileName}";
			} else {
				$this->log[] = "Failed to copy CSS file: {$fileName}";
			}
		}
		
		$this->log[] = "Completed copying all files from {$this->assetsDir} to {$this->targetAssetsDir}";
	}

	





	private function assetUrl(string $fileName): string
	{
		$relativePath = $this->relativeTargetAssetsDir . $fileName;
		$mtime = @filemtime($this->targetAssetsDir . $fileName);
		$version = $mtime !== false ? (string)$mtime : '0';

		return $relativePath . '?v=' . $version;
	}

	public function loadCss(): void
	{
		$this->log[] = "Loading CSS files";
		$cssFile = $this->targetAssetsDir . 'index.css';
		if (!file_exists($cssFile)) {
			$this->log[] = "CSS file index.css not found";
			throw new \Exception('CSS file index.css not found');
		}

		$relativePath = $this->assetUrl('index.css');
		Asset::getInstance()->addString('<link rel="stylesheet" href="' . $relativePath . '">');
		$this->log[] = "Added CSS file: {$relativePath}";
	}

	public function loadJs(): void
	{
		$this->log[] = "Loading JS files";
		$jsFile = $this->targetAssetsDir . 'index.js';
		if (!file_exists($jsFile)) {
			$this->log[] = "JS file index.js not found";
			throw new \Exception('JS file index.js not found');
		}
		
		$relativePath = $this->relativeTargetAssetsDir . 'index.js';
		
		
		
		
		
		
		
		$entryId = preg_replace('/[^a-z0-9]+/i', '-', trim($relativePath, '/'));
		$src = json_encode($this->assetUrl('index.js'), JSON_UNESCAPED_SLASHES);
		$bootstrap = '<script>(function(){'
			. 'var id=' . json_encode($entryId) . ';'
			. 'if(document.getElementById(id)){return;}'
			. 'var s=document.createElement("script");'
			. 's.id=id;s.type="module";s.src=' . $src . ';'
			. '(document.head||document.documentElement).appendChild(s);'
			. '})();</script>';
		Asset::getInstance()->addString($bootstrap);
		$this->log[] = "Added JS module bootstrap: {$relativePath}";
	}
	
	public function getJsIndexFilePath(): string
	{
		return $this->assetUrl('index.js');
	}

	public function getCssIndexFilePath(): string
	{
		return $this->assetUrl('index.css');
	}

	
	public function getReport(): array
	{
		return $this->log;
	}
}
