<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Bip;

class WordList
{
    private static ?array $english = null;

    /**
     * 获取英文词表
     */
    public static function getEnglish(): array
    {
        if (self::$english === null) {
            self::$english = self::loadWordList();
        }
        return self::$english;
    }

    /**
     * 加载词表
     */
    private static function loadWordList(): array
    {
        $path = __DIR__ . '/wordlists/english.txt';
        if (!file_exists($path)) {
            throw new \RuntimeException("Word list not found: {$path}");
        }
        return array_map('trim', file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    }

    /**
     * 根据索引获取单词
     */
    public static function getWord(int $index): string
    {
        $words = self::getEnglish();
        if ($index < 0 || $index >= count($words)) {
            throw new \InvalidArgumentException("Invalid word index: {$index}");
        }
        return $words[$index];
    }

    /**
     * 根据单词获取索引
     */
    public static function getIndex(string $word): int
    {
        $words = self::getEnglish();
        $index = array_search(strtolower($word), array_map('strtolower', $words), true);
        if ($index === false) {
            throw new \InvalidArgumentException("Word not in list: {$word}");
        }
        return $index;
    }
}
