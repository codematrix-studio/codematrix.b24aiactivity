<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Image\ImageInputCaps;
use Despi\Aiconnector\Main\Image\ImageInputCapsResolver;
use Despi\Aiconnector\Main\Image\ImageInputGuard;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Pipeline\Graph\StepDependencyGraph;
use Despi\Aiconnector\Main\Pipeline\Graph\StepRefExtractor;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Prompt\PromptImageData;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ItemImagePreflight
{
    private PromptEngine $promptEngine;

    private ModernPlaceholderResolver $resolver;

    public function __construct(?PromptEngine $promptEngine = null)
    {
        $this->promptEngine = $promptEngine ?? new PromptEngine();
        $this->resolver = new ModernPlaceholderResolver();
    }

    







    public function check(array $stepEntries, array $entityData, ProviderInterface $provider, StepDependencyGraph $graph): ItemImagePreflightResult
    {
        $configs = [];
        foreach ($stepEntries as $entry) {
            $configs[$entry['config']->order] = $entry['config'];
        }
        ksort($configs);

        $skipped = [];
        foreach ($configs as $order => $config) {
            $reason = $this->rejectReason($config, $entityData, $provider, $configs);
            if ($reason === null) {
                continue;
            }
            if ($graph->dependentsTransitive($order) !== []) {
                return ItemImagePreflightResult::itemSkip($order, $reason);
            }
            $skipped[$order] = $reason;
        }

        return $skipped === [] ? ItemImagePreflightResult::clean() : new ItemImagePreflightResult(null, $skipped);
    }

    





    private function rejectReason(StepConfig $config, array $entityData, ProviderInterface $provider, array $configs): ?string
    {
        $data = array_merge($entityData, PromptImageData::forStep($config));

        $unconditional = StepRefExtractor::withoutConditionalBlocks($config->prompt);
        $emptySource = $this->emptyImageSource($unconditional, $data);
        if ($emptySource !== null) {
            return LangMsg::get('ITEM_IMAGE_PREFLIGHT_SOURCE_EMPTY', ['#SOURCE#' => $emptySource]);
        }
        $stepImages = $this->unconditionalStepImages($unconditional, $config->order, $configs);

        $refs = ImageInputGuard::partImages($this->promptEngine->renderParts($config->prompt, $data)->parts);
        $total = count($refs) + $stepImages;
        if ($total === 0 && $config->type !== StepType::Image) {
            return null;
        }

        $model = $this->stepModel($config, $provider);
        if ($config->type === StepType::Image && $model === '') {
            
            return null;
        }
        $caps = ImageInputCapsResolver::forProvider($provider, $model, $config->type);
        $label = $model !== '' ? $model : trim($provider->getConfig()->model);

        return $this->capsReason($config, $caps, $refs, $stepImages, $unconditional, $label);
    }

    





    private function emptyImageSource(string $unconditional, array $data): ?string
    {
        foreach ($this->resolver->extractPlaceholders($unconditional) as $placeholder) {
            if ($placeholder['type'] === ModernPlaceholderResolver::TYPE_STEP) {
                continue;
            }
            $source = $this->resolver->imageSource($placeholder['type'], $placeholder['key']);
            if ($source === null) {
                continue;
            }
            $ids = $this->resolver->resolveImageIds($placeholder['type'], $placeholder['key'], $data);
            if ($ids === null || $ids === []) {
                return $source;
            }
        }

        return null;
    }

    




    private function unconditionalStepImages(string $unconditional, int $currentOrder, array $configs): int
    {
        $count = 0;
        foreach ($this->resolver->extractPlaceholders($unconditional) as $placeholder) {
            if ($placeholder['type'] === ModernPlaceholderResolver::TYPE_STEP) {
                $count += $this->stepImageCount($placeholder['key'], $currentOrder, $configs);
            }
        }

        return $count;
    }

    





    private function capsReason(StepConfig $config, ImageInputCaps $caps, array $refs, int $stepImages, string $unconditional, string $label): ?string
    {
        $total = count($refs) + $stepImages;

        
        $min = $caps->min;
        if ($caps->accepts !== false && $min !== null && $total < $min
            && !$this->hasConditionalStepRefs($config, $unconditional)
        ) {
            return LangMsg::get('IMAGE_INPUT_GUARD_TOO_FEW', [
                '#MODEL#' => $label,
                '#COUNT#' => $total,
                '#MIN#' => $min,
            ]);
        }
        if ($total === 0) {
            return null;
        }

        if ($caps->accepts === false) {
            return LangMsg::get('IMAGE_INPUT_GUARD_NOT_ACCEPTED', ['#MODEL#' => $label]);
        }

        $max = $caps->max;
        if ($max === null || $total <= $max) {
            return $this->formatReason($refs, $caps, $config, $label);
        }
        if ($config->imageInputOverflow !== ImageInputOverflow::TakeFirst) {
            return LangMsg::get('IMAGE_INPUT_GUARD_TOO_MANY', [
                '#MODEL#' => $label,
                '#COUNT#' => $total,
                '#LIMIT#' => $max,
            ]);
        }

        
        
        return $this->formatReason(array_slice($refs, 0, max(0, $max - $stepImages)), $caps, $config, $label);
    }

    




    private function hasConditionalStepRefs(StepConfig $config, string $unconditional): bool
    {
        if ($unconditional === $config->prompt) {
            return false;
        }

        return $this->stepRefCount($config->prompt) > $this->stepRefCount($unconditional);
    }

    private function stepRefCount(string $text): int
    {
        $count = 0;
        foreach ($this->resolver->extractPlaceholders($text) as $placeholder) {
            if ($placeholder['type'] === ModernPlaceholderResolver::TYPE_STEP) {
                $count++;
            }
        }

        return $count;
    }

    





    private function stepImageCount(string $key, int $currentOrder, array $configs): int
    {
        if (!ctype_digit($key)) {
            return 0;
        }
        $source = $configs[(int)$key] ?? null;
        if ($source === null || $source->order >= $currentOrder || $source->type !== StepType::Image) {
            return 0;
        }

        return min(max(1, $source->imageCount), PromptImageData::MAX_IMAGES_PER_PLACEHOLDER);
    }

    







    private function formatReason(array $refs, ImageInputCaps $caps, StepConfig $config, string $label): ?string
    {
        $accepted = $caps->acceptedMimes();
        
        $convert = $config->convertImages || $config->type === StepType::Image;

        foreach ($refs as $ref) {
            $source = $ref->label !== '' ? $ref->label : 'file:' . $ref->fileId;
            $file = $ref->fileId > 0 ? \CFile::GetFileArray($ref->fileId) : false;
            if (!is_array($file)) {
                return LangMsg::get('IMAGE_INPUT_PREPARER_FILE_NOT_FOUND', ['#SOURCE#' => $source, '#FILE_ID#' => $ref->fileId]);
            }

            $mime = ImageInputPreparer::normalizeMime(is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : '');
            $verdict = ImageInputPreparer::formatVerdict($mime, $accepted, $convert);
            if ($verdict === ImageInputPreparer::FORMAT_UNREADABLE) {
                return LangMsg::get('IMAGE_INPUT_PREPARER_MIME_NOT_ALLOWED', [
                    '#SOURCE#' => $source,
                    '#FILE_ID#' => $ref->fileId,
                    '#MIME#' => $mime,
                ]);
            }
            if ($verdict === ImageInputPreparer::FORMAT_UNSUPPORTED) {
                return LangMsg::get('IMAGE_INPUT_GUARD_FORMAT_UNSUPPORTED', [
                    '#SOURCE#' => $source,
                    '#MODEL#' => $label,
                    '#FORMAT#' => ImageInputPreparer::formatList([$mime]),
                    '#FORMATS#' => ImageInputPreparer::formatList($accepted),
                ]);
            }
        }

        return null;
    }

    




    private function stepModel(StepConfig $config, ProviderInterface $provider): string
    {
        $model = trim($config->model);
        if ($model !== '' || $config->type !== StepType::Image) {
            return $model;
        }

        return ImageSettings::getDefaultImageModel($provider->getConfig()->type);
    }
}
