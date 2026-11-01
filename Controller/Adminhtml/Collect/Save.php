<?php
/**
 * SMCstylus_JsBundler – collect: receives one list (or the end of the run) from the collect page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Controller\Adminhtml\Collect;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use SMCstylus\JsBundler\Model\CollectToken;
use SMCstylus\JsBundler\Model\Collector;
use SMCstylus\JsBundler\Model\Staleness;

class Save extends AbstractAjax
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        Validator $formKeyValidator,
        AuthSession $authSession,
        private readonly Collector $collector,
        private readonly CollectToken $collectToken,
        private readonly Staleness $staleness
    ) {
        parent::__construct($context, $jsonFactory, $formKeyValidator, $authSession);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        if (($denied = $this->guard()) !== null) {
            return $denied;
        }
        $request = $this->getRequest();
        $user = $this->authSession->getUser();
        $token = $this->collectToken->parse((string)$request->getParam('token'), false);
        if ($token === null || $token['admin'] !== (int)$user->getId()) {
            return $this->fail((string)__('Invalid collect token.'), 403);
        }
        if ($request->getParam('finish')) {
            $quotes = json_decode((string)$request->getParam('quotes'), true);
            try {
                $this->staleness->notify();
            } catch (\Throwable $e) {
                // A notice must not break the end of the run.
            }

            return $this->jsonFactory->create()->setData([
                'ok' => true,
                'deleted' => $this->collector->deleteGuestQuotes(is_array($quotes) ? $quotes : [], $token['issued']),
            ]);
        }
        $modules = json_decode((string)$request->getParam('modules'), true);
        if (!is_array($modules)) {
            return $this->fail((string)__('Invalid module list.'), 400);
        }
        $result = $this->collector->store(
            (string)$request->getParam('theme'),
            (string)$request->getParam('locale'),
            (string)$request->getParam('type'),
            $modules,
            (string)$user->getUserName()
        );

        return $this->jsonFactory->create()->setData(['ok' => true] + $result);
    }
}
