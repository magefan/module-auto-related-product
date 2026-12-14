<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Model;

use Magefan\AutoRelatedProduct\Model\Config\Source\SortBy;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product\Visibility;
use Magento\CatalogInventory\Helper\Stock;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magefan\AutoRelatedProduct\Api\RuleRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magefan\AutoRelatedProduct\Model\ActionValidator;
use Magefan\AutoRelatedProduct\Api\Data\RuleInterface;
use Magefan\AutoRelatedProduct\Api\RelatedCollectionInterfaceFactory as RuleCollectionFactory;

class RuleManager
{

    /**
     * @var ProductCollectionFactory
     */
    protected $productCollectionFactory;

    /**
     * @var CatalogConfig
     */
    protected $catalogConfig;

    /**
     * @var Visibility
     */
    protected $catalogProductVisibility;

    /**
     * @var Stock
     */
    protected $stockFilter;

    /**
     * @var \Magento\CatalogInventory\Api\StockConfigurationInterface
     */
    protected $stockConfiguration;


    /**
     * @var EventManagerInterface
     */
    protected $_eventManager;

    /**
     * @var RuleRepositoryInterface
     */
    protected $ruleRepository;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var \Magefan\AutoRelatedProduct\Model\ActionValidator
     */
    protected $ruleValidator;

    /**
     * @var
     */
    protected $_itemCollection;

    /**
     * @var RuleCollectionFactory
     */
    protected $ruleCollectionFactory;

    /**
     * @var
     */
    protected $getCategoryByProduct;

    /**
     * @var string[]
     */
    protected $productTypes = [
        'grouped',
        'configurable',
        'bundle'
    ];

    /**
     * Active rules loaded during the request, grouped by store and customer group
     *
     * @var array
     */
    private $activeRules = [];

    /**
     * @var \Magento\Customer\Model\Session
     */
    private $customerSession;

