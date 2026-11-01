<?php
/**
 * SMCstylus_JsBundler – List staleness report, status states and admin notices.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\AdminNotification\Model\ResourceModel\Inbox\CollectionFactory as InboxFactory;
use Magento\Framework\Notification\NotifierInterface;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class Staleness
{
    public const TITLE_STALE = 'JS Bundler: module lists are out of date';
    public const TITLE_NO_CURRENT = 'JS Bundler: no current bundles';
    public const TITLE_FAILED = 'JS Bundler: bundle build failed';

    public function __construct(
        private readonly ListRepository $lists,
        private readonly BuildRepository $builds,
        private readonly Locator $locator,
        private readonly Config $config,
        private readonly NotifierInterface $notifier,
        private readonly InboxFactory $inbox
    ) {
    }

    /**
     * State of one theme, locale and page type: current, stale (built for another deploy), missing (the row's file is
     * gone) or empty (a list but no bundle).
     *
     * @param array<string,mixed>|null $row build row of the type
     */
    public static function state(?array $row, string $deployVersion, bool $fileExists, bool $hasList): string
    {
        if ($row === null) {
            return $hasList ? 'empty' : 'missing';
        }
        if (!$fileExists) {
            return 'missing';
        }

        return (string)$row['deploy_version'] === $deployVersion ? 'current' : 'stale';
    }

    /**
     * Root modules of the collected pages that no bundle holds, and list entries whose file is gone. Computed here
     * (admin, build, collect), never on the storefront.
     *
     * @return array{missing_in_bundles: string[], gone_from_disk: string[]}
     */
    public function report(string $theme, ?string $locale = null): array
    {
        $locale ??= $this->firstLocale($theme);
        $report = ['missing_in_bundles' => [], 'gone_from_disk' => []];
        if ($locale === null) {
            return $report;
        }
        $base = 'frontend/' . $theme . '/' . $locale . '/';
        $bundled = [];
        $rows = $this->builds->all($theme, $locale);
        foreach ($rows as $row) {
            $abs = (string)$row['config_file'] !== '' ? $this->locator->absolute((string)$row['config_file']) : null;
            $js = $abs !== null && is_file($abs) ? (string)file_get_contents($abs) : '';
            if (preg_match('/bundles:\{"[^"]*":(\[[^\]]*\])\}/', $js, $m) && is_array($names = json_decode($m[1], true))) {
                $bundled[$row['page_type']] = $names;
            }
        }
        foreach ($this->lists->info($theme) as $type => $info) {
            if ($rows) {
                foreach ($info['roots'] as $root) {
                    if (!in_array($root, $bundled[$type] ?? [], true) && !in_array($root, $bundled['common'] ?? [], true)) {
                        $report['missing_in_bundles'][] = $root;
                    }
                }
            }
        }
        foreach ($this->lists->get($theme) as $modules) {
            foreach ($modules as $name => $path) {
                $abs = $this->locator->absolute($base . $path);
                if ($abs === null || !is_file($abs)) {
                    $report['gone_from_disk'][] = (string)$name;
                }
            }
        }
        $report['missing_in_bundles'] = array_values(array_unique($report['missing_in_bundles']));
        $report['gone_from_disk'] = array_values(array_unique($report['gone_from_disk']));

        return $report;
    }

    /**
     * Adds, refreshes or clears the admin notices according to the state found now.
     */
    public function notify(): void
    {
        $stale = [];
        $noCurrent = [];
        foreach ($this->lists->themes() as $theme) {
            $r = $this->report($theme);
            if ($r['missing_in_bundles'] || $r['gone_from_disk']) {
                $stale[] = $theme;
            }
            foreach ($this->locator->themeLocales() as $pair) {
                if ($pair['theme'] === $theme && !$this->builds->current($theme, $pair['locale'])) {
                    $noCurrent[] = $theme . ' ' . $pair['locale'];
                }
            }
        }
        $this->sync([
            self::TITLE_STALE => $stale
                ? 'Open JS Bundler > Status to see the modules, then collect again and build: ' . implode(', ', $stale) : null,
            self::TITLE_NO_CURRENT => $noCurrent && $this->config->isEnabled()
                ? 'Pages load without bundles for: ' . implode(', ', $noCurrent) . '. Build them in JS Bundler > Status.' : null,
        ]);
    }

    /**
     * @param array<string, string|null> $wanted notice title => description while the problem exists, null once fixed
     */
    public function sync(array $wanted): void
    {
        foreach ($wanted as $title => $description) {
            $description === null ? $this->clear((string)$title) : $this->notice((string)$title, $description);
        }
    }

    /**
     * Adds the notice unless the same one (title and text) is already in the inbox, read or not. A notice of the
     * same title with other text is the old state: it is removed and the new one added.
     */
    public function notice(string $title, string $description): void
    {
        $same = false;
        foreach ($this->open($title) as $item) {
            if ((string)$item->getDescription() === $description) {
                $same = true;
            } else {
                $item->setIsRemove(1)->save();
            }
        }
        if (!$same) {
            $this->notifier->addMajor($title, $description);
        }
    }

    /**
     * Removes the notices of a title whose problem is gone.
     */
    public function clear(string $title): void
    {
        foreach ($this->open($title) as $item) {
            $item->setIsRemove(1)->save();
        }
    }

    /**
     * @return \Magento\AdminNotification\Model\Inbox[]
     */
    private function open(string $title): array
    {
        return $this->inbox->create()->addFieldToFilter('title', $title)->addFieldToFilter('is_remove', 0)->getItems();
    }

    private function firstLocale(string $theme): ?string
    {
        foreach ($this->locator->themeLocales() as $pair) {
            if ($pair['theme'] === $theme) {
                return $pair['locale'];
            }
        }

        return null;
    }
}
