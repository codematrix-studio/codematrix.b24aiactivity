<?php


namespace Despi\Aiconnector\Main\Provider\Catalog;

use Despi\Aiconnector\Main\Dto\ModelInfo;

final class ImageCatalogMerge
{
    










    public static function merge(array $chat, array $image): array
    {
        $imageById = [];
        foreach ($image as $model) {
            $imageById[$model->id] ??= $model;
        }

        $byId = [];
        foreach ($chat as $model) {
            $pair = $imageById[$model->id] ?? null;
            $byId[$model->id] = $pair === null
                ? self::withoutOutput($model, ModelInfo::MODALITY_IMAGE)
                : self::combine($model, $pair);
        }
        foreach ($imageById as $id => $model) {
            $byId[$id] ??= self::withoutOutput($model, ModelInfo::MODALITY_TEXT);
        }

        $models = array_values($byId);
        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    


    public static function withoutOutput(ModelInfo $model, string $modality): ModelInfo
    {
        if (!in_array($modality, $model->outputModalities, true)) {
            return $model;
        }

        return self::rebuild(
            $model,
            $model->inputModalities,
            array_values(array_filter($model->outputModalities, static fn(string $item): bool => $item !== $modality)),
            $model->imagePrice,
            $model->imageParams,
        );
    }

    


    private static function combine(ModelInfo $chat, ModelInfo $image): ModelInfo
    {
        return self::rebuild(
            $chat,
            self::unionList($chat->inputModalities, $image->inputModalities),
            self::unionList($chat->outputModalities, $image->outputModalities),
            $chat->imagePrice !== '' ? $chat->imagePrice : $image->imagePrice,
            $image->imageParams !== [] ? $image->imageParams : $chat->imageParams,
        );
    }

    




    private static function rebuild(ModelInfo $model, array $input, array $output, string $imagePrice, array $imageParams): ModelInfo
    {
        return new ModelInfo(
            id: $model->id,
            name: $model->name,
            ownedBy: $model->ownedBy,
            promptPrice: $model->promptPrice,
            completionPrice: $model->completionPrice,
            currency: $model->currency,
            supportedParameters: $model->supportedParameters,
            supportsReasoning: $model->supportsReasoning,
            reasoningControls: $model->reasoningControls,
            inputModalities: $input,
            outputModalities: $output,
            imagePrice: $imagePrice,
            imageParams: $imageParams,
        );
    }

    




    private static function unionList(array $first, array $second): array
    {
        foreach ($second as $item) {
            if (!in_array($item, $first, true)) {
                $first[] = $item;
            }
        }

        return $first;
    }
}
