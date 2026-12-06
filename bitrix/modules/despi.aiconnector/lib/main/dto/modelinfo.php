<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Enum\ModelPurpose;

class ModelInfo
{
    
    public const MODALITY_TEXT = 'text';

    
    public const MODALITY_IMAGE = 'image';

    
    public const CONTROL_EFFORT = 'effort';

    
    public const CONTROL_MAX_TOKENS = 'max_tokens';

    
    public const CONTROL_EXCLUDE = 'exclude';

    




    public const REASONING_CONTROLS_ORDER = [
        self::CONTROL_EFFORT,
        self::CONTROL_MAX_TOKENS,
        self::CONTROL_EXCLUDE,
    ];

    







    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $ownedBy = '',
        public readonly string $promptPrice = '',
        public readonly string $completionPrice = '',
        public readonly string $currency = '',
        public readonly array $supportedParameters = [],
        public readonly bool $supportsReasoning = false,
        public readonly array $reasoningControls = [],
        public readonly array $inputModalities = [],
        public readonly array $outputModalities = [],
        public readonly string $imagePrice = '',
        public readonly array $imageParams = [],
    ) {}

    






    public function matchesPurpose(ModelPurpose $purpose): bool
    {
        return match ($purpose) {
            ModelPurpose::Text => $this->outputModalities === []
                || in_array(self::MODALITY_TEXT, $this->outputModalities, true),
            ModelPurpose::Vision => $this->vision(),
            ModelPurpose::Image => in_array(self::MODALITY_IMAGE, $this->outputModalities, true),
        };
    }

    


    public function outputsImage(): bool
    {
        return in_array(self::MODALITY_IMAGE, $this->outputModalities, true);
    }

    


    private function vision(): bool
    {
        $inputOk = $this->inputModalities === []
            || in_array(self::MODALITY_IMAGE, $this->inputModalities, true);
        $outputOk = $this->outputModalities === []
            || in_array(self::MODALITY_TEXT, $this->outputModalities, true);

        return $inputOk && $outputOk;
    }

    
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'ownedBy' => $this->ownedBy,
            'promptPrice' => $this->promptPrice,
            'completionPrice' => $this->completionPrice,
            'currency' => $this->currency,
            'supportedParameters' => $this->supportedParameters,
            'supportsReasoning' => $this->supportsReasoning,
            'reasoningControls' => $this->reasoningControls,
            'inputModalities' => $this->inputModalities,
            'outputModalities' => $this->outputModalities,
            'imagePrice' => $this->imagePrice,
            'imageParams' => $this->imageParams,
        ];
    }
}
