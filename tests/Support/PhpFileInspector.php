<?php

declare(strict_types=1);

namespace Tests\Support;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PhpFileInspector
{
    /**
     * @return list<string>
     */
    public static function phpFilesIn(string $relativeDir): array
    {
        $root = self::projectRoot().DIRECTORY_SEPARATOR.$relativeDir;

        if (! is_dir($root)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    public static function relativePath(string $filePath): string
    {
        $prefix = self::projectRoot().DIRECTORY_SEPARATOR;

        return str_starts_with($filePath, $prefix)
            ? substr($filePath, strlen($prefix))
            : $filePath;
    }

    private static function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function hasStrictTypes(string $filePath): bool
    {
        $tokens = self::significantTokens($filePath);
        $count = count($tokens);

        for ($i = 0; $i < $count - 4; $i++) {
            if ($tokens[$i]->id !== T_DECLARE) {
                continue;
            }

            if (
                $tokens[$i + 1]->text === '('
                && $tokens[$i + 2]->id === T_STRING
                && strtolower($tokens[$i + 2]->text) === 'strict_types'
                && $tokens[$i + 3]->text === '='
                && $tokens[$i + 4]->id === T_LNUMBER
                && $tokens[$i + 4]->text === '1'
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public static function functionCalls(string $filePath): array
    {
        $tokens = self::significantTokens($filePath);
        $count = count($tokens);
        $calls = [];

        for ($i = 0; $i < $count - 1; $i++) {
            $token = $tokens[$i];
            $next = $tokens[$i + 1];

            if ($next->text !== '(') {
                continue;
            }

            if ($token->id !== T_STRING && $token->id !== T_NAME_FULLY_QUALIFIED) {
                continue;
            }

            $prev = $i > 0 ? $tokens[$i - 1] : null;

            if ($prev !== null && in_array($prev->id, [
                T_OBJECT_OPERATOR,
                T_NULLSAFE_OBJECT_OPERATOR,
                T_DOUBLE_COLON,
                T_FUNCTION,
                T_NEW,
                T_CONST,
                T_CLASS,
            ], true)) {
                continue;
            }

            $name = ltrim($token->text, '\\');

            if (str_contains($name, '\\')) {
                continue;
            }

            $calls[] = strtolower($name);
        }

        return array_values(array_unique($calls));
    }

    /**
     * @return list<string>
     */
    public static function referencedClasses(string $filePath): array
    {
        $tokens = self::significantTokens($filePath);
        $count = count($tokens);
        $classes = [];
        $braceDepth = 0;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === '{') {
                $braceDepth++;
            } elseif ($token->text === '}') {
                $braceDepth = max(0, $braceDepth - 1);
            }

            if ($token->id === T_USE && $braceDepth === 0) {
                [$parsed, $endIndex] = self::parseUseStatement($tokens, $i + 1);
                array_push($classes, ...$parsed);
                $i = $endIndex;

                continue;
            }

            if ($token->id === T_NAME_FULLY_QUALIFIED) {
                $classes[] = ltrim($token->text, '\\');

                continue;
            }

            if ($token->id === T_STRING && isset($tokens[$i + 1]) && $tokens[$i + 1]->id === T_DOUBLE_COLON) {
                $classes[] = $token->text;
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * @return list<PhpToken>
     */
    private static function significantTokens(string $filePath): array
    {
        $contents = file_get_contents($filePath);

        if ($contents === false) {
            return [];
        }

        $tokens = PhpToken::tokenize($contents);

        return array_values(array_filter(
            $tokens,
            static fn (PhpToken $token): bool => ! in_array($token->id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return array{0: list<string>, 1: int}
     */
    private static function parseUseStatement(array $tokens, int $start): array
    {
        $count = count($tokens);
        $i = $start;

        if ($i < $count && in_array($tokens[$i]->id, [T_FUNCTION, T_CONST], true)) {
            while ($i < $count && $tokens[$i]->text !== ';') {
                $i++;
            }

            return [[], $i];
        }

        $classes = [];
        $current = '';
        $groupPrefix = null;

        for (; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === ';') {
                if ($current !== '') {
                    $classes[] = ltrim(($groupPrefix ?? '').$current, '\\');
                }

                return [$classes, $i];
            }

            if ($token->text === '{') {
                $groupPrefix = rtrim($current, '\\').'\\';
                $current = '';

                continue;
            }

            if ($token->text === '}') {
                if ($current !== '') {
                    $classes[] = ltrim(($groupPrefix ?? '').$current, '\\');
                    $current = '';
                }

                $groupPrefix = null;

                continue;
            }

            if ($token->text === ',') {
                if ($current !== '') {
                    $classes[] = ltrim(($groupPrefix ?? '').$current, '\\');
                    $current = '';
                }

                continue;
            }

            if ($token->id === T_AS) {
                // Skip the alias token.
                $i++;

                continue;
            }

            if (in_array($token->id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
                $current .= $token->text;
            }
        }

        return [$classes, $count - 1];
    }
}
