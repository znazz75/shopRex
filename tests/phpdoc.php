<?php
/**
 * Checks the comments above functions and properties, without a database:
 *
 *     php tests/phpdoc.php
 *
 * Editors such as PhpStorm read these comments (PHPDoc) to complete code and
 * to warn about mistakes. Every function needs one line for each parameter
 * and, unless it is a constructor, one for what it returns:
 *
 *     @param int $quantity Number of pieces
 *     @return string[]
 *
 * "array" alone says nothing about the content, so it has to be written as
 * string[], array<string, int> or array{name: string, price: float}.
 */

$root = dirname(__DIR__);
$problems = [];
$checked = 0;

/**
 * Notes what is missing in one comment.
 *
 * @param string $where   File and line, for the message
 * @param string $comment The comment, or "" if there is none
 * @param array<string, string> $expected Text that has to be in it => what it means
 * @return void
 */
function expectTags(string $where, string $comment, array $expected): void
{
    global $problems, $checked;
    $checked++;
    foreach ($expected as $pattern => $meaning) {
        if (!preg_match($pattern, $comment)) {
            $problems[] = "$where: $meaning is missing";
        }
    }
    // "array" that isn't followed by < or {
    if (preg_match('/@(param|return|var)\s+[^$\n]*?\barray\b(?![<{])(?=[^$\n]*(\$|\n|\*\/))/', preg_replace('/(@return|@var)\s+(\S+).*/', '$1 $2', $comment))) {
        $problems[] = "$where: \"array\" without its content";
    }
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS));
$paths = array_filter(array_map('strval', iterator_to_array($files, false)), fn ($path) => str_ends_with($path, '.php') && !str_contains($path, '/vendor/'));
foreach ([...$paths, ...glob("$root/tests/*.php"), ...glob("$root/config/*.php"), "$root/install.php"] as $path) {
    if (basename($path) === 'installed.php') {
        continue;
    }
    // PHP takes its own source apart into words ("tokens"); spaces don't matter here
    $tokens = array_values(array_filter(PhpToken::tokenize((string)file_get_contents($path)), fn ($token) => !$token->is(T_WHITESPACE)));
    $comment = '';
    foreach ($tokens as $i => $token) {
        $where = substr($path, strlen($root) + 1) . ':' . $token->line;
        if ($token->is(T_DOC_COMMENT)) {
            $comment = $token->text;
        } elseif ($token->is(T_FUNCTION) && ($tokens[$i + 1]->is(T_STRING) || $tokens[$i + 2]->is('('))) {
            $name = $tokens[$i + 1];
            if (!$name->is(T_STRING)) { // a function without a name
                continue;
            }
            $expected = $name->text === '__construct' ? [] : ['/@return\s+\S/' => "@return of $name->text()"];
            $depth = 0;
            for ($j = $i + 2; ; $j++) {
                $depth += match ($tokens[$j]->text) { '(', '[' => 1, ')', ']' => -1, default => 0 };
                if ($depth === 0) {
                    break;
                }
                if ($depth === 1 && $tokens[$j]->is(T_VARIABLE)) {
                    $expected['/@param\s+\S.*?' . preg_quote($tokens[$j]->text) . '\b/s'] = "@param {$tokens[$j]->text} of $name->text()";
                }
            }
            expectTags($where, $comment, $expected);
            $comment = '';
        } elseif ($token->is(T_VARIABLE) && $tokens[$i - 1]->is([T_STRING, T_ARRAY, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_STATIC])) {
            // public ?string $name = null; - but not a parameter, which ends with , or )
            $start = $i;
            while (!$tokens[$start]->is([';', '{', '}', '(', ',', T_DOC_COMMENT])) {
                $start--;
            }
            if ($tokens[$start + 1]->is([T_PUBLIC, T_PRIVATE, T_PROTECTED]) && $tokens[$i + 1]->is(['=', ';'])
                && !$tokens[$start]->is(['(', ','])) {
                expectTags($where, $comment, ['/@var\s+\S/' => "@var of $token->text"]);
                $comment = '';
            }
        } elseif ($token->is([';', '{', '}'])) {
            $comment = '';
        }
    }
}

echo implode("\n", $problems) . ($problems ? "\n\n" : '');
echo "$checked comments checked, " . count($problems) . " problems.\n";
exit($problems ? 1 : 0);
