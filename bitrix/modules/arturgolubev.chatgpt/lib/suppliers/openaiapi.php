<?
namespace Arturgolubev\Chatgpt\Suppliers;

use \Bitrix\Main\Loader,
    \Bitrix\Main\Localization\Loc,
	\Bitrix\Main\Web\Json;

use \Arturgolubev\Chatgpt\Unitools as UTools,
    \Arturgolubev\Chatgpt\Tools, 
    \Arturgolubev\Chatgpt\Suppliers\ChatGpt;

class OpenaiApi {
    static function callOpenaiApi($message, $options){
		$result = [];

		$apiKey = trim(UTools::getSetting('openai_compatible_api_key'));
        $baseUrl = trim(UTools::getSetting('openai_compatible_base_link'));

		if(!$apiKey){
			$error = 1;
			$result['result']['error']['message'] = Loc::getMessage('ARTURGOLUBEV_CHATGPT_GENERAL_ERROR').' '.Loc::getMessage('ARTURGOLUBEV_CHATGPT_GENERAL_NO_API_KEY_ERROR');
		}

		if(!$error){
			if(\CArturgolubevChatgpt::DEBUG){
				$result = self::getDebug();
			}else{
				$url = $baseUrl."/chat/completions";
				$data = self::_getCallData($message, $options);
				
				Tools::writeModuleDebug(false, 'gpt chat get', $data);
				
				foreach(GetModuleEvents(\CArturgolubevChatgpt::MODULE_ID, "modifyFinalDataBeforeSendRequest", true) as $arEvent)
					ExecuteModuleEventEx($arEvent, ['openaiapi', &$apiKey, &$url, &$data, $options]);

				$headers = [
					"Accept: application/json" ,
					"Content-Type: application/json" ,
					"Authorization: Bearer " . $apiKey
				];

				$curl = curl_init();
				curl_setopt($curl, CURLOPT_URL, $url);
				curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, Tools::getTimeout()); 
				curl_setopt($curl, CURLOPT_TIMEOUT, Tools::getTimeout());
				curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
				// curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
				// curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);

				curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

				curl_setopt($curl, CURLOPT_POST, 1);
				curl_setopt($curl, CURLOPT_POSTFIELDS, Json::Encode($data));
				
				$baseResult = curl_exec($curl);
				
				$result["error"] = curl_error($curl);
				$result["error_no"] = curl_errno($curl);
				$result["header"] = curl_getinfo($curl);

				curl_close($curl);

				if($baseResult){
					if(UTools::isHtmlPage($baseResult)){
						$result['result']['error']['message'] = $baseResult;
					}else{
						$result["result"] = Json::Decode($baseResult);
					}
				}else{
					$result['result']['error']['message'] = '['.$result['header']['http_code'].'] '.(($result["error"]) ? $result["error"] : 'Empty answer.');
				}

				Tools::writeModuleDebug(false, 'gpt chat result', $result);
			}
		}
		
		$result = Tools::prepareResult($options, $result);

