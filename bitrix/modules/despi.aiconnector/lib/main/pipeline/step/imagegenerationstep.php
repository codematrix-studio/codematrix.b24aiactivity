<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Image\ImageInputCapsResolver;
use Despi\Aiconnector\Main\Image\ImageInputGuard;
use Despi\Aiconnector\Main\Image\ImageInputRejectedException;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Image\ImageStepValue;
use Despi\Aiconnector\Main\Image\ModuleFileException;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Prompt\PromptImageData;
use Despi\Aiconnector\Main\Provider\AbstractProvider;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\ImageSupportStateInterface;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageGenerationStep implements StepExecutorInterface
{
    



    public const FILE_SAVE_RETRY_LIMIT = 6;

    
    public const FILE_SAVE_RETRY_BASE_DELAY = 60;

    
    public const FILE_SAVE_RETRY_MAX_DELAY = 1800;

    



    public const MEDIA_URL_TTL_SECONDS = 518400;

    



    public const EMPTY_RESPONSE_RETRIES = 1;

    private readonly ImageInputPreparer $preparer;

    
    private ?ModuleFileStore $files;

    





    private array $inputsReports = [];

    



    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly PromptEngine $promptEngine,
        ?ModuleFileStore $files = null,
        ?ImageInputPreparer $preparer = null,
    ) {
        $this->files = $files;
        $this->preparer = $preparer ?? new ImageInputPreparer();
    }

    







    public function execute(
        StepConfig $config,
        array $entityData,
        array $previousResults = [],
        ?StepRunContext $context = null,
    ): PipelineResult {
        $generated = $this->generateResponse($config, $entityData, $previousResults, $context);
        if ($generated instanceof PipelineResult) {
            return $generated;
        }

        $result = $this->finalizeResponse(
            $config,
            $generated['response'],
            $context ?? StepRunContext::detached($config->order),
            $generated['inputTemplate'],
            $generated['genTimeSeconds'],
        );
        
        $this->releaseProviderFiles($generated['response'], $result);

        return $result;
    }

    











    public function generate(
        StepConfig $config,
        array $entityData,
        array $previousResults = [],
        ?StepRunContext $context = null,
    ): PipelineResult {
        $generated = $this->generateResponse($config, $entityData, $previousResults, $context);
        if ($generated instanceof PipelineResult) {
            return $generated;
        }

        $result = new PipelineResult(stepIndex: $config->order, stepType: StepType::Image);
        try {
            $result->receivedResponse = $this->files()->detachInlineMedia($generated['response']);
        } catch (ModuleFileException $e) {
            $result->markFailed(LangMsg::get('IMAGE_GENERATION_STEP_FILE_SAVE_FAILED', ['#ERROR#' => $e->getMessage()]), $e->scope);
            $result->applyPaidResponse($generated['response'], $generated['genTimeSeconds']);
        }

        return $result;
    }

    








    private function generateResponse(
        StepConfig $config,
        array $entityData,
        array $previousResults,
        ?StepRunContext $context,
    ): PipelineResult|array {
        if ($config->type !== StepType::Image) {
            return $this->failed($config, LangMsg::get(
                'IMAGE_GENERATION_STEP_UNSUPPORTED_STEP_TYPE',
                ['#STEP_TYPE#' => $config->type->value],
            ));
        }

        $model = $this->resolveModel($config);
        if ($model === '') {
            return $this->failed($config, LangMsg::get('IMAGE_GENERATION_STEP_MODEL_MISSING'), ProviderErrorScope::StepFatal);
        }

        if (!$this->provider instanceof ImageGenerationAwareInterface || !$this->provider->supportsImageGeneration($model)) {
            
            
            if ($this->provider instanceof ImageSupportStateInterface && $this->provider->imageSupportUnknown($model)) {
                return $this->failed($config, LangMsg::get('IMAGE_GENERATION_STEP_CATALOG_UNAVAILABLE', [
                    '#PROVIDER#' => $this->provider->getConfig()->type->value,
                    '#MODEL#' => $model,
                ]), ProviderErrorScope::Retryable);
            }
            return $this->failed($config, $this->unsupportedMessage($model), ProviderErrorScope::StepFatal);
        }

        $call = $this->prepare($config, $entityData, $previousResults);
        $request = $call->imageRequest ?? $this->buildRequest($config, $call->prompt, $call->systemPrompt, [], $model);

        try {
            $request = $this->resolveInputImages($request);
        } catch (ImageInputRejectedException $e) {
            
            
            
            $result = new PipelineResult(stepIndex: $config->order, stepType: StepType::Image);
            $result->markGraphSkip($e->getMessage(), ($context ?? StepRunContext::detached($config->order))->hasDependents);

            return $result;
        }

        $startedAt = microtime(true);
        try {
            $response = $this->provider->generateImages($request);
        } catch (\Throwable $e) {
            return $this->providerFailure($config, $e, $startedAt);
        }

        return [
            'response' => $response,
            'inputTemplate' => $call->inputTemplate,
            'genTimeSeconds' => microtime(true) - $startedAt,
        ];
    }

    




    public function isDeferred(StepConfig $config): bool
    {
        if ($config->type !== StepType::Image
            || !$this->provider instanceof DeferredGenerationAwareInterface
            || !$this->provider instanceof ImageGenerationAwareInterface
        ) {
            return false;
        }

        $model = $this->resolveModel($config);

        return $model !== '' && $this->provider->isDeferredCall($model, forImageStep: true);
    }

    







    public function prepare(StepConfig $config, array $entityData, array $previousResults = []): PreparedStepCall
    {
        $data = array_merge($entityData, $previousResults, PromptImageData::forStep($config));

        $userRendered = $this->promptEngine->renderParts($config->prompt, $data);
        $renderedSystemPrompt = '';
        $systemMap = [];
        if ($config->systemPrompt !== '') {
            [$renderedSystemPrompt, $systemMap] = $this->promptEngine->renderWithMap($config->systemPrompt, $data);
        }

        $this->configureProvider($config);

        $model = $this->resolveModel($config);
        $parts = $this->applyInputPolicy($config, $userRendered->hasImages() ? $userRendered->parts : [], $model, $data);

        return new PreparedStepCall(
            $userRendered->text,
            $renderedSystemPrompt,
            $model,
            $this->mergeMaps($systemMap, $userRendered->map),
            $parts,
            $this->buildRequest($config, $userRendered->text, $renderedSystemPrompt, $parts, $model),
        );
    }

    








    public function submit(PreparedStepCall $call): DeferredSubmitResult
    {
        $request = $call->imageRequest;
        if ($request === null) {
            throw new \LogicException(LangMsg::get('IMAGE_GENERATION_STEP_SUBMIT_UNPREPARED'));
        }

        if (!$this->provider instanceof DeferredGenerationAwareInterface) {
            throw new \LogicException(LangMsg::get(
                'IMAGE_GENERATION_STEP_PROVIDER_NOT_DEFERRED',
                ['#PROVIDER#' => get_class($this->provider)],
            ));
        }

        if (!$this->provider instanceof ImageGenerationAwareInterface) {
            throw new ProviderException(0, $this->unsupportedMessage($request->model), ProviderErrorScope::StepFatal);
        }

        
        
        $request = $this->resolveInputImages($request);

        $submitted = $this->provider->submitImages($request);
        if (!$submitted->isReady()) {
            return $submitted;
        }

        try {
            $response = $this->files()->detachInlineMedia($submitted->response);
        } catch (ModuleFileException $e) {
            throw new ProviderException(
                0,
                LangMsg::get('IMAGE_GENERATION_STEP_FILE_SAVE_FAILED', ['#ERROR#' => $e->getMessage()]),
                $e->scope,
            );
        }

        return DeferredSubmitResult::ready($response);
    }

    







    public function finalizeResponse(
        StepConfig $config,
        ProviderResponse $response,
        StepRunContext $context,
        array $inputTemplate = [],
        float $genTimeSeconds = 0.0,
    ): PipelineResult {
        $result = new PipelineResult(stepIndex: $config->order, stepType: StepType::Image);
        $requested = max(1, $config->imageCount);
        $rawContent = trim($response->content);

        $mediaList = ImageStepMedia::images($response, $requested);

        $saved = $this->saver()->save($response, $mediaList, $context);
        $fileIds = $saved['fileIds'];
        
        
        $result->mediaRetryResponse = $saved['retryResponse'];
        $result->mediaRetryError = $saved['retryError'];

        $imageDetails = array_merge(
            ImageStepParams::ignoredDetails($this->provider, $config, $this->resolveModel($config)),
            $this->inputsReports[$config->order] ?? [],
        );
        if (count($fileIds) < $requested) {
            $imageDetails['requested'] = $requested;
            $imageDetails['saved'] = count($fileIds);
        }
        $costData = $this->buildCostData($response, $genTimeSeconds, $imageDetails);

        if ($fileIds === []) {
            $result->rawResponse = $rawContent;
            $result->inputTemplate = $inputTemplate;
            $result->generationId = $response->generationId;
            $result->costData = $costData;
            self::markNothingSaved($result, $mediaList !== [], $rawContent, $saved['firstError'], $saved['firstScope']);

            return $result;
        }

        $result->markCompleted($rawContent, ImageStepValue::encode($fileIds), $response, $inputTemplate, $costData);
        
        $result->outputMedia = $saved['descriptors'];

        return $result;
    }

    





    private static function markNothingSaved(PipelineResult $result, bool $hadImages, string $rawContent, string $firstError, ProviderErrorScope $firstScope): void
    {
        if ($hadImages) {
            $result->markFailed(LangMsg::get('IMAGE_GENERATION_STEP_NO_IMAGES', ['#ERROR#' => $firstError]), $firstScope);
            return;
        }
        if ($rawContent !== '') {
            
            
            $result->markFailed(LangMsg::get('IMAGE_GENERATION_STEP_TEXT_WITHOUT_IMAGE', [
                '#TEXT#' => ImageModerationRefusal::clip($rawContent),
            ]), ProviderErrorScope::StepFatal);
            return;
        }
        $result->markFailed(
            LangMsg::get('IMAGE_GENERATION_STEP_NO_IMAGES', ['#ERROR#' => LangMsg::get('IMAGE_GENERATION_STEP_NO_MEDIA')]),
            ProviderErrorScope::Retryable,
        );
        $result->emptyResponse = true;
    }

    



    public function releaseProviderFiles(ProviderResponse $response, PipelineResult $result): void
    {
        $this->saver()->releaseProviderFiles($response, $result);
    }

    private function saver(): ImageResponseSaver
    {
        return new ImageResponseSaver($this->provider, $this->files());
    }

    



    public static function skipEmptyResponse(PipelineResult $result, bool $hasDependents): void
    {
        $result->errorScope = null;
        $result->markGraphSkip(LangMsg::get('IMAGE_GENERATION_STEP_EMPTY_RESPONSE_SKIP', [
            '#COUNT#' => self::EMPTY_RESPONSE_RETRIES + 1,
        ]), $hasDependents);
    }

    





    public static function shortfall(PipelineResult $result): ?array
    {
        if ($result->stepType !== StepType::Image || !$result->isCompleted()) {
            return null;
        }
        $details = $result->costData['cost_details'] ?? null;
        $image = is_array($details) ? ($details['image'] ?? null) : null;
        if (!is_array($image) || !is_numeric($image['requested'] ?? null) || !is_numeric($image['saved'] ?? null)) {
            return null;
        }
        $requested = (int)$image['requested'];
        $saved = (int)$image['saved'];

        return $saved < $requested ? ['requested' => $requested, 'saved' => $saved] : null;
    }

    






    public static function isFileSaveRetryable(PipelineResult $result): bool
    {
        if ($result->mediaRetryResponse === null || $result->skipped || $result->itemSkipped) {
            return false;
        }

        return $result->isCompleted() || $result->errorScope === ProviderErrorScope::Retryable;
    }

    









    public static function fileSaveRetryDelay(PipelineResult $result, int $retriesDone, ?int $sentAt, int $now): int
    {
        if ($retriesDone >= self::FILE_SAVE_RETRY_LIMIT) {
            if (!$result->isCompleted()) {
                $result->markFailed(LangMsg::get('IMAGE_GENERATION_STEP_FILE_SAVE_RETRIES_EXHAUSTED', [
                    '#COUNT#' => $retriesDone + 1,
                    '#ERROR#' => $result->error,
                ]), ProviderErrorScope::StepFatal);
            }
            return 0;
        }

        $delay = min(self::FILE_SAVE_RETRY_MAX_DELAY, self::FILE_SAVE_RETRY_BASE_DELAY << min(max(0, $retriesDone), 16));
        if ($sentAt !== null && $now + $delay - $sentAt >= self::MEDIA_URL_TTL_SECONDS) {
            if (!$result->isCompleted()) {
                $result->markFailed(LangMsg::get('IMAGE_GENERATION_STEP_MEDIA_URL_EXPIRED', [
                    '#ERROR#' => $result->error,
                ]), ProviderErrorScope::StepFatal);
            }
            return 0;
        }

        return $delay;
    }

    









    private function applyInputPolicy(StepConfig $config, array $parts, string $model, array $data): array
    {
        unset($this->inputsReports[$config->order]);
        if (ImageInputGuard::partImages($parts) === []) {
            return $parts;
        }

        $total = PromptImageData::inputTotal($parts, $data);
        $parts = ImageInputGuard::applyOverflow(
            $parts,
            ImageInputCapsResolver::forProvider($this->provider, $model, StepType::Image),
            $config->imageInputOverflow,
        );

        $report = ImageInputGuard::inputsDetails(count(ImageInputGuard::partImages($parts)), $total);
        if ($report !== []) {
            $this->inputsReports[$config->order] = $report;
        }

        return $parts;
    }

    


    private function resolveModel(StepConfig $config): string
    {
        $model = trim($config->model);
        if ($model !== '') {
            return $model;
        }

        return ImageSettings::getDefaultImageModel($this->provider->getConfig()->type);
    }

    



    private function configureProvider(StepConfig $config): void
    {
        $this->provider->disableWebSearch();

        if ($this->provider instanceof ReasoningAwareInterface) {
            $this->provider->disableReasoning();
        }

        if ($this->provider instanceof AbstractProvider) {
            $this->provider->setRequestTimeout($config->connectionTimeout);
        }
    }

    


    private function buildRequest(StepConfig $config, string $prompt, string $systemPrompt, array $parts, string $model): ImageRequest
    {
        return new ImageRequest(
            prompt: $prompt,
            systemPrompt: $systemPrompt,
            parts: $parts,
            count: $config->imageCount,
            params: ImageParams::fromArray(ImageStepParams::split($this->provider, $config, $model)['accepted']),
            model: $model,
        );
    }

    












    private function resolveInputImages(ImageRequest $request): ImageRequest
    {
        $unsupported = ImageStepParams::firstUnsupported($this->provider, $request->params->toArray(), $request->model);
        if ($unsupported !== null) {
            throw new ImageInputRejectedException(LangMsg::get('IMAGE_GENERATION_STEP_PARAM_UNSUPPORTED', [
                '#MODEL#' => $request->model,
                '#PARAM#' => $unsupported['descriptor']->key,
                '#VALUE#' => ImageParamDescriptor::valueText($unsupported['value']),
                '#ALLOWED#' => $unsupported['descriptor']->allowedText(),
            ]));
        }

        $caps = ImageInputCapsResolver::forProvider($this->provider, $request->model, StepType::Image);
        if (!$request->hasInputImages()) {
            ImageInputGuard::assertRefs([], $caps, $request->model);

            return $request;
        }

        $accepted = $caps->acceptedMimes();
        
        
        $convert = ImageInputPreparer::canConvertTo($accepted);
        ImageInputGuard::assertRefs(
            $request->inputImages(),
            $convert ? $caps->withoutFormatLimit() : $caps,
            $request->model,
        );

        return $request->withParts($this->preparer->forFormats($accepted, true)->resolveParts($request->parts));
    }

    





    private function buildCostData(ProviderResponse $response, float $genTimeSeconds, array $imageDetails): array
    {
        $costData = PipelineResult::costDataFromResponse($response, $genTimeSeconds);
        if ($imageDetails !== []) {
            $costDetails = $response->costDetails;
            $existing = $costDetails['image'] ?? [];
            $costDetails['image'] = is_array($existing) ? array_merge($existing, $imageDetails) : $imageDetails;
            $costData['cost_details'] = $costDetails;
        }

        return $costData;
    }

    







    private function providerFailure(StepConfig $config, \Throwable $e, float $startedAt): PipelineResult
    {
        if ($e instanceof ProviderTransportException) {
            $result = $e->requestSent
                ? $this->failed(
                    $config,
                    LangMsg::get('IMAGE_GENERATION_STEP_RESPONSE_LOST', ['#ERROR#' => $e->getMessage()]),
                    ProviderErrorScope::StepFatal,
                )
                : $this->failed($config, LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_ERROR', ['#ERROR#' => $e->getMessage()]));
            if ($e->paidResponse !== null) {
                
                $result->applyPaidResponse($e->paidResponse, microtime(true) - $startedAt);
            }

            return $result;
        }

        $result = $this->failed(
            $config,
            LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_ERROR', ['#ERROR#' => $e->getMessage()]),
            $e instanceof ProviderException ? $e->scope : null,
        );
        if ($e instanceof ProviderException && $e->paidResponse !== null) {
            $result->applyPaidResponse($e->paidResponse, microtime(true) - $startedAt);
        }

        return $result;
    }

    private function failed(StepConfig $config, string $error, ?ProviderErrorScope $scope = null): PipelineResult
    {
        $result = new PipelineResult(stepIndex: $config->order, stepType: StepType::Image);
        $result->markFailed($error, $scope);

        return $result;
    }

    private function unsupportedMessage(string $model): string
    {
        return LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_UNSUPPORTED', [
            '#PROVIDER#' => $this->provider->getConfig()->type->value,
            '#MODEL#' => $model,
        ]);
    }

    private function files(): ModuleFileStore
    {
        if ($this->files === null) {
            $this->files = new ModuleFileStore();
        }

        return $this->files;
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
}
