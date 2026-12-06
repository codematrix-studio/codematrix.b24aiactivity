<?
namespace Arturgolubev\Chatgpt; //1.0.0

use \Bitrix\Main\Loader;

class Safety {
	static function makeSavePath($path){
		$path = str_replace(array('../', '..\\', "\0", ".."), '', $path);
		$path = preg_replace('#[\\\/]+#', '/', $path);
		return $path;
	}

	static function getRemoteFile($link){
		$data = false;

		$http = new \Bitrix\Main\Web\HttpClient([
			'redirect' => true,
			'redirectMax' => 3,
			'socketTimeout' => 5,
			'streamTimeout' => 10,
			'bodyLengthMax' => 20 * 1024 * 1024,
			'privateIp' => false,
			'disableSslVerification' => false,
		]);

		$http->get($link);

		if($http->getStatus() == 200){
			$data = $http->getResult();
		}

		return $data;
	}

	static function sanitizeHtml($html){
		$sanitizer = new \CBXSanitizer();
		$sanitizer->SetLevel(\CBXSanitizer::SECURE_LEVEL_LOW);
		return $sanitizer->SanitizeHtml($html);
	}
}