		return $result;
	}

        static function _getCallData($message, $options){
            $data = [];

            if(is_array($options['files']) && count($options['files'])){
                $content = [
                    ['type' => 'text', 'text' => $message],
                ];

                foreach($options['files'] as $file_link){
                    $fileData = ChatGpt::getFileDataForSend($file_link);
                    if($fileData){
                        $content[] = ['type' => 'image_url', 'image_url' => ['url' => $fileData]];
                    }
                }
            }else{
                $content = $message;
            }

            $messages = [
                ["role" => 'user', "content" => $content]
            ];

            $data = [
                "messages" => $messages,
                "model" => UTools::getSetting('openai_compatible_model'),
                'temperature' => floatval(UTools::getSetting('openai_compatible_temperature')),
            ];
            
            return $data;
        }

        

    static function callOpenaiImageApi($message, $options){
        $result = [];

        $apiKey = trim(UTools::getSetting('openai_compatible_api_key'));
        $baseUrl = trim(UTools::getSetting('openai_compatible_base_link'));
        
		if(!$apiKey){
			$error = 1;
			$result['result']['error']['message'] = Loc::getMessage('ARTURGOLUBEV_CHATGPT_GENERAL_ERROR').' '.Loc::getMessage('ARTURGOLUBEV_CHATGPT_GENERAL_NO_API_KEY_ERROR');
		}

        if(!$error){
            $isEdit = ($options['input']['operation'] == 'IMAGE_EDIT');
            $data = self::_getImageCallData($message, $options);

            if($isEdit && !$data['image']){
                $error = 1;
                $result['result']['error']['message'] = Loc::getMessage('ARTURGOLUBEV_CHATGPT_GENERAL_EMPTY_FIELD_IMAGE_EDIT_EMPTY');
            }
        }

        if(!$error){
            $debugData = $data;
            if($isEdit){
                $debugData['image'] = '[image data omitted]';
            }
            Tools::writeModuleDebug(false, 'gpt image get', $debugData);

            $url = ($isEdit) ? $baseUrl."/images/edits" : $baseUrl."/images/generations";

            foreach(GetModuleEvents(\CArturgolubevChatgpt::MODULE_ID, "modifyFinalDataBeforeSendRequest", true) as $arEvent)
                ExecuteModuleEventEx($arEvent, ['openaiapi', &$apiKey, &$url, &$data, $options]);

            $curl = curl_init();

            curl_setopt($curl, CURLOPT_POST, 1);

            if($isEdit){
                $headers = [
                    "Authorization: Bearer " . $apiKey
                ];

                curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
            }else{
                $headers = [
                    "Accept: application/json",
                    "Content-Type: application/json",
                    "Authorization: Bearer ".$apiKey
                ];

                curl_setopt($curl, CURLOPT_POSTFIELDS, Json::Encode($data));
            }

            // echo '<pre>'; print_r($url); echo '</pre>';
            // echo '<pre>'; print_r($data); echo '</pre>';
            // die();

            curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($curl, CURLOPT_URL, $url);

            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, Tools::getTimeout());
            curl_setopt($curl, CURLOPT_TIMEOUT, Tools::getTimeout());

            $baseResult = curl_exec($curl);

            $result["error"] = curl_error($curl);
            $result["error_no"] = curl_errno($curl);
            $result["header"] = curl_getinfo($curl);

            curl_close($curl);


            // echo '<pre>'; print_r($baseResult); echo '</pre>';
            if($baseResult){
                if(UTools::isHtmlPage($baseResult)){
                    $result['result']['error']['message'] = $baseResult;
                }else{
                    $result["result"] = Json::Decode($baseResult);
                }
            }else{
                $result['result']['error']['message'] = '['.$result['header']['http_code'].'] '.(($result["error"]) ? $result["error"] : 'Empty answer.');
            }

            Tools::writeModuleDebug(false, 'gpt image result', $result);
        }

        $result = Tools::prepareResult($options, $result);

        if(!$result['prepared']['error']){
            $output_format = ($options['output_format'] ? $options['output_format'] : $options['input']['output_format']);

            $image_url = ChatGpt::prepareImageOutput($result['result']['data'][0], $output_format);

            if($image_url){
                $result['prepared']['image'] = $image_url;
			}else{
				$result['result']['error']['message'] = 'Image not found in response';
				$result = Tools::prepareResult($options, $result);
			}
        }

        return $result;
    }

        static function _getImageCallData($message, $options){
            $data = [
                'model' => UTools::getSetting('openai_compatible_image_model'),
                'prompt' => $message,
                'n' => 1,
            ];

            $paramsList = ['size', 'output_format', 'quality'];
            foreach($paramsList as $param_name){
                if($options['input'][$param_name]){
                    $data[$param_name] = $options['input'][$param_name];
                }
            }

            if(isset($options['edit_images']) && is_array($options['edit_images']) && count($options['edit_images'])){
                $documentRoot = realpath($_SERVER['DOCUMENT_ROOT']);
                $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];

                foreach($options['edit_images'] as $fileLink){
                    if(!is_string($fileLink) || !$fileLink || !$documentRoot){
                        continue;
                    }

                    $parseUrl = parse_url($fileLink);
                    if(!is_array($parseUrl) || !isset($parseUrl['path'])){
                        continue;
                    }

                    $filePath = realpath($documentRoot.'/'.ltrim(rawurldecode($parseUrl['path']), '/\\'));
                    if(!$filePath || !is_file($filePath) || !is_readable($filePath)){
                        continue;
                    }

                    $normalizedRoot = rtrim(str_replace('\\', '/', $documentRoot), '/').'/';
                    $normalizedPath = str_replace('\\', '/', $filePath);
                    if(strncasecmp($normalizedPath, $normalizedRoot, strlen($normalizedRoot)) !== 0){
                        continue;
                    }

                    if(filesize($filePath) > 20 * 1024 * 1024){
                        continue;
                    }

                    $imageData = file_get_contents($filePath);
                    if($imageData === false){
                        continue;
                    }

                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->buffer($imageData);
                    if(!in_array($mime, $allowedMimeTypes, true)){
                        continue;
                    }

                    // $data['image'][] = new \CURLFile($filePath, $mime, basename($filePath));

                    // $data['images'][] = [
                    //     'image_url' => 'data:'.$mime.';base64,'.base64_encode($imageData),
                    // ];

                    $data['image'] = new \CURLFile($filePath, $mime, basename($filePath));
                }
            }

            return $data;
        }

    static function getDebug(){
        return [
            'result' => [
                'usage' => [
                    'total_tokens' => 940,
                ],
                'choices' => [
                    0 => [
                        'message' => [
                            'content' => 'Test debug content (OpenAI compatible)'
                        ]
                    ]
                ]
            ]
        ];
    }
}