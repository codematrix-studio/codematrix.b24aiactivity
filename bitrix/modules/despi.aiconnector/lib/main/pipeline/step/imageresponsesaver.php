<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Image\ModuleFileException;
use Despi\Aiconnector\Main\Image\ModuleFileOwner;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Provider\Image\ProviderFileSourceInterface;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageResponseSaver
{
    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly ModuleFileStore $files,
    ) {
    }

    







    public function save(ProviderResponse $response, array $mediaList, StepRunContext $context): array
    {
        $descriptors = [];
        
        $savedByPosition = [];
        
        $failures = [];
        foreach ($mediaList as $position => $media) {
            try {
                $fileId = $this->saveMedia($media, self::fileOwner($context, $position + 1));
            } catch (\Throwable $e) {
                $failures[] = [$e->getMessage(), $e instanceof ModuleFileException ? $e->scope : ProviderErrorScope::Retryable];
                continue;
            }
            $savedByPosition[$position] = $fileId;
            $descriptors[] = ImageStepMedia::describeSaved($fileId, $media);
        }

        return self::outcome($response, $savedByPosition, $descriptors, $failures);
    }

    








    private static function outcome(ProviderResponse $response, array $savedByPosition, array $descriptors, array $failures): array
    {
        $fileIds = array_values($savedByPosition);
        $firstError = $failures[0][0] ?? '';
        $firstScope = $failures[0][1] ?? ProviderErrorScope::Retryable;
        $retryable = array_values(array_filter($failures, static fn (array $f): bool => $f[1] === ProviderErrorScope::Retryable));
        $retry = $retryable !== [] && ($fileIds !== [] || $firstScope === ProviderErrorScope::Retryable);

        return [
            'fileIds' => $fileIds,
            'descriptors' => $descriptors,
            'firstError' => $firstError,
            'firstScope' => $firstScope,
            'retryResponse' => $retry ? ImageStepMedia::withSavedFiles($response, $savedByPosition) : null,
            'retryError' => !$retry ? '' : ($fileIds === [] ? $firstError : $retryable[0][0]),
        ];
    }

    





    public function releaseProviderFiles(ProviderResponse $response, PipelineResult $result): void
    {
        if (!$this->provider instanceof ProviderFileSourceInterface) {
            return;
        }
        
        $pending = $result->mediaRetryResponse ?? $response;
        foreach ($pending->outputMedia as $media) {
            $ref = $media[ProviderFileSourceInterface::MEDIA_KEY] ?? null;
            if (is_string($ref) && $ref !== '') {
                $this->provider->deleteProviderFile($ref);
            }
        }
    }

    









    private function saveMedia(array $media, ModuleFileOwner $owner): int
    {
        $ref = $media[ProviderFileSourceInterface::MEDIA_KEY] ?? null;
        if (!is_string($ref) || $ref === '' || isset($media['file_id'])) {
            unset($media[ProviderFileSourceInterface::MEDIA_KEY]);
            return $this->files->saveFromMedia($media, $owner);
        }
        if (!$this->provider instanceof ProviderFileSourceInterface) {
            throw ModuleFileException::fatal(LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_FILE_UNSUPPORTED', [
                '#PROVIDER#' => $this->provider->getConfig()->type->value,
            ]));
        }

        try {
            $file = $this->provider->fetchProviderFile($ref);
        } catch (ProviderException $e) {
            $message = LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_FILE_FAILED', ['#REF#' => $ref, '#ERROR#' => $e->getMessage()]);
            throw $e->scope === ProviderErrorScope::StepFatal ? ModuleFileException::fatal($message) : ModuleFileException::retryable($message);
        } catch (ProviderTransportException $e) {
            throw ModuleFileException::retryable(LangMsg::get('IMAGE_GENERATION_STEP_PROVIDER_FILE_FAILED', ['#REF#' => $ref, '#ERROR#' => $e->getMessage()]));
        }

        return $this->files->saveFromMedia(['base64' => base64_encode($file['body'])], $owner);
    }

    
    private static function fileOwner(StepRunContext $context, int $index): ModuleFileOwner
    {
        return ModuleFileOwner::result(
            profileId: $context->profileId,
            entityType: $context->entityType,
            entityTypeId: $context->entityTypeId,
            entityId: $context->entityId,
            runId: $context->runId,
            stepOrder: $context->stepOrder,
            index: $index,
        );
    }
}
