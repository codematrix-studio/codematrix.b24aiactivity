<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\NoImageParamsInterface;
use Despi\Aiconnector\Main\Provider\ProviderInterface;

final class ImageStepParams
{
    






    public static function split(ProviderInterface $provider, StepConfig $config, string $model): array
    {
        $params = [];
        foreach ($config->imageParams as $key => $value) {
            $params[(string)$key] = $value;
        }

        if ($params !== [] && $provider instanceof NoImageParamsInterface) {
            return ['accepted' => [], 'ignored' => array_keys($params)];
        }
        if ($params === [] || $model === '' || !$provider instanceof ImageGenerationAwareInterface) {
            return ['accepted' => $params, 'ignored' => []];
        }

        $known = [];
        foreach ($provider->describeImageParams($model) as $descriptor) {
            $known[$descriptor->key] = true;
        }
        if ($known === []) {
            return ['accepted' => $params, 'ignored' => []];
        }

        $accepted = [];
        $ignored = [];
        foreach ($params as $key => $value) {
            if (isset($known[$key])) {
                $accepted[$key] = $value;
            } else {
                $ignored[] = $key;
            }
        }

        return ['accepted' => $accepted, 'ignored' => $ignored];
    }

    








    public static function firstUnsupported(ProviderInterface $provider, array $params, string $model): ?array
    {
        if ($params === [] || $model === '' || !$provider instanceof ImageGenerationAwareInterface) {
            return null;
        }

        foreach ($provider->describeImageParams($model) as $descriptor) {
            if (array_key_exists($descriptor->key, $params) && !$descriptor->accepts($params[$descriptor->key])) {
                return ['descriptor' => $descriptor, 'value' => $params[$descriptor->key]];
            }
        }

        return null;
    }

    


    public static function ignoredDetails(ProviderInterface $provider, StepConfig $config, string $model): array
    {
        $ignored = self::split($provider, $config, $model)['ignored'];

        return $ignored === [] ? [] : ['ignored_params' => $ignored];
    }
}
