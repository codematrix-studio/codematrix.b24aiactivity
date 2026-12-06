<?php


namespace Despi\Aiconnector\Main\Postprocessor;

interface PostprocessorInterface
{
    public function process(string $content): string;

    public function getName(): string;
}
