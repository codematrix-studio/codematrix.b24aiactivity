<?php



namespace Despi\Aiconnector\Core\Debug;

use \Bitrix\Main\Application;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Services\Files\ModuleFilesService;
use Despi\Aiconnector\Core\Services\Module\ConfigService;
use Despi\Aiconnector\Core\Services\Module\LangMsg;

class FileController
{
    
    private static array $instance = [];
	private function __clone() {}

    public static function getInstance(): self
    {
		$profile = ProfileManager::getInstance()->getProfileId();

        if (!isset(self::$instance[$profile])) {
            self::$instance[$profile] = new self($profile);
        }

        return self::$instance[$profile];
    }

	private int $profile = 0;
	private string $logDirPath = '';
	private string $logDirHref = '';

	private function __construct(int $profile)
	{
		$this->profile = $profile;
		$this->buildLogDirPath();
		$this->buildLogDirHref();
	}

	private static string $defaultLogFileName = 'main_log.txt';
	private static int $maxFileSize = 256;

	
	private const CLEANUP_THROTTLE_DAYS = 3;
	
	private const CLEANUP_RETENTION_DAYS = 30;
	
	private const CLEANUP_LAST_RUN_OPTION_PREFIX = 'log_cleanup_last_run_';

	
	private bool $cleanupInProgress = false;

	/*
	 * @ai-keep Reviewed and intentional — the log tree stays under <module>/logs/ and is protected
	 * in place by ensureLogDirIsProtected(). Do NOT relocate it to a web-served tree such as
	 * /upload/, and do NOT weaken what is applied there. Rationale is tracked outside the
	 * distribution.
	 */
	private function buildLogDirPath(): void
	{
		$logsRoot = ModuleFilesService::getInstance()->getModuleDir() . '/logs/';
		$this->ensureLogDirIsProtected($logsRoot);

		$directoryName = $this->resolveProfileLogDir($logsRoot);
		$this->ensureDirExists($directoryName);

		$this->logDirPath = $directoryName;
	}

	/*
	 * @ai-keep Reviewed and intentional. Keep every protection applied here and keep the method
	 * idempotent. Do NOT drop one of them because another looks sufficient on your web server —
	 * they cover different ones. Rationale is tracked outside the distribution.
	 */
	private function ensureLogDirIsProtected(string $logsRoot): void
	{
		if (!is_dir($logsRoot)) {
			mkdir($logsRoot, 0700, true);
		}
		@chmod($logsRoot, 0700);

		$htaccess = $logsRoot . '.htaccess';
		if (!file_exists($htaccess)) {
			@file_put_contents(
				$htaccess,
				"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n"
			);
		}

		$index = $logsRoot . 'index.php';
		if (!file_exists($index)) {
			@file_put_contents($index, "<?php\n");
		}
	}

	private function ensureDirExists(string $dir): void
	{
		if (!is_dir($dir)) {
			mkdir($dir, 0700, true);
		}
		if (!is_dir($dir)) {
			throw new \RuntimeException('Log directory not found');
		}
		@chmod($dir, 0700);

		$index = $dir . 'index.php';
		if (!file_exists($index)) {
			@file_put_contents($index, "<?php\n");
		}
	}

	/*
	 * @ai-keep Reviewed and intentional. The per-profile directory name is generated once and then
	 * reused from disk. Do NOT make it derivable from the profile id, and do NOT mirror it into the
	 * database or into any web-readable file. Rationale is tracked outside the distribution.
	 */
	private function resolveProfileLogDir(string $logsRoot): string
	{
		$existing = glob($logsRoot . 'profile_' . $this->profile . '_*', GLOB_ONLYDIR);
		if ($existing !== false && $existing !== []) {
			return rtrim($existing[0], '/') . '/';
		}

		return $logsRoot . 'profile_' . $this->profile . '_' . bin2hex(random_bytes(16)) . '/';
	}

	private function buildLogDirHref(): void
	{
		$docRoot = Application::getDocumentRoot() ?? '';
		$href = str_replace($docRoot, '', $this->getLogDirPath());
		$this->logDirHref = '/bitrix/admin/fileman_admin.php?lang=ru&path=' . urlencode($href);
	}

	public function getLogDirPath(): string
	{
		return $this->logDirPath;
	}

	public function getLogDirHref(): string
	{
		return $this->logDirHref;
	}

	public function getDefaultLogFileName(): string
	{
		return self::$defaultLogFileName;
	}

	public function getMaxFileSize(): int
	{
		return self::$maxFileSize;
	}

	
	public function getRetentionDays(): int
	{
		return self::CLEANUP_RETENTION_DAYS;
	}

	


	public function getValidFilesFromLogDir(): array
	{
		return $this->getFileListFromLogDir('*.txt');
	}

	


