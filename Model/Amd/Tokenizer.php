<?php
/**
 * SMCstylus_JsBundler – minimal JS tokenizer for AMD naming.
 *
 * Not a parser: it only knows enough to skip strings, template literals (with ${} nesting),
 * comments and regex literals, and to track bracket depth and whether a token sits inside
 * a function body. Anything it does not understand makes tokenize() return null.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
declare(strict_types=1);

namespace SMCstylus\JsBundler\Model\Amd;

class Tokenizer
{
    /** A "/" after one of these punctuators starts a regex literal. */
    private const REGEX_AFTER_PUNCT = '(,=:[!&|?{};+-*%<>~^';

    /** A "/" after one of these keywords starts a regex literal. */
    private const REGEX_AFTER_WORD = [
        'return', 'typeof', 'case', 'in', 'of', 'delete', 'void', 'throw', 'new', 'else', 'do',
        'instanceof', 'yield', 'await',
    ];

    /** "(...) {" after these words is a block, not a function body. */
    private const BLOCK_HEADS = ['if', 'for', 'while', 'switch', 'catch', 'with', 'await'];

    /**
     * True when the source has no unterminated string/comment/regex/template and all
     * brackets match.
     *
     * @param string $source
     * @return bool
     */
    public function isBalanced(string $source): bool
    {
        return $this->tokenize($source) !== null;
    }

    /**
     * Significant tokens of the source, or null when it is not balanced.
     *
     * Each token: t = id|num|str|tpl|regex|punct, v = text (empty for regex; tpl is '${' when a
     * template chunk opens an expression, else empty),
     * o = byte offset, d = bracket depth before the token, f = number of enclosing
     * function bodies (0 = runs at script top level), w = the same without arrow function
     * bodies (0 = "this" is the global "this", arrows keep the outer one).
     *
     * ponytail: whole token list in memory (~250 B/token, a 500 KB minified file is ~40 MB);
     * switch to a generator if bundles start to include multi-MB files.
     *
     * @param string $s
     * @return array<int, array{t: string, v: string, o: int, d: int, f: int, w: int}>|null
     */
    public function tokenize(string $s): ?array
    {
        $len = strlen($s);
        $tokens = [];
        // Open brackets: [char, isFunctionBody, isNonArrowFunctionBody]; '$' = a template literal's ${ ... }.
        $stack = [];
        $fn = 0;
        $thisFn = 0;
        $prev = null;
        $parenHeads = [];
        $lastParenHead = null;
        $i = 0;
        if (substr($s, 0, 2) === '#!') {
            $i = strcspn($s, "\n");
        }
        $add = static function (string $t, string $v, int $o) use (&$tokens, &$prev, &$stack, &$fn, &$thisFn): void {
            $prev = ['t' => $t, 'v' => $v, 'o' => $o, 'd' => count($stack), 'f' => $fn, 'w' => $thisFn];
            $tokens[] = $prev;
        };

        while ($i < $len) {
            $c = $s[$i];
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r" || $c === "\f" || $c === "\v") {
                $i++;
                continue;
            }
            $start = $i;
            if ($c === '/' && ($s[$i + 1] ?? '') === '/') {
                $i += strcspn($s, "\n", $i);
                continue;
            }
            if ($c === '/' && ($s[$i + 1] ?? '') === '*') {
                $end = strpos($s, '*/', $i + 2);
                if ($end === false) {
                    return null;
                }
                $i = $end + 2;
                continue;
            }
            if ($c === '"' || $c === "'") {
                $i = $this->skipQuoted($s, $i, $c);
                if ($i < 0) {
                    return null;
                }
                $add('str', substr($s, $start, $i - $start), $start);
                continue;
            }
            if ($c === '`' || ($c === '}' && $stack && end($stack)[0] === '$')) {
                if ($c === '}') {
                    array_pop($stack);
                }
                $i = $this->skipTemplate($s, $i + 1);
                if ($i < 0) {
                    return null;
                }
                $open = $s[$i - 1] === '{';
                if ($open) {
                    // Stopped at "${": the expression is tokenized as code.
                    $stack[] = ['$', false];
                }
                $add('tpl', $open ? '${' : '', $start);
                continue;
            }
            if ($c === '/' && $this->regexAllowed($prev)) {
                $i = $this->skipRegex($s, $i + 1);
                if ($i < 0) {
                    return null;
                }
                $add('regex', '', $start);
                continue;
            }
            if (ctype_digit($c) || ($c === '.' && ctype_digit($s[$i + 1] ?? ''))) {
                $i += strspn($s, '0123456789abcdefABCDEFxXoObBnN_.', $i);
                // Exponent sign (1e+5), not in hex literals (0x1e+5 is an addition).
                if (($s[$i] ?? '') !== '' && strpos('+-', $s[$i]) !== false
                    && stripos($s[$i - 1], 'e') === 0 && stripos(substr($s, $start, 2), '0x') !== 0) {
                    $i++;
                    $i += strspn($s, '0123456789_', $i);
                }
                $add('num', substr($s, $start, $i - $start), $start);
                continue;
            }
            if (ctype_alpha($c) || $c === '_' || $c === '$' || $c === '\\' || ord($c) >= 0x80) {
                while ($i < $len && (ctype_alnum($s[$i]) || $s[$i] === '_' || $s[$i] === '$'
                    || $s[$i] === '\\' || ord($s[$i]) >= 0x80)) {
                    $i++;
                }
                $add('id', substr($s, $start, $i - $start), $start);
                continue;
            }

            // Punctuators: only the multi-char ones that matter here are kept together.
            $two = substr($s, $i, 2);
            if ($two === '++' || $two === '--' || $two === '=>') {
                $i += 2;
                $add('punct', $two, $start);
                continue;
            }
            $i++;
            if ($c === '(' || $c === '[') {
                if ($c === '(') {
                    $parenHeads[] = $prev;
                }
                $add('punct', $c, $start);
                $stack[] = [$c, false];
                continue;
            }
            if ($c === '{') {
                $isFn = $prev !== null && $prev['t'] === 'punct' && ($prev['v'] === '=>'
                    || ($prev['v'] === ')' && $lastParenHead !== null && $lastParenHead['t'] === 'id'
                        && !in_array($lastParenHead['v'], self::BLOCK_HEADS, true)));
                $isArrow = $isFn && $prev['v'] === '=>';
                $add('punct', $c, $start);
                // Stack entry: [char, isFunctionBody, isNonArrowFunctionBody].
                $stack[] = ['{', $isFn, $isFn && !$isArrow];
                $fn += $isFn ? 1 : 0;
                $thisFn += $isFn && !$isArrow ? 1 : 0;
                continue;
            }
            if ($c === ')' || $c === ']' || $c === '}') {
                $open = array_pop($stack);
                if ($open === null || $open[0] !== strtr($c, ')]}', '([{')) {
                    return null;
                }
                $fn -= $open[1] ? 1 : 0;
                $thisFn -= ($open[2] ?? false) ? 1 : 0;
                if ($c === ')') {
                    $lastParenHead = array_pop($parenHeads);
                }
                $add('punct', $c, $start);
                continue;
            }
            $add('punct', $c, $start);
        }

        return $stack ? null : $tokens;
    }

    /**
     * Offset after the closing quote, or -1 when unterminated.
     *
     * @param string $s
     * @param int $i offset of the opening quote
     * @param string $q quote char
     * @return int
     */
    private function skipQuoted(string $s, int $i, string $q): int
    {
        $len = strlen($s);
        for ($i++; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i += ($s[$i + 1] ?? '') === "\r" && ($s[$i + 2] ?? '') === "\n" ? 2 : 1;
            } elseif ($c === $q) {
                return $i + 1;
            } elseif ($c === "\n" || $c === "\r") {
                return -1;
            }
        }
        return -1;
    }

    /**
     * Offset after the closing backtick or after "${", or -1 when unterminated.
     *
     * @param string $s
     * @param int $i offset just inside the template chunk
     * @return int
     */
    private function skipTemplate(string $s, int $i): int
    {
        $len = strlen($s);
        for (; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === '`') {
                return $i + 1;
            } elseif ($c === '$' && ($s[$i + 1] ?? '') === '{') {
                return $i + 2;
            }
        }
        return -1;
    }

    /**
     * Offset after the regex flags, or -1 when unterminated.
     *
     * @param string $s
     * @param int $i offset just after the opening slash
     * @return int
     */
    private function skipRegex(string $s, int $i): int
    {
        $len = strlen($s);
        $inClass = false;
        for (; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '\\') {
                $i++;
            } elseif ($c === "\n" || $c === "\r") {
                return -1;
            } elseif ($c === '[') {
                $inClass = true;
            } elseif ($c === ']') {
                $inClass = false;
            } elseif ($c === '/' && !$inClass) {
                $i++;
                return $i + strspn($s, 'abcdefghijklmnopqrstuvwxyz', $i);
            }
        }
        return -1;
    }

    /**
     * Whether a "/" after this token starts a regex (otherwise it is a division).
     *
     * @param array{t: string, v: string}|null $prev
     * @return bool
     */
    private function regexAllowed(?array $prev): bool
    {
        if ($prev === null) {
            return true;
        }
        if ($prev['t'] === 'punct') {
            return strlen($prev['v']) === 1 && strpos(self::REGEX_AFTER_PUNCT, $prev['v']) !== false
                || $prev['v'] === '=>';
        }
        return $prev['t'] === 'id' && in_array($prev['v'], self::REGEX_AFTER_WORD, true)
            || $prev['t'] === 'tpl' && $prev['v'] === '${';
    }
}
