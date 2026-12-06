<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Iblock\EntitySnapshotInterface;
use Despi\Aiconnector\Main\Image\ImageInputRejectedException;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Pipeline\Step\StepExecutorFactory;
use Despi\Aiconnector\Main\Pipeline\Step\StepRunContext;
use Despi\Aiconnector\Main\Pipeline\Validator\PipelineValidationContext;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredOperation;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredPollResult;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;























class PipelineStepTester
{
    
    public const TOKEN_SALT = StepTestToken::SALT;

    
    public const TOKEN_VERSION = StepTestToken::VERSION;

    
    public const TOKEN_MAX_AGE_SECONDS = 86400;

    
    public const DEFAULT_POLL_AFTER_SECONDS = 5;

    private PromptEngine $promptEngine;
    private DataSourceService $dataSourceService;
    private EntityGatewayFactory $entityGatewayFactory;

    
    private ?ModuleFileStore $files;

    
    private ?\Closure $providerFactory;

    



    public function __construct(
        ?PromptEngine $promptEngine = null,
        ?DataSourceService $dataSourceService = null,
        ?EntityGatewayFactory $entityGatewayFactory = null,
        ?ModuleFileStore $files = null,
        ?\Closure $providerFactory = null,
    ) {
        $this->promptEngine = $promptEngine ?? new PromptEngine();
        $this->dataSourceService = $dataSourceService ?? new DataSourceService();
        $this->entityGatewayFactory = $entityGatewayFactory ?? new EntityGatewayFactory();
        $this->files = $files;
        $this->providerFactory = $providerFactory;
    }

    





























    public function getPipelineConfig(): array
    {
        $steps = [];
        $index = 0;
        foreach (PipelineStepsParser::parseWithRaw() as $entry) {
            $steps[] = $this->stepToArray($entry['config'], $index, $this->normalizeColor($entry['raw']['color'] ?? null));
            $index++;
        }

        $providerCode = GeneralSettings::getProviderType();
        $providerType = ProviderType::tryFrom($providerCode);

        return [
            'entity_type' => $this->dataSourceService->resolveEntityType()->value,
            'entity_type_id' => $this->dataSourceService->resolveEntitySourceId(),
            'total_steps' => count($steps),
            'steps' => $steps,
            'provider' => [
                'type' => $providerType !== null ? $providerType->value : $providerCode,
                'model' => SettingsUtils::resolveModel(),
                'endpoint' => SettingsUtils::resolveEndpoint(),
                
                'timeout' => SettingsUtils::resolveTimeout(),
            ],
        ];
    }

    






















    public function previewStepPrompt(int $stepIndex, int $entityId, array $previousResults = []): array
    {
        $step = $this->resolveStep($stepIndex);
        $this->ensureEntity($entityId);

        $entityType = $this->dataSourceService->resolveEntityType();
        $entityTypeId = $this->dataSourceService->resolveEntitySourceId();

        $snapshot = $this->loadSnapshot($entityTypeId, $entityId);
        $entityData = $snapshot?->toFlatArray() ?? [];
        $merged = array_merge($entityData, $previousResults);

        $renderedPrompt = $this->promptEngine->render($step->prompt, $merged);
        $renderedSystemPrompt = $step->systemPrompt !== ''
            ? $this->promptEngine->render($step->systemPrompt, $merged)
            : '';

        return [
            'step' => $this->stepHeader($step, $stepIndex),
            'entity' => [
                'id' => $entityId,
                'type' => $entityType->value,
                'type_id' => $entityTypeId,
            ],
            'prompt_template' => $step->prompt,
            'rendered_prompt' => $renderedPrompt,
            'system_prompt_template' => $step->systemPrompt,
            'rendered_system_prompt' => $renderedSystemPrompt,
            'placeholders' => $this->mergePlaceholders(
                $this->promptEngine->extractPlaceholders($step->prompt),
                $this->promptEngine->extractPlaceholders($step->systemPrompt),
            ),
            'prompt_length' => mb_strlen(ImageParamDescriptor::joinPrompt($renderedSystemPrompt, $renderedPrompt)),
            'prompt_limit' => PipelineValidationContext::fromProfile()->stepPromptLimit($step),
        ];
    }

    

















