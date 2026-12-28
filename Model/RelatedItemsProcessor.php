<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */
declare(strict_types=1);

namespace Magefan\AutoRelatedProduct\Model;

use Magefan\AutoRelatedProduct\Model\RuleManager;
use Magefan\AutoRelatedProduct\Api\RelatedItemsProcessorInterface;
use Magefan\AutoRelatedProduct\Model\Config\Source\MergeType;
use Magento\Framework\View\Element\AbstractBlock;

class RelatedItemsProcessor implements RelatedItemsProcessorInterface
{
    /**
     * @var Config
     */
    protected $config;

    /**
     * @var RuleManager
     */
    protected $ruleManager;

    /**
     * Processed results per block and position, as native blocks call getItems() several times per page
     *
     * @var array
     */
    private $processed = [];

    /**
     * @param Config $config
     * @param \Magefan\AutoRelatedProduct\Model\RuleManager $ruleManager
     */
    public function __construct(
        Config $config,
        RuleManager $ruleManager
    ) {
        $this->config = $config;
        $this->ruleManager = $ruleManager;
    }

    /**
     * @param AbstractBlock $subject
     * @param $result
     * @param $blockPosition
     * @return \Magefan\AutoRelatedProduct\Block\Collection|mixed
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function execute(AbstractBlock $subject, $result, $blockPosition)
    {
        $key = spl_object_hash($subject) . '_' . $blockPosition;
        $inputCount = $this->getCount($result);

        if (isset($this->processed[$key])
            && ($this->processed[$key]['output'] === $result || $this->processed[$key]['input_count'] === $inputCount)
        ) {
            return $this->processed[$key]['output'];
        }

        $output = $this->process($subject, $result, $blockPosition);

        $this->processed[$key] = [
            'input_count' => $inputCount,
            'output' => $output
        ];

        return $output;
    }

    /**
     * Count items of an array or a collection
     *
     * @param mixed $items
     * @return int
     */
    private function getCount($items): int
    {
        return (is_array($items) || $items instanceof \Countable) ? count($items) : 0;
    }

    /**
     * Add or replace items of the native block with the rule products
     *
     * @param AbstractBlock $subject
     * @param mixed $result
     * @param string $blockPosition
     * @return mixed
     */
    private function process(AbstractBlock $subject, $result, $blockPosition)
    {
        if (!$this->config->isEnabled() || !$rule = $this->ruleManager->getRuleForPosition($blockPosition)) {
            return $result;
        }

        $subject->setData('mfautorp_title', (string)$rule->getBlockTitle());

        if ($rule->getMergeType() == MergeType::MERGE) {
            $resultCount = count($result);
            $limit = $rule->getNumberOfProducts();

            if ($resultCount >= $limit) {
                return $result;
            }

            $products = $subject->getLayout()->createBlock(
                \Magefan\AutoRelatedProduct\Block\RelatedProductList::class
            )->setData('rule', $rule)->getItems();

            $resultIds = [];
            $ruleItems = [];

            foreach ($result as $r) {
                $resultIds[] = $r->getId();
            }

            foreach ($products as $product) {
                if ($resultCount >= $limit) {
                    break;
                }

                if (in_array($product->getId(), $resultIds)) {
                    continue;
                }

                if (is_object($result)) {
                    $result->addItem($product);
                } else {
                    $result[] = $product;
                }

                $ruleItems[] = $product;

                $resultCount++;
            }

            $this->setRuleItems($subject, (int)$rule->getId(), $ruleItems);
        } elseif ($rule->getMergeType() == MergeType::INSTEAD) {
            $result = $subject->getLayout()->createBlock(
                \Magefan\AutoRelatedProduct\Block\RelatedProductList::class
            )->setData('rule', $rule)->getItems();

            $this->setRuleItems($subject, (int)$rule->getId(), $result);
        }

        return $result;
    }

    /**
     * Remember the rule and its products, so the products of the rule can be distinguished in the native block
     *
     * @param AbstractBlock $subject
     * @param int $ruleId
     * @param iterable $items
     * @return void
     */
    private function setRuleItems(AbstractBlock $subject, int $ruleId, $items): void
    {
        $subject->setData('mfautorp_rule_id', $ruleId);
        $subject->setData('mfautorp_rule_items', $items);
    }
}