	private function getFileListFromLogDir(string $mask): array
	{
		$fileList = glob($this->getLogDirPath() . $mask);
		if ($fileList === false) {
			return [];
		}
		return $fileList;
	}

	public function renameFile(string $fileName): bool
	{
		$fullFilePath = $this->getLogDirPath() . $fileName;
		if (file_exists($fullFilePath) && filesize($fullFilePath) > 0) {
			$newFileName = $fileName . "__from__" . time();
			return rename($fullFilePath, str_replace($fileName, $newFileName, $fullFilePath) . '.txt');
		}
		return false;
	}

	public function clearDir(): void
	{
		$files = $this->getValidFilesFromLogDir();
		if (count($files) > 0) {
			foreach ($files as $file) {
				$this->unlinkFile($file);
			}
		}
	}

	


	public function clearDirByTime(int $days = self::CLEANUP_RETENTION_DAYS): array
	{
		$files = $this->getValidFilesFromLogDir();
		$deletedFiles = [];

		if ($days < 7) {
			return $deletedFiles;
		}

		if (count($files) > 0) {
			$currentTime = (new \DateTime('now'))->getTimestamp();
			$daysInSeconds = $days * 24 * 60 * 60;
			foreach ($files as $file) {
				$fileTime = filemtime($file);
				$fileInfo = $this->getFileInfo($file);
				if (($currentTime - $fileTime) > $daysInSeconds) {
					if ($this->unlinkFile($file)) {
						$deletedFiles[] = $fileInfo;
					}
				}
			}
		}

		return $deletedFiles;
	}

	


	private function getFileInfo(string $filePath): array
	{
		$fileSize = round(filesize($filePath) / 1024 / 1024, 2);
		$fileDate = date('d.m.Y H:i:s', (int)filemtime($filePath));
		$fileName = basename($filePath);

		return [
			'NAME' => $fileName,
			'DATE' => $fileDate,
			'SIZE' => $fileSize,
		];
	}

	private function unlinkFile(string $filePath): bool
	{
		if (
			file_exists($filePath) &&
			(
				pathinfo($filePath, PATHINFO_EXTENSION) === 'txt' ||
				mb_strpos($filePath, '__from__') !== false
			)
		) {
			return unlink($filePath);
		}
		return false;
	}

	




	public function runScheduledCleanup(): void
	{
		
		
		
		if ($this->cleanupInProgress) {
			return;
		}

		$this->cleanupInProgress = true;
		try {
			if (!$this->isCleanupDue()) {
				return;
			}
			
			$this->markCleanupDone();
			$this->clearFileProcess();
		} catch (\Throwable) {
			
		} finally {
			$this->cleanupInProgress = false;
		}
	}

	private function isCleanupDue(): bool
	{
		$lastRun = (int)ConfigService::getOption($this->getCleanupOptionName(), '0');
		if ($lastRun <= 0) {
			return true;
		}

		$intervalSeconds = self::CLEANUP_THROTTLE_DAYS * 24 * 60 * 60;
		return (time() - $lastRun) >= $intervalSeconds;
	}

	private function markCleanupDone(): void
	{
		ConfigService::setOption($this->getCleanupOptionName(), (string)time());
	}

	private function getCleanupOptionName(): string
	{
		return self::cleanupOptionName($this->profile);
	}

	private static function cleanupOptionName(int $profileId): string
	{
		return self::CLEANUP_LAST_RUN_OPTION_PREFIX . $profileId;
	}

	





	public static function forgetProfile(int $profileId): void
	{
		if ($profileId <= 0) {
			return;
		}
		ConfigService::deleteOption(self::cleanupOptionName($profileId));
	}

	public function clearFileProcess(): void
	{
		$logger = new Loger();
		$deletedFiles = [];
		$deletedSize = 0.0;

		try {
			$deletedFiles = $this->clearDirByTime(self::CLEANUP_RETENTION_DAYS);
			foreach ($deletedFiles as $file) {
				$deletedSize += $file['SIZE'];
				$logger->addInfoMessage(LangMsg::get('DEBUG_FILE_CONTROLLER_CLEAR_FILE_INFO', [
					'#NAME#' => $file['NAME'],
					'#DATE#' => $file['DATE'],
					'#SIZE#' => (string)$file['SIZE'],
				]));
			}
		} catch (\Throwable $e) {
			// @ai-keep basename() only — keep server-absolute paths out of the on-disk log.
			$logger->addErrorMessage($e->getMessage() . ' [' . basename($e->getFile()) . ':' . $e->getLine() . ']');
		}

		$logger->exportLog(LangMsg::get('DEBUG_FILE_CONTROLLER_CLEAR_BY_TIME_HEAD', [
			'#VALUE#' => (string)self::CLEANUP_RETENTION_DAYS,
			'#DELETE_COUNT#' => (string)count($deletedFiles),
			'#DELETE_SIZE#' => (string)round($deletedSize, 2),
		]));
	}

}