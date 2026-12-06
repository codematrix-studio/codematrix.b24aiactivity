<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Pipeline\Graph\StepRefExtractor;
use Despi\Aiconnector\Main\Prompt\PromptImageData;

final class ImageInputCount
{
    
    public const VERDICT_FITS = 'fits';
    
    public const VERDICT_EXCEEDED = 'exceeded';
    
    public const VERDICT_TAKE_FIRST = 'take_first';

    
    public const MAY_EXCEED_OPEN = 'open';
    
    public const MAY_EXCEED_CONDITIONAL = 'conditional';

    public function __construct(
        public readonly int $fixed,
        public readonly int $conditional,
        public readonly int $open,
    ) {}

    





    public static function of(array $userRefs, PipelineValidationContext $context): self
    {
        $fixed = 0;
        $conditional = 0;
        $open = 0;
        foreach ($userRefs as $ref) {
            if ($ref['source'] === StepRefExtractor::IMAGE_SOURCE_PROP) {
                $descriptor = ($context->fields() ?? [])[$ref['key']] ?? null;
                if ($descriptor === null || $descriptor->multiple) {
                    $open++;
                    continue;
                }
            }
            if ($ref['conditional']) {
                $conditional += $ref['count'];
            } else {
                $fixed += $ref['count'];
            }
        }

        return new self($fixed, $conditional, $open);
    }

    




    public function verdict(int $limit, ImageInputOverflow $overflow): string
    {
        if ($this->fixed <= $limit) {
            return self::VERDICT_FITS;
        }

        return $overflow === ImageInputOverflow::TakeFirst ? self::VERDICT_TAKE_FIRST : self::VERDICT_EXCEEDED;
    }

    






    public function mayExceed(int $limit, ImageInputOverflow $overflow): ?string
    {
        if ($overflow === ImageInputOverflow::TakeFirst || ($this->open === 0 && $this->conditional === 0)) {
            return null;
        }
        $openMax = $this->open * PromptImageData::MAX_IMAGES_PER_PLACEHOLDER;
        if ($this->fixed + $this->conditional + $openMax <= $limit) {
            return null;
        }

        return $this->open > 0 && $this->fixed + $openMax > $limit ? self::MAY_EXCEED_OPEN : self::MAY_EXCEED_CONDITIONAL;
    }

    




    public static function overflow(array $row): ImageInputOverflow
    {
        return ImageInputOverflow::fromMixed($row[ImageInputOverflow::ROW_KEY] ?? null);
    }
}
