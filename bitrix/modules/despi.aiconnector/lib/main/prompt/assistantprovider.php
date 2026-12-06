<?php



namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Provider\ProviderInterface;

final class AssistantProvider
{
    public function __construct(
        public readonly ProviderInterface $provider,
        public readonly ProviderType $type,
        public readonly string $model,
    ) {}
}
