<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Prompt\PromptAssistant;






final class StepAssistantContext
{
    public const MAX_CATALOG = 200;
    public const MAX_TARGETS = 300;
    public const MAX_PREVIOUS_STEPS = 50;
    private const MAX_NAME_LENGTH = 200;
    private const MAX_CODE_LENGTH = 100;

    






    private function __construct(
        public readonly array $placeholders,
        public readonly array $allowedPlaceholders,
        public readonly array $catalog,
        public readonly array $targets,
        public readonly array $previousSteps,
        public readonly string $entityType,
    ) {}

    








    public static function fromArray(array $context, PromptAssistant $assistant = new PromptAssistant()): self
    {
        $previousSteps = self::normalizePreviousSteps($context['previous_steps'] ?? null);

        $placeholders = $assistant->normalizeContext($context, true);
        $selected = $assistant->tokenSet($placeholders);

        $allowed = $placeholders;
        $stepItems = [];
        foreach ($previousSteps as $step) {
            $item = [
                'type' => ModernPlaceholderResolver::TYPE_STEP,
                'key' => (string) $step['order'],
                'name' => $step['name'],
            ];
            if (!isset($selected[$item['type'] . ':' . $item['key']])) {
                $allowed[] = $item;
                $stepItems[$item['type'] . ':' . $item['key']] = $item;
            }
        }

        $catalog = [];
        $inCatalog = [];
        $rawCatalog = $context['catalog'] ?? null;
        if (is_array($rawCatalog)) {
            foreach ($assistant->normalizeContext(['placeholders' => $rawCatalog], true) as $item) {
                $hash = $item['type'] . ':' . $item['key'];
                
                if (isset($selected[$hash]) || $item['type'] === ModernPlaceholderResolver::TYPE_USERFIELD) {
                    continue;
                }
                
                if ($item['type'] === ModernPlaceholderResolver::TYPE_STEP && !isset($stepItems[$hash])) {
                    continue;
                }
                $catalog[] = $item;
                $inCatalog[$hash] = true;
            }
        }
        foreach ($stepItems as $hash => $item) {
            if (!isset($inCatalog[$hash])) {
                $catalog[] = $item;
            }
        }
        $catalog = array_slice($catalog, 0, self::MAX_CATALOG);

        $entityType = self::string($context['entity_type'] ?? null);
        $entityType = in_array($entityType, [EntityType::IblockElement->value, EntityType::IblockSection->value], true)
            ? $entityType
            : '';

        return new self(
            placeholders: $placeholders,
            allowedPlaceholders: $allowed,
            catalog: $catalog,
            targets: self::normalizeTargets($context['targets'] ?? null),
            previousSteps: $previousSteps,
            entityType: $entityType,
        );
    }

    




    public function imageStepOrders(): array
    {
        $orders = [];
        foreach ($this->previousSteps as $step) {
            if ($step['type'] === StepType::Image->value) {
                $orders[] = $step['order'];
            }
        }

        return $orders;
    }

    


    public function chosenTargetId(): ?string
    {
        foreach ($this->targets as $target) {
            if ($target['chosen']) {
                return $target['id'];
            }
        }

        return null;
    }

    




    public function findTarget(string $id): ?array
    {
        $id = trim($id);
        foreach ($this->targets as $target) {
            if ($target['id'] === $id) {
                return $target;
            }
        }
        foreach ($this->targets as $target) {
            if (strcasecmp($target['id'], $id) === 0) {
                return $target;
            }
        }

        return null;
    }

    




    public function findCatalogItem(string $type, string $key): ?array
    {
        $type = strtolower(trim($type));
        $key = strtoupper(trim($key));
        foreach ($this->catalog as $item) {
            if ($item['type'] === $type && $item['key'] === $key) {
                return $item;
            }
        }

        return null;
    }

    


    private static function normalizeTargets(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $targets = [];
        $seen = [];
        $hasChosen = false;
        foreach ($raw as $item) {
            if (count($targets) >= self::MAX_TARGETS) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }
            $id = trim(self::string($item['id'] ?? null));
            if ($id === '' || isset($seen[$id]) || mb_strlen($id) > self::MAX_CODE_LENGTH) {
                continue;
            }
            $seen[$id] = true;
            
            $chosen = !$hasChosen && self::flag($item['chosen'] ?? null);
            $hasChosen = $hasChosen || $chosen;
            $targets[] = [
                'id' => $id,
                'name' => mb_substr(trim(self::string($item['name'] ?? null)), 0, self::MAX_NAME_LENGTH),
                'place' => mb_substr(trim(self::string($item['place'] ?? null)), 0, self::MAX_CODE_LENGTH),
                'type' => mb_substr(trim(self::string($item['type'] ?? null)), 0, self::MAX_CODE_LENGTH),
                'html' => self::flag($item['html'] ?? null),
                'chosen' => $chosen,
            ];
        }

        return $targets;
    }

    


    private static function normalizePreviousSteps(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $steps = [];
        foreach ($raw as $item) {
            if (count($steps) >= self::MAX_PREVIOUS_STEPS) {
                break;
            }
            if (!is_array($item)) {
                continue;
            }
            $order = $item['order'] ?? null;
            if (is_string($order) && ctype_digit($order)) {
                $order = (int) $order;
            }
            if (!is_int($order) || $order < 1 || isset($steps[$order])) {
                continue;
            }
            
            $type = StepType::tryFrom(strtolower(trim(self::string($item['type'] ?? null)))) ?? StepType::Text;
            $steps[$order] = [
                'order' => $order,
                'name' => mb_substr(trim(self::string($item['name'] ?? null)), 0, self::MAX_NAME_LENGTH),
                'type' => $type->value,
            ];
        }
        ksort($steps);

        return array_values($steps);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    private static function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'y', 'yes'], true);
        }

        return false;
    }
}
