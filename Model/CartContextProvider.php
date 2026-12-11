<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Model;

use Magento\Checkout\Model\Session as CheckoutSession;

/**
 * Provides products of the current shopping cart for related product rules
 */
class CartContextProvider
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * Cached ids of all products in the cart
     *
     * @var array|null
     */
    private $productIds;

    /**
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(
        CheckoutSession $checkoutSession
    ) {
        $this->checkoutSession = $checkoutSession;
    }

    /**
     * Get ids of all products in the cart, including child products of configurable/bundle items
     *
     * @return array
     */
    public function getProductIds(): array
    {
        if (null === $this->productIds) {
            $this->productIds = [];
            $quote = $this->getQuote();

            if ($quote) {
                foreach ($quote->getAllItems() as $item) {
                    $this->productIds[(int)$item->getProductId()] = (int)$item->getProductId();
                }
            }

            $this->productIds = array_values($this->productIds);
        }

        return $this->productIds;
    }

    /**
     * Get current quote if it exists
     *
     * @return \Magento\Quote\Model\Quote|null
     */
    private function getQuote()
    {
        if (!$this->checkoutSession->getQuoteId()) {
            return null;
        }

        return $this->checkoutSession->getQuote();
    }
}
