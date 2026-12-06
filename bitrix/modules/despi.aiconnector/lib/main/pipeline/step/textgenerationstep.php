<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Image\ImageInputCapsResolver;
use Despi\Aiconnector\Main\Image\ImageInputGuard;
use Despi\Aiconnector\Main\Image\ImageInputRejectedException;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorChain;
use Despi\Aiconnector\Main\Postprocessor\PostprocessorFactory;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Prompt\PromptImageData;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\AbstractProvider;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\ResponseLimit\ResponseLimitAwareInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Validator\ValidatorChain;
use Despi\Aiconnector\Main\Validator\ValidatorFactory;

class TextGenerationStep implements StepExecutorInterface
{
    private readonly ImageInputPreparer $imageInputPreparer;

    





    private array $inputsReports = [];

    


    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly PromptEngine $promptEngine,
        ?ImageInputPreparer $imageInputPreparer = null,
    ) {
        $this->imageInputPreparer = $imageInputPreparer ?? new ImageInputPreparer();
    }

    





    public function execute(
        StepConfig $config,
        array $entityData,
        array $previousResults = [],
        ?StepRunContext $context = null,
    ): PipelineResult {
        if ($config->type !== StepType::Text) {
            $result = new PipelineResult(stepIndex: $config->order);
            $result->markFailed(
                LangMsg::get('TEXT_GENERATION_STEP_UNSUPPORTED_STEP_TYPE', ['#STEP_TYPE#' => $config->type->value]),
            );
            return $result;
        }

        $call = $this->prepare($config, $entityData, $previousResults);

        $messages = null;
        if ($call->userParts !== []) {
            try {
                $messages = $this->buildImageMessages($call, $config);
            } catch (ImageInputRejectedException $e) {
                
                
                
                $result = new PipelineResult(stepIndex: $config->order);
                $result->markGraphSkip($e->getMessage(), ($context ?? StepRunContext::detached($config->order))->hasDependents);
                return $result;
            }
        }

        $startedAt = microtime(true);
        try {
            $response = $messages === null
                ? $this->provider->chat($call->prompt, $call->systemPrompt, $call->model)
                : $this->provider->chatMessages($messages, new ChatOptions(modelOverride: $call->model));
        } catch (\Throwable $e) {
            
            $result = new PipelineResult(stepIndex: $config->order);
            $errorScope = $e instanceof ProviderException ? $e->scope : null;
            $result->markFailed('Provider error: ' . $e->getMessage(), $errorScope);
            if ($e instanceof ProviderException && $e->paidResponse !== null) {
                
                $result->applyPaidResponse($e->paidResponse, microtime(true) - $startedAt);
            }
            return $result;
        }
        $genTimeSeconds = microtime(true) - $startedAt;

        return $this->finalizeResponse(
            $config,
            $response,
            $context ?? StepRunContext::detached($config->order),
            $call->inputTemplate,
            $genTimeSeconds,
        );
    }

    




    public function isDeferred(StepConfig $config): bool
    {
        return $config->type === StepType::Text
            && $this->provider instanceof DeferredGenerationAwareInterface
            && $this->provider->isDeferredCall($config->model);
    }

    







    public function prepare(StepConfig $config, array $entityData, array $previousResults = []): PreparedStepCall
    {
        $data = array_merge($entityData, $previousResults, PromptImageData::forStep($config));

        $userRendered = $this->promptEngine->renderParts($config->prompt, $data);
        $renderedPrompt = $userRendered->text;
        $userMap = $userRendered->map;
        $renderedSystemPrompt = '';
        $systemMap = [];
        if ($config->systemPrompt !== '') {
            [$renderedSystemPrompt, $systemMap] = $this->promptEngine->renderWithMap($config->systemPrompt, $data);
        }

        $inputTemplate = $this->mergeMaps($systemMap, $userMap);

        $this->configureProvider($config);

        return new PreparedStepCall(
            $renderedPrompt,
            $renderedSystemPrompt,
            $config->model,
            $inputTemplate,
            $this->applyInputPolicy($config, $userRendered->hasImages() ? $userRendered->parts : [], $data),
        );
    }

    


    public function submit(PreparedStepCall $call): DeferredSubmitResult
    {
        if (!$this->provider instanceof DeferredGenerationAwareInterface) {
            throw new \LogicException(LangMsg::get(
                'TEXT_GENERATION_STEP_PROVIDER_NOT_DEFERRED',
                ['#PROVIDER#' => get_class($this->provider)],
            ));
        }

        
        if ($call->userParts !== []) {
            throw new ProviderException(
                0,
                LangMsg::get('TEXT_GENERATION_STEP_DEFERRED_IMAGES_UNSUPPORTED'),
                ProviderErrorScope::StepFatal,
            );
        }

        return $this->provider->submitChat($call->prompt, $call->systemPrompt, $call->model);
    }

    






    public function finalizeResponse(
        StepConfig $config,
        ProviderResponse $response,
        StepRunContext $context,
        array $inputTemplate = [],
        float $genTimeSeconds = 0.0,
    ): PipelineResult {
        $result = $this->finalize($config, $response, $inputTemplate, $genTimeSeconds);

        
        $report = $this->inputsReports[$config->order] ?? [];
        if ($report !== [] && $result->costData !== []) {
            $details = is_array($result->costData['cost_details'] ?? null) ? $result->costData['cost_details'] : [];
            $image = is_array($details['image'] ?? null) ? $details['image'] : [];
            $details['image'] = array_merge($image, $report);
            $result->costData['cost_details'] = $details;
        }

        return $result;
    }

    


    private function finalize(
        StepConfig $config,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
    ): PipelineResult {
        $result = new PipelineResult(stepIndex: $config->order);

        $rawContent = trim($response->content);

        
        
        if ($response->finishReason === ProviderResponse::FINISH_REASON_LENGTH) {
            $this->stashResponse($result, $rawContent, $response, $inputTemplate, $genTimeSeconds);
            $result->markFailed(LangMsg::get('TEXT_GENERATION_STEP_RESPONSE_TRUNCATED'), ProviderErrorScope::StepFatal);
            return $result;
        }

        $postprocessorChain = $this->buildPostprocessorChain($config->postprocessors);
        $processed = $postprocessorChain->isEmpty() ? $rawContent : $postprocessorChain->apply($rawContent);

        if ($processed === '') {
            $result->markFailed('Provider returned empty response');
            $result->rawResponse = $rawContent;
            return $result;
        }

        $validatorChain = $this->buildValidatorChain($config->validators);
        if (!$validatorChain->isEmpty()) {
            $validationResult = $validatorChain->validate($processed);
            if (!$validationResult->passed) {
                $errorMessage = sprintf('[%s] %s', $validationResult->validatorName, $validationResult->error);
                return $this->handleValidationFailure(
                    $result,
                    $config,
                    $rawContent,
                    $response,
                    $inputTemplate,
                    $genTimeSeconds,
                    $errorMessage,
                );
            }
        }

        $this->finishCompleted($result, $rawContent, $processed, $response, $inputTemplate, $genTimeSeconds);
        return $result;
    }

    










    private function buildImageMessages(PreparedStepCall $call, StepConfig $config): array
    {
        $caps = ImageInputCapsResolver::forProvider($this->provider, $call->model, StepType::Text);
        $accepted = $caps->acceptedMimes();
        $convert = $config->convertImages && ImageInputPreparer::canConvertTo($accepted);
        ImageInputGuard::assertRefs(
            ImageInputGuard::partImages($call->userParts),
            $convert ? $caps->withoutFormatLimit() : $caps,
            $this->modelLabel($call->model),
        );

        $parts = $this->imageInputPreparer->forFormats($accepted, $config->convertImages)->resolveParts($call->userParts);

        $messages = [];
        if ($call->systemPrompt !== '') {
            $messages[] = ChatMessage::system($call->systemPrompt);
        }
        $messages[] = ChatMessage::userParts($parts);

        return $messages;
    }

    









    private function applyInputPolicy(StepConfig $config, array $parts, array $data): array
    {
        unset($this->inputsReports[$config->order]);
        if (ImageInputGuard::partImages($parts) === []) {
            return $parts;
        }

        $total = PromptImageData::inputTotal($parts, $data);
        $parts = ImageInputGuard::applyOverflow(
            $parts,
            ImageInputCapsResolver::forProvider($this->provider, $config->model, StepType::Text),
            $config->imageInputOverflow,
        );

        $report = ImageInputGuard::inputsDetails(count(ImageInputGuard::partImages($parts)), $total);
        if ($report !== []) {
            $this->inputsReports[$config->order] = $report;
        }

        return $parts;
    }

    
    private function modelLabel(string $model): string
    {
        return trim($model) !== '' ? trim($model) : trim($this->provider->getConfig()->model);
    }

    


    private function configureProvider(StepConfig $config): void
    {
        if ($config->webSearch) {
            $this->provider->enableWebSearch($this->provider->buildWebSearchConfig($config->webSearchConfig));
        } else {
            $this->provider->disableWebSearch();
        }

        
        
        if ($this->provider instanceof ReasoningAwareInterface) {
            $reasoning = ReasoningSettingsResolver::resolveForStep($config);
            if ($reasoning !== null) {
                $this->provider->enableReasoning($this->provider->buildReasoningConfig($reasoning));
            } else {
                $this->provider->disableReasoning();
            }
        }

        
        
        if ($this->provider instanceof ResponseLimitAwareInterface) {
            $this->provider->setResponseMaxTokens($config->responseMaxTokens);
        }

        
        
        if ($this->provider instanceof AbstractProvider) {
            $this->provider->setRequestTimeout($config->connectionTimeout);
        }
    }

    


    private function handleValidationFailure(
        PipelineResult $result,
        StepConfig $config,
        string $rawContent,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
        string $validationError,
    ): PipelineResult {
        return match ($config->validationFailAction) {
            ValidationFailAction::SkipItem => $this->skipItem($result, $rawContent, $response, $inputTemplate, $genTimeSeconds, $validationError),
            ValidationFailAction::Skip => $this->skipStep($result, $rawContent, $response, $inputTemplate, $genTimeSeconds, $validationError),
            ValidationFailAction::Error => $this->failFatal($result, $rawContent, $response, $inputTemplate, $genTimeSeconds, $validationError),
        };
    }

    


    private function finishCompleted(
        PipelineResult $result,
        string $rawContent,
        string $processed,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
    ): void {
        $outputText = $processed === $rawContent ? '' : $processed;
        $costData = $this->buildCostData($response, $genTimeSeconds);
        $result->markCompleted($rawContent, $outputText, $response, $inputTemplate, $costData);
    }

    


    private function skipStep(
        PipelineResult $result,
        string $rawContent,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
        string $validationError,
    ): PipelineResult {
        $this->stashResponse($result, $rawContent, $response, $inputTemplate, $genTimeSeconds);
        $result->markSkipped(
            LangMsg::get('TEXT_GENERATION_STEP_VALIDATION_SKIPPED', ['#ERROR#' => $validationError]),
        );
        $result->rawResponse = '';
        $result->outputText = '';
        return $result;
    }

    





    private function skipItem(
        PipelineResult $result,
        string $rawContent,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
        string $validationError,
    ): PipelineResult {
        $this->stashResponse($result, $rawContent, $response, $inputTemplate, $genTimeSeconds);
        $result->markItemSkipped(
            LangMsg::get('TEXT_GENERATION_STEP_VALIDATION_SKIPPED_ITEM', ['#ERROR#' => $validationError]),
        );
        $result->outputText = '';
        return $result;
    }

    


    private function failFatal(
        PipelineResult $result,
        string $rawContent,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
        string $validationError,
    ): PipelineResult {
        $this->stashResponse($result, $rawContent, $response, $inputTemplate, $genTimeSeconds);
        $result->markValidationFailed(
            LangMsg::get('TEXT_GENERATION_STEP_VALIDATION_FATAL', ['#ERROR#' => $validationError]),
        );
        return $result;
    }

    






    private function stashResponse(
        PipelineResult $result,
        string $rawContent,
        ProviderResponse $response,
        array $inputTemplate,
        float $genTimeSeconds,
    ): void {
        $result->rawResponse = $rawContent;
        $result->inputTemplate = $inputTemplate;
        $result->generationId = $response->generationId;
        $result->outputMedia = $response->outputMedia;
        $result->annotations = $response->annotations;
        $result->costData = $this->buildCostData($response, $genTimeSeconds);
    }

    


    private function buildCostData(ProviderResponse $response, float $genTimeSeconds): array
    {
        return PipelineResult::costDataFromResponse($response, $genTimeSeconds);
    }

    




    private function mergeMaps(array $first, array $second): array
    {
        $merged = $first;
        foreach ($second as $key => $value) {
            if (!array_key_exists($key, $merged)) {
                $merged[$key] = $value;
            }
        }
        return $merged;
    }

    




    public function buildValidatorChain(array $validatorsConfig): ValidatorChain
    {
        return ValidatorFactory::buildChain($validatorsConfig);
    }

    




    public function buildPostprocessorChain(array $postprocessorsConfig): PostprocessorChain
    {
        return PostprocessorFactory::buildChain($postprocessorsConfig);
    }
}
