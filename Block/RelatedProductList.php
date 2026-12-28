<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Block;

use Magento\Catalog\Block\Product\Context;
use Magefan\AutoRelatedProduct\Api\ConfigInterface as Config;
use Magento\Catalog\Block\Product\AbstractProduct;
use Magefan\AutoRelatedProduct\Model\RuleManager;
use Magefan\AutoRelatedProduct\Model\CartContextProvider;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Catalog\Model\Product;
use Magefan\Community\Api\HyvaThemeDetectionInterface;
use Magefan\AutoRelatedProduct\Model\Config\Source\RelatedTemplate;

class RelatedProductList extends AbstractProduct implements IdentityInterface
{
    /**
     * @var Collection
     */
    protected $_itemCollection;

    /**
     * @var Config
     */
    protected $config;

    /**
     * @var string
     */
    protected $_template = 'Magento_Catalog::product/list/items.phtml';

    /**
     * @var string
     */
    protected $_hTemplate = 'Magento_Catalog::product/slider/product-slider-container.phtml';

    /**
     * Template with "Add to Cart" buttons, used outside the product page
     *
     * @var string
     */
    private $addToCartTemplate = 'Magefan_AutoRelatedProduct::product/list/related_product_items.phtml';

    protected $rule = null;

    protected $ruleValidator;

    /**
     * @var HyvaThemeDetectionInterface
     */
    protected $hyvaThemeDetection;

    /**
     * @var CartContextProvider
     */
    protected $cartContextProvider;

    /**
     * @param Context $context
     * @param Config $config
     * @param RuleManager $ruleManager
     * @param array $data
     * @param HyvaThemeDetectionInterface|null $hyvaThemeDetection
     * @param CartContextProvider|null $cartContextProvider
     */
    public function __construct(
        Context $context,
        Config $config,
        RuleManager $ruleManager,
        array $data = [],
        ?HyvaThemeDetectionInterface $hyvaThemeDetection = null,
        ?CartContextProvider $cartContextProvider = null
    ) {
        $this->config = $config;
        $this->ruleManager = $ruleManager;
        $this->hyvaThemeDetection = $hyvaThemeDetection ?: \Magento\Framework\App\ObjectManager::getInstance()->get(
            HyvaThemeDetectionInterface::class
        );
        $this->cartContextProvider = $cartContextProvider ?: \Magento\Framework\App\ObjectManager::getInstance()->get(
            CartContextProvider::class
        );
        parent::__construct($context, $data);
    }

    /**
     * {@inheritdoc}
     */
    public function getTemplate()
    {
        $customTemplate = $this->getPassedTemplate() ?: $this->getTemplateFromRule();

        if ($this->hyvaThemeDetection->execute()) {
            if ($customTemplate && !in_array($customTemplate, RelatedTemplate::DEFAULT_TEMPLATES, true)) {
                return $customTemplate;
            }

            $hyvaVersion = \Composer\InstalledVersions::getPrettyVersion('hyva-themes/magento2-default-theme');
            if ($hyvaVersion && version_compare($hyvaVersion, '1.4.0', '>=')) {
                $this->_hTemplate = 'Hyva_MagefanAutoRelatedProduct::product/list/hyva-items.phtml';
            }
            return $this->_hTemplate;
        }

        $template = $customTemplate ?: parent::getTemplate();

        if (RelatedTemplate::DEFAULT === $template && $this->isAddToCartTemplateRequired()) {
            return $this->addToCartTemplate;
        }

        return $template;
    }

    /**
     * Check if the template with "Add to Cart" buttons has to be used instead of the default one.
     * The default template has only checkboxes, they work together with the product form on the product page.
     *
     * @return bool
     */
    private function isAddToCartTemplateRequired(): bool
    {
        return !$this->getPassedTemplate()
            && $this->canItemsAddToCart()
            && 'catalog_product_view' !== $this->getRequest()->getFullActionName();
    }

    /**
     * @return string
     */
    private function getPassedTemplate(): string
    {
        return $this->_data['template'] ?? '';
    }

    /**
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function getTemplateFromRule(): string
    {
        $rule = $this->getRule();
        return $rule ? (string)$rule->getTemplate() : '';
    }

    /**
     * @return string
     */
    public function getTitle(): string
    {
        return (string)$this->getBlockModelData('title', 'getBlockTitle');
    }

    /**
     * @return int
     */
    public function getNumberOfProducts(): int
    {
        return (int)$this->getBlockModelData('number_of_products', 'getNumberOfProducts');
    }

    /**
     * @return bool
     */
    public function isDisplayAddToCart(): bool
    {
        return (bool)$this->getBlockModelData('display_add_to_cart', 'getDisplayAddToCart');
    }

    /**
     * @param $key
     * @param $method
     * @return array|mixed|null
     */
    protected function getBlockModelData($key, $method)
    {
        if (null === $this->getData($key)) {
            if ($rule = $this->getRule()) {
                $this->setData($key, $rule->$method() ?: '');
            } else {
                $this->setData($key, '');
            }
        }
        return $this->getData($key);
    }

