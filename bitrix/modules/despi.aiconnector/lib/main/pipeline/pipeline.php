<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineFailureKind;
use Despi\Aiconnector\Main\Enum\TaskStatus;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Storage\PipelineStepConfigStorage;
use Despi\Aiconnector\Main\Storage\PipelineStepRunStorage;
use Despi\Aiconnector\Main\Storage\PipelineStorage;
use Despi\Aiconnector\Main\Storage\PipelineWriteStorage;

class Pipeline
{
    
    public const OUTCOME_FINISHED = 'finished';

    
    public const OUTCOME_WAITING = 'waiting';

    
    public const OUTCOME_BUDGET_EXHAUSTED = 'budget_exhausted';

    private PromptEngine $promptEngine;
    private PipelineStorage $pipelineStorage;
    private PipelineWriteStorage $pipelineWrites;
    private EntityGatewayFactory $entityGatewayFactory;
    private PipelineStepConfigStorage $stepConfigStorage;
    private ?ProviderInterface $providerOverride;
    private PipelineStepRunStorage $stepRunStorage;
    private ?ModuleFileStore $fileStore;

    


    public function __construct(
        ?PromptEngine $promptEngine = null,
        ?PipelineStorage $pipelineStorage = null,
        ?PipelineWriteStorage $pipelineWrites = null,
        ?EntityGatewayFactory $entityGatewayFactory = null,
        ?PipelineStepConfigStorage $stepConfigStorage = null,
        ?ProviderInterface $providerOverride = null,
        ?PipelineStepRunStorage $stepRunStorage = null,
        ?ModuleFileStore $fileStore = null,
    ) {
        $this->promptEngine = $promptEngine ?? new PromptEngine();
        $this->pipelineStorage = $pipelineStorage ?? new PipelineStorage();
        $this->pipelineWrites = $pipelineWrites ?? new PipelineWriteStorage();
        $this->entityGatewayFactory = $entityGatewayFactory ?? new EntityGatewayFactory();
        $this->stepConfigStorage = $stepConfigStorage ?? new PipelineStepConfigStorage();
        $this->providerOverride = $providerOverride;
        $this->stepRunStorage = $stepRunStorage ?? new PipelineStepRunStorage();
        $this->fileStore = $fileStore;
    }

    













    public function execute(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        ProviderConfig $providerConfig,
        array $stepEntries,
        array $retryConfig = [],
        int $taskerTaskId = 0,
        ?TickBudget $tickBudget = null,
    ): array {
        $gateway = $this->entityGatewayFactory->create($entityType);

        $impl = new \CDespiAiconnectorPipeline(
            $this->promptEngine,
            $this->pipelineStorage,
            $this->pipelineWrites,
            $gateway,
            $this->stepConfigStorage,
            $this->providerOverride,
            $this->stepRunStorage,
            $this->fileStore,
        );

        
        $result = $impl->execute(
            $profileId,
            $entityType,
            $entityTypeId,
            $entityId,
            $providerConfig,
            $stepEntries,
            $retryConfig,
            $taskerTaskId,
            $tickBudget,
        );

        return $result;
    }
}
