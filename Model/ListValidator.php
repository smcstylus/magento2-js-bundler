<?php
/**
 * SMCstylus_JsBundler – Module list validation.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Psr\Log\LoggerInterface;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class ListValidator
{
    /** @var array<string, array{mixins: array<string,true>, shim: array<string,true>, missing: bool}> */
    private array $configCache = [];

    public function __construct(
        private readonly Locator $locator,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Splits a {module name: path relative to frontend/<theme>/<locale>/} map into bundle-safe and rejected modules.
     *
     * @param string $theme e.g. Vendor/theme
     * @param string $locale e.g. fr_FR
     * @param array $modules
     * @return array{valid: array<string,string>, rejected: array<string,string>} rejected maps name to a reason
     */
    public function clean(string $theme, string $locale, array $modules): array
    {
        $valid = $rejected = [];
        $unsafe = $this->requireJsConfig($theme, $locale);
        $excludes = $this->config->excludes();
        $base = 'frontend/' . $theme . '/' . $locale . '/';
        $themeOk = (bool)preg_match(PageType::THEME_RE, $theme)
            && (bool)preg_match(PageType::LOCALE_RE, $locale);

        foreach ($modules as $name => $path) {
            $name = (string)$name;
            $reason = null;
            if (!$themeOk) {
                $reason = 'theme';
            } elseif (!preg_match('#^(text!)?[A-Za-z0-9_\-./]+$#', $name) || str_contains($name, '..')) {
                $reason = 'name';
            } elseif (!is_string($path) || $path === '' || str_contains($path, '..')
                || ($abs = $this->locator->absolute($base . $path)) === null
            ) {
                $reason = 'path';
            } elseif (!str_ends_with($path, str_starts_with($name, 'text!') ? '.html' : '.js')) {
                $reason = 'type';
            } elseif ($name === 'mage/requirejs/mixins' || str_contains($name, 'requirejs-config')
                || str_contains($path, 'requirejs-config') || $path === 'mage/requirejs/mixins.js'
            ) {
                $reason = 'loader';
            } elseif ($unsafe['missing']) {
                $reason = 'noconfig';
            } elseif ($this->excluded($name, $excludes)) {
                $reason = 'excluded';
            } elseif (isset($unsafe['mixins'][$name]) || isset($unsafe['mixins'][preg_replace('/\.js$/', '', $path)])) {
                $reason = 'mixin';
            } elseif (isset($unsafe['shim'][$name]) || isset($unsafe['shim'][preg_replace('/\.js$/', '', $path)])) {
                $reason = 'shim';
            } elseif (!is_file($abs)) {
                $reason = 'missing';
            }
            if ($reason === null) {
                $valid[$name] = $path;
            } else {
                $rejected[$name] = $reason;
            }
        }

        return ['valid' => $valid, 'rejected' => $rejected];
    }

    /**
     * @param string $name
     * @param string[] $excludes
     * @return bool
     */
    private function excluded(string $name, array $excludes): bool
    {
        foreach ($excludes as $pattern) {
            if ($pattern === $name || fnmatch($pattern, $name)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Mixin modules (keys inside config.config.mixins[target]) and shim keys of the deployed requirejs-config.js.
     *
     * @return array{mixins: array<string,true>, shim: array<string,true>, missing: bool}
     */
    private function requireJsConfig(string $theme, string $locale): array
    {
        $key = $theme . '|' . $locale;
        if (isset($this->configCache[$key])) {
            return $this->configCache[$key];
        }
        $out = ['mixins' => [], 'shim' => [], 'missing' => false];
        $file = preg_match(PageType::THEME_RE, $theme) && preg_match(PageType::LOCALE_RE, $locale)
            ? $this->locator->absolute('frontend/' . $theme . '/' . $locale . '/requirejs-config.js') : null;
        $src = $file !== null && is_file($file) ? (string)file_get_contents($file) : '';
        $out['missing'] = $src === '';
        $offset = 0;
        while (($at = strpos($src, 'var config', $offset)) !== false) {
            $offset = $at + 10;
            $brace = strpos($src, '{', $at);
            $end = strpos($src, 'require.config(config)', $at);
            if ($brace === false) {
                break;
            }
            try {
                $pos = $brace;
                $obj = $this->parseValue($src, $pos);
                foreach (array_keys($obj['shim'] ?? []) as $k) {
                    $out['shim'][(string)$k] = true;
                }
                // Rejected are the mixin modules (values of config.mixins[target]); targets stay bundleable.
                foreach ($obj['config']['mixins'] ?? [] as $mixinMap) {
                    foreach (is_array($mixinMap) ? array_keys($mixinMap) : [] as $k) {
                        $out['mixins'][(string)$k] = true;
                    }
                }
                $offset = $pos;
            } catch (\Throwable $e) {
                // Any parse failure (also a non-object shim/mixins value): conservative: every quoted string of the unparsable block counts as shimmed and mixed in.
                $this->logger->warning('JsBundler: unparsable requirejs-config block, rejecting all names in it (' . $e->getMessage() . ')');
                $block = substr($src, $brace, ($end === false ? strlen($src) : $end) - $brace);
                if (preg_match_all('/([\'"])([A-Za-z0-9_\-.\/!]+)\1/', $block, $m)) {
                    foreach ($m[2] as $s) {
                        $out['mixins'][$s] = $out['shim'][$s] = true;
                    }
                }
                $offset = $end === false ? strlen($src) : $end;
            }
        }

        return $this->configCache[$key] = $out;
    }

    /**
     * Tolerant JS value reader: returns the key map for object literals (nested objects as maps, everything else as
     * true) and advances $i past the value. Throws on malformed input.
     */
    private function parseValue(string $s, int &$i): mixed
    {
        $this->skip($s, $i);
        if (($s[$i] ?? '') !== '{') {
            $this->skipExpression($s, $i);
            return true;
        }
        $i++;
        $map = [];
        while (true) {
            $this->skip($s, $i);
            $c = $s[$i] ?? throw new \RuntimeException('eof');
            if ($c === '}') {
                $i++;
                return $map;
            }
            if ($c === '"' || $c === "'") {
                $key = $this->readString($s, $i);
            } elseif (preg_match('/\G[A-Za-z0-9_$\-.]+/', $s, $m, 0, $i)) {
                $key = $m[0];
                $i += strlen($key);
            } else {
                throw new \RuntimeException('key');
            }
            $this->skip($s, $i);
            if (($s[$i] ?? '') !== ':') {
                throw new \RuntimeException('colon');
            }
            $i++;
            $map[$key] = $this->parseValue($s, $i);
            $this->skip($s, $i);
            if (($s[$i] ?? '') === ',') {
                $i++;
            }
        }
    }

    /** Skips whitespace and comments. */
    private function skip(string $s, int &$i): void
    {
        $n = strlen($s);
        while ($i < $n) {
            if (ctype_space($s[$i])) {
                $i++;
            } elseif (substr($s, $i, 2) === '//') {
                $nl = strpos($s, "\n", $i);
                $i = $nl === false ? $n : $nl + 1;
            } elseif (substr($s, $i, 2) === '/*') {
                $e = strpos($s, '*/', $i + 2);
                $i = $e === false ? $n : $e + 2;
            } else {
                return;
            }
        }
    }

    private function readString(string $s, int &$i): string
    {
        $q = $s[$i++];
        $out = '';
        $n = strlen($s);
        while ($i < $n && $s[$i] !== $q) {
            if ($s[$i] === '\\') {
                $i++;
            }
            $out .= $s[$i++] ?? '';
        }
        if ($i >= $n) {
            throw new \RuntimeException('string');
        }
        $i++;
        return $out;
    }

    /** Skips a non-object value (string, array, function, regex, expression) up to the next top-level , or }. */
    private function skipExpression(string $s, int &$i): void
    {
        $n = strlen($s);
        $depth = 0;
        while ($i < $n) {
            $c = $s[$i];
            if ($c === '"' || $c === "'" || $c === '`') {
                $this->readString($s, $i);
                continue;
            }
            if ($c === '/' && in_array($s[$i + 1] ?? '', ['/', '*'], true)) {
                $this->skip($s, $i);
                continue;
            }
            if ($c === '{' || $c === '[' || $c === '(') {
                $depth++;
            } elseif ($c === '}' || $c === ']' || $c === ')') {
                if ($depth === 0) {
                    return;
                }
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                return;
            }
            $i++;
        }
        throw new \RuntimeException('eof');
    }
}