    /**
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function toHtml(): string
    {
        if (!$this->config->isEnabled() || !$this->getRule()) {
            return '';
        }

        // since m248 to avoid  Warning: Undefined array key 4 in vendor/magento/module-catalog/Pricing/Render/FinalPriceBox.php on line 161
        $priceRender = $this->getLayout()->getBlock('product.price.render.default');
        $isProductListValOriginal = $priceRender ? $priceRender->getData('is_product_list') : false;

        if ($isProductListValOriginal) {
            $priceRender->setData('is_product_list', false);
        }

        $html = parent::_toHtml();

        if ($isProductListValOriginal) {
            $priceRender->setData('is_product_list', true);
        }

        if (!$html) {
            return '';
        }

        $html = str_replace((string)__('Related Products'), (string)__($this->getTitle()), $html);

        $replaceFrom = $replaceTo = [];
        $ruleId = $this->getRule()->getId();

        if (!$this->canItemsAddToCart()
            || 'catalog_product_view' != $this->getRequest()->getFullActionName()
        ) {
            $replaceFrom = array_merge(
                $replaceFrom,
                ['block-actions', 'field choice related']
            );
            $replaceTo = array_merge(
                $replaceTo,
                ['block-actions hide-by-rule-' . $ruleId, 'field choice related hide-by-rule-' . $ruleId]
            );
        }

        if (!$this->canItemsAddToCart()) {

            $replaceFrom = array_merge(
                $replaceFrom,
                [' tocart ']
            );
            $replaceTo = array_merge(
                $replaceTo,
                [' tocart hide-by-rule-' . $ruleId]
            );
        }

        if ($replaceFrom) {

            $html = str_replace($replaceFrom, $replaceTo, $html);
            $html .= '<style>.hide-by-rule-' . $ruleId . '{display:none!important}</style>';
        }

        return $html;

    }

    /**
     * Get collection items
     *
     * @return Collection
     */
    public function getItems()
    {
        if (!$this->getRule()) {
            return [];
        }

        /**
         * getIdentities() depends on _itemCollection populated, but it can be empty if the block is hidden
         * @see https://github.com/magento/magento2/issues/5897
         */
        if ($this->_itemCollection === null) {
            $params = [
                'current_category' => $this->getCategory(),
                'current_product' => $this->getProduct(),
                'skip_ids' => $this->getSkipItems()
            ];

            if (!$params['current_product'] && $this->isCartContext()) {
                /* Use cart products as a context and do not suggest products that are already in the cart */
                $params['context_products'] = $this->cartContextProvider->getProducts();
                $params['skip_ids'] = array_merge($params['skip_ids'], $this->cartContextProvider->getProductIds());
            }

            $this->_itemCollection = $this->ruleManager->getReletedProductsColletion($this->getRule(), $params);
        }

        return $this->_itemCollection;
    }

    /**
     * Check if the block is rendered for the shopping cart (cart block position or cart page)
     *
     * @return bool
     */
    protected function isCartContext(): bool
    {
        $rule = $this->getRule();

        if ($rule && 0 === strpos((string)$rule->getBlockPosition(), 'cart_')) {
            return true;
        }

        return 'checkout_cart_index' === $this->getRequest()->getFullActionName();
    }

    /**
     * Get skip product ids
     *
     * @return array
     */
    protected function getSkipItems()
    {
        if ('catalog_category_view' !== $this->getRequest()->getFullActionName()) {
            return [];
        }

        $productListBlock = $this->getLayout()->getBlock('category.products.list');
        if (!$productListBlock) {
            return [];
        }

        $toolbar = $productListBlock->getToolbarBlock();
        if (!$toolbar) {
            return [];
        }

        $pagerBlock = $toolbar->getChildBlock('product_list_toolbar_pager');
        if (!($pagerBlock instanceof \Magento\Theme\Block\Html\Pager)) {
            return [];
        }

        $originCollection = $productListBlock->getLayer()->getProductCollection();
        $collection = clone $originCollection;


        $pagerBlock->setLimit((int)$toolbar->getLimit())
            ->setCollection($collection);

        return $collection->load()->getAllIds();
    }

    /**
     * Synonim to getItems
     *
     * @return Collection
     */
    public function getItemCollection()
    {
        return $this->getItems();
    }

    /**
     * Check if there is any items
     *
     * @return bool
     */
    public function hasItems(): bool
    {
        return count($this->getItems()) ? true : false;
    }

    public function getIdentities()
    {
        $identities = [];

        if ($this->getProduct()) {
            $identities = [Product::CACHE_TAG . '_' . $this->getProduct()->getId()];
        }

        if (count($this->getItems())) {
            foreach ($this->getItems() as $item) {
                foreach ($item->getIdentities() as $identity) {
                    $identities[] = $identity;
                }
            }
        } else {
            $identities[] = Product::CACHE_TAG;
        }

        return $identities;
    }

    /**
     * @return string
     */
    public function getType()
    {
        return $this->getBlockModelData('items_type', 'getItemsType') ?: 'related';
    }

    /**
     * @return bool
     */
    public function canItemsAddToCart(): bool
    {
        return $this->getBlockModelData('display_add_to_cart', 'getDisplayAddToCart') ? true : false;
    }

    /**
     * Retrieve currently viewed category object
     *
     * @return \Magento\Catalog\Model\Category
     */
    public function getCategory()
    {
        if (!$this->hasData('category')) {
            $this->setData('category', $this->_coreRegistry->registry('current_category'));
        }
        return $this->getData('category');
    }

    /**
     * @return array|mixed|null
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getRule()
    {
        $rule = $this->getData('rule');

        $ruleId = (int)(($rule && $rule->getId()) ? $rule->getId() : $this->getData('rule_id'));

        /* Load and validate the rule once per block, not on every call */
        if ($ruleId && $this->getData('validated_rule_id') !== $ruleId) {
            $rule = $this->ruleManager->getRuleById($ruleId);

            $this->setData('rule', $rule);
            $this->setData('validated_rule_id', $ruleId);
        }

        return $this->getData('rule');
    }
}
