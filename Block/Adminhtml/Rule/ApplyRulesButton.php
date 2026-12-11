<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */

declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Block\Adminhtml\Rule;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * "Apply Rules" button that sends a POST request with the form key.
 */
class ApplyRulesButton implements ButtonProviderInterface
{
    /**
     * @var UrlInterface
     */
    private $urlBuilder;

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        UrlInterface $urlBuilder,
        Escaper $escaper
    ) {
        $this->urlBuilder = $urlBuilder;
        $this->escaper = $escaper;
    }

    /**
     * Get button data.
     *
     * @return array
     */
    public function getButtonData()
    {
        return [
            'label' => __('Apply Rules'),
            'class' => 'primary',
            'on_click' => sprintf(
                "require(['mage/dataPost'], function (dataPost) { dataPost().postData({action: '%s', "
                . "data: {form_key: window.FORM_KEY}}); });",
                $this->escaper->escapeJs($this->urlBuilder->getUrl('*/*/apply'))
            ),
            'sort_order' => 0,
        ];
    }
}
