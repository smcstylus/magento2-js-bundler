<?php
/**
 * SMCstylus_JsBundler – Help page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
declare(strict_types=1);

namespace SMCstylus\JsBundler\Block\Adminhtml\Help;

use Magento\Backend\Block\Template\Context;
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;
use SMCstylus\MainCore\Helper\ModuleMeta;
use SMCstylus\MainCore\Model\PluginFeed;

class Index extends AbstractHelp
{
    private const GTM_REPOSITORY = 'https://github.com/smcstylus/magento2-google-tag-manager';

    public function __construct(
        Context $context,
        ModuleMeta $moduleMeta,
        PluginFeed $pluginFeed,
        private readonly ModuleManager $moduleManager,
        array $data = []
    ) {
        parent::__construct($context, $moduleMeta, $pluginFeed, $data);
    }

    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_JsBundler';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-stack-line';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_jsbundler']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcjsbundler/about/index');
    }

    /**
     * The placeholder [[gtm]] in a text becomes a link to SMCstylus Google Tag Manager: its own Help page when the
     * module is installed here, its public page otherwise.
     *
     * @inheritdoc
     */
    public function inline(string $text): string
    {
        $href = $this->moduleManager->isEnabled('SMCstylus_GoogleTagManager')
            ? $this->getUrl('smcgoogletagmanager/help/index')
            : self::GTM_REPOSITORY;
        $link = '<a href="' . $this->escapeUrl($href) . '" target="_blank" rel="noopener">'
            . $this->escapeHtml('SMCstylus Google Tag Manager') . '</a>';

        return str_replace('[[gtm]]', $link, parent::inline($text));
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        return [
            ['id' => 'what-it-does', 'title' => (string)__('What this module does'), 'blocks' => [
                ['type' => 'p', 'text' => (string)__('Your shop loads many small script files, and every visitor\'s browser has to fetch them one by one. JS Bundler packs the scripts each kind of page really needs (home, category, product, cart) into a few bigger files, so pages open with far fewer requests.')],
                ['type' => 'p', 'text' => (string)__('It runs inside Magento, needs nothing else installed, and replaces the Magepack module. If a bundle is ever missing or damaged, the page simply loads the normal scripts: nothing breaks, it is only slower.')],
            ]],
            ['id' => 'collect', 'title' => (string)__('Collecting the module lists'), 'blocks' => [
                ['type' => 'p', 'text' => (string)__('To know which scripts a page needs, the module has to look at real pages once. Open **Collect Module Lists**: a popup visits one example page of each type, like a visitor would, and writes down the scripts it used. On a product page it also adds a product to a temporary guest cart, to see the cart scripts.')],
                ['type' => 'ul', 'items' => [
                    (string)__('**On the staging shop:** the safest place. No real customers, no real statistics are involved. This is the normal way.'),
                    (string)__('**Directly on the live shop:** it works too, because the pages the popup opens do not report to your analytics (see the next section). The test cart is created on the live shop for a few seconds.'),
                    (string)__('When the run ends, the temporary cart is deleted.'),
                ]],
                ['type' => 'p', 'text' => (string)__('Collect again whenever you install, update or remove a module or change the theme.')],
            ]],
            ['id' => 'tracking', 'title' => (string)__('Your statistics stay clean'), 'blocks' => [
                ['type' => 'p', 'text' => (string)__('The popup opens pages like a visitor, so without care it would add fake visits and a fake "add to cart" to your statistics. For these pages only, tracking is switched off: [[gtm]] sends nothing to Google Tag Manager, and the Google Analytics that ships with Magento stays silent too. Normal visitors are never affected.')],
                ['type' => 'note', 'text' => (string)__('This is why we recommend using JS Bundler together with [[gtm]]: both are made by SMCstylus and they know about each other.')],
                ['type' => 'warn', 'text' => (string)__('Only these two are controlled. Other trackers on the pages, such as the Trusted Shops widget or pixels added by third-party modules or by the theme, are not under our control and may still see the popup visits. Collect on the staging shop if you use such trackers.')],
            ]],
            ['id' => 'status', 'title' => (string)__('Checking the bundles'), 'blocks' => [
                ['type' => 'p', 'text' => (string)__('**Status** shows, for every language, whether each bundle is Current (good), Stale (a module changed since it was built) or Missing. Use **Build** to rebuild; the bundles are also rebuilt by themselves at the end of every static content deploy.')],
                ['type' => 'p', 'text' => (string)__('Bundling is switched on or off in **Settings**. The Checkout page is left off on purpose: a mistake there could cost orders.')],
            ]],
            ['id' => 'export-import', 'title' => (string)__('Moving the lists between shops'), 'blocks' => [
                ['type' => 'p', 'text' => (string)__('On the Status page, **Export list** saves the collected lists of a theme as a small file, and **Import list** loads such a file on another shop (for example from staging to live). Import replaces the lists of that theme, then run Build.')],
            ]],
            ['id' => 'rollback', 'title' => (string)__('If something looks wrong'), 'blocks' => [
                ['type' => 'ol', 'items' => [
                    (string)__('Open **Settings** and set Enabled to No. Pages go back to the normal scripts at once.'),
                    (string)__('Flush the Magento cache (and the Cloudflare cache if you use it).'),
                    (string)__('If you still use Magepack, switch its bundling back on and rebuild its files, as described in the deploy notes.'),
                ]],
                ['type' => 'p', 'text' => (string)__('Nothing is lost: your lists stay saved, and you can switch JS Bundler on again later.')],
            ]],
        ];
    }
}
