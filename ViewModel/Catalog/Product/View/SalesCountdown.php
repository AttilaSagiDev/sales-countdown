<?php
/**
 * Copyright (c) 2026 Attila Sagi
 * @license http://www.opensource.org/licenses/mit-license.html  MIT License
 */

declare(strict_types=1);

namespace Space\SalesCountdown\ViewModel\Catalog\Product\View;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\StoreManagerInterface;
use Space\SalesCountdown\Api\Data\ConfigInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;

class SalesCountdown implements ArgumentInterface
{
    /**
     * @var Registry
     */
    private Registry $registry;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var ConfigInterface
     */
    private ConfigInterface $config;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * Constructor
     *
     * @param Registry $registry
     * @param StoreManagerInterface $storeManager
     * @param ConfigInterface $config
     * @param Json $json
     */
    public function __construct(
        Registry $registry,
        StoreManagerInterface $storeManager,
        ConfigInterface $config,
        Json  $json
    ) {
        $this->registry = $registry;
        $this->storeManager = $storeManager;
        $this->config = $config;
        $this->json = $json;
    }

    /**
     * Get the countdown widget
     *
     * @return string
     * @throws NoSuchEntityException
     */
    public function getWidgetConfigJson(): string
    {
        return $this->json->serialize([
            'productId' => $this->getProductId(),
            'storeCode' => $this->getStoreCode(),
            'hasSpecialPriceToDate' => $this->hasSpecialPriceToDate(),
            'isShowCountdown' => $this->isShowCountdown(),
            'isShowSeconds' => $this->isShowSeconds(),
        ]);
    }

    /**
     * Has special price to date
     *
     * @return bool
     */
    public function hasSpecialPriceToDate(): bool
    {
        return null !== $this->getProduct()->getCustomAttribute('special_to_date');
    }

    /**
     * Is show countdown timer
     *
     * @return bool
     */
    public function isShowCountdown(): bool
    {
        return $this->config->isShowCountdown();
    }

    /**
     * Check to show seconds
     *
     * @return bool
     */
    public function isShowSeconds(): bool
    {
        return $this->config->isShowSeconds();
    }

    /**
     * Get product Id
     *
     * @return int
     */
    public function getProductId(): int
    {
        return (int)$this->getProduct()->getId();
    }

    /**
     * Get store code
     *
     * @return string
     * @throws NoSuchEntityException
     */
    public function getStoreCode(): string
    {
        return $this->storeManager->getStore()->getCode();
    }

    /**
     * Get product
     *
     * @return Product
     */
    private function getProduct(): Product
    {
        return $this->registry->registry('product');
    }
}