    /**
     * @param ProductCollectionFactory $productCollectionFactory
     * @param CatalogConfig $catalogConfig
     * @param Visibility $catalogProductVisibility
     * @param Stock $stockFilter
     * @param EventManagerInterface $_eventManager
     * @param RuleRepositoryInterface $ruleRepository
     * @param StoreManagerInterface $storeManager
     * @param \Magefan\AutoRelatedProduct\Model\ActionValidator $ruleValidator
     * @param RuleCollectionFactory $ruleCollectionFactory
     * @param \Magefan\Community\Api\GetCategoryByProductInterface|null $getCategoryByProduct
     * @param \Magento\CatalogInventory\Api\StockConfigurationInterface|null $stockConfiguration
     * @param \Magento\Customer\Model\Session|null $customerSession
     */
    public function __construct
    (
        ProductCollectionFactory $productCollectionFactory,
        CatalogConfig $catalogConfig,
        Visibility $catalogProductVisibility,
        Stock $stockFilter,
        EventManagerInterface $_eventManager,
        RuleRepositoryInterface $ruleRepository,
        StoreManagerInterface $storeManager,
        ActionValidator $ruleValidator,
        RuleCollectionFactory $ruleCollectionFactory,
        ?\Magefan\Community\Api\GetCategoryByProductInterface $getCategoryByProduct = null,
        ?\Magento\CatalogInventory\Api\StockConfigurationInterface $stockConfiguration = null,
        ?\Magento\Customer\Model\Session $customerSession = null
    ) {
        $this->productCollectionFactory = $productCollectionFactory;
        $this->catalogConfig = $catalogConfig;
        $this->catalogProductVisibility = $catalogProductVisibility;
        $this->stockFilter = $stockFilter;
        $this->_eventManager = $_eventManager;
        $this->ruleRepository = $ruleRepository;
        $this->storeManager = $storeManager;
        $this->ruleValidator = $ruleValidator;
        $this->ruleCollectionFactory = $ruleCollectionFactory;
        $this->getCategoryByProduct = $getCategoryByProduct ?:\Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magefan\Community\Api\GetCategoryByProductInterface::class);
        $this->stockConfiguration = $stockConfiguration ?: \Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magento\CatalogInventory\Api\StockConfigurationInterface::class);
        $this->customerSession = $customerSession ?: \Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magento\Customer\Model\Session\Proxy::class);
    }

    /**
     * @param $rule
     * @param array $params
     * @return array|\Magento\Catalog\Model\ResourceModel\Product\Collection
     */
    public function getReletedProductsColletion(RuleInterface $rule, array $params = [])
    {
        if (!$rule) {
            return [];
        }

        $currentProduct = $params['current_product'] ?? false;
        $currentCategory = $params['current_category'] ?? false;
        $pageSize = $params['page_size'] ?? false;
        $currentPage = $params['current_page'] ?? false;

        if (!$pageSize) {
            $pageSize = $rule->getData('number_of_products') ?: 10;
        }

        $this->_itemCollection = $this->productCollectionFactory->create()
            ->addAttributeToSelect($this->catalogConfig->getProductAttributes())
            ->setVisibility($this->catalogProductVisibility->getVisibleInCatalogIds())
            ->addStoreFilter()
            ->setPageSize((int)$pageSize);

        if ($currentPage) {
            $this->_itemCollection->setCurPage((int)$currentPage);
        }

        $this->addProductData($rule);

        if (!$rule->getData('display_out_of_stock')) {
            $this->addOutOfStockFilter($rule);
        }

        if ($relatedIds = $rule->getRelatedIds()) {
            $this->_itemCollection->addFieldToFilter('entity_id', ['in' =>  $relatedIds]);
        }

        if ($currentProduct) {
            $this->_itemCollection->addFieldToFilter('entity_id', ['neq' => $currentProduct->getId()]);

            $childIds = [];
            $currentProductType = $currentProduct->getTypeId();

            if (in_array($currentProductType, $this->productTypes)) {
                $productTypeInstance = $currentProduct->getTypeInstance();
                $childrenIds = $productTypeInstance->getChildrenIds($currentProduct->getId());
                foreach ($childrenIds as $childGroup) {
                    foreach ($childGroup as $childId) {
                        $childIds[] = $childId;
                    }
                }
            }

            if (!empty($childIds)) {
                if (!empty($params['skip_ids']) && is_array($params['skip_ids'])) {
                    $params['skip_ids'] = array_merge($params['skip_ids'], $childIds);
                } elseif (empty($params['skip_ids'])) {
                    $params['skip_ids'] = $childIds;
                }
            }
        }

        if (!empty($params['skip_ids']) && is_array($params['skip_ids'])) {
            $this->_itemCollection->addFieldToFilter('entity_id', ['nin' => $params['skip_ids']]);
        }

        $this->addSortBy((int)$rule->getData('sort_by'));

        $this->_eventManager->dispatch('autorp_relatedproducts_block_load_collection_before', [
            'rule' => $rule,
            'collection' => $this->_itemCollection,
            'product' => $currentProduct,
            'category' => $currentCategory,
            /* Products used as a context when there is no current product, e.g. products in the shopping cart */
            'context_products' => $params['context_products'] ?? []
        ]);

        $this->_itemCollection->load();

        foreach ($this->_itemCollection as $item) {
            $item->setDoNotUseCategoryId(true);
        }

        return $this->_itemCollection;
    }

    /**
     * @param RuleInterface $rule
     */
    protected function addOutOfStockFilter(RuleInterface $rule): void
    {
        $this->stockFilter->addInStockFilterToCollection($this->_itemCollection);
    }

    /**
     * Add price, tax and URL data to the collection, also when out of stock products are displayed
     *
     * @param RuleInterface $rule
     * @return void
     */
    protected function addProductData(RuleInterface $rule): void
    {
        $this->_itemCollection->addTaxPercents()->addUrlRewrite();

        /*
         * Price index joins with INNER JOIN. Out of stock products are in the price index
         * only if "Display Out of Stock Products" is enabled, so do not lose them when the rule displays them.
         */
        if (!$rule->getData('display_out_of_stock') || $this->stockConfiguration->isShowOutOfStock()) {
            $this->_itemCollection->addMinimalPrice()->addFinalPrice();
        }
    }

    /**
     * @param $sortBy.
     */
    protected function addSortBy(int $sortBy): void
    {
        switch ($sortBy) {
            case SortBy::RANDOM:
                $this->_itemCollection->getSelect()->order('rand()');
                break;
        }
    }

    /**
     * @param int $ruleId
     * @return false|RuleInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getRuleById(int $ruleId)
    {
        try {
            $rule = $this->ruleRepository->get($ruleId);

            if (!$rule->isVisibleOnStore($this->storeManager->getStore()->getId()) || $this->ruleValidator->isRestricted($rule)) {
                $rule = false;
            }
        } catch (NoSuchEntityException $e) {
            $rule = false;
        }

        return $rule;
    }


    /**
     * @param string $blockPosition
     * @return false|mixed
     * @throws NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getRuleForPosition($blockPosition = '')
    {
        /* Position can be passed as a list of positions (same as collection "IN" filter) */
        $positions = array_map('strval', is_array($blockPosition) ? array_values($blockPosition) : [$blockPosition]);

        foreach ($this->getActiveRules() as $item) {
            if (!in_array((string)$item->getBlockPosition(), $positions, true)) {
                continue;
            }

            if (!$this->ruleValidator->isRestricted($item)) {
                return $item;
            }
        }

        return false;
    }

    /**
     * Get active rules for the current store, sorted by priority.
     * Rules are loaded with one query per request instead of one query per block position.
     *
     * @return array
     */
    private function getActiveRules(): array
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        /* Active rules differ only by store and customer group (the customer group filter is added by the Plus module) */
        $key = $storeId . '_' . (int)$this->customerSession->getCustomerGroupId();

        if (!isset($this->activeRules[$key])) {
            $rules = $this->ruleCollectionFactory->create()
                ->addActiveFilter()
                ->addStoreFilter($storeId)
                ->setOrder('priority', 'ASC')
                ->setOrder('id', 'ASC');

            $this->activeRules[$key] = array_values($rules->getItems());
        }

        return $this->activeRules[$key];
    }
}
