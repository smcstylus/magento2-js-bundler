<?php
/**
 * SMCstylus_JsBundler – admin side of the module list collector.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Model;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class Collector
{
    public const TYPES = ['cms', 'category', 'product', 'cart', 'checkout'];

    /** CMS pages that are not representative content pages. */
    private const SKIP_PAGES = ['no-route', 'enable-cookies', 'privacy-policy-cookie-restriction-mode'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Config $config,
        private readonly Locator $locator,
        private readonly ListValidator $validator,
        private readonly ListRepository $lists,
        private readonly ThemeProviderInterface $themeProvider,
        private readonly ProductCollectionFactory $productCollection,
        private readonly CategoryCollectionFactory $categoryCollection,
        private readonly Stock $stockHelper
    ) {
    }

    /**
     * Active store views with the theme and locale each one renders.
     *
     * @return array<int, array{id: int, label: string, theme: string, locale: string, deployed: bool}>
     */
    public function stores(): array
    {
        $deployed = array_map(static fn (array $p): string => $p['theme'] . '|' . $p['locale'], $this->locator->themeLocales());
        $out = [];
        foreach ($this->storeManager->getStores() as $store) {
            $ctx = $this->context((int)$store->getId());
            $out[] = [
                'id' => (int)$store->getId(),
                'label' => $store->getWebsite()->getName() . ' / ' . $store->getName() . ' (' . $store->getCode() . ')',
                'theme' => $ctx['theme'],
                'locale' => $ctx['locale'],
                'deployed' => in_array($ctx['theme'] . '|' . $ctx['locale'], $deployed, true),
            ];
        }

        return $out;
    }

    /**
     * @return array{theme: string, locale: string}
     */
    public function context(int $storeId): array
    {
        $themeId = $this->scopeConfig->getValue('design/theme/theme_id', ScopeInterface::SCOPE_STORE, $storeId);
        $theme = $themeId ? (string)$this->themeProvider->getThemeById((int)$themeId)->getThemePath() : '';

        return [
            'theme' => $theme,
            'locale' => (string)$this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId),
        ];
    }

    /**
     * Origins (scheme://host[:port]) of every store view's secure and unsecure base URL: the only origins whose
     * messages the admin page accepts and the only ones it sends the token to.
     *
     * @return string[]
     */
    public function origins(): array
    {
        $out = [];
        foreach ($this->storeManager->getStores() as $store) {
            foreach ([false, true] as $secure) {
                $p = parse_url((string)$store->getBaseUrl(UrlInterface::URL_TYPE_WEB, $secure));
                if (!empty($p['scheme']) && !empty($p['host'])) {
                    $out[] = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * URLs to visit for one store view: configured ones (one per type) replace the proposed ones of that type.
     *
     * @return array<int, array{type: string, url: string}>
     */
    public function propose(int $storeId): array
    {
        $store = $this->storeManager->getStore($storeId);
        $base = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_WEB, (bool)$store->isCurrentlySecure());
        $found = ['cms' => [$base]];
        $page = $this->cmsPage($storeId);
        if ($page !== null) {
            $found['cms'][] = $base . $page;
        }
        $category = $this->categoryUrl($storeId);
        if ($category !== null) {
            $found['category'] = [$base . $category];
        }
        foreach (['simple', 'configurable'] as $kind) {
            $product = $this->productUrl($storeId, $kind);
            if ($product !== null) {
                $found['product'][] = $base . $product;
            }
        }
        $found['cart'] = [$base . 'checkout/cart/'];
        if ($this->config->isTypeEnabled('checkout', $storeId)) {
            $found['checkout'] = [$base . 'checkout/'];
        }
        foreach ($this->config->collectUrls() as $type => $url) {
            if (in_array($type, self::TYPES, true) && $url !== '') {
                $found[$type] = [preg_match('#^https?://#', $url) ? $url : $base . ltrim($url, '/')];
            }
        }
        $out = [];
        foreach (self::TYPES as $type) {
            foreach ($found[$type] ?? [] as $url) {
                $out[] = ['type' => $type, 'url' => $url];
            }
        }

        return $out;
    }

    /**
     * Validates and stores the collected list of one page type. Nothing is stored (the old list stays) when no
     * module passes.
     *
     * @param array $modules {module name: path}
     * @return array{saved: int, rejected: array<string,string>}
     */
    public function store(string $theme, string $locale, string $type, array $modules, string $by): array
    {
        $pair = ['theme' => $theme, 'locale' => $locale];
        if (!in_array($type, self::TYPES, true) || !in_array($pair, $this->locator->themeLocales(), true)) {
            return ['saved' => 0, 'rejected' => ['*' => 'target']];
        }
        $clean = $this->validator->clean($theme, $locale, $modules);
        if ($clean['valid']) {
            $this->lists->save($theme, $type, $clean['valid'], 'collected', $by);
        }

        return ['saved' => count($clean['valid']), 'rejected' => $clean['rejected']];
    }

    /**
     * Deletes the guest quotes of the given masked ids that were created since the token was issued; customer quotes
     * and older quotes are left alone.
     *
     * @param string[] $maskedIds
     */
    public function deleteGuestQuotes(array $maskedIds, int $issuedAt): int
    {
        $maskedIds = array_values(array_unique(array_filter($maskedIds, static fn ($m): bool => is_string($m) && preg_match('/^[A-Za-z0-9]{32}$/', $m) === 1)));
        if (!$maskedIds) {
            return 0;
        }
        $db = $this->resource->getConnection();
        $ids = $db->fetchCol(
            $db->select()->from(['q' => $this->resource->getTableName('quote')], 'entity_id')
                ->join(['m' => $this->resource->getTableName('quote_id_mask')], 'm.quote_id = q.entity_id', [])
                ->where('m.masked_id IN (?)', $maskedIds)
                ->where('q.customer_id IS NULL')
                ->where('q.created_at >= ?', gmdate('Y-m-d H:i:s', $issuedAt))
        );

        return $ids ? (int)$db->delete($this->resource->getTableName('quote'), ['entity_id IN (?)' => $ids]) : 0;
    }

    private function cmsPage(int $storeId): ?string
    {
        $home = (string)strtok((string)$this->scopeConfig->getValue('web/default/cms_home_page', ScopeInterface::SCOPE_STORE, $storeId), '|');
        $db = $this->resource->getConnection();
        $id = $db->fetchOne(
            $db->select()->from(['p' => $this->resource->getTableName('cms_page')], 'identifier')
                ->join(['s' => $this->resource->getTableName('cms_page_store')], 's.page_id = p.page_id', [])
                ->where('p.is_active = 1')->where('s.store_id IN (?)', [0, $storeId])
                ->where('p.identifier NOT IN (?)', array_merge(self::SKIP_PAGES, [$home]))
                ->where('p.identifier NOT LIKE ?', 'no-route%')
                ->order('p.page_id')->limit(1)
        );

        return $id ? (string)$id : null;
    }

    private function categoryUrl(int $storeId): ?string
    {
        $root = (int)$this->storeManager->getStore($storeId)->getRootCategoryId();
        $collection = $this->categoryCollection->create()->setStoreId($storeId)
            ->addAttributeToFilter('is_active', 1)->addFieldToFilter('level', ['gteq' => 2])
            ->addFieldToFilter('path', ['like' => '1/' . $root . '/%'])->setLoadProductCount(true)
            ->setOrder('entity_id', 'ASC')->setPageSize(40);
        foreach ($collection as $category) {
            if ((int)$category->getProductCount() > 0 && ($path = $this->rewrite('category', (int)$category->getId(), $storeId))) {
                return $path;
            }
        }

        return null;
    }

    private function productUrl(int $storeId, string $type): ?string
    {
        $collection = $this->productCollection->create()->setStoreId($storeId)->addStoreFilter($storeId)
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => [Visibility::VISIBILITY_IN_CATALOG, Visibility::VISIBILITY_BOTH]])
            ->addAttributeToFilter('type_id', $type)->setOrder('entity_id', 'ASC')->setPageSize(40);
        if ($type === 'simple') {
            $collection->addFieldToFilter('has_options', 0); // required custom options would stop the add to cart
        }
        $this->stockHelper->addInStockFilterToCollection($collection);
        foreach ($collection as $product) {
            if ($path = $this->rewrite('product', (int)$product->getId(), $storeId)) {
                return $path;
            }
        }

        return null;
    }

    private function rewrite(string $entityType, int $entityId, int $storeId): ?string
    {
        $db = $this->resource->getConnection();
        $path = $db->fetchOne(
            $db->select()->from($this->resource->getTableName('url_rewrite'), 'request_path')
                ->where('entity_type = ?', $entityType)->where('entity_id = ?', $entityId)
                ->where('store_id = ?', $storeId)->where('redirect_type = 0')->where('metadata IS NULL')->limit(1)
        );

        return $path ? (string)$path : null;
    }
}
