<?php
/**
 * Copyright (c) 2026 Attila Sagi
 * @license http://www.opensource.org/licenses/mit-license.html  MIT License
 */

declare(strict_types=1);

namespace Space\SalesCountdown\Test\Fixture;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;
use Space\SalesCountdown\Api\RuleRepositoryInterface;
use Space\SalesCountdown\Model\Catalog\Product\HandleRuleProduct;
use Space\SalesCountdown\Model\RuleFactory;

class Rule implements RevertibleDataFixtureInterface
{
    private const array DEFAULT_DATA = [
        'name' => 'Sales Countdown Rule%uniqid%',
        'message' => 'Rule sale ends in: %c',
        'is_active' => true,
        'from_date' => '2025-01-01',
        'to_date' => '2030-12-31',
        'sort_order' => 0,
        'website_ids' => [1],
        'customer_group_ids' => [0],
        'product_ids' => [],
    ];

    /**
     * @param RuleFactory $ruleFactory
     * @param RuleRepositoryInterface $ruleRepository
     * @param HandleRuleProduct $handleRuleProduct
     * @param ProcessorInterface $dataProcessor
     */
    public function __construct(
        private readonly RuleFactory $ruleFactory,
        private readonly RuleRepositoryInterface $ruleRepository,
        private readonly HandleRuleProduct $handleRuleProduct,
        private readonly ProcessorInterface $dataProcessor
    ) {
    }

    /**
     * Create the rule and its product rows
     *
     * @param array $data Same format as DEFAULT_DATA; product_ids are the products to map.
     * @return DataObject|null
     * @throws LocalizedException
     */
    public function apply(array $data = []): ?DataObject
    {
        $data = $this->dataProcessor->process($this, array_merge(self::DEFAULT_DATA, $data));
        $productIds = array_map('intval', $data['product_ids']);
        $isActive = (bool)$data['is_active'];
        unset($data['product_ids'], $data['is_active']);

        $rule = $this->ruleFactory->create();
        $rule->setData($data);
        $rule->setIsActive(true);
        $rule = $this->ruleRepository->save($rule);

        $validationByWebsite = array_fill_keys(array_map('intval', $data['website_ids']), true);
        $this->handleRuleProduct->execute($rule, array_fill_keys($productIds, $validationByWebsite));

        if (!$isActive) {
            $rule->setIsActive(false);
            $rule = $this->ruleRepository->save($rule);
        }

        return $rule;
    }

    /**
     * Delete the product rows and the rule
     *
     * @param DataObject $data
     * @return void
     */
    public function revert(DataObject $data): void
    {
        $ruleId = (int)$data->getId();
        $this->handleRuleProduct->removeRuleProducts($ruleId);
        $this->ruleRepository->deleteById($ruleId);
    }
}
