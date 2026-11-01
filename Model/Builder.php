<?php
/**
 * SMCstylus_JsBundler – builds the bundle files for the deployed themes and locales.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Framework\Code\Minifier\Adapter\Js\JShrink;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use SMCstylus\JsBundler\Model\Amd\Namer;
use SMCstylus\MainCore\Model\StaticAsset\Locator;
use SMCstylus\JsBundler\Model\Sri\Writer as SriWriter;

class Builder
{
    private const LOCK = 'smc_jsbundler_build';
    private const EVENT = 'smcjsbundler_build_after';
    private const TYPES = ['cms', 'category', 'product', 'cart', 'checkout'];

    public function __construct(
        private readonly Config $config,
        private readonly ListRepository $lists,
        private readonly ListValidator $validator,
        private readonly Planner $planner,
        private readonly Namer $namer,
        private readonly Locator $locator,
        private readonly SriWriter $sri,
        private readonly BuildRepository $builds,
        private readonly LockManagerInterface $lock,
        private readonly JShrink $shrink,
        private readonly LoggerInterface $logger,
        private readonly EventManager $events
    ) {
    }

    /** @var string[] files committed by the running build, relative to pub/static */
    private array $written = [];

    /** @var string[] files removed by the running build, relative to pub/static */
    private array $deleted = [];

    /**
     * Builds every deployed theme/locale that has lists (or just the given theme and/or locale).
     *
     * @return array<string, mixed> [theme][locale][type] => file, size, sha256, modules, skipped; 'errors' => string[]
     */
    public function build(?string $theme = null, ?string $locale = null): array
    {
        $out = ['errors' => []];
        $this->written = $this->deleted = [];
        $started = microtime(true);
        if (!$this->lock->lock(self::LOCK, 0)) {
            $out['errors'][] = 'Another JS Bundler build is running.';
            return $out;
        }
        try {
            foreach ($this->locator->themeLocales('frontend') as $pair) {
                if (($theme !== null && $pair['theme'] !== $theme) || ($locale !== null && $pair['locale'] !== $locale)) {
                    continue;
                }
                try {
                    $typeLists = $this->lists->get($pair['theme']);
                    if ($typeLists) {
                        $out[$pair['theme']][$pair['locale']] = $this->buildOne($pair['theme'], $pair['locale'], $typeLists);
                    }
                } catch (\Throwable $e) {
                    $this->logger->error('JsBundler build failed: ' . $e->getMessage());
                    $out['errors'][] = $pair['theme'] . ' ' . $pair['locale'] . ': ' . $e->getMessage();
                }
            }
        } finally {
            $this->lock->unlock(self::LOCK);
        }
        try {
            $this->builds->saveReport($out['errors'], microtime(true) - $started);
        } catch (\Throwable $e) {
            $this->logger->warning('JsBundler: cannot keep the build report: ' . $e->getMessage());
        }
        // Only files of builds whose commit sequence completed (written) and the old files then removed (deleted); a
        // failed theme/locale adds none, so a fully failed build dispatches nothing. An observer failure never fails the build.
        if ($this->written || $this->deleted) {
            try {
                $this->events->dispatch(self::EVENT, [
                    'files' => array_values(array_unique($this->written)),
                    'deleted' => array_values(array_unique($this->deleted)),
                ]);
            } catch (\Throwable $e) {
                $this->logger->error('JsBundler: ' . self::EVENT . ' observer failed: ' . $e->getMessage());
            }
        }

        return $out;
    }

    /**
     * @param array<string, array<string,string>> $typeLists
     * @return array<string, array<string,mixed>>
     */
    private function buildOne(string $theme, string $locale, array $typeLists): array
    {
        $base = 'frontend/' . $theme . '/' . $locale . '/';
        $rejected = [];
        foreach ($typeLists as $type => $modules) {
            $clean = $this->validator->clean($theme, $locale, $modules);
            $typeLists[$type] = $clean['valid'];
            $rejected[$type] = $clean['rejected'];
        }
        $enabled = array_values(array_filter(self::TYPES, fn($t) => $this->config->isTypeEnabled($t)));
        $plan = $this->planner->plan($typeLists, $enabled, $this->config->commonThreshold());

        $result = $rows = $sri = $staged = [];
        $version = $this->locator->deployedVersion();
        foreach ($plan as $type => $modules) {
            $skipped = $rejected[$type] ?? [];
            $parts = $names = [];
            foreach ($modules as $name => $path) {
                $code = $this->moduleCode((string)$name, $base . $path, $path);
                if ($code === null) {
                    $skipped[$name] = 'unnamable';
                    continue;
                }
                $parts[] = $code;
                $names[] = $name;
            }
            if (!$parts) {
                continue;
            }
            $content = implode(";\n", $parts) . ";\n";
            $sha = hash('sha256', $content);
            // Content-hashed names: every rebuild that changes a file changes its URL, so no browser or page cache
            // can pair an old config with a new bundle. The bundle's SRI hash travels in its config file (itself
            // SRI-checked on payment pages), so fallback.js has it before the first module request.
            $id = 'smcjsbundler/bundle-' . $type . '.' . substr($sha, 0, 8);
            $file = $base . $id . '.js';
            $sri[$file] = $this->sri->hashFor($content);
            $configJs = 'require.config({bundles:{"' . $id . '":'
                . json_encode($names, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
                . '},config:{smcjsbundler:{sri:{"' . $id . '":' . json_encode($sri[$file], JSON_UNESCAPED_SLASHES) . '}}}});';
            $configFile = $base . 'smcjsbundler/requirejs-config-' . $type . '.' . substr(hash('sha256', $configJs), 0, 8) . '.js';
            $staged[] = $this->stage($file, $content);
            $staged[] = $this->stage($configFile, $configJs);
            $sri[$configFile] = $this->sri->hashFor($configJs);
            $rows[] = [
                'theme' => $theme, 'locale' => $locale, 'page_type' => $type, 'file' => $file,
                'size' => strlen($content), 'sha256' => $sha, 'module_count' => count($names),
                'deploy_version' => $version, 'built_at' => gmdate('Y-m-d H:i:s'),
                'skipped' => $skipped ? json_encode($skipped, JSON_UNESCAPED_SLASHES) : null,
                'config_file' => $configFile,
            ];
            $result[$type] = ['file' => $file, 'size' => strlen($content), 'sha256' => $sha,
                'modules' => count($names), 'skipped' => $skipped];
        }

        // Files of the previous generation stay one more build, for pages cached with their names. An identical
        // rebuild (same names) is not a new generation: it carries the previous list on.
        $old = $this->builds->all($theme, $locale);
        $oldFiles = [];
        foreach ($old as $row) {
            array_push($oldFiles, (string)$row['file'], (string)$row['config_file']);
        }
        $oldFiles = array_values(array_filter(array_unique($oldFiles)));
        $newFiles = array_keys($sri);
        $previous = $old && array_diff($oldFiles, $newFiles) === [] && array_diff($newFiles, $oldFiles) === []
            ? (json_decode((string)$old[0]['previous_files'], true) ?: []) : $oldFiles;
        foreach ($rows as $i => $row) {
            $rows[$i]['previous_files'] = json_encode(array_values($previous), JSON_UNESCAPED_SLASHES);
        }

        try {
            // Commit order keeps a reader from ever seeing a file whose hash or row disagree with it: no current row
            // (the loader falls back to no bundles) while hash and files change, rows last. A failure leaves no rows.
            $this->builds->replace($theme, $locale, []);
            if ($sri) {
                $this->sri->write('frontend', $sri);
            }
            foreach ($staged as $i => [$tmp, $abs]) {
                if (!rename($tmp, $abs)) {
                    throw new \RuntimeException('Cannot write ' . basename($abs));
                }
                unset($staged[$i]);
            }
            $this->builds->replace($theme, $locale, $rows);
            array_push($this->written, ...$newFiles);
        } finally {
            foreach ($staged as [$tmp]) {
                @unlink($tmp);
            }
        }
        // Older builds of this theme/locale only (also leftovers of a failed build); the new and the previous
        // generation stay. Their SRI entries stay too: the SRI store has no per-path delete, and a hash for a file
        // that no longer exists is harmless.
        $dir = $this->locator->absolute($base . 'smcjsbundler');
        $keep = array_filter(array_map(
            fn ($rel) => is_string($rel) ? $this->locator->absolute($rel) : null,
            array_merge($newFiles, $previous)
        ));
        foreach ($dir !== null ? (glob($dir . '/{bundle,requirejs-config}-*.js', GLOB_BRACE) ?: []) : [] as $abs) {
            if (!in_array($abs, $keep, true)) {
                if (@unlink($abs)) {
                    $this->deleted[] = $base . 'smcjsbundler/' . basename($abs);
                }
            }
        }

        return $result;
    }

    private function moduleCode(string $name, string $relative, string $path): ?string
    {
        $abs = $this->locator->absolute($relative);
        $source = $abs !== null && is_file($abs) ? file_get_contents($abs) : false;
        if ($source === false) {
            return null;
        }
        if (str_starts_with($name, 'text!')) {
            return $this->namer->name($name, $source, 'text');
        }
        if ($this->config->minify() && !str_ends_with($path, '.min.js')) {
            try {
                $min = $this->shrink->minify($source);
                $source = is_string($min) && $min !== '' ? $min : $source;
            } catch (\Throwable $e) {
                // Falls back to the unminified source.
            }
        }

        return $this->namer->name($name, $source, 'js');
    }

    /**
     * Writes next to the target under a temporary name; the caller renames it when everything else is ready.
     *
     * @return array{0: string, 1: string} temporary and final absolute path
     */
    private function stage(string $relative, string $content): array
    {
        $abs = $this->locator->absolute($relative);
        if ($abs === null) {
            throw new \RuntimeException('Unsafe bundle path.');
        }
        $dir = dirname($abs);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $tmp = $abs . '.tmp-' . bin2hex(random_bytes(6));
        if (file_put_contents($tmp, $content) === false) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write ' . basename($abs));
        }

        return [$tmp, $abs];
    }
}
