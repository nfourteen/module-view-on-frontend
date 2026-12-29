# View on Frontend

>[!WARNING]
>**Beta.** Not for production use yet. This module will move to the Mage-OS Lab and this repository will become either a public archive or be removed in the future.

`nfourteen/module-view-on-frontend` (`Nfourteen_ViewOnFrontend`), a module for Magento Open Source and Mage-OS.

Adds a "View On Frontend" button to the admin product edit page. It opens the product's storefront page in a new
tab, in the store view the admin picks, so an admin can check a product as shoppers see it without looking up its
URL.

## Compatibility

Magento Open Source 2.4.8 or 2.4.9, or a Mage-OS release built on either (`magento/framework` ^103.0.8), on
PHP 8.3, 8.4 or 8.5. CI runs the check-extension workflow on every supported release from 2.4.8 up: today Magento
Open Source 2.4.8-p5 on PHP 8.4, Magento Open Source 2.4.9 and Mage-OS 4.2.0 on PHP 8.5, and Mage-OS Minimal
4.2.0. PHP 8.3 is not run in CI. Developed on Magento Open Source 2.4.9.

| Target | Status |
|---|---|
| Admin | The button is on the product edit page only. |
| Luma, Hyvä and other storefront themes | Not affected. The module adds nothing to the storefront. |
| Headless storefronts | Supported through an extension point, see [Extending](docs/extending.md). |

## Installation

```bash
composer require nfourteen/module-view-on-frontend
bin/magento module:enable Nfourteen_ViewOnFrontend
bin/magento setup:upgrade
```

## Admin Configuration

The module has no settings of its own. Its links follow the store's URL settings, such as Add Store Code to Urls,
Use Secure URLs on Storefront and the product URL suffix. [Storefront URLs](docs/storefront-urls.md) lists each
setting and its effect on the links.

## Getting started

1. Open Catalog > Products and edit a saved product.
2. Hover over or click "View On Frontend" at the top of the page. A list of the product's store views opens,
   grouped under their website in the order Stores > All Stores lists them: by sort order, then by name.
3. Click a store view. Its product page opens in a new tab.

## Where it shows up

Only on the admin product edit page, at the top. The module adds no grid column, email, storefront
output or API endpoint.

A store view where the product has no page shows a greyed name, with the reason as a label below it:

| Reason shown | Cause |
|---|---|
| Store view disabled | The store view is switched off |
| Product disabled | The product is disabled in that store view's website |
| Product not visible | Its visibility there is "Not Visible Individually" |

Stock plays no part: an out-of-stock product's page still loads. A product not saved yet lists "Save the product
first", and one in no website lists "No store view shows this product".

Each link is the URL shoppers use in that store view. As in Magento's own product links, it carries `___store`
unless store codes are in URLs or the install has one store view.

## Troubleshooting

- **A link opens the wrong store view, in the wrong language, or a 404 page.** The web server's run code
  (`MAGE_RUN_TYPE` and `MAGE_RUN_CODE`) limits which store views a URL can pick. A store view outside that set
  falls back to the default one. [Storefront URLs](docs/storefront-urls.md#how-the-storefront-picks-a-store-view)
  shows which setups need `___store` and which the domain decides.
- **A store view is greyed out.** It is disabled, or the product is disabled or not visible individually in that
  store view's website. The label below the name says which.
- **The list says "No store view shows this product".** The product is in no website. Assign it to one under
  Product in Websites and save.

## More

- [Storefront URLs](docs/storefront-urls.md): how links pick the store view, the store settings they follow, and
  the URL builder pitfalls in the admin.
- [Extending](docs/extending.md): preview URLs for headless storefronts, your own store view conditions, and the
  button's markup and styles.
- [Changelog](CHANGELOG.md)
- [Security policy](SECURITY.md)
- [License](LICENSE): Open Software License 3.0.
