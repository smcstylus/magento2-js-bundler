<?php
/**
 * SMCstylus_JsBundler – collect page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Block\Adminhtml\Collect;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\JsBundler\Model\Collector;

class Index extends Template
{
    public function __construct(Context $context, private readonly Collector $collector, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /**
     * @return array<int, array{id: int, label: string, theme: string, locale: string, deployed: bool}>
     */
    public function stores(): array
    {
        return $this->collector->stores();
    }

    /**
     * Configuration of the collect.js module.
     */
    public function jsConfig(): array
    {
        return [
            'startUrl' => $this->getUrl('smcjsbundler/collect/start'),
            'saveUrl' => $this->getUrl('smcjsbundler/collect/save'),
            'stores' => $this->stores(),
            'labels' => [
                'run' => (string)__('Collecting...'),
                'blocked' => (string)__('The popup was blocked. Allow popups for this page and try again.'),
                'closed' => (string)__('The popup was closed before the run ended.'),
                'timeout' => (string)__('No answer from the page in time.'),
                'mismatch' => (string)__('The page is not of the expected type.'),
                'customer' => (string)__('The popup is logged in as a customer, so no product was added to the cart.'),
                'nocart' => (string)__('The cart step saw no cart; its list was not saved.'),
                'noneUrls' => (string)__('No URL to visit.'),
                'foreign' => (string)__('Not a store address of this installation.'),
                'session' => (string)__('The admin session ended or the save failed. Log in again and collect again.'),
                'done' => (string)__('Done.'),
            ],
        ];
    }
}
