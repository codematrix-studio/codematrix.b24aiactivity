<?php


namespace Despi\Aiconnector\Core\Services\System;

use Bitrix\Main\SystemException;

class UfLoaderService
{
    



    public static function getUserFields(string $moduleId, string $entityId, array $filter = []): array
    {
        if(!\Bitrix\Main\Loader::includeModule($moduleId)) {
            throw new SystemException('Module ' . $moduleId . ' not installed');
        }

        global $USER_FIELD_MANAGER;
        $userFields = $USER_FIELD_MANAGER->GetUserFields($entityId, 0, 'ru');
        $result = [];

        foreach($userFields as $userFieldId => $userField) {
            
            if (empty($filter)) {
                $result[$userFieldId] = $userField;
                continue;
            }

            $matches = true;
            foreach($filter as $key => $value) {
                if (!array_key_exists($key, $userField)) {
                    $matches = false;
                    break;
                }
                if (is_array($value)) {
                    if (!in_array($userField[$key], $value)) {
                        $matches = false;
                        break;
                    }
                } else if (is_scalar($value)) {
                    if ($userField[$key] != $value) {
                        $matches = false;
                        break;
                    }
                } else {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                $result[$userFieldId] = $userField;
            }
        }
        
        return $result;
    }
}