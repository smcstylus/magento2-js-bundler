<?php
/**
 * SMCstylus_JsBundler – export the module lists of a theme as JSON.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Controller\Adminhtml\ListTransfer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use SMCstylus\JsBundler\Model\ListRepository;

class Export extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_JsBundler::collect';

    public function __construct(
        Context $context,
        private readonly FileFactory $fileFactory,
        private readonly ListRepository $lists
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $theme = (string)$this->getRequest()->getParam('theme');
        if (!in_array($theme, $this->lists->themes(), true)) {
            $this->messageManager->addErrorMessage(__('Choose a theme that has module lists.'));

            return $this->resultRedirectFactory->create()->setPath('*/status/index');
        }

        return $this->fileFactory->create(
            'jsbundler-lists-' . str_replace('/', '-', $theme) . '.json',
            ['type' => 'string', 'value' => $this->lists->exportJson($theme)],
            DirectoryList::VAR_DIR,
            'application/json'
        );
    }
}
