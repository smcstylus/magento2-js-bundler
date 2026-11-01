<?php
/**
 * SMCstylus_JsBundler – gives an AMD module its explicit name so it can live in a bundle.
 *
 * Returns null whenever the result could differ from what RequireJS does when it loads the
 * file on its own; the caller then leaves the module out of the bundle and reports it.
 *
 * UMD wrappers: the single define( call is named wherever it sits (also inside
 * "if (typeof define === 'function' && define.amd)"). RequireJS gives an anonymous define()
 * executed while a file loads the name of that file, so naming the only call does exactly
 * what RequireJS would do. Two or more calls, or any use of define other than a call,
 * "typeof define", "define.amd" / define['amd'], a property key or a member (foo.define),
 * gives null.
 *
 * Ruling R7: a file with a define call keeps nothing else at top level ('use strict',
 * the define statement, or one IIFE/UMD wrapper statement holding the define anywhere, also in
 * a function passed as its argument like jQuery: ruling R7b), because any
 * other top-level code would run at bundle load instead of at require time.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
declare(strict_types=1);

namespace SMCstylus\JsBundler\Model\Amd;

class Namer
{
    /** Module names we are willing to write between single quotes. */
    private const NAME_PATTERN = '#^[A-Za-z0-9_\-./@:+~$]+$#';

    /** @var Tokenizer */
    private Tokenizer $tokenizer;

    /**
     * @param Tokenizer $tokenizer
     */
    public function __construct(Tokenizer $tokenizer)
    {
        $this->tokenizer = $tokenizer;
    }

    /**
     * Source with an explicitly named define, or null when that cannot be done safely.
     *
     * @param string $moduleName RequireJS module name, without ".js" (for text: without "text!" is fine)
     * @param string $source file contents
     * @param string $kind js|text
     * @return string|null
     */
    public function name(string $moduleName, string $source, string $kind): ?string
    {
        if ($kind === 'text') {
            return $this->text($moduleName, $source);
        }
        if ($kind !== 'js' || !preg_match(self::NAME_PATTERN, $moduleName)) {
            return null;
        }
        $tokens = $this->tokenizer->tokenize($source);
        if ($tokens === null) {
            return null;
        }

        $calls = [];
        // Something that changes meaning once the file runs inside a function instead of the global scope.
        $shimUnsafe = false;
        foreach ($tokens as $k => $t) {
            if ($t['t'] !== 'id') {
                continue;
            }
            $prev = $tokens[$k - 1] ?? null;
            $next = $tokens[$k + 1] ?? null;
            $v = $t['v'];
            if ($prev !== null && $this->is($prev, '.')) {
                // Member access: foo.define(, foo.return, ...
                continue;
            }
            if ($v !== 'define') {
                $shimUnsafe = $shimUnsafe || $this->escapesShim($t, $prev, $next);
                continue;
            }
            if ($next !== null && $this->is($next, ':') && $prev !== null && ($this->is($prev, '{') || $this->is($prev, ','))) {
                // Property key: {define: ...}
                continue;
            }
            if ($prev !== null && $prev['t'] === 'id' && $prev['v'] === 'typeof') {
                continue;
            }
            if ($next !== null && $this->is($next, '.') && ($tokens[$k + 2]['v'] ?? '') === 'amd') {
                continue;
            }
            // define['amd'] (knockout).
            if ($next !== null && $this->is($next, '[') && in_array($tokens[$k + 2]['v'] ?? '', ["'amd'", '"amd"'], true)
                && isset($tokens[$k + 3]) && $this->is($tokens[$k + 3], ']')) {
                continue;
            }
            if ($next === null || !$this->is($next, '(')
                || ($prev !== null && $prev['t'] === 'id' && $prev['v'] === 'function')) {
                // var define, function define(, define.apply, passing define around: not ours to guess.
                return null;
            }
            $after = $tokens[$this->closing($tokens, $k + 1) + 1] ?? null;
            if ($after !== null && $this->is($after, '{')) {
                // Method shorthand "define(a) { ... }" (or a call followed by a block): ambiguous.
                return null;
            }
            $calls[] = $k;
        }

        if (count($calls) > 1) {
            return null;
        }
        if (!$calls) {
            return $shimUnsafe ? null : "define('" . $moduleName . "', function(){ " . $source . "\n; });";
        }

        if (!$this->onlyDefineAtTopLevel($tokens, $calls[0])) {
            return null;
        }
        $open = $tokens[$calls[0] + 1];
        $first = $tokens[$calls[0] + 2] ?? null;
        if ($first === null || $first['t'] === 'tpl' || $this->is($first, ')')) {
            return null;
        }
        if ($first['t'] === 'str') {
            $sep = $tokens[$calls[0] + 3] ?? null;
            $named = substr($first['v'], 1, -1);
            if ($sep === null || !($this->is($sep, ',') || $this->is($sep, ')')) || strpos($named, '\\') !== false) {
                return null;
            }
            return $named === $moduleName ? $source : null;
        }
        $at = $open['o'] + 1;
        return substr($source, 0, $at) . "'" . $moduleName . "'," . substr($source, $at);
    }

    /**
     * Text plugin module: define('text!<name>', function(){ return "<json>"; });
     *
     * @param string $moduleName
     * @param string $source
     * @return string|null
     */
    private function text(string $moduleName, string $source): ?string
    {
        $name = strpos($moduleName, 'text!') === 0 ? substr($moduleName, 5) : $moduleName;
        // Default flags escape "/" and non-ASCII, so "</script>", U+2028/2029 are safe in JS.
        $json = json_encode($source);
        if ($json === false || !preg_match(self::NAME_PATTERN, $name)) {
            return null;
        }
        return "define('text!" . $name . "', function(){ return " . $json . "; });";
    }

    /**
     * Whether this identifier stops the file from being wrapped in a function:
     * top-level return/this, global declarations, ES module syntax.
     *
     * @param array{t: string, v: string, d: int, f: int, w: int} $t
     * @param array{t: string, v: string}|null $prev
     * @param array{t: string, v: string}|null $next
     * @return bool
     */
    private function escapesShim(array $t, ?array $prev, ?array $next): bool
    {
        switch ($t['v']) {
            case 'this':
                // Arrow bodies keep the outer "this", so only non-arrow function bodies count.
                return $t['w'] === 0;
            case 'return':
            case 'var':
                return $t['f'] === 0;
            case 'let':
            case 'const':
            case 'class':
            case 'export':
                return $t['d'] === 0;
            case 'import':
                return $t['d'] === 0 && !($next !== null && $this->is($next, '('));
            case 'function':
                // Outside any function a declaration is global (also inside blocks, Annex B).
                // Only a token that clearly makes it an expression keeps the shim safe;
                // anything else (";", "}", ")", a line ending without ";" (ASI), async...) is a declaration.
                return $t['f'] === 0 && !$this->expressionBefore($prev);
        }
        return false;
    }

    /**
     * Whether "function" after this token can only be a function expression.
     *
     * @param array{t: string, v: string}|null $prev
     * @return bool
     */
    private function expressionBefore(?array $prev): bool
    {
        if ($prev === null) {
            return false;
        }
        if ($prev['t'] === 'punct') {
            return in_array($prev['v'], ['=', '(', ',', '!', ':', '?', '+', '-', '~', '&', '|', '[', '*', '%',
                '<', '>', '^', '=>'], true);
        }
        return $prev['t'] === 'id' && in_array($prev['v'], ['return', 'typeof', 'void', 'new', 'delete', 'in',
            'instanceof', 'yield', 'await'], true);
    }

    /**
     * Ruling R7: the file's top level holds only optional 'use strict' directives and ";",
     * plus ONE statement that is either the define(...) call itself or one IIFE/UMD wrapper
     * statement that contains the define call anywhere (body or call arguments, R7b).
     * Anything else would run when the bundle loads instead of when the module is required.
     *
     * @param array<int, array{t: string, v: string, d: int}> $tokens
     * @param int $call index of the define identifier
     * @return bool
     */
    private function onlyDefineAtTopLevel(array $tokens, int $call): bool
    {
        $seq = [];
        foreach ($tokens as $k => $t) {
            if ($t['d'] === 0) {
                $seq[] = $k;
            }
        }
        while ($seq && ($this->is($tokens[$seq[0]], ';')
            || in_array($tokens[$seq[0]]['v'], ["'use strict'", '"use strict"'], true))) {
            array_shift($seq);
        }
        while ($seq && $this->is($tokens[end($seq)], ';')) {
            array_pop($seq);
        }
        if (!$seq) {
            return false;
        }
        $last = end($seq);

        // define(...);
        if ($seq[0] === $call) {
            return count($seq) === 3 && $last === $this->closing($tokens, $call + 1);
        }

        $unary = $tokens[$seq[0]];
        $isUnary = ($unary['t'] === 'punct' && in_array($unary['v'], ['!', '+', '-', '~'], true))
            || ($unary['t'] === 'id' && $unary['v'] === 'void');
        if ($isUnary && isset($seq[1]) && $this->is($tokens[$seq[1]], '(')) {
            // !(function(){ ... }()) (owl.carousel): same as the bare paren form.
            array_shift($seq);
        }

        // (function(){ ... }()) / (function(){ ... })() / (() => { ... })()
        if ($this->is($tokens[$seq[0]], '(')) {
            $p = $seq[0];
            $q = $this->closing($tokens, $p);
            $body = $this->wrapperBody($tokens, $p + 1);
            if ($body === null || !($q === $body[1] + 1 || $this->callAt($tokens, $body[1] + 1) === $q - 1)) {
                return false;
            }
            $outerCall = $q === $body[1] + 1 && count($seq) === 4 && $this->callAt($tokens, $q + 1) === $last;
            return (count($seq) === 2 || $outerCall) && $call > $seq[0] && $call < $last;
        }

        // !function(){ ... }()  (also + - ~ void)
        if ($isUnary) {
            $body = $this->wrapperBody($tokens, $seq[0] + 1);
            return $body !== null && $this->callAt($tokens, $body[1] + 1) === $last
                && $call > $seq[0] && $call < $last;
        }
        return false;
    }

    /**
     * [open, close] token indexes of the body of the function starting at $k
     * ("function [name](...) {" or "(...) => {"), or null when no such function starts there.
     *
     * @param array<int, array{t: string, v: string, d: int}> $tokens
     * @param int $k
     * @return array{0: int, 1: int}|null
     */
    private function wrapperBody(array $tokens, int $k): ?array
    {
        if (!isset($tokens[$k])) {
            return null;
        }
        if ($tokens[$k]['t'] === 'id' && $tokens[$k]['v'] === 'function') {
            $k++;
            if (isset($tokens[$k]) && $tokens[$k]['t'] === 'id') {
                $k++;
            }
            $params = $this->callAt($tokens, $k);
            $open = $params === null ? null : $params + 1;
        } else {
            $params = $this->callAt($tokens, $k);
            $arrow = $params === null ? null : ($tokens[$params + 1] ?? null);
            $open = $arrow !== null && $this->is($arrow, '=>') ? $params + 2 : null;
        }
        if ($open === null || !isset($tokens[$open]) || !$this->is($tokens[$open], '{')) {
            return null;
        }
        return [$open, $this->closing($tokens, $open)];
    }

    /**
     * Index of the ")" when a "(" group starts at $k, else null.
     *
     * @param array<int, array{t: string, v: string, d: int}> $tokens
     * @param int $k
     * @return int|null
     */
    private function callAt(array $tokens, int $k): ?int
    {
        return isset($tokens[$k]) && $this->is($tokens[$k], '(') ? $this->closing($tokens, $k) : null;
    }

    /**
     * @param array{t: string, v: string} $token
     * @param string $punct
     * @return bool
     */
    private function is(array $token, string $punct): bool
    {
        return $token['t'] === 'punct' && $token['v'] === $punct;
    }

    /**
     * Index of the bracket closing the one at $open: tokens are balanced, so it is the first
     * later token back at the same depth.
     *
     * @param array<int, array{t: string, v: string, d: int}> $tokens
     * @param int $open
     * @return int
     */
    private function closing(array $tokens, int $open): int
    {
        $depth = $tokens[$open]['d'];
        $count = count($tokens);
        for ($k = $open + 1; $k < $count; $k++) {
            if ($tokens[$k]['d'] === $depth) {
                return $k;
            }
        }
        return $count;
    }
}
