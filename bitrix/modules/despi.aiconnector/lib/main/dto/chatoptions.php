<?php


namespace Despi\Aiconnector\Main\Dto;

final class ChatOptions
{
    




    public function __construct(
        public readonly string $modelOverride = '',
        public readonly bool $jsonMode = false,
        public readonly string $sessionId = '',
    ) {}
}
