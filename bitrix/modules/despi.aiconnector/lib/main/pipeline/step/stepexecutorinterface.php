<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;

interface StepExecutorInterface
{
    





    public function execute(
        StepConfig $config,
        array $entityData,
        array $previousResults = [],
        ?StepRunContext $context = null,
    ): PipelineResult;

    


    public function isDeferred(StepConfig $config): bool;

    





    public function prepare(StepConfig $config, array $entityData, array $previousResults = []): PreparedStepCall;

    






    public function submit(PreparedStepCall $call): DeferredSubmitResult;

    




    public function finalizeResponse(
        StepConfig $config,
        ProviderResponse $response,
        StepRunContext $context,
        array $inputTemplate = [],
        float $genTimeSeconds = 0.0,
    ): PipelineResult;
}
