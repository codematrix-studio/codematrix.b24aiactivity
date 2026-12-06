<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Pipeline\Validator\StepAssistantImageProfile;
use Despi\Aiconnector\Main\Prompt\AssistantProviderException;
use Despi\Aiconnector\Main\Prompt\AssistantProviderFactory;
use Despi\Aiconnector\Main\Prompt\StepAssistant\StepAssistant;
use Despi\Aiconnector\Main\Prompt\StepAssistant\StepAssistantException;
use Despi\Aiconnector\Main\Prompt\StepAssistant\StepAssistantResult;
use Despi\Aiconnector\Main\Services\Module\LangMsg;





class StepAssistantActions
{
    public const ACTION_MAP = [
        'askStepAssistant' => [
            'params' => [
                'profileId' => 'int',
                'message' => 'string',
                'history' => 'array',
                'step' => 'array',
                'context' => 'array',
                'model' => 'string',
            ],
        ],
    ];

    






    public function askStepAssistant(
        string $message,
        array $history = [],
        array $step = [],
        array $context = [],
        string $model = '',
    ): array {
        try {
            $provider = (new AssistantProviderFactory())->create(StepAssistant::TIMEOUT, $model);
        } catch (AssistantProviderException $e) {
            return $this->error($e->errorCode, $e->getMessage());
        }

        try {
            
            
            $assistant = new StepAssistant(imageProfileLoader: static fn (): StepAssistantImageProfile => StepAssistantImageProfile::fromProfile());
            $result = $assistant->ask(
                $provider,
                ProfileManager::getInstance()->getProfileId(),
                $message,
                $history,
                $step,
                $context,
            );
        } catch (StepAssistantException $e) {
            return $this->error($e->errorCode, $e->getMessage());
        } catch (\JsonException) {
            
            return $this->error(StepAssistantException::CODE_BAD_REQUEST, LangMsg::get('STEP_ASSISTANT_DATA_INVALID_ENCODING'));
        }

        return $result->toArray();
    }

    


    private function error(string $code, string $message): array
    {
        return ['success' => false, 'error_code' => $code, 'error' => $message];
    }
}
