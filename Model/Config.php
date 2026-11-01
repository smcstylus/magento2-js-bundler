<?php
/**
 * SMCstylus_JsBundler – configuration reader.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const ROOT = 'smc_jsbundler/';

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag('general/enabled', $storeId);
    }

    /**
     * @param string $type cms, category, product, cart or checkout
     * @param int|null $storeId
     * @return bool
     */
    public function isTypeEnabled(string $type, ?int $storeId = null): bool
    {
        return $this->flag('types/' . $type, $storeId);
    }

    /**
     * Modules loaded by at least this many page types go into the common bundle; 0 = all enabled types but checkout.
     *
     * @return int
     */
    public function commonThreshold(): int
    {
        return max(0, (int)$this->scopeConfig->getValue(self::ROOT . 'bundle/common_threshold'));
    }

    /**
     * @return bool
     */
    public function minify(): bool
    {
        return $this->flag('bundle/minify');
    }

    /**
     * @return bool
     */
    public function preload(): bool
    {
        return $this->flag('bundle/preload');
    }

    /**
     * @return bool
     */
    public function prefetch(): bool
    {
        return $this->flag('bundle/prefetch');
    }

    /**
     * @return string[]
     */
    public function excludes(): array
    {
        return $this->lines('collect/exclude');
    }

    /**
     * @return string[]
     */
    public function includes(): array
    {
        return $this->lines('collect/include');
    }

    /**
     * Example URL per page type, {"cms": "/", ...}; invalid JSON gives an empty list.
     *
     * @return array<string,string>
     */
    public function collectUrls(): array
    {
        $data = json_decode((string)$this->scopeConfig->getValue(self::ROOT . 'collect/urls'), true);

        return is_array($data) ? array_filter($data, 'is_string') : [];
    }

    /**
     * @param string $path
     * @param int|null $storeId
     * @return bool
     */
    private function flag(string $path, ?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::ROOT . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @param string $path
     * @return string[]
     */
    private function lines(string $path): array
    {
        $lines = preg_split('/\R/', (string)$this->scopeConfig->getValue(self::ROOT . $path)) ?: [];

        return array_values(array_filter(array_map('trim', $lines), 'strlen'));
    }
}
