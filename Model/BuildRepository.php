<?php
/**
 * SMCstylus_JsBundler – Built bundle records (table + cache).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class BuildRepository
{
    public const CACHE_TAG = 'SMC_JSBUNDLER';
    private const REPORT_FLAG = 'smc_jsbundler_last_build';
    private const TABLE = 'smcstylus_jsbundler_build';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CacheInterface $cache,
        private readonly Locator $locator,
        private readonly FlagManager $flags
    ) {
    }

    /**
     * Keeps the outcome of the last build (time, duration, errors) for the status page.
     *
     * @param string[] $errors
     */
    public function saveReport(array $errors, float $seconds): void
    {
        $this->flags->saveFlag(self::REPORT_FLAG, ['at' => gmdate('Y-m-d H:i:s'), 'seconds' => round($seconds, 1), 'errors' => $errors]);
    }

    /**
     * @return array{at: string, seconds: float, errors: string[]}|null
     */
    public function lastReport(): ?array
    {
        $data = $this->flags->getFlagData(self::REPORT_FLAG);

        return is_array($data) && isset($data['at']) ? $data : null;
    }

    /**
     * Rows built for the static content version that is deployed now.
     *
     * @return array<int, array<string,mixed>>
     */
    public function current(string $theme, string $locale): array
    {
        $version = $this->locator->deployedVersion();
        $key = self::CACHE_TAG . '_' . md5($theme . '|' . $locale . '|' . $version);
        $cached = $this->cache->load($key);
        if (is_string($cached) && is_array($rows = json_decode($cached, true))) {
            return $rows;
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            $db->select()->from($this->resource->getTableName(self::TABLE))
                ->where('theme = ?', $theme)->where('locale = ?', $locale)
                ->where('deploy_version = ?', $version)->order('page_type')
        );
        $this->cache->save(json_encode($rows), $key, [self::CACHE_TAG], 86400);

        return $rows;
    }

    /**
     * Replaces the rows of one theme and locale; other locales stay untouched.
     *
     * @param array<int, array<string,mixed>> $rows
     */
    public function replace(string $theme, string $locale, array $rows): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $db->beginTransaction();
        try {
            $db->delete($table, ['theme = ?' => $theme, 'locale = ?' => $locale]);
            if ($rows) {
                $db->insertMultiple($table, $rows);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        $this->cache->clean([self::CACHE_TAG]);
    }

    /**
     * Rows of one theme and locale, whatever their deploy version.
     *
     * @return array<int, array<string,mixed>>
     */
    public function all(string $theme, string $locale): array
    {
        $db = $this->resource->getConnection();

        return $db->fetchAll(
            $db->select()->from($this->resource->getTableName(self::TABLE))
                ->where('theme = ?', $theme)->where('locale = ?', $locale)
        );
    }

    /**
     * Deletes the rows (all, or of one theme) with the bundle and config files they point to.
     */
    public function clear(?string $theme = null): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $select = $db->select()->from($table, ['file', 'config_file']);
        if ($theme !== null) {
            $select->where('theme = ?', $theme);
        }
        foreach ($db->fetchAll($select) as $row) {
            foreach ([(string)$row['file'], (string)$row['config_file']] as $rel) {
                $abs = $rel !== '' ? $this->locator->absolute($rel) : null;
                if ($abs !== null && is_file($abs)) {
                    @unlink($abs);
                }
            }
        }
        $db->delete($table, $theme !== null ? ['theme = ?' => $theme] : []);
        $this->cache->clean([self::CACHE_TAG]);
    }
}
