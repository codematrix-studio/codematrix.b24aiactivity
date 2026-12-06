<?php


namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Prompt\Placeholder\ConditionalBlock;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PromptEngine
{
    



    private const IMAGE_SENTINEL = "\x1FAICIMG%d\x1F";
    private const IMAGE_SENTINEL_PATTERN = "/\x1FAICIMG(\\d+)\x1F/";

    
    public const MAP_FILE_PREFIX = 'file:';

    private ModernPlaceholderResolver $resolver;
    private ConditionalBlock $conditionalBlock;

    public function __construct()
    {
        $this->resolver = new ModernPlaceholderResolver();
        $this->conditionalBlock = new ConditionalBlock($this->resolver);
    }

    











    public function render(string $template, array $data): string
    {
        return $this->renderInternal($template, $data)->text;
    }

    










    public function renderWithMap(string $template, array $data): array
    {
        $rendered = $this->renderInternal($template, $data);
        return [$rendered->text, $rendered->map];
    }

    






    public function renderParts(string $template, array $data): RenderedPrompt
    {
        return $this->renderInternal($template, $data);
    }

    




    public function extractPlaceholders(string $template): array
    {
        return $this->resolver->extractPlaceholders($template);
    }

    


    public function hasUnresolved(string $text): bool
    {
        if ($this->resolver->hasUnresolved($text)) {
            return true;
        }
        return (bool) preg_match('/\{IF\s|\{\/IF\}/', $text);
    }

    


    private function renderInternal(string $template, array $data): RenderedPrompt
    {
        $afterIf = $this->conditionalBlock->process($template, $data);

        $map = $this->collectSubstitutionMap($afterIf, $data);

        $images = [];
        $withSentinels = $this->replaceImages($afterIf, $data, $images);
        $resolved = $this->resolver->resolve($withSentinels, $data);
        $cleaned = $this->cleanUnresolved($resolved);

        if ($images === []) {
            $text = trim($cleaned);
            return new RenderedPrompt($text, [MessagePart::text($text)], $map);
        }

        $text = trim((string) preg_replace_callback(
            self::IMAGE_SENTINEL_PATTERN,
            fn (array $m): string => $this->imageLabel($images[(int) $m[1]]['source'] ?? ''),
            $cleaned,
        ));

        return new RenderedPrompt($text, $this->splitParts($cleaned, $images), $map);
    }

    






    private function replaceImages(string $text, array $data, array &$images): string
    {
        return (string) preg_replace_callback(
            ModernPlaceholderResolver::PATTERN,
            function (array $m) use ($data, &$images): string {
                $ids = $this->resolver->resolveImageIds($m[1], $m[2], $data);
                if ($ids === null) {
                    return $m[0];
                }
                if ($ids === []) {
                    return '';
                }

                $index = count($images);
                $images[$index] = [
                    'source' => $this->resolver->imageSource($m[1], $m[2]) ?? '',
                    'ids' => $ids,
                ];

                return sprintf(self::IMAGE_SENTINEL, $index);
            },
            $text,
        );
    }

    






    private function splitParts(string $cleaned, array $images): array
    {
        $segments = preg_split(self::IMAGE_SENTINEL_PATTERN, $cleaned, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($segments === false) {
            $segments = [$cleaned];
        }

        $last = count($segments) - 1;
        $parts = [];
        foreach ($segments as $position => $segment) {
            if ($position % 2 === 1) {
                $image = $images[(int) $segment] ?? null;
                if ($image === null) {
                    continue;
                }
                foreach ($image['ids'] as $fileId) {
                    $parts[] = MessagePart::image(ImageInput::ref($fileId, $image['source']));
                }
                continue;
            }

            if ($position === 0) {
                $segment = ltrim($segment);
            }
            if ($position === $last) {
                $segment = rtrim($segment);
            }
            if ($segment !== '') {
                $parts[] = MessagePart::text($segment);
            }
        }

        return $parts;
    }

    private function imageLabel(string $source): string
    {
        return LangMsg::get('PROMPT_ENGINE_IMAGE_LABEL', ['#SOURCE#' => $source]);
    }

    








    private function collectSubstitutionMap(string $text, array $data): array
    {
        $placeholders = $this->resolver->extractPlaceholders($text);

        $map = [];
        foreach ($placeholders as $placeholder) {
            $ids = $this->resolver->resolveImageIds($placeholder['type'], $placeholder['key'], $data);
            if ($ids === []) {
                continue;
            }
            $value = $ids !== null
                ? self::MAP_FILE_PREFIX . implode(',', $ids)
                : $this->resolver->resolveValue($placeholder['type'], $placeholder['key'], $data);
            if ($value === null) {
                continue;
            }

            $raw = $placeholder['raw'];
            if (!array_key_exists($raw, $map)) {
                $map[$raw] = $value;
            }
        }

        return $map;
    }

    





    private function cleanUnresolved(string $text): string
    {
        $text = (string) preg_replace('/\{\{\s*[a-z_][a-z_0-9]*\s*:[^}]+\}\}/i', '', $text);
        $text = (string) preg_replace('/\{IF\s+[^{}]*\}/', '', $text);
        $text = (string) preg_replace('/\{IF\s+/', '', $text);
        $text = (string) preg_replace('/\{\/IF\}/', '', $text);
        return $text;
    }
}
