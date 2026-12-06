<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Provider\Image\ImageRequest;

final class PreparedStepCall
{
    




    public function __construct(
        public readonly string $prompt,
        public readonly string $systemPrompt,
        public readonly string $model,
        public readonly array $inputTemplate,
        public readonly array $userParts = [],
        public readonly ?ImageRequest $imageRequest = null,
    ) {}
}
