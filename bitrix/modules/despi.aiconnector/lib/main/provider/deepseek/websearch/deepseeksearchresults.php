<?php


namespace Despi\Aiconnector\Main\Provider\Deepseek\WebSearch;




final class DeepseekSearchResults
{
    
    public const CONTENT_MAX_LENGTH = 10000;

    



    private function __construct(
        public readonly int $total,
        public readonly array $items,
    ) {}

    public static function empty(): self
    {
        return new self(0, []);
    }

    


    public static function fromResponse(array $response, DeepseekWebSearchConfig $config): self
    {
        $results = is_array($response['results'] ?? null) ? $response['results'] : [];
        $total = 0;
        $items = [];

        foreach ($results as $result) {
            if (!is_array($result)) {
                continue;
            }
            ++$total;

            $url = self::stringField($result, 'url');
            if ($url === '') {
                continue;
            }
            $score = is_numeric($result['rerank_score'] ?? null) ? (float)$result['rerank_score'] : null;
            if ($score !== null && $score < $config->minScore) {
                continue;
            }

            $summary = self::stringField($result, 'summary');
            $snippet = self::stringField($result, 'snippet');
            $content = $config->needContent ? self::stringField($result, 'content') : '';

            if ($content !== '') {
                $text = mb_substr($content, 0, self::CONTENT_MAX_LENGTH);
            } else {
                $text = $summary !== '' ? $summary : $snippet;
            }

            $title = self::stringField($result, 'title');
            $items[] = [
                'title' => $title !== '' ? $title : $url,
                'url' => $url,
                'snippet' => $snippet,
                'text' => $text,
                'score' => $score,
            ];
        }

        return new self($total, $items);
    }

    




    public function annotations(): array
    {
        $annotations = [];
        foreach ($this->items as $item) {
            $annotations[] = [
                'type' => 'url_citation',
                'url_citation' => [
                    'url' => $item['url'],
                    'title' => $item['title'],
                    'content' => $item['snippet'],
                ],
            ];
        }

        return $annotations;
    }

    


    private static function stringField(array $result, string $key): string
    {
        $value = $result[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
