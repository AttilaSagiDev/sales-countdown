<?php
/**
 * Copyright (c) 2026 Attila Sagi
 * @license http://www.opensource.org/licenses/mit-license.html  MIT License
 */

declare(strict_types=1);

namespace Space\SalesCountdown\Test\Api;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Rest\Request;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\WebapiAbstract;
use Space\SalesCountdown\Api\Data\ConfigInterface;

class SpecialPriceCalculateTest extends WebapiAbstract
{
    private const string SERVICE_NAME = 'spaceSalesCountdownSpecialPriceCalculateV1';
    private const string SERVICE_VERSION = 'V1';
    private const string RESOURCE_PATH = '/V1/specialPriceCalculate/';
    private const int NOT_EXISTING_PRODUCT_ID = 999999;
    private const string COUNTDOWN_TEXT = 'Hurry! Sales end: <strong>%c</strong>';
    private const string NOTIFICATION_TEXT = 'Hurry, <strong>sale</strong> ends soon!';

    /**
     * Fixed dates keep the tests independent of the run date
     */
    private const string SPECIAL_TO_DATE = '2030-12-31';
    private const string FUTURE_SPECIAL_FROM_DATE = '2030-01-01';

    /**
     * A product that does not exist
     *
     * @return void
     */
    public function testCalculateEndDateNotExistingProduct(): void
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
                'operation' => self::SERVICE_NAME . 'CalculateEndDate',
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
    public function testCalculateEndDateNonNumericProductId(): void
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
     * An active special price returns its end date
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        Config(ConfigInterface::XML_PATH_SHOW_COUNTDOWN, 1, 'website', 'base'),
        Config(ConfigInterface::XML_PATH_COUNTDOWN_TEXT, self::COUNTDOWN_TEXT, 'website', 'base'),
        DataFixture(
            ProductFixture::class,
            [
                'price' => 100,
                'custom_attributes' => ['special_price' => 80, 'special_to_date' => self::SPECIAL_TO_DATE],
            ],
            'product'
        ),
    ]
    public function testCalculateEndDateActiveSpecialPrice(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame('2030-12-31T23:59:59-08:00', $result['countdown_end_date']);
        $this->assertSame(self::COUNTDOWN_TEXT, $result['countdown_message']);
    }

    /**
     * A disabled module returns
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 0, 'website', 'base'),
        DataFixture(
            ProductFixture::class,
            [
                'price' => 100,
                'custom_attributes' => ['special_price' => 80, 'special_to_date' => self::SPECIAL_TO_DATE],
            ],
            'product'
        ),
    ]
    public function testCalculateEndDateDisabledModule(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * A product without a special price
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(
            ProductFixture::class,
            ['price' => 100, 'custom_attributes' => ['special_to_date' => self::SPECIAL_TO_DATE]],
            'product'
        ),
    ]
    public function testCalculateEndDateWithoutSpecialPrice(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * A special price that starts in the future
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        DataFixture(
            ProductFixture::class,
            [
                'price' => 100,
                'custom_attributes' => [
                    'special_price' => 80,
                    'special_from_date' => self::FUTURE_SPECIAL_FROM_DATE,
                    'special_to_date' => self::SPECIAL_TO_DATE,
                ],
            ],
            'product'
        ),
    ]
    public function testCalculateEndDateFutureSpecialPrice(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame(['countdown_end_date' => '', 'countdown_message' => ''], $result);
    }

    /**
     * With the countdown turned off
     *
     * @return void
     * @throws LocalizedException
     */
    #[
        Config(ConfigInterface::XML_PATH_ENABLED, 1, 'website', 'base'),
        Config(ConfigInterface::XML_PATH_SHOW_COUNTDOWN, 0, 'website', 'base'),
        Config(ConfigInterface::XML_PATH_NOTIFICATION_TEXT, self::NOTIFICATION_TEXT, 'website', 'base'),
        DataFixture(
            ProductFixture::class,
            [
                'price' => 100,
                'custom_attributes' => ['special_price' => 80, 'special_to_date' => self::SPECIAL_TO_DATE],
            ],
            'product'
        ),
    ]
    public function testCalculateEndDateNotificationText(): void
    {
        $productId = (int)DataFixtureStorageManager::getStorage()->get('product')->getId();

        $result = $this->_webApiCall($this->getServiceInfo($productId), ['productId' => $productId]);

        $this->assertSame('2030-12-31T23:59:59-08:00', $result['countdown_end_date']);
        $this->assertSame(self::NOTIFICATION_TEXT, $result['countdown_message']);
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
                'operation' => self::SERVICE_NAME . 'CalculateEndDate',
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