    public function runStep(int $stepIndex, int $entityId, array $previousResults = []): array
    {
        $step = $this->resolveStep($stepIndex);
        $this->ensureEntity($entityId);

        $entityTypeId = $this->dataSourceService->resolveEntitySourceId();
        $snapshot = $this->loadSnapshot($entityTypeId, $entityId);
        $entityData = $snapshot?->toFlatArray() ?? [];

        $provider = $this->createProvider($step);
        $executor = StepExecutorFactory::create($step->type, $provider, $this->promptEngine, $this->files);
        $context = StepRunContext::detached($step->order);

        $call = $executor->prepare($step, $entityData, $previousResults);

        if (!$executor->isDeferred($step)) {
            $result = $executor->execute($step, $entityData, $previousResults, $context);

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $call->prompt);
        }

        $startedAt = microtime(true);
        try {
            $submitted = $executor->submit($call);
        } catch (ImageInputRejectedException $e) {
            
            
            $result = new PipelineResult(stepIndex: $step->order, stepType: $step->type);
            $result->inputTemplate = $call->inputTemplate;
            $result->markGraphSkip($e->getMessage(), false);

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $call->prompt);
        } catch (\Throwable $e) {
            $result = new PipelineResult(stepIndex: $step->order, stepType: $step->type);
            $result->inputTemplate = $call->inputTemplate;
            $result->markFailed(
                LangMsg::get('PIPELINE_STEP_TESTER_SUBMIT_FAILED', ['#ERROR#' => $e->getMessage()]),
                $e instanceof ProviderException ? $e->scope : null,
            );

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $call->prompt);
        }

        if ($submitted->isReady()) {
            $result = $executor->finalizeResponse(
                $step,
                $submitted->response,
                $context,
                $call->inputTemplate,
                microtime(true) - $startedAt,
            );

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $call->prompt);
        }

        $operation = $submitted->operation;
        if ($operation === null) {
            throw new \LogicException(LangMsg::get('PIPELINE_STEP_TESTER_SUBMIT_EMPTY'));
        }

        $submittedAt = time();
        $token = $this->signToken([
            'v' => self::TOKEN_VERSION,
            'profile_id' => $this->currentProfileId(),
            'step_index' => $stepIndex,
            'step_order' => $step->order,
            'step_type' => $step->type->value,
            'entity_id' => $entityId,
            'operation' => $operation->toArray(),
            'input_template' => $call->inputTemplate,
            'sent_prompt' => $call->prompt,
            'submitted_at' => $submittedAt,
            
            
            'previous_results' => $previousResults,
        ]);

        return $this->pendingResponse(
            $step,
            $stepIndex,
            $entityId,
            $call->prompt,
            $call->inputTemplate,
            $token,
            self::DEFAULT_POLL_AFTER_SECONDS,
            $submittedAt,
        );
    }

    










    public function pollStepTest(string $token): array
    {
        $payload = $this->readToken($token);

        if ($payload['profile_id'] !== $this->currentProfileId()) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_TOKEN_PROFILE_MISMATCH'));
        }

        $steps = PipelineStepsParser::parse();
        $step = $steps[$payload['step_index']] ?? null;
        if ($step === null || $step->order !== $payload['step_order'] || $step->type->value !== $payload['step_type']) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_STEP_CHANGED'));
        }

        $stepIndex = $payload['step_index'];
        $entityId = $payload['entity_id'];
        $sentPrompt = $payload['sent_prompt'];
        $inputTemplate = $payload['input_template'];
        $elapsed = max(0, time() - $payload['submitted_at']);

        if ($elapsed > self::TOKEN_MAX_AGE_SECONDS) {
            return $this->buildResponse(
                $step,
                $stepIndex,
                $entityId,
                $this->failedResult($step, $inputTemplate, LangMsg::get('PIPELINE_STEP_TESTER_TOKEN_EXPIRED')),
                $sentPrompt,
            );
        }

        $operation = DeferredOperation::fromArray($payload['operation']);
        if ($operation === null) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_TOKEN_INVALID'));
        }

        $provider = $this->createProvider($step);
        if (!$provider instanceof DeferredGenerationAwareInterface || $provider->getConfig()->type !== $operation->provider) {
            return $this->buildResponse(
                $step,
                $stepIndex,
                $entityId,
                $this->failedResult($step, $inputTemplate, LangMsg::get('PIPELINE_STEP_TESTER_PROVIDER_CHANGED', [
                    '#PROVIDER#' => $operation->provider->value,
                ])),
                $sentPrompt,
            );
        }

        try {
            $polled = $provider->pollOperation($operation);
        } catch (\Throwable $e) {
            
            $polled = DeferredPollResult::transientError($e->getMessage());
        }

        if ($polled->isReady()) {
            $executor = StepExecutorFactory::create($step->type, $provider, $this->promptEngine, $this->files);
            
            
            $snapshot = $this->loadSnapshot($this->dataSourceService->resolveEntitySourceId(), $entityId);
            $executor->prepare($step, $snapshot?->toFlatArray() ?? [], $payload['previous_results']);
            $result = $executor->finalizeResponse(
                $step,
                $polled->response,
                StepRunContext::detached($step->order),
                $inputTemplate,
                (float)$elapsed,
            );

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $sentPrompt);
        }

        if ($polled->isFailed()) {
            $result = $this->failedResult(
                $step,
                $inputTemplate,
                LangMsg::get('PIPELINE_STEP_TESTER_OPERATION_FAILED', ['#ERROR#' => $polled->error]),
                $polled->scope,
            );

            return $this->buildResponse($step, $stepIndex, $entityId, $result, $sentPrompt);
        }

        $warning = $polled->isTransientError()
            ? LangMsg::get('PIPELINE_STEP_TESTER_POLL_TRANSIENT', ['#ERROR#' => $polled->error])
            : '';
        $pollAfter = $polled->retryAfterSeconds !== null && $polled->retryAfterSeconds > 0
            ? $polled->retryAfterSeconds
            : self::DEFAULT_POLL_AFTER_SECONDS;

        return $this->pendingResponse(
            $step,
            $stepIndex,
            $entityId,
            $sentPrompt,
            $inputTemplate,
            $token,
            $pollAfter,
            $payload['submitted_at'],
            $warning,
        );
    }

    




    private function buildResponse(StepConfig $step, int $stepIndex, int $entityId, PipelineResult $result, string $sentPrompt): array
    {
        $cost = $result->costData;
        $isCompleted = $result->isCompleted();
        
        
        $effectiveResponse = $result->outputText !== '' ? $result->outputText : $result->rawResponse;
        
        
        $attempts = $result->attempt > 0
            ? $result->attempt
            : ($result->rawResponse !== '' || $isCompleted ? 1 : 0);

        $images = $isCompleted ? $this->describeImages($result->outputMedia) : [];
        $revisedPrompt = '';
        foreach ($images as $image) {
            $revised = $image['revised_prompt'] ?? '';
            if ($revised !== '') {
                $revisedPrompt = $revised;
                break;
            }
        }

        return $this->responseSkeleton($step, $stepIndex, $entityId) + [
            'status' => $isCompleted ? 'completed' : 'failed',
            'completed' => $isCompleted,
            'sent_prompt' => $sentPrompt,
            'response' => $isCompleted ? $effectiveResponse : '',
            'raw_response' => $result->rawResponse,
            'output_text' => $effectiveResponse,
            'input_template' => $result->inputTemplate,
            'error' => $result->error,
            'attempts' => $attempts,
            'token_usage' => [
                'prompt_tokens' => self::intOf($cost, 'input_tokens'),
                'completion_tokens' => self::intOf($cost, 'output_tokens'),
                'total' => self::intOf($cost, 'total_tokens'),
                'cached_tokens' => self::intOf($cost, 'cached_tokens'),
                'reasoning_tokens' => self::intOf($cost, 'reasoning_tokens'),
            ],
            'cost' => self::costSummary($cost),
            'web_search' => [
                'enabled' => $step->webSearch,
                'config' => $step->webSearchConfig,
                'requests' => self::intOf(is_array($cost['web_usage'] ?? null) ? $cost['web_usage'] : [], 'requests'),
                'annotations' => $result->annotations,
            ],
            'images' => $images,
            'revised_prompt' => $revisedPrompt,
        ];
    }

    





    private function pendingResponse(
        StepConfig $step,
        int $stepIndex,
        int $entityId,
        string $sentPrompt,
        array $inputTemplate,
        string $token,
        int $pollAfterSeconds,
        int $submittedAt,
        string $warning = '',
    ): array {
        $response = $this->responseSkeleton($step, $stepIndex, $entityId) + [
            'status' => 'pending',
            'completed' => false,
            'sent_prompt' => $sentPrompt,
            'response' => '',
            'raw_response' => '',
            'output_text' => '',
            'input_template' => $inputTemplate,
            'error' => '',
            'attempts' => 1,
            'token_usage' => [
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total' => 0,
                'cached_tokens' => 0,
                'reasoning_tokens' => 0,
            ],
            'cost' => self::costSummary([]),
            'web_search' => [
                'enabled' => $step->webSearch,
                'config' => $step->webSearchConfig,
                'requests' => 0,
                'annotations' => [],
            ],
            'images' => [],
            'revised_prompt' => '',
            'pending' => [
                'token' => $token,
                'poll_after_seconds' => $pollAfterSeconds,
                'submitted_at' => $submittedAt,
            ],
        ];
        if ($warning !== '') {
            $response['warning'] = $warning;
        }

        return $response;
    }

    





    private function responseSkeleton(StepConfig $step, int $stepIndex, int $entityId): array
    {
        return [
            'step' => $this->stepHeader($step, $stepIndex),
            'entity' => [
                'id' => $entityId,
                'type' => $this->dataSourceService->resolveEntityType()->value,
                'type_id' => $this->dataSourceService->resolveEntitySourceId(),
            ],
        ];
    }

    





    private function describeImages(array $outputMedia): array
    {
        $images = [];
        foreach ($outputMedia as $media) {
            $fileId = is_numeric($media['file_id'] ?? null) ? (int)$media['file_id'] : 0;
            if ($fileId <= 0) {
                continue;
            }
            $file = \CFile::GetFileArray($fileId);
            $file = is_array($file) ? $file : [];
            $src = \CFile::GetPath($fileId);

            $image = [
                'file_id' => $fileId,
                'src' => is_string($src) ? $src : '',
                'width' => is_numeric($media['width'] ?? null)
                    ? (int)$media['width']
                    : (is_numeric($file['WIDTH'] ?? null) ? (int)$file['WIDTH'] : 0),
                'height' => is_numeric($media['height'] ?? null)
                    ? (int)$media['height']
                    : (is_numeric($file['HEIGHT'] ?? null) ? (int)$file['HEIGHT'] : 0),
                'mime' => is_string($media['mime'] ?? null) && $media['mime'] !== ''
                    ? $media['mime']
                    : (is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : ''),
            ];
            $revised = $media['revised_prompt'] ?? null;
            if (is_string($revised) && $revised !== '') {
                $image['revised_prompt'] = $revised;
            }
            $images[] = $image;
        }

        return $images;
    }

    


    private function failedResult(StepConfig $step, array $inputTemplate, string $error, ?ProviderErrorScope $scope = null): PipelineResult
    {
        $result = new PipelineResult(stepIndex: $step->order, stepType: $step->type);
        $result->inputTemplate = $inputTemplate;
        $result->markFailed($error, $scope);

        return $result;
    }

    



    private static function costSummary(array $cost): array
    {
        
        $details = isset($cost['cost_details']) && is_array($cost['cost_details']) ? $cost['cost_details'] : [];

        return [
            'cost' => isset($cost['cost']) && is_string($cost['cost']) ? $cost['cost'] : '',
            'currency' => isset($cost['currency']) && is_string($cost['currency']) ? $cost['currency'] : '',
            'cost_details' => $details,
            'gen_time_seconds' => isset($cost['gen_time_seconds']) && is_numeric($cost['gen_time_seconds']) ? (float)$cost['gen_time_seconds'] : 0.0,
        ];
    }

    


    private static function intOf(array $data, string $key): int
    {
        return isset($data[$key]) && is_numeric($data[$key]) ? (int)$data[$key] : 0;
    }

    


    private function signToken(array $payload): string
    {
        return StepTestToken::sign($payload);
    }

    





    private function readToken(string $token): array
    {
        return StepTestToken::read($token);
    }

    private function currentProfileId(): int
    {
        return ProfileManager::getInstance()->getProfileId();
    }

    


    private function createProvider(StepConfig $step): ProviderInterface
    {
        if ($this->providerFactory !== null) {
            return ($this->providerFactory)($step);
        }

        return ProviderFactory::create($this->buildProviderConfig($step));
    }

    private function resolveStep(int $stepIndex): StepConfig
    {
        $steps = PipelineStepsParser::parse();
        if ($steps === []) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_NO_ACTIVE_STEPS'));
        }
        if ($stepIndex < 0 || $stepIndex >= count($steps)) {
            throw new \RuntimeException(LangMsg::get(
                'PIPELINE_STEP_TESTER_INVALID_STEP_INDEX',
                ['#STEP_INDEX#' => $stepIndex, '#TOTAL#' => count($steps)],
            ));
        }
        return $steps[$stepIndex];
    }

    private function ensureEntity(int $entityId): void
    {
        if ($entityId <= 0) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_ENTITY_REQUIRED'));
        }
        if (!$this->dataSourceService->matches($entityId)) {
            throw new \RuntimeException(LangMsg::get(
                'PIPELINE_STEP_TESTER_ENTITY_NOT_MATCHED',
                ['#ENTITY_ID#' => $entityId],
            ));
        }
    }

    private function loadSnapshot(int $entityTypeId, int $entityId): ?EntitySnapshotInterface
    {
        $entityType = $this->dataSourceService->resolveEntityType();
        return $this->entityGatewayFactory->create($entityType)->getSnapshot($entityTypeId, $entityId);
    }

    



    private function buildProviderConfig(StepConfig $step): ProviderConfig
    {
        $providerCode = GeneralSettings::getProviderType();
        $providerType = ProviderType::tryFrom($providerCode);
        if ($providerType === null) {
            throw new \RuntimeException(LangMsg::get(
                'PIPELINE_STEP_TESTER_UNKNOWN_PROVIDER',
                ['#PROVIDER_CODE#' => $providerCode],
            ));
        }

        $apiKey = GeneralSettings::getApiKey();
        if ($apiKey === '' && $providerType !== ProviderType::OpenAICompatible) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_API_KEY_MISSING'));
        }

        if ($step->type === StepType::Image) {
            $model = trim($step->model) !== '' ? trim($step->model) : ImageSettings::getDefaultImageModel($providerType);
            if ($model === '') {
                throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_IMAGE_MODEL_MISSING'));
            }
        } else {
            $model = SettingsUtils::resolveModel();
            if ($model === '') {
                throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_TESTER_MODEL_MISSING'));
            }
        }

        return ProviderConfigFactory::create($providerType, $apiKey, $model);
    }

    







    private function mergePlaceholders(array $first, array $second): array
    {
        
        $unique = [];
        foreach ([$first, $second] as $list) {
            foreach ($list as $placeholder) {
                $hash = $placeholder['type'] . ':' . $placeholder['key'];
                if (!isset($unique[$hash])) {
                    $unique[$hash] = $placeholder;
                }
            }
        }
        return array_values($unique);
    }

    


    private function stepHeader(StepConfig $step, int $index): array
    {
        return [
            'index' => $index,
            'order' => $step->order,
            'name' => $step->name,
            'type' => $step->type->value,
            'target_field' => $step->targetField,
        ];
    }

    





















    private function stepToArray(StepConfig $step, int $index, string $color): array
    {
        return [
            'index' => $index,
            'order' => $step->order,
            'name' => $step->name,
            'type' => $step->type->value,
            'target_field' => $step->targetField,
            'write_mode' => $step->writeMode->value,
            'requires_moderation' => $step->requiresModeration,
            'validation_fail_action' => $step->validationFailAction->value,
            'system_prompt' => $step->systemPrompt,
            'prompt' => $step->prompt,
            'model' => $step->model,
            'validators' => $step->validators,
            'postprocessors' => $step->postprocessors,
            'web_search' => $step->webSearch,
            'web_search_config' => $step->webSearchConfig,
            'image_count' => $step->imageCount,
            'image_params' => $step->imageParams,
            'color' => $color,
        ];
    }

    


    private function normalizeColor(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $color = trim($value);
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) === 1 ? $color : '';
    }
}
