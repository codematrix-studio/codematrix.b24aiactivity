<?php



namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Prompt\StepAssistant\StepAssistantImageCatalog;
use Despi\Aiconnector\Main\Prompt\StepAssistant\StepAssistantImageProfileInterface;

final class StepAssistantImageProfile implements StepAssistantImageProfileInterface
{
    private ?StepAssistantImageCatalog $catalog = null;

    private function __construct(private readonly PipelineValidationContext $context) {}

    public static function fromProfile(): self
    {
        return new self(PipelineValidationContext::fromProfile());
    }

    public static function fromContext(PipelineValidationContext $context): self
    {
        return new self($context);
    }

    public function imageCatalog(): StepAssistantImageCatalog
    {
        return $this->catalog ??= $this->buildCatalog();
    }

    public function acceptsImageInput(string $model): ?bool
    {
        $context = $this->context;
        if ($context->providerAcceptsImages === false) {
            return false;
        }
        $model = trim($model) !== '' ? trim($model) : trim((string) $context->defaultTextModel);
        $modalities = $context->catalogModel($model)->inputModalities ?? [];
        if ($modalities === []) {
            return null;
        }

        return in_array(ModelInfo::MODALITY_IMAGE, $modalities, true);
    }

    public function stepIssues(array $rows): array
    {
        $issues = [];
        foreach (PipelineValidator::validateRaw(['complex_value' => $rows], $this->context)->issues as $issue) {
            $issues[] = ['code' => $issue->code->value, 'step' => $issue->stepOrder, 'message' => $issue->message];
        }

        return $issues;
    }

    private function buildCatalog(): StepAssistantImageCatalog
    {
        $context = $this->context;
        $default = trim((string) $context->defaultImageModel);
        $catalog = $context->providerGeneratesImages && $context->hasCatalogSource() ? $context->catalog() : null;
        if ($catalog === null) {
            return new StepAssistantImageCatalog($context->providerGeneratesImages, null, $default);
        }

        $models = [];
        foreach ($catalog as $info) {
            if ($info->outputsImage()) {
                $models[$info->id] = $info;
            }
        }

        return new StepAssistantImageCatalog(true, $models, $default);
    }
}
