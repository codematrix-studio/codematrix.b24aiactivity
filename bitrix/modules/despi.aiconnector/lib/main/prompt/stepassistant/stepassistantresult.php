<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;


























final class StepAssistantResult
{
    







    public function __construct(
        public readonly string $reply,
        public readonly array $stepPatch,
        public readonly array $rejected,
        public readonly array $removedTokens,
        public readonly array $advice,
        public readonly array $questions,
        public readonly string $userMessage,
        public readonly string $assistantMessage,
        public readonly string $model,
        public readonly bool $jsonMode,
        public readonly array $usage,
        public readonly string $cost,
        public readonly string $costCurrency,
        public readonly int $durationMs,
    ) {}

    


    public function toArray(): array
    {
        return [
            'success' => true,
            'reply' => $this->reply,
            'step_patch' => $this->stepPatch === [] ? new \stdClass() : $this->stepPatch,
            
            'profile_patch' => new \stdClass(),
            'advice' => $this->advice,
            'questions' => $this->questions,
            'rejected' => $this->rejected,
            'removed_tokens' => $this->removedTokens,
            'user_message' => $this->userMessage,
            'assistant_message' => $this->assistantMessage,
            'model' => $this->model,
            'json_mode' => $this->jsonMode,
            'usage' => $this->usage,
            'cost' => $this->cost,
            'cost_currency' => $this->costCurrency,
            'duration_ms' => $this->durationMs,
        ];
    }
}
