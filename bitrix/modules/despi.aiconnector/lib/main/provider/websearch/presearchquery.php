<?php


namespace Despi\Aiconnector\Main\Provider\WebSearch;

final class PreSearchQuery
{
    
    private const QUOTES = "\"'`\u{00AB}\u{00BB}\u{201C}\u{201D}\u{201E}\u{2018}\u{2019}";

    
    private const OPERATOR_PATTERN = '/(?<!\S)\(?(?:-?site|lang):[^\s)]*\)?/iu';

    



    public static function clean(string $answer): string
    {
        $query = (string)preg_replace('/\s+/u', ' ', $answer);
        $query = (string)preg_replace(self::OPERATOR_PATTERN, ' ', $query);
        $query = trim((string)preg_replace('/\s+/u', ' ', $query));
        
        $query = trim((string)preg_replace('/^(?:OR\s+|\|\s*)+|(?:\s+OR|\s*\|)+$/', '', $query));

        $quotes = preg_quote(self::QUOTES, '/');
        $query = (string)preg_replace('/^[' . $quotes . ']+|[' . $quotes . ']+$/u', '', $query);

        return trim($query);
    }

    


    public static function truncate(string $query, int $limit): string
    {
        if ($limit <= 0) {
            return '';
        }
        if (mb_strlen($query) <= $limit) {
            return $query;
        }

        $cut = mb_substr($query, 0, $limit);
        $next = mb_substr($query, $limit, 1);
        if ($next !== ' ') {
            $space = mb_strrpos($cut, ' ');
            if ($space !== false && $space > 0) {
                $cut = mb_substr($cut, 0, $space);
            }
        }

        return rtrim($cut, " \t,.;:-");
    }
}
