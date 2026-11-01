<?php
/**
 * SMCstylus_JsBundler – collect controllers: shared POST guard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Controller\Adminhtml\Collect;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;

/**
 * Admin AJAX endpoints of the collector: ACL (ADMIN_RESOURCE), a valid form key and a logged-in admin user are
 * required before anything is read from the request. Ajax POSTs skip the framework form key check, so it is done here.
 */
abstract class AbstractAjax extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_JsBundler::collect';

    public function __construct(
        Context $context,
        protected readonly JsonFactory $jsonFactory,
        protected readonly Validator $formKeyValidator,
        protected readonly AuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return Json
     */
    protected function fail(string $message, int $code): Json
    {
        return $this->jsonFactory->create()->setHttpResponseCode($code)->setData(['ok' => false, 'error' => $message]);
    }

    /**
     * Error result when the request may not proceed, null when it may.
     */
    protected function guard(): ?Json
    {
        if (!$this->formKeyValidator->validate($this->getRequest())) {
            return $this->fail((string)__('Invalid form key. Reload the page.'), 403);
        }
        if (!$this->authSession->getUser() || !$this->authSession->getUser()->getId()) {
            return $this->fail((string)__('No admin session.'), 403);
        }

        return null;
    }
}
