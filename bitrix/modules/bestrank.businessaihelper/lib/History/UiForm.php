<?php

namespace Bestrank\BusinessAiHelper\History;

use Bestrank\BusinessAiHelper\Helper\UserDisplay;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bitrix\Main\Localization\Loc;

class UiForm extends Helpers\UiForm
{
    private const PATH_TO_USER_PROFILE_DEFAULT = '/company/personal/user/#USER_ID#/';

    public static function getPath(): string
    {
        return '/bitrix/admin/bestrank_businessaihelper_history.php';
    }

    public static function getSidePanelOptions(): array
    {
        return [
            'copyLinkLabel' => true,
            'cacheable' => false,
            'width' => 1200
        ];
    }

    public function getTableClass(): string
    {
        return HistoryTable::class;
    }

    public function getDefaultTitle(): string
    {
        return Loc::getMessage('BR_BAH_UI_HISTORY_DEF_TITLE');
    }

    public function getEntityFields(): array
    {
        $result = [];

        foreach ($this->getFields() as $name => $title) {
            $entityField = [
                'id' => $name,
                'title' => $title,
                'name' => $name,
                'type' => 'html',
                'isDragEnabled' => false,
                'editable' => false,
                'showAlways' => true,
            ];
            switch ($name) {
                case 'ID':
                    $entityField = array_merge($entityField, [
                        'type' => 'number',
                        'showAlways' => false
                    ]);
                    break;
                case 'DATE_CREATE':
                    $entityField = array_merge($entityField, [
                        'type' => 'datetime',
                    ]);
                    break;
                case 'REQUEST_TEXT':
                case 'ENDPOINT':
                case 'RESULT_TEXT':
                case 'ADDITIONAL_RESULT_TEXT':
                    $entityField = array_merge($entityField, [
                        'type' => 'html',
                    ]);
                    break;
//                case 'IS_CORRECT':
//                    $entityField = array_merge($entityField, [
//                        'type' => 'boolean',
//                    ]);
//                    break;
                case 'CREATED_BY_ID':
                    $entityField = array_merge($entityField, [
                        'type' => 'user',
                        'enableAttributes' => true,
                        'data' => [
                            'enableEditInView' => false,
                            'formated' => 'CREATED_BY_FORMATTED_NAME',
                            'position' => 'CREATED_BY_WORK_POSITION',
                            'photoUrl' => 'CREATED_BY_PHOTO_URL',
                            'showUrl' => 'PATH_TO_CREATED_BY_USER',
                            'pathToProfile' => $this->getUserPersonalUrlTemplate(),
                        ],
                    ]);
                    break;
            }

            $result[] = $entityField;
        }
        $result[]=  [
            'id' => 'LOG_LINK',
            'title' => Loc::getMessage('BR_BAH_UI_HISTORY_LOG_LINK_TITLE'),
            'name' => 'LOG_LINK',
            'type' => 'html',
            'isDragEnabled' => false,
            'editable' => false,
            'showAlways' => true,
        ];
        return $result;
    }

    public function getEntityConfig(): array
    {
        return [
            [
                'title' => Loc::getMessage('BR_BAH_UI_HISTORY_SECTION_COMMON'),
                'name' => 'common',
                'type' => 'section',
                'elements' => [
                    ['name' => 'DATE_CREATE'],
//                    ['name' => 'IS_CORRECT'],
                    ['name' => 'CREATED_BY_ID'],
                    ['name' => 'REQUEST_TEXT'],
                    ['name' => 'RESULT_TEXT'],
                    ['name' => 'ADDITIONAL_RESULT_TEXT'],
                    ['name' => 'PROMPT_TOKENS'],
                    ['name' => 'COMPLETION_TOKENS'],
                    ['name' => 'TOTAL_TOKENS'],
                    ['name' => 'EXECUTION_TIME'],
                    ['name' => 'ENDPOINT'],
                    ['name' => 'LOG_LINK'],
                ],
                'data' => [
                    'isChangeable' => false,
                    'isRemovable' => false,
                ],
            ],
        ];
    }

    public function getEntityData(bool $reload = false): array
    {
        $entityData = ['ID' => $this->elementId];
        $documentData = $this->getDocumentData($reload);

        if ($documentData) {
            foreach ($documentData as $code => $data) {
                if (in_array($code, ['REQUEST_TEXT', 'RESULT_TEXT', 'ADDITIONAL_RESULT_TEXT'], true)) {
                    $dataTmp = json_decode((string)$data);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $safeText = json_encode(
                            $dataTmp,
                            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                        );
                    } else {
                        $safeText = (string)$data;
                    }

                    $data = '<pre class="json-output" style="white-space: pre-wrap; word-wrap: break-word; max-width: 800px">'
                        . htmlspecialcharsbx((string)$safeText)
                        . '</pre>';
                } elseif ($code === 'ENDPOINT') {
                    $data = htmlspecialcharsbx((string)$data);
                } elseif ($code === 'CREATED_BY_ID') {
                    $dataUser = self::getUserDisplay((int)$data, 'CREATED_BY');
                    $entityData = array_merge($entityData, $dataUser);
                }
                $entityData[$code] = $data;
            }
            $entityData['LOG_LINK'] = '<button class="ui-btn" onclick="BX.BusinessAiHelper.Component.HistoryDetail.downloadLogFile(\''.$this->elementId.'\')">'.Loc::getMessage('BR_BAH_UI_HISTORY_LOG_BUTTON_TITLE').'</button>';
        }
        return $entityData;
    }
    private function getUserDisplay($userId, $userReferenceName): array
    {
        $user = \CUser::GetByID($userId)->Fetch();
        if (!is_array($user)) {
            $user = [
                'LOGIN' => '',
                'NAME' => '',
                'LAST_NAME' => '',
                'SECOND_NAME' => '',
                'WORK_POSITION' => '',
                'PERSONAL_PHOTO' => 0,
            ];
        }

        return [
            $userReferenceName . '_FORMATTED_NAME' => UserDisplay::formatUserName($user),
            $userReferenceName . '_WORK_POSITION' => $user['WORK_POSITION'] ?? '',
            $userReferenceName . '_PHOTO_URL' => self::getUserPhoto($user['PERSONAL_PHOTO'] ?? 0),
            'PATH_TO_'.$userReferenceName . '_USER' => self::getProfileUrl((int)$userId),
        ];
    }
    private function getUserPersonalUrlTemplate(): string
    {
        return \Bitrix\Main\Config\Option::get(
            'intranet',
            'path_user',
            self::PATH_TO_USER_PROFILE_DEFAULT,
            's1'
        );
    }
    public function getProfileUrl(int $userId): string
    {
        return \CComponentEngine::makePathFromTemplate($this->getUserPersonalUrlTemplate(), ['USER_ID' => $userId]);
    }

    public static function getUserPhoto($photoId, $size = 100)
    {
        if ($photoId > 0)
        {
            $file = \CFile::GetFileArray($photoId);
            if ($file !== false)
            {
                $fileTmp = \CFile::ResizeImageGet(
                    $file,
                    [ 'width' => $size, 'height' => $size ],
                    BX_RESIZE_IMAGE_PROPORTIONAL,
                    false
                );

                return $fileTmp["src"];
            }
        }

        return false;
    }
}