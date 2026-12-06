<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Catalog\CatalogModalities;

final class OpenrouterImageCatalog
{
    









    public static function parse(array $response): array
    {
        $data = $response['data'] ?? $response;
        if (!is_array($data) || !array_is_list($data)) {
            return [];
        }

        $models = [];
        foreach ($data as $item) {
            $model = is_array($item) ? self::parseItem($item) : null;
            if ($model !== null) {
                $models[] = $model;
            }
        }

        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    


    private static function parseItem(array $item): ?ModelInfo
    {
        $id = is_string($item['id'] ?? null) ? trim($item['id']) : '';
        if ($id === '') {
            return null;
        }
        $params = OpenrouterImageParams::normalize($item['supported_parameters'] ?? null);
        $name = $item['name'] ?? null;

        return new ModelInfo(
            id: $id,
            name: is_string($name) && $name !== '' ? $name : $id,
            currency: 'USD',
            inputModalities: self::inputModalities($item['architecture'] ?? null, $params),
            outputModalities: [ModelInfo::MODALITY_IMAGE],
            imagePrice: self::pricingImagePrice($item['endpoints'] ?? null),
            imageParams: $params,
        );
    }

    






    private static function inputModalities(mixed $architecture, array $params): array
    {
        [$input] = CatalogModalities::fromArchitecture($architecture);
        if ($input !== []) {
            return $input;
        }

        return ImageParamDescriptor::inputLimit($params) !== 0
            ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE]
            : [ModelInfo::MODALITY_TEXT];
    }

    



    public static function pricingImagePrice(mixed $endpoints): string
    {
        if (!is_array($endpoints)) {
            return '';
        }
        if (!array_is_list($endpoints)) {
            $endpoints = [$endpoints];
        }

        $best = null;
        foreach ($endpoints as $endpoint) {
            $price = is_array($endpoint) && is_array($endpoint['pricing'] ?? null)
                ? self::endpointImagePrice($endpoint['pricing'])
                : null;
            if ($price !== null && ($best === null || $price < $best)) {
                $best = $price;
            }
        }

        return $best === null ? '' : self::formatPrice($best);
    }

    


    private static function endpointImagePrice(array $pricing): ?float
    {
        $plain = null;
        $variant = null;
        foreach ($pricing as $entry) {
            if (!self::isImageOutputPrice($entry)) {
                continue;
            }
            
            $cost = (float)$entry['cost_usd'];
            if (($entry['variant'] ?? null) === null) {
                $plain ??= $cost;
            } else {
                $variant ??= $cost;
            }
        }

        return $plain ?? $variant;
    }

    private static function isImageOutputPrice(mixed $entry): bool
    {
        return is_array($entry)
            && ($entry['unit'] ?? null) === 'image'
            && is_numeric($entry['cost_usd'] ?? null)
            && ($entry['billable'] ?? 'output_image') === 'output_image';
    }

    private static function formatPrice(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }
        $formatted = number_format($value, 8, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
