<?php
/**
 * SMCstylus_JsBundler – import module lists from an uploaded JSON file.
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
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\JsBundler\Model\ListRepository;
use SMCstylus\MainCore\Model\StaticAsset\Locator;

class Import extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_JsBundler::collect';

    public function __construct(
        Context $context,
        private readonly ListRepository $lists,
        private readonly Locator $locator,
        private readonly AuthSession $authSession,
        private readonly Escaper $escaper
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $theme = (string)$this->getRequest()->getParam('theme');
        $known = array_column($this->locator->themeLocales(), 'theme');
        try {
            if (!in_array($theme, $known, true)) {
                throw new LocalizedException(__('Choose a deployed theme.'));
            }
            $file = $this->getRequest()->getFiles('list_file');
            $rejected = $this->lists->importFile(
                $theme,
                is_array($file) ? $file : [],
                (string)$this->authSession->getUser()?->getUserName()
            );
            $this->messageManager->addSuccessMessage(__('The lists were imported.'));
            foreach ($rejected as $type => $modules) {
                foreach ($modules as $name => $reason) {
                    $this->messageManager->addWarningMessage(__('Rejected in %1: %2 (%3)', $this->escaper->escapeHtml((string)$type), $this->escaper->escapeHtml((string)$name), $this->escaper->escapeHtml((string)$reason)));
                }
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($this->escaper->escapeHtml($e->getMessage()));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The import failed.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/status/index');
    }
}
