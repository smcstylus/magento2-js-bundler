<?php
/**
 * SMCstylus_JsBundler – clear bundles action.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Controller\Adminhtml\Status;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\JsBundler\Model\BuildRepository;

class Clear extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_JsBundler::build';

    public function __construct(Context $context, private readonly BuildRepository $builds)
    {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $this->builds->clear();
        $this->messageManager->addSuccessMessage(__('The bundles were removed. Pages load without bundles until the next build.'));

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
