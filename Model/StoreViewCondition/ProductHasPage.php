<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Model\StoreViewCondition;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface;

/**
 * Status is saved per website and visibility per store view (Magento\Catalog\Setup\CategorySetup), so the values
 * on the edited product, loaded for one scope, can't say where the product has a page.
 */
class ProductHasPage implements StoreViewConditionInterface
{
    /**
     * @param ProductResource $productResource
     * @param MetadataPool $metadataPool
     */
    public function __construct(
        private ProductResource $productResource,
        private MetadataPool $metadataPool
    ) {
    }

    /**
     * @inheritdoc
     */
    public function failures(ProductInterface $product, array $stores): array
    {
        $values = $this->loadValues($product, array_keys($stores));

        $failures = [];
        foreach (array_keys($stores) as $storeId) {
            $status = $this->valueIn($values, ProductInterface::STATUS, $storeId);
            $visibility = $this->valueIn($values, ProductInterface::VISIBILITY, $storeId);
            if ($status !== Status::STATUS_ENABLED) {
                $failures[$storeId] = __('Product disabled');
            } elseif ($visibility === Visibility::VISIBILITY_NOT_VISIBLE) {
                $failures[$storeId] = __('Product not visible');
            }
        }

        return $failures;
    }

    /**
     * @param ProductInterface $product
     * @param int[] $storeIds
     * @return array<string, array<int, int>> value by attribute code, then store id
     */
    private function loadValues(ProductInterface $product, array $storeIds): array
    {
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $linkId = $product instanceof DataObject && $product->getData($linkField)
            ? $product->getData($linkField)
            : $product->getId();

        $attributesByTable = [];
        foreach ([ProductInterface::STATUS, ProductInterface::VISIBILITY] as $attributeCode) {
            $attribute = $this->productResource->getAttribute($attributeCode);
            if (!$attribute) {
                throw new LocalizedException(__('Invalid attribute requested: %1', $attributeCode));
            }
            $attributesByTable[$attribute->getBackend()->getTable()][(int) $attribute->getId()] = $attributeCode;
        }

        $connection = $this->productResource->getConnection();
        $scopeIds = array_merge([Store::DEFAULT_STORE_ID], $storeIds);
        $values = [];
        foreach ($attributesByTable as $table => $codesById) {
            $select = $connection->select()
                ->from($table, ['attribute_id', 'store_id', 'value'])
                ->where("{$linkField} = ?", $linkId)
                ->where('attribute_id IN (?)', array_keys($codesById))
                ->where('store_id IN (?)', $scopeIds);
            foreach ($connection->fetchAll($select) as $row) {
                $values[$codesById[(int) $row['attribute_id']]][(int) $row['store_id']] = (int) $row['value'];
            }
        }

        return $values;
    }

    /**
     * @param array<string,array<int,int>> $values
     * @param string $attributeCode
     * @param int $storeId
     * @return int|null
     */
    private function valueIn(array $values, string $attributeCode, int $storeId): ?int
    {
        return $values[$attributeCode][$storeId] ?? $values[$attributeCode][Store::DEFAULT_STORE_ID] ?? null;
    }
}
