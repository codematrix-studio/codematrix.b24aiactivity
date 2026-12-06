<?php


namespace Despi\Aiconnector\Core\Debug;

class Reader
{
    








    public static function parseLogFile(string $logFileName): array|false
    {
		$fileLog = new File($logFileName);
		$fileContent = $fileLog->getContent();
		$arrLog = [];

		if (!empty($fileContent)) {
			$fileParseMessages = explode('<<<>>>', $fileContent);
			array_pop($fileParseMessages);

			$fileParseMessages = array_reverse($fileParseMessages);
			foreach ($fileParseMessages as $k => $message) {
				$parseMessage = explode("\n", $message);
				if (empty($parseMessage[0])) {
					array_shift($parseMessage);
				}
				array_pop($parseMessage);

				$headParts = explode('>>>', $parseMessage[0] ?? '');

				$messages = [];
				$hasErrors = false;
				$hasWarnings = false;
				$hasSuccess = false;

				foreach ($parseMessage as $j => $subMsg) {
					if ($j === 0) {
						continue;
					}

					$subParts = explode('>>>', $subMsg);
					$type = trim($subParts[1] ?? '');
					$messages[] = [
						'TEXT' => str_replace('///n', "\n", trim($subParts[0])),
						'TYPE' => $type
					];

					switch ($type) {
						case 'error':
							$hasErrors = true;
							break;
						case 'warning':
							$hasWarnings = true;
							break;
						case 'success':
							$hasSuccess = true;
							break;
					}
				}

				$logType = 'info';
				if ($hasErrors) {
					$logType = 'error';
				} else if ($hasWarnings) {
					$logType = 'warning';
				} else if ($hasSuccess) {
					$logType = 'success';
				}

				$arrLog[$k] = [
					'DATE' => trim($headParts[1] ?? ''),
					'HEAD' => trim($headParts[0]),
					'MESSAGES' => $messages,
					'HAS_ERRORS' => $hasErrors,
					'HAS_WARNINGS' => $hasWarnings,
					'HAS_SUCCESS' => $hasSuccess,
					'TYPE' => $logType
				];
			}
		} else {
			$arrLog = [
				[
					'DATE' => '',
					'HEAD' => ''
				]
			];
		}

		return !empty($arrLog) ? $arrLog : false;
    }
		
	





	public static function getFileList(int $limit = 50): array
	{
		$result = [];
		foreach (self::getFileNameList($limit) as $fileName) {
			$result[] = self::summarizeFile($fileName);
		}

		usort($result, static function (array $a, array $b): int {
			return $b['TIMESTAMP'] - $a['TIMESTAMP'];
		});

		return $result;
	}

	





	public static function getFileNameList(int $limit = 50): array
	{
		$fileController = FileController::getInstance();

		$logFiles = $fileController->getValidFilesFromLogDir();
		if (empty($logFiles)) {
			return [];
		}

		usort($logFiles, static function (string $a, string $b): int {
			return (int)filemtime($b) - (int)filemtime($a);
		});
		$logFiles = array_slice($logFiles, 0, $limit);

		$names = array_map(static fn(string $path): string => basename($path), $logFiles);

		$defaultLogFileName = $fileController->getDefaultLogFileName();
		if (!in_array($defaultLogFileName, $names, true)
			&& file_exists($fileController->getLogDirPath() . $defaultLogFileName)
		) {
			array_unshift($names, $defaultLogFileName);
		}

		return $names;
	}

	





	public static function summarizeFile(string $fileName): array
	{
		$fileController = FileController::getInstance();
		$isDefault = $fileName === $fileController->getDefaultLogFileName();
		$fullPath = $fileController->getLogDirPath() . $fileName;

		$fileTime = 0;
		$content = '';
		if ($fileName !== '' && is_file($fullPath)) {
			$fileTime = (int)filemtime($fullPath);
			$content = (string)file_get_contents($fullPath);
		}

		return [
			'NAME' => $fileName,
			'IS_DEFAULT' => $isDefault,
			'DATE' => $fileTime > 0 ? date('d.m.Y H:i:s', $fileTime) : '',
			'TIMESTAMP' => $isDefault ? time() : $fileTime,
		] + self::summarizeContent($content);
	}

	






	public static function summarizeContent(string $content): array
	{
		$summary = [
			'SIZE' => strlen($content),
			'ENTRIES' => 0,
			'ERRORS' => 0,
			'WARNINGS' => 0,
			'SUCCESS' => 0,
			'FIRST_DATE' => '',
			'LAST_DATE' => '',
		];
		if ($content === '') {
			return $summary;
		}

		$blocks = explode('<<<>>>', $content);
		array_pop($blocks);

		foreach ($blocks as $block) {
			$lines = explode("\n", $block);
			if (empty($lines[0])) {
				array_shift($lines);
			}
			array_pop($lines);

			$headParts = explode('>>>', $lines[0] ?? '');
			$date = trim($headParts[1] ?? '');

			$hasErrors = false;
			$hasWarnings = false;
			$hasSuccess = false;
			foreach ($lines as $j => $line) {
				if ($j === 0) {
					continue;
				}
				$lineParts = explode('>>>', $line);
				switch (trim($lineParts[1] ?? '')) {
					case 'error':
						$hasErrors = true;
						break;
					case 'warning':
						$hasWarnings = true;
						break;
					case 'success':
						$hasSuccess = true;
						break;
				}
			}

			$summary['ENTRIES']++;
			if ($hasErrors) {
				$summary['ERRORS']++;
			} elseif ($hasWarnings) {
				$summary['WARNINGS']++;
			} elseif ($hasSuccess) {
				$summary['SUCCESS']++;
			}

			if ($date !== '') {
				if ($summary['FIRST_DATE'] === '') {
					$summary['FIRST_DATE'] = $date;
				}
				$summary['LAST_DATE'] = $date;
			}
		}

		return $summary;
	}

	




	public static function formatPlainText(string $logFileName): string
	{
		$entries = self::parseLogFile($logFileName);
		if ($entries === false) {
			return '';
		}

		$chunks = [];
		foreach ($entries as $entry) {
			if (!isset($entry['MESSAGES']) && $entry['DATE'] === '' && $entry['HEAD'] === '') {
				continue;
			}

			$lines = [];
			$lines[] = $entry['DATE'] . '  [' . strtoupper($entry['TYPE'] ?? 'info') . ']  ' . $entry['HEAD'];
			foreach ($entry['MESSAGES'] ?? [] as $message) {
				$type = $message['TYPE'] !== '' ? $message['TYPE'] : 'info';
				$prefix = '    [' . $type . '] ';
				$indent = str_repeat(' ', strlen($prefix));
				$textLines = explode("\n", $message['TEXT']);
				foreach ($textLines as $n => $textLine) {
					$lines[] = ($n === 0 ? $prefix : $indent) . rtrim($textLine, "\r");
				}
			}
			$chunks[] = implode("\n", $lines);
		}

		return $chunks === [] ? '' : implode("\n\n", $chunks) . "\n";
	}
}
