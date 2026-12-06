<?php



namespace Despi\Aiconnector\Main\StepPreset;

use Despi\Aiconnector\Main\Enum\StepType;




































final class StepPreset
{
    public const TONE_NEUTRAL = 'neutral';
    public const TONE_WARN = 'warn';
    public const TONE_TARGET = 'target';

    public const SECTION_REQUEST = 'request';
    public const SECTION_MODEL = 'model';
    public const SECTION_PROCESSING = 'processing';
    public const SECTION_WRITE = 'write';

    
    public const CUSTOM_ID_PREFIX = 'custom_';

    


    public const SECTION_KEYS = [
        self::SECTION_REQUEST => ['user_prompt', 'system_prompt'],
        self::SECTION_MODEL => ['web_search', 'web_search_config'],
        self::SECTION_PROCESSING => ['postprocessors_json', 'validators_json', 'validation_action'],
        self::SECTION_WRITE => ['write_mode', 'target_text_type'],
    ];

    





    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $description,
        public readonly array $chips,
        public readonly bool $isBlank,
        public readonly array $sections,
        public readonly array $template,
        public readonly array $targetHint,
        public readonly bool $custom = false,
        public readonly int $recordId = 0,
    ) {}

    


    public function stepType(): string
    {
        return (StepType::tryFrom($this->template['step_type']) ?? StepType::Text)->value;
    }

    




    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'chips' => $this->chips,
            'is_blank' => $this->isBlank,
            'step_type' => $this->stepType(),
            'sections' => $this->sections,
            'template' => $this->template,
            'target_hint' => $this->targetHint,
            'custom' => $this->custom,
            'record_id' => $this->recordId,
        ];
    }
}
