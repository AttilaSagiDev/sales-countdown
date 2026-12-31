<?php
/**
 * Copyright (c) 2026 Attila Sagi
 * @license http://www.opensource.org/licenses/mit-license.html  MIT License
 */

declare(strict_types=1);

namespace Space\SalesCountdown\Test\Api;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Rest\Request;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\WebapiAbstract;
use Space\SalesCountdown\Api\Data\ConfigInterface;
use Space\SalesCountdown\Test\Fixture\Rule as RuleFixture;

class CalculateCountdownRuleTest extends WebapiAbstract
{
    private const string SERVICE_NAME = 'spaceSalesCountdownCalculateCountdownRuleV1';
    private const string SERVICE_VERSION = 'V1';
    private const string RESOURCE_PATH = '/V1/salesCountdownRule/';
    private const int NOT_EXISTING_PRODUCT_ID = 999999;

    /**
     * A product that does not exist
     *
     * @return void
     */
    public function testCalculateByProductIdNotExistingProduct(): void
    {
        $this->assertProductDoesNotExist(self::NOT_EXISTING_PRODUCT_ID);

        $serviceInfo = [
            'rest' => [
                'resourcePath' => self::RESOURCE_PATH . self::NOT_EXISTING_PRODUCT_ID,
                'httpMethod' => Request::HTTP_METHOD_GET,
            ],
            'soap' => [
                'service' => self::SERVICE_NAME,
                'serviceVersion' => self::SERVICE_VERSION,
                'operation' => self::SERVICE_NAME . 'CalculateByProductId',
            ],
        ];
        $result = $this->_webApiCall($serviceInfo, ['productId' => self::NOT_EXISTING_PRODUCT_ID]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * A non-numeric product ID
     *
     * @return void
     */
    public function testCalculateByProductIdNonNumericProductId(): void
    {
        $this->_markTestAsRestOnly('The product id is part of the REST URL.');
        $serviceInfo = [
            'rest' => [
                'resourcePath' => self::RESOURCE_PATH . 'abc',
                'httpMethod' => Request::HTTP_METHOD_GET,
            ],
        ];

        $this->expectException(\Exception::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessageMatches('/type is invalid/');

        $this->_webApiCall($serviceInfo);
    }

    /**
     * An existing product without a sales countdown
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
    ]
    public function testCalculateByProductIdProductWithoutRule(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * An active rule for the product returns its end date
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(RuleFixture::class, ['product_ids' => ['$product.id$']], 'rule'),
    ]
    public function testCalculateByProductIdActiveRule(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame('2030-12-31T23:59:59-08:00', $result['countdown_end_date']);
        $this->assertSame('Rule sale ends in: %c', $result['countdown_message']);
    }

    /**
     * A disabled module
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 0, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(RuleFixture::class, ['product_ids' => ['$product.id$']], 'rule'),
    ]
    public function testCalculateByProductIdDisabledModule(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * An inactive rule whose product rows with empty countdown
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(RuleFixture::class, ['product_ids' => ['$product.id$'], 'is_active' => false], 'rule'),
    ]
    public function testCalculateByProductIdInactiveRule(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $productId = (int)$storage->get('product')->getId();
        $this->assertSame([0], $this->getRuleProductGroupIds((int)$storage->get('rule')->getId()));

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * A rule only for the General customer group
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(RuleFixture::class, ['product_ids' => ['$product.id$'], 'customer_group_ids' => [1]], 'rule'),
    ]
    public function testCalculateByProductIdRuleForOtherCustomerGroup(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $productId = (int)$storage->get('product')->getId();
        $this->assertSame([1], $this->getRuleProductGroupIds((int)$storage->get('rule')->getId()));

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * Of two active rules
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(
            RuleFixture::class,
            [
                'product_ids' => ['$product.id$'],
                'to_date' => '2030-12-31',
                'sort_order' => 1,
                'message' => 'Later rule %c',
            ],
            'later_rule'
        ),
        DataFixture(
            RuleFixture::class,
            [
                'product_ids' => ['$product.id$'],
                'to_date' => '2030-06-30',
                'sort_order' => 2,
                'message' => 'Earlier rule %c',
            ],
            'earlier_rule'
        ),
    ]
    public function testCalculateByProductIdEarliestEndingRuleWins(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame('2030-06-30T23:59:59-07:00', $result['countdown_end_date']);
        $this->assertSame('Earlier rule %c', $result['countdown_message']);
    }

    /**
     * Of two active rules ending on the same day
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(
            RuleFixture::class,
            ['product_ids' => ['$product.id$'], 'sort_order' => 2, 'message' => 'Second rule %c'],
            'second_rule'
        ),
        DataFixture(
            RuleFixture::class,
            ['product_ids' => ['$product.id$'], 'sort_order' => 1, 'message' => 'First rule %c'],
            'first_rule'
        ),
    ]
    public function testCalculateByProductIdLowerSortOrderWinsOnSameEndDate(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame('2030-12-31T23:59:59-08:00', $result['countdown_end_date']);
        $this->assertSame('First rule %c', $result['countdown_message']);
    }

    /**
     * An expired rule returns an empty countdown
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(ProductFixture::class, ['price' => 100], 'product'),
        DataFixture(
            RuleFixture::class,
            ['product_ids' => ['$product.id$'], 'from_date' => '2025-01-01', 'to_date' => '2025-12-31'],
            'rule'
        ),
    ]
    public function testCalculateByProductIdExpiredRule(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $productId = (int)$storage->get('product')->getId();
        $this->assertSame([0], $this->getRuleProductGroupIds((int)$storage->get('rule')->getId()));

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * Customer group ids
     *
     * @param int $ruleId
     * @return int[]
     */
    private function getRuleProductGroupIds(int $ruleId): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->distinct()
            ->from($resource->getTableName('sales_countdown_rule_product'), ['customer_group_id'])
            ->where('rule_id = ?', $ruleId);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Service info for a product id
     *
     * @param int|string $productId
     * @return array
     */
    private function getServiceInfo(int|string $productId): array
    {
        return [
            'rest' => [
                'resourcePath' => self::RESOURCE_PATH . $productId,
                'httpMethod' => Request::HTTP_METHOD_GET,
            ],
            'soap' => [
                'service' => self::SERVICE_NAME,
                'serviceVersion' => self::SERVICE_VERSION,
                'operation' => self::SERVICE_NAME . 'CalculateByProductId',
            ],
        ];
    }

    /**
     * Precondition
     *
     * @param int $productId
     * @return void
     */
    private function assertProductDoesNotExist(int $productId): void
    {
        try {
            Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class)->getById($productId);
            $this->fail(sprintf('Precondition failed: product %d exists.', $productId));
        } catch (NoSuchEntityException) {
            $this->addToAssertionCount(1);
        }
    }
}
