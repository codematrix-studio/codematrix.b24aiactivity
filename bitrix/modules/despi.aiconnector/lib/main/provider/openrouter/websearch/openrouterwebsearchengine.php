<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter\WebSearch;

enum OpenrouterWebSearchEngine: string
{
    case Native = 'native';
    case Exa = 'exa';
    case Firecrawl = 'firecrawl';
    case Parallel = 'parallel';
}
