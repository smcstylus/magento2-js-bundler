<?php
/**
 * SMCstylus_JsBundler – no-store response while a collect token is in the URL.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Plugin;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Layout;
use SMCstylus\JsBundler\Model\CollectToken;

/**
 * A page with a valid collect token must never reach the full page cache (built-in or Varnish): the layout is
 * reported as not cacheable, so Magento_PageCache sends no public headers, and no-store is set explicitly.
 */
class NoCacheCollect
{
    public function __construct(
        private readonly CollectToken $token,
        private readonly RequestInterface $request,
        private readonly ResponseInterface $response
    ) {
    }

    /**
     * @param Layout $subject
     * @param bool $result
     */
    public function afterIsCacheable($subject, $result)
    {
        if ($result && $this->token->fromRequest($this->request) !== null) {
            if (method_exists($this->response, 'setNoCacheHeaders')) {
                $this->response->setNoCacheHeaders();
            }
            return false;
        }

        return $result;
    }
}
