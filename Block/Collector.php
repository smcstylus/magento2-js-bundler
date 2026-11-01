<?php
/**
 * SMCstylus_JsBundler – frontend collector script (only with a valid signed token).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-js-bundler
 */

declare(strict_types=1);

namespace SMCstylus\JsBundler\Block;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Quote\Model\QuoteIdMaskFactory;
use SMCstylus\JsBundler\Model\CollectToken;
use SMCstylus\JsBundler\Model\PageType;

class Collector extends Template
{
    /** @var string */
    protected $_template = 'SMCstylus_JsBundler::collector.phtml';

    /** @var array{admin: int, expires: int, issued: int, origin: string}|null|false */
    private $payload = false;

    public function __construct(
        Context $context,
        private readonly CollectToken $token,
        private readonly HttpContext $httpContext,
        private readonly CheckoutSession $checkoutSession,
        private readonly QuoteIdMaskFactory $maskFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Token content; null (and the block prints nothing) unless the URL carries a genuine, unexpired token.
     *
     * @return array{admin: int, expires: int, issued: int, origin: string}|null
     */
    public function payload(): ?array
    {
        if ($this->payload === false) {
            $this->payload = $this->token->fromRequest($this->getRequest());
        }

        return $this->payload;
    }

    /**
     * Attributes of the collector script tag.
     *
     * @return array<string,string>
     */
    public function attributes(): array
    {
        $customer = $this->isCustomer();

        return [
            'src' => $this->getViewFileUrl('SMCstylus_JsBundler::js/collector.js'),
            'data-origin' => (string)$this->payload()['origin'],
            'data-theme' => $this->theme(),
            'data-locale' => $this->locale(),
            'data-page-type' => (string)$this->pageType(),
            'data-customer' => $customer ? '1' : '0',
            'data-quote' => $customer ? '' : $this->guestQuoteMask(),
        ];
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        return $this->payload() !== null ? parent::_toHtml() : '';
    }

    protected function theme(): string
    {
        return (string)$this->_design->getDesignTheme()->getThemePath();
    }

    protected function locale(): string
    {
        return (string)$this->_design->getLocale();
    }

    protected function pageType(): ?string
    {
        return PageType::fromAction((string)$this->getRequest()->getFullActionName());
    }

    /** A logged-in popup would put the test product into a real customer's cart: the script then skips add to cart. */
    protected function isCustomer(): bool
    {
        return (bool)$this->httpContext->getValue(CustomerContext::CONTEXT_AUTH);
    }

    /**
     * Masked id of the guest quote of this session ('' when there is none); created when the quote has none, so the
     * admin can delete this quote when the run ends.
     */
    protected function guestQuoteMask(): string
    {
        $quoteId = (int)$this->checkoutSession->getQuoteId();
        if ($quoteId <= 0) {
            return '';
        }
        $mask = $this->maskFactory->create();
        $mask->load($quoteId, 'quote_id');
        if (!$mask->getMaskedId()) {
            try {
                $mask->setQuoteId($quoteId)->save();
            } catch (\Throwable $e) {
                return '';
            }
        }

        return (string)$mask->getMaskedId();
    }
}
