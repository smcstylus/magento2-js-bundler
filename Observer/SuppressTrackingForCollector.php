<?php
/**
 * SMCstylus_JsBundler – switches tracking off for requests that carry a genuine collect token.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Observer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use SMCstylus\JsBundler\Model\CollectToken;
use SMCstylus\MainCore\Model\Tracking\Suppression;

/**
 * Runs before any block is rendered, so tracking blocks that come earlier in the layout than the collector block
 * are silent too. Same token check as Block\Collector (CollectToken::fromRequest); the flag lives for this request only.
 */
class SuppressTrackingForCollector implements ObserverInterface
{
    public function __construct(
        private readonly CollectToken $token,
        private readonly Suppression $suppression,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        if ($this->token->fromRequest($this->request) !== null) {
            $this->suppression->suppress(CollectToken::PURPOSE);
        }
    }
}
