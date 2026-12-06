<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PipelineResult
{
    





    public ?ProviderErrorScope $errorScope = null;

    




    public array $annotations = [];

    



    public bool $skipped = false;

    




    public bool $itemSkipped = false;

    




    public bool $graphSkipped = false;

    





    public bool $emptyResponse = false;

    



    public bool $validationFailed = false;

    





    public ?ProviderResponse $mediaRetryResponse = null;

    
    public string $mediaRetryError = '';

    






    public ?ProviderResponse $receivedResponse = null;

    




    public function __construct(
        public int $stepIndex,
        public int $attempt = 0,
        public StepType $stepType = StepType::Text,
        public string $rawResponse = '',
        public string $outputText = '',
        public array $inputTemplate = [],
        public array $outputMedia = [],
        public string $generationId = '',
        public string $error = '',
        public array $costData = [],
    ) {}

    



    public function markCompleted(
        string $rawResponse,
        string $outputText,
        ProviderResponse $response,
        array $inputTemplate,
        array $costData,
    ): void {
        $this->rawResponse = $rawResponse;
        $this->outputText = $outputText;
        $this->inputTemplate = $inputTemplate;
        $this->generationId = $response->generationId;
        $this->outputMedia = $response->outputMedia;
        $this->annotations = $response->annotations;
        $this->error = '';
        $this->costData = $costData;
        $this->skipped = false;
        $this->itemSkipped = false;
        $this->validationFailed = false;
        $this->emptyResponse = false;
    }

    public function markFailed(string $error, ?ProviderErrorScope $errorScope = null): void
    {
        $this->error = $error;
        $this->errorScope = $errorScope;
    }

    



    public function markSkipped(string $reason): void
    {
        $this->skipped = true;
        $this->validationFailed = true;
        $this->error = $reason;
    }

    



    public function markItemSkipped(string $reason): void
    {
        $this->itemSkipped = true;
        $this->validationFailed = true;
        $this->error = $reason;
    }

    





    public function markGraphSkip(string $reason, bool $hasDependents): void
    {
        $this->graphSkipped = true;
        if ($hasDependents) {
            $this->itemSkipped = true;
            $this->error = LangMsg::get('PIPELINE_RESULT_GRAPH_ITEM_SKIPPED', ['#REASON#' => $reason]);
        } else {
            $this->skipped = true;
            $this->error = LangMsg::get('PIPELINE_RESULT_GRAPH_STEP_SKIPPED', ['#REASON#' => $reason]);
        }
    }

    




    public function markValidationFailed(string $error): void
    {
        $this->validationFailed = true;
        $this->error = $error;
    }

    




    public function applyPaidResponse(ProviderResponse $paid, float $genTimeSeconds = 0.0): void
    {
        $this->generationId = $paid->generationId;
        $this->rawResponse = trim($paid->content);
        $this->costData = self::costDataFromResponse($paid, $genTimeSeconds);
    }

    





    public static function costDataFromResponse(ProviderResponse $response, float $genTimeSeconds = 0.0): array
    {
        $usage = $response->tokenUsage;

        $webUsage = [];
        if ($response->webSearchRequests > 0) {
            $webUsage['requests'] = $response->webSearchRequests;
        }
        if ($response->annotations !== []) {
            $webUsage['annotations'] = $response->annotations;
        }

        return [
            'input_tokens' => $usage->promptTokens,
            'output_tokens' => $usage->completionTokens,
            'total_tokens' => $usage->total,
            'cached_tokens' => $usage->cachedTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
            'cost' => $response->cost,
            'currency' => $response->costCurrency,
            'cost_details' => $response->costDetails,
            'web_usage' => $webUsage,
            'gen_time_seconds' => $genTimeSeconds,
        ];
    }

    







    public function addEarlierAttemptsCost(array $earlierCost): void
    {
        if ($earlierCost === []) {
            return;
        }
        $this->costData = self::mergeCostData($earlierCost, $this->costData);
    }

    






    public static function mergeCostData(array $earlier, array $later): array
    {
        if ($earlier === []) {
            return $later;
        }
        if ($later === []) {
            return $earlier;
        }

        $merged = $earlier;
        foreach ($later as $key => $value) {
            if ($value !== '' && $value !== [] && $value !== null) {
                $merged[$key] = $value;
            }
        }
        foreach (['input_tokens', 'output_tokens', 'total_tokens', 'cached_tokens', 'reasoning_tokens'] as $key) {
            $merged[$key] = self::intValue($earlier[$key] ?? 0) + self::intValue($later[$key] ?? 0);
        }
        $merged['gen_time_seconds'] = self::floatValue($earlier['gen_time_seconds'] ?? 0) + self::floatValue($later['gen_time_seconds'] ?? 0);
        $merged['cost'] = self::addDecimal(
            is_string($earlier['cost'] ?? null) ? $earlier['cost'] : '',
            is_string($later['cost'] ?? null) ? $later['cost'] : '',
        );

        return $merged;
    }

    private static function intValue(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }

    private static function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float)$value : 0.0;
    }

    
    private static function addDecimal(string $a, string $b): string
    {
        if (!is_numeric($a) || !is_numeric($b)) {
            return is_numeric($a) ? $a : (is_numeric($b) ? $b : '');
        }
        $plainDecimal = '/^-?\d+(\.\d+)?$/';
        if (preg_match($plainDecimal, $a) !== 1 || preg_match($plainDecimal, $b) !== 1) {
            
            return rtrim(rtrim(number_format((float)$a + (float)$b, 10, '.', ''), '0'), '.');
        }
        $scale = max(self::decimalScale($a), self::decimalScale($b));
        if (function_exists('bcadd')) {
            return bcadd($a, $b, $scale);
        }
        return number_format((float)$a + (float)$b, $scale, '.', '');
    }

    private static function decimalScale(string $value): int
    {
        $dot = strpos($value, '.');
        return $dot === false ? 0 : strlen($value) - $dot - 1;
    }

    public function isCompleted(): bool
    {
        return $this->error === '';
    }
}
