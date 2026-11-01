<?php
/**
 * SMCstylus_JsBundler – Magento Google Analytics blocks print nothing while tracking is suppressed.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Plugin;

use SMCstylus\MainCore\Model\Tracking\Suppression;

/**
 * Registered for the Universal Analytics block (Magento_GoogleAnalytics) and the GA4 block (Magento_GoogleGtag).
 */
class GoogleAnalyticsSilence
{
    public function __construct(private readonly Suppression $suppression)
    {
    }

    /**
     * @param \Magento\Framework\View\Element\Template $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml($subject, $result)
    {
        return $this->suppression->isSuppressed() ? '' : $result;
    }
}
