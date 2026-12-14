<?php

namespace App\Support;

final class SimplifiedChinese
{
    public static function convert(string $text): string
    {
        if ($text === '' || !preg_match('/[\x80-\xFF]/', $text)) {
            return $text;
        }

        static $characters;
        static $cache = [];
        if (isset($cache[$text])) {
            return $cache[$text];
        }
        $characters ??= json_decode(file_get_contents(database_path('data/simplified-chinese-characters.json')), true, 512, JSON_THROW_ON_ERROR);
        if (count($cache) >= 2048) {
            $cache = [];
        }

        return $cache[$text] = strtr($text, $characters);
    }
}
