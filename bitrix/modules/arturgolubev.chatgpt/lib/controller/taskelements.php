<?
namespace Arturgolubev\Chatgpt\Controller;

use \Bitrix\Main\Error,
    Bitrix\Main\Engine\ActionFilter;

use \Bitrix\Main\Localization\Loc;

use \Arturgolubev\Chatgpt\Tools,
    \Arturgolubev\Chatgpt\Rights,
    \Arturgolubev\Chatgpt\Tasks;

class TaskElements extends \Bitrix\Main\Engine\Controller
{
    public function deleteFromTaskAction($element_id){
        $result = [];

        if($this->checkOperationRights()){
            if($this->checkElementRights($element_id)){
                Tasks\Element::deleteTaskElement($element_id);
            }else{
                $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_IBLOCK_ELEMENT_ERROR'), 'CHECK_USER'));
            }
        }else{
            $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_TASKS_ERROR'), 'CHECK_USER'));
        }
        
        return $result;
    }

    public function getInfoAction($element_id){
        $result = [];

        if($this->checkOperationRights()){
            if($this->checkElementRights($element_id)){
                $data = Tasks\Element::getTaskElementByID($element_id);
                if(is_array($data)){
                    $result['info'] = $data;
                }else{
                    $result['error_message'] = 'Not Found';
                }
            }else{
                $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_IBLOCK_ELEMENT_ERROR'), 'CHECK_USER'));
            }
        }else{
            $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_TASKS_ERROR'), 'CHECK_USER'));
        }

        return $result;
    }

    public function readdElementAction($element_id){
        $result = [];

        if($this->checkOperationRights()){
            if($this->checkElementRights($element_id)){
                $result['clean'] = Tasks\Element::clean($element_id);
            }else{
                $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_IBLOCK_ELEMENT_ERROR'), 'CHECK_USER'));
            }
        }else{
            $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_TASKS_ERROR'), 'CHECK_USER'));
        }
        
        return $result;
    }

    public function returnDataTaskElementAction($element_id){
        $result = [];

        if($this->checkOperationRights()){
            if($this->checkElementRights($element_id)){
                $result['backup_returned'] = Tasks\Element::returnBackup($element_id);
            }else{
                $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_IBLOCK_ELEMENT_ERROR'), 'CHECK_USER'));
            }
        }else{
            $this->addError(new Error(Loc::getMessage('ARTURGOLUBEV_CHATGPT_RIGHTS_TASKS_ERROR'), 'CHECK_USER'));
        }
        
        return $result;
    }

    private function checkElementRights($element_id){
        $data = Tasks\Element::getTaskElementByID($element_id);
        $taskData = Tasks\Task::getTaskByID($data['UF_TASK']);
        $elementIblockID = Rights::getElementIblockID($data['UF_ELEMENT'], $taskData['UF_ETYPE']);
        
        return ($elementIblockID == $taskData['UF_IBLOCK'] && Rights::checkIblockRights($elementIblockID));
    }

    private function checkOperationRights(){
        global $USER;
        if(!is_object($USER)){
            $USER = new \CUser();
        }

        return ($USER->IsAdmin() || Tools::checkRights('tasks'));
    }
}