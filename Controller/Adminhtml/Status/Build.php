<?php
/**
 * SMCstylus_JsBundler – build action.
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
use Magento\Framework\Escaper;
use SMCstylus\JsBundler\Model\Builder;
use SMCstylus\JsBundler\Model\Staleness;

/**
 * POST only; the backend action base validates the form key of every non-AJAX POST.
 */
class Build extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_JsBundler::build';

    public function __construct(
        Context $context,
        private readonly Builder $builder,
        private readonly Staleness $staleness,
        private readonly Escaper $escaper
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        try {
            $errors = $this->builder->build()['errors'];
        } catch (\Throwable $e) {
            $errors = [$e->getMessage()];
        }
        if ($errors) {
            $this->messageManager->addErrorMessage(__('The build failed: %1', $this->escaper->escapeHtml(implode('; ', $errors))));
        } else {
            $this->messageManager->addSuccessMessage(__('The bundles were built.'));
        }
        try {
            $this->staleness->sync([Staleness::TITLE_FAILED => $errors ? implode('; ', $errors) : null]);
            $this->staleness->notify();
        } catch (\Throwable $e) {
            // A notice must not break the action.
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
