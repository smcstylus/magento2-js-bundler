<?php
/**
 * SMCstylus_JsBundler – status page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\JsBundler\Model\BuildRepository;
use SMCstylus\JsBundler\Model\Config;
use SMCstylus\JsBundler\Model\ListRepository;
use SMCstylus\JsBundler\Model\Staleness;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class Status extends Template
{
    public function __construct(
        Context $context,
        private readonly BuildRepository $builds,
        private readonly ListRepository $lists,
        private readonly Staleness $staleness,
        private readonly Locator $locator,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * @return array{at: string, seconds: float, errors: string[]}|null
     */
    public function lastBuild(): ?array
    {
        return $this->builds->lastReport();
    }

    /**
     * Themes with a list or a build, for the transfer forms: [theme => has lists], themes with lists first.
     *
     * @return array<string, bool>
     */
    public function themes(): array
    {
        $withLists = $this->lists->themes();
        $out = [];
        foreach ($this->locator->themeLocales() as $pair) {
            $out[$pair['theme']] = in_array($pair['theme'], $withLists, true);
        }

        arsort($out);

        return $out;
    }

    /**
     * One entry per deployed theme and locale that has a list or a build.
     *
     * @return array<int, array{theme: string, locale: string, types: array<int, array<string,mixed>>}>
     */
    public function groups(): array
    {
        $version = $this->locator->deployedVersion();
        $out = [];
        foreach ($this->locator->themeLocales() as $pair) {
            $info = $this->lists->info($pair['theme']);
            $rows = [];
            foreach ($this->builds->all($pair['theme'], $pair['locale']) as $row) {
                $rows[$row['page_type']] = $row;
            }
            $types = array_unique(array_merge(array_keys($info), array_keys($rows)));
            if (!$types) {
                continue;
            }
            sort($types);
            $lines = [];
            foreach ($types as $type) {
                $row = $rows[$type] ?? null;
                $abs = $row && (string)$row['file'] !== '' ? $this->locator->absolute((string)$row['file']) : null;
                $exists = $abs !== null && is_file($abs);
                $lines[] = [
                    'type' => $type,
                    'state' => Staleness::state($row, $version, $exists, isset($info[$type])),
                    'size' => $row ? (int)$row['size'] : null,
                    'gzip' => $exists ? strlen((string)gzencode((string)file_get_contents($abs), 6)) : null,
                    'modules' => $row ? (int)$row['module_count'] : null,
                    'built_at' => $row ? (string)$row['built_at'] : '',
                    'collected_at' => $info[$type]['collected_at'] ?? '',
                    'skipped' => $row && $row['skipped'] ? (json_decode((string)$row['skipped'], true) ?: []) : [],
                ];
            }
            $out[] = ['theme' => $pair['theme'], 'locale' => $pair['locale'], 'types' => $lines,
                'report' => $this->staleness->report($pair['theme'], $pair['locale'])];
        }

        return $out;
    }

    public function bytes(?int $n): string
    {
        return $n === null ? '-' : number_format($n / 1024, 1) . ' KB';
    }
}
