<?php
/**
 * SMCstylus_JsBundler – frontend loader.
 *
 * Adds fallback.js and the requirejs-config-<type>.js files of the current bundles as page assets right after
 * require.js, before Magento's mixins.js and requirejs-config.js: the RequireJS "bundles" map is known before any
 * deps run, and nothing is put between mixins.js and requirejs-config.js (mixins.js snapshots the map/paths config
 * when its module first runs, on a timer; scripts in between let it run before requirejs-config.js and silently
 * skip mixins of aliased modules).
 * Nothing is emitted on a switched-off page type, nor on checkout/payment (SRI) pages while checkout is off.
 * The template prints the preload/prefetch hints. Nothing at all is emitted unless the module and at least one page
 * type are enabled and the common bundle of this theme/locale is built for the deployed version with the recorded size.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Block;

use Magento\Csp\Model\SubresourceIntegrity\SriEnabledActions;
use Magento\Csp\Model\SubresourceIntegrityRepositoryPool;
use Magento\Framework\RequireJs\Config as RequireJsConfig;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\JsBundler\Model\BuildRepository;
use SMCstylus\JsBundler\Model\Config;
use SMCstylus\JsBundler\Model\PageType;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class Loader extends Template
{
    private const TYPES = ['cms', 'category', 'product', 'cart', 'checkout'];
    private const NEXT = ['category' => 'product', 'product' => 'cart', 'cart' => 'checkout'];

    /** @var string */
    protected $_template = 'SMCstylus_JsBundler::loader.phtml';

    /** @var array{bundles?: array<string,string>, prefetch?: string}|null */
    private ?array $plan = null;

    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly BuildRepository $buildRepository,
        private readonly Locator $locator,
        private readonly SubresourceIntegrityRepositoryPool $sriPool,
        private readonly SriEnabledActions $sriActions,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Files (relative to pub/static) to use on this page:
     * ['bundles' => [type => file], 'configs' => [type => requirejs-config file], 'prefetch' => file].
     * Empty when nothing may be emitted.
     */
    public function plan(): array
    {
        if ($this->plan !== null) {
            return $this->plan;
        }
        $this->plan = [];
        $theme = $this->theme();
        $locale = $this->locale();
        $enabled = array_values(array_filter(self::TYPES, fn (string $t): bool => $this->config->isTypeEnabled($t)));
        if (!$enabled || !$this->config->isEnabled() || !preg_match(PageType::THEME_RE, $theme)
            || !preg_match(PageType::LOCALE_RE, $locale)
        ) {
            return [];
        }
        // A known page type that is switched off gets nothing; payment (SRI) pages count as checkout.
        $type = $this->pageType();
        if (($type !== null && !in_array($type, $enabled, true))
            || (!in_array('checkout', $enabled, true) && $this->sriActions->isPaymentPageAction($this->fullActionName()))
        ) {
            return [];
        }
        $rows = array_column($this->buildRepository->current($theme, $locale), null, 'page_type');
        $dir = 'frontend/' . $theme . '/' . $locale . '/smcjsbundler/';
        if (!$this->usable($rows['common'] ?? null, $dir)) {
            return [];
        }
        $plan = ['bundles' => ['common' => $rows['common']['file']], 'configs' => ['common' => $rows['common']['config_file']]];
        if ($type !== null && $this->usable($rows[$type] ?? null, $dir)) {
            $plan['bundles'][$type] = $rows[$type]['file'];
            $plan['configs'][$type] = $rows[$type]['config_file'];
        }
        $next = self::NEXT[$type] ?? null;
        if ($next !== null && in_array($next, $enabled, true) && $this->usable($rows[$next] ?? null, $dir)) {
            $plan['prefetch'] = $rows[$next]['file'];
        }

        return $this->plan = $plan;
    }

    /**
     * Preload/prefetch hints, in output order. On SRI (payment) pages they carry the bundle integrity, so they match
     * the RequireJS request (fallback.js sets the same integrity there, from the bundle's config file).
     *
     * @return array<int, array{rel: string, href: string, integrity: ?string}>
     */
    public function getLinks(): array
    {
        $plan = $this->plan();
        $sri = $plan && $this->sriActions->isPaymentPageAction($this->fullActionName())
            ? $this->sriPool->get('frontend') : null;
        $files = [];
        if ($plan) {
            // prefetch (lowest priority) by default: a preload competes with the CSS and counts in simulated first paint
            $rel = $this->config->preload() ? 'preload' : 'prefetch';
            foreach ($plan['bundles'] as $file) {
                $files[] = [$rel, $file];
            }
        }
        if (isset($plan['prefetch']) && $this->config->prefetch()) {
            $files[] = ['prefetch', $plan['prefetch']];
        }
        $links = [];
        foreach ($files as [$rel, $file]) {
            $hash = $sri ? $sri->getByPath($file) : null;
            $links[] = [
                'rel' => $rel,
                'href' => $this->_assetRepo->createArbitrary($file, '')->getUrl(),
                'integrity' => $hash ? (string)$hash->getHash() : null,
            ];
        }

        return $links;
    }

    /**
     * @inheritdoc
     */
    public function getCacheKeyInfo()
    {
        return array_merge(parent::getCacheKeyInfo(), [
            'smcjsbundler', $this->theme(), $this->locale(), (string)$this->pageType(), $this->locator->deployedVersion(),
            $this->fullActionName(), md5((string)json_encode([$this->plan(), $this->config->preload(), $this->config->prefetch()])),
        ]);
    }

    /**
     * @inheritdoc
     */
    protected function getCacheTags()
    {
        return array_merge(parent::getCacheTags(), [BuildRepository::CACHE_TAG]);
    }

    /**
     * @inheritdoc
     */
    protected function _prepareLayout()
    {
        $plan = $this->plan();
        if ($plan) {
            $assets = $this->pageConfig->getAssetCollection();
            $after = RequireJsConfig::REQUIRE_JS_FILE_NAME;
            $scripts = [$this->_assetRepo->createAsset('SMCstylus_JsBundler::js/fallback.js')];
            foreach ($plan['configs'] as $file) {
                $scripts[] = $this->_assetRepo->createArbitrary($file, '');
            }
            foreach ($scripts as $asset) {
                $assets->insert($asset->getPath(), $asset, $after);
                $after = $asset->getPath();
            }
        }

        return parent::_prepareLayout();
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        return $this->plan() ? parent::_toHtml() : '';
    }

    protected function theme(): string
    {
        return (string)$this->_design->getDesignTheme()->getThemePath();
    }

    protected function locale(): string
    {
        return (string)$this->_design->getLocale();
    }

    protected function fullActionName(): string
    {
        return (string)$this->getRequest()->getFullActionName();
    }

    protected function pageType(): ?string
    {
        return PageType::fromAction($this->fullActionName());
    }

    /**
     * A built bundle row whose bundle file has the recorded size and whose config file exists (no hashing); both
     * names must have the built shape (type + content hash) inside this theme/locale's smcjsbundler directory.
     */
    private function usable(?array $row, string $dir): bool
    {
        $file = (string)($row['file'] ?? '');
        $config = (string)($row['config_file'] ?? '');
        if (!preg_match('/^bundle-[a-z]+\.[0-9a-f]{8}\.js$/', basename($file)) || $file !== $dir . basename($file)
            || !preg_match('/^requirejs-config-[a-z]+\.[0-9a-f]{8}\.js$/', basename($config)) || $config !== $dir . basename($config)
        ) {
            return false;
        }
        $abs = $this->locator->absolute($file);
        $cfg = $this->locator->absolute($config);

        return $abs !== null && $cfg !== null && is_file($abs) && is_file($cfg) && filesize($abs) === (int)$row['size'];
    }
}
