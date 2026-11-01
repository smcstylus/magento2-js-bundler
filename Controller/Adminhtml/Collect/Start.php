<?php
/**
 * SMCstylus_JsBundler – collect: issues the signed token and the URL list.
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

class Start extends AbstractAjax
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        Validator $formKeyValidator,
        AuthSession $authSession,
        private readonly Collector $collector,
        private readonly CollectToken $collectToken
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
        $storeId = (int)$this->getRequest()->getParam('store_id');
        $origin = (string)$this->getRequest()->getParam('origin');
        $store = null;
        foreach ($this->collector->stores() as $row) {
            if ($row['id'] === $storeId) {
                $store = $row;
            }
        }
        if ($store === null || !$store['deployed']) {
            return $this->fail((string)__('This store view has no deployed static content for its theme and locale.'), 400);
        }
        $issued = $this->collectToken->issue((int)$this->authSession->getUser()->getId(), $origin);
        if ($this->collectToken->parse($issued) === null) {
            return $this->fail((string)__('Invalid admin origin.'), 400);
        }

        return $this->jsonFactory->create()->setData([
            'ok' => true,
            'token' => $issued,
            'theme' => $store['theme'],
            'locale' => $store['locale'],
            'origins' => $this->collector->origins(),
            'urls' => $this->collector->propose($storeId),
        ]);
    }
}
