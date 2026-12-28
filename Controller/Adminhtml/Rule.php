<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Controller\Adminhtml;

use Magefan\AutoRelatedProduct\Model\Config\Source\RelatedTemplate;

/**
 * Class Rule
 */
class Rule extends Actions
{
    /**
     * Form session key
     * @var string
     */
    protected $_formSessionKey  = 'autorp_rule_form_data';

    /**
     * Allowed Key
     * @var string
     */
    protected $_allowedKey      = 'Magefan_AutoRelatedProduct::rule';

    /**
     * Model class name
     * @var string
     */
    protected $_modelClass      = 'Magefan\AutoRelatedProduct\Model\Rule';

    /**
     * Active menu key
     * @var string
     */
    protected $_activeMenu      = 'Magefan_AutoRelatedProduct::rule';

    /**
     * Status field name
     * @var string
     */
    protected $_statusField     = 'is_active';

    /**
     * Notify if "Add To Cart" is enabled, but the selected template does not display it in the shopping cart
     *
     * @param \Magefan\AutoRelatedProduct\Model\Rule $model
     * @param \Magento\Framework\App\RequestInterface $request
     * @return void
     */
    protected function _afterSave($model, $request)
    {
        parent::_afterSave($model, $request);

        /* "Add into Native Cross-sells Block" position uses the native block, it has its own buttons */
        $isCartBlock = in_array(
            $model->getData('block_position'),
            ['cart_before_crossSell', 'cart_after_crossSell'],
            true
        );
        $isDefaultTemplate = in_array((string)$model->getData('template'), ['', RelatedTemplate::DEFAULT], true);

        if ($isCartBlock && $isDefaultTemplate && $model->getData('display_add_to_cart')) {
            $this->messageManager->addNoticeMessage(
                __(
                    'The "Add To Cart" button is not available in the "%1" on the shopping cart page. '
                    . 'To display it, please set Display Settings > Template to "%2".',
                    __('Default Related Template'),
                    __('Template With Add To Cart Button (Plus)')
                )
            );
        }
    }
}
