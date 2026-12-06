<?php


namespace Despi\Aiconnector\Main\Postprocessor;

class PostprocessorFactory
{
    public const TYPE_CODE_FENCE_STRIP = 'code_fence_strip';
    public const TYPE_HTML_BODY_EXTRACT = 'html_body_extract';

    





    public static function fromConfig(array $config): ?PostprocessorInterface
    {
        $type = isset($config['type']) && is_string($config['type']) ? $config['type'] : '';
        $params = isset($config['params']) && is_array($config['params']) ? $config['params'] : [];

        return match ($type) {
            self::TYPE_CODE_FENCE_STRIP => new CodeFenceStripper(
                languages: self::stringList($params, 'languages'),
                stripOnlyFullWrap: self::boolOr($params, 'stripOnlyFullWrap', true),
            ),
            self::TYPE_HTML_BODY_EXTRACT => new HtmlBodyExtractor(
                triggerOnlyOnFullDocument: self::boolOr($params, 'triggerOnlyOnFullDocument', true),
            ),
            default => null,
        };
    }

    




    public static function buildChain(array $configs): PostprocessorChain
    {
        $postprocessors = [];
        foreach ($configs as $config) {
            $postprocessor = self::fromConfig($config);
            if ($postprocessor !== null) {
                $postprocessors[] = $postprocessor;
            }
        }
        return new PostprocessorChain($postprocessors);
    }

    




    public static function knownTypes(): array
    {
        return [
            self::TYPE_CODE_FENCE_STRIP,
            self::TYPE_HTML_BODY_EXTRACT,
        ];
    }

    


    private static function boolOr(array $params, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $params)) {
            return $default;
        }
        $value = $params[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            return $value === '1' || strcasecmp($value, 'true') === 0;
        }
        return $default;
    }

    



    private static function stringList(array $params, string $key): array
    {
        $value = $params[$key] ?? null;
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            } elseif (is_int($item) || is_float($item)) {
                $result[] = (string) $item;
            }
        }
        return $result;
    }
}
