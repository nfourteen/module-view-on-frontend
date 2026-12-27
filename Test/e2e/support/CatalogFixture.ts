import type { MagentoRest } from './MagentoRest';
import { uniqueSku } from './names';

export interface Product {
    sku: string;
    name: string;
}

/**
 * Creates the products one test opens over REST, and removes them again when the test ends.
 *
 * Products are made through Magento's REST API because creating them is not what is under test. Each
 * gets a SKU of its own, so a test never meets another test's product or one a killed run left.
 */
export class CatalogFixture {
    private readonly created: string[] = [];

    constructor(private readonly rest: MagentoRest) {}

    /**
     * A simple product, visible, in stock, in the given websites, enabled unless told otherwise.
     */
    async createVisibleProduct(label: string, name: string, websiteIds: number[], enabled = true): Promise<Product> {
        const sku = uniqueSku(label);
        // Recorded first, so a save that fails after Magento kept the product is still removed.
        this.created.push(sku);
        await this.rest.post('products', {
            product: {
                sku,
                name,
                attribute_set_id: 4,
                type_id: 'simple',
                price: 10,
                weight: 1,
                status: enabled ? 1 : 2,
                visibility: 4,
                extension_attributes: {
                    website_ids: websiteIds,
                    stock_item: { qty: 100, is_in_stock: true },
                },
                custom_attributes: [{ attribute_code: 'url_key', value: sku }],
            },
        });

        return { sku, name };
    }

    /**
     * Gives the product another name in one store view, so a page shows which store view served it.
     */
    async renameInStoreView(sku: string, storeCode: string, name: string): Promise<void> {
        await this.rest.putInStoreView(storeCode, `products/${encodeURIComponent(sku)}`, { product: { sku, name } });
    }

    async hideInStoreView(sku: string, storeCode: string): Promise<void> {
        await this.rest.putInStoreView(storeCode, `products/${encodeURIComponent(sku)}`, {
            product: { sku, visibility: 1 },
        });
    }

    /**
     * Removes every product this fixture created. Each removal is tried even when one fails, and the
     * first failure is thrown after.
     */
    async removeAll(): Promise<void> {
        const failures: unknown[] = [];
        for (const sku of this.created.splice(0).reverse()) {
            await this.remove(sku).catch((error: unknown) => failures.push(error));
        }
        if (failures.length > 0) {
            throw failures[0];
        }
    }

    /**
     * Deletes the product and its stock. Magento only queues the removal of a deleted product's
     * source items, and no consumer runs on the dev install, so they are removed first. An install
     * without MSI has no source items and no route for them.
     */
    private async remove(sku: string): Promise<void> {
        if ((await this.rest.get(`products/${encodeURIComponent(sku)}`)) === null) {
            return;
        }
        await this.rest.postIfRouteExists('inventory/source-items-delete', {
            sourceItems: [{ sku, source_code: 'default', quantity: 0, status: 0 }],
        });
        await this.rest.delete(`products/${encodeURIComponent(sku)}`);
    }
}
