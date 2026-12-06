<?php


namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;

final class PromptImageData
{
    




    public const MAX_IMAGES_PER_PLACEHOLDER = 10;

    
    public const STATIC_KEY_PREFIX = 'IMAGE_STATIC_';

    





    public static function forStep(StepConfig $config): array
    {
        $data = [];
        foreach ($config->staticImages as $position => $image) {
            $data[self::STATIC_KEY_PREFIX . ($position + 1)] = (string)$image['file_id'];
        }

        return $data;
    }

    








    public static function inputTotal(array $parts, array $data): int
    {
        
        $shown = [];
        foreach ($parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                $shown[$part->image->label] = ($shown[$part->image->label] ?? 0) + 1;
            }
        }

        $resolver = new ModernPlaceholderResolver();
        $total = 0;
        foreach ($shown as $label => $count) {
            $total += $count;
            $full = $label !== '' ? $resolver->imageSourceTotal((string)$label, $data) : null;
            $perPlaceholder = $full !== null ? min($full, self::MAX_IMAGES_PER_PLACEHOLDER) : 0;
            if ($full === null || $perPlaceholder <= 0 || $full <= $perPlaceholder) {
                continue;
            }
            $total += intdiv($count, $perPlaceholder) * ($full - $perPlaceholder);
        }

        return $total;
    }
}
