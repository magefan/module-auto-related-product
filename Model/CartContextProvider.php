<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Checkout\Model\Session as CheckoutSession;

/**
 * Provides products of the current shopping cart to be used as a context for related product rules
 */
class CartContextProvider
{
    /**
     * Default max number of cart products used as a context
     */
    public const DEFAULT_PRODUCTS_LIMIT = 10;

    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var ProductCollectionFactory
     */
    private $productCollectionFactory;

    /**
     * @var int
     */
    private $productsLimit;

    /**
     * Cached context products
     *
     * @var array|null
     */
    private $products;

    /**
     * Cached ids of all products in the cart
     *
     * @var array|null
     */
    private $productIds;

    /**
     * @param CheckoutSession $checkoutSession
     * @param ProductCollectionFactory $productCollectionFactory
     * @param int $productsLimit
     */
    public function __construct(
        CheckoutSession $checkoutSession,
        ProductCollectionFactory $productCollectionFactory,
        $productsLimit = self::DEFAULT_PRODUCTS_LIMIT
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->productCollectionFactory = $productCollectionFactory;
        $this->productsLimit = (int)$productsLimit;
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
     * Get cart products (parent products only, most recently added first) with all attributes and categories loaded
     *
     * @return array
     */
    public function getProducts(): array
    {
        if (null === $this->products) {
            $this->products = [];
            $quote = $this->getQuote();

            if (!$quote) {
                return $this->products;
            }

            $items = $quote->getAllVisibleItems();
            usort($items, function ($a, $b) {
                return (int)$b->getId() <=> (int)$a->getId();
            });

            $productIds = [];
            foreach ($items as $item) {
                $productIds[(int)$item->getProductId()] = (int)$item->getProductId();
                if ($this->productsLimit > 0 && count($productIds) >= $this->productsLimit) {
                    break;
                }
            }

            if (!$productIds) {
                return $this->products;
            }

            $collection = $this->productCollectionFactory->create()
                ->setStoreId($quote->getStoreId())
                ->addIdFilter(array_values($productIds))
                ->addAttributeToSelect('*')
                ->load()
                ->addCategoryIds();

            foreach ($productIds as $productId) {
                if ($product = $collection->getItemById($productId)) {
                    $this->products[] = $product;
                }
            }
        }

        return $this->products;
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
