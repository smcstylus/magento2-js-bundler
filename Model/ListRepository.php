<?php
/**
 * SMCstylus_JsBundler – Module list storage, export and import.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class ListRepository
{
    private const TABLE = 'smcstylus_jsbundler_list';
    private const MAX_IMPORT_BYTES = 1048576;
    private const SOURCES = ['collected', 'imported', 'manual'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ListValidator $validator,
        private readonly Locator $locator
    ) {
    }

    /**
     * Stores (replaces) the list of one theme and page type.
     *
     * @param string[] $roots
     */
    public function save(string $theme, string $type, array $modules, string $source, string $by, array $roots = []): void
    {
        $this->assertKey($theme, $type);
        if (!in_array($source, self::SOURCES, true)) {
            throw new LocalizedException(__('Unknown list source.'));
        }
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            [
                'theme' => $theme,
                'page_type' => $type,
                'modules' => json_encode($modules, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'source' => $source,
                'collected_at' => gmdate('Y-m-d H:i:s'),
                'collected_by' => mb_substr($by, 0, 64),
                'roots' => $roots ? json_encode(array_values($roots), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null,
            ],
            ['modules', 'source', 'collected_at', 'collected_by', 'roots']
        );
    }

    /**
     * @return array<string, array<string,string>> page type => {module name: path}
     */
    public function get(string $theme): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchPairs(
            $db->select()->from($this->resource->getTableName(self::TABLE), ['page_type', 'modules'])
                ->where('theme = ?', $theme)->order('page_type')
        );
        $out = [];
        foreach ($rows as $type => $json) {
            $data = json_decode((string)$json, true);
            $out[$type] = is_array($data) ? $data : [];
        }
        return $out;
    }

    public function exportJson(string $theme): string
    {
        return json_encode(
            ['format' => 'smcstylus-jsbundler-lists', 'version' => 1, 'theme' => $theme, 'lists' => $this->get($theme)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Validates against the first deployed locale of the theme and stores what passes.
     *
     * @return array<string, array<string,string>> page type => {rejected module name: reason}
     */
    public function importJson(string $theme, string $json, string $by): array
    {
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'smcstylus-jsbundler-lists' || !is_array($data['lists'] ?? null)) {
            throw new LocalizedException(__('Not a JS Bundler list file.'));
        }
        $locale = null;
        foreach ($this->locator->themeLocales() as $pair) {
            if ($pair['theme'] === $theme) {
                $locale = $pair['locale'];
                break;
            }
        }
        if ($locale === null) {
            throw new LocalizedException(__('Theme %1 has no deployed static content.', $theme));
        }
        $rejected = [];
        foreach ($data['lists'] as $type => $modules) {
            $type = (string)$type;
            $this->assertKey($theme, $type);
            if (!is_array($modules)) {
                throw new LocalizedException(__('Invalid list for page type %1.', $type));
            }
            $clean = $this->validator->clean($theme, $locale, $modules);
            $this->save($theme, $type, $clean['valid'], 'imported', $by);
            if ($clean['rejected']) {
                $rejected[$type] = $clean['rejected'];
            }
        }
        return $rejected;
    }

    /**
     * Themes that have at least one stored list.
     *
     * @return string[]
     */
    public function themes(): array
    {
        $db = $this->resource->getConnection();

        return $db->fetchCol($db->select()->distinct()->from($this->resource->getTableName(self::TABLE), ['theme'])->order('theme'));
    }

    /**
     * @return array<string, array{collected_at: string, source: string, roots: string[]}> page type => details
     */
    public function info(string $theme): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        foreach ($db->fetchAll(
            $db->select()->from($this->resource->getTableName(self::TABLE), ['page_type', 'collected_at', 'source', 'roots'])
                ->where('theme = ?', $theme)
        ) as $row) {
            $roots = json_decode((string)$row['roots'], true);
            $out[$row['page_type']] = [
                'collected_at' => (string)$row['collected_at'],
                'source' => (string)$row['source'],
                'roots' => is_array($roots) ? array_values(array_filter($roots, 'is_string')) : [],
            ];
        }

        return $out;
    }

    /**
     * Imports an uploaded list file: at most 1 MB, and it must be JSON.
     *
     * @param array<string,mixed> $file one entry of the request files
     * @return array<string, array<string,string>> see importJson()
     */
    public function importFile(string $theme, array $file, string $by): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new LocalizedException(__('No file was uploaded.'));
        }
        if ((int)($file['size'] ?? 0) > self::MAX_IMPORT_BYTES || (int)@filesize((string)$file['tmp_name']) > self::MAX_IMPORT_BYTES) {
            throw new LocalizedException(__('The file is larger than 1 MB.'));
        }
        $json = (string)file_get_contents((string)$file['tmp_name']);
        json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new LocalizedException(__('The file is not valid JSON.'));
        }

        return $this->importJson($theme, $json, $by);
    }

    private function assertKey(string $theme, string $type): void
    {
        if (!preg_match(PageType::THEME_RE, $theme) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/', $type)) {
            throw new LocalizedException(__('Invalid theme or page type.'));
        }
    }
}
