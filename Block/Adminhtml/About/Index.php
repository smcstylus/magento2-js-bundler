<?php
/**
 * SMCstylus_JsBundler – About page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */
declare(strict_types=1);

namespace SMCstylus\JsBundler\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;

class Index extends AbstractAbout
{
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
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcjsbundler/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-stack-line', 'title' => (string)__('One file per page type'), 'text' => (string)__('Bundles the RequireJS modules each page type really loads into one file per theme, locale and page type.')],
                    ['icon' => 'ri-flashlight-line', 'title' => (string)__('Fewer requests'), 'text' => (string)__('The storefront fetches a few bundles instead of hundreds of small scripts, with preload and prefetch hints.')],
                    ['icon' => 'ri-shield-check-line', 'title' => (string)__('No Node, no extra services'), 'text' => (string)__('Everything runs in PHP inside Magento, and the storefront falls back to the normal scripts when a bundle is missing.')],
                ],
            ],
        ];
    }
}
