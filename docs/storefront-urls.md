# Storefront URLs

How the module builds a link that opens the product in the right store view, and the Magento
behaviour that shapes it.

## Building the links in the admin

`Nfourteen\ViewOnFrontend\Model\ProductPreviewUrl` looks up the product's URL rewrites for all its store views in one query and builds each link from that store view's rewrite. A store view without a rewrite gets `catalog/product/view/id/<id>` instead. Category paths and redirects are not used. If an admin added extra URLs for the product under Marketing > URL Rewrites, the one Magento generated wins, because that is the URL the storefront links to.

In the admin, `UrlInterface` means backend URLs. `etc/di.xml` gives `Nfourteen\ViewOnFrontend\Model\StorefrontUrls` a URL factory for the frontend class `Magento\Framework\Url` instead, the same approach core CMS uses for its "View" links by injecting `Magento\Framework\Url` as `frontendUrlBuilder`.

There are a few things to keep if you change this:

- Each store view gets its own URL builder. A builder keeps the scope, URL type and route parameters of its last URL on its `RouteParamsResolver`, and every builder shares one `QueryParamsResolver`. Pass `_query`, even empty, so query parameters that other code left on the shared resolver don't end up in the link. Its URL cache is not the reason, since the cache key includes the store id.
- Scope the builder with `setScope()` and a store object. Passing the store as an id in the `_scope` URL option makes Magento add `___store` for the current store, not the target one.
- Use `getUrl()`, not `getRouteUrl()`. `getRouteUrl()` doesn't add query parameters, so it drops `___store`, and it leaves URL options such as `_nosid` in the path.
- Pass `_secure` from the store view's "Use Secure URLs on Storefront" setting. Otherwise the builder follows the admin request. An admin on https then gets the secure base URL of a store view whose storefront runs on http, and that URL can belong to another domain or store view.

## How the storefront picks a store view

On every storefront request, `Magento\Store\Model\StoreResolver::getCurrentStoreId()` takes the first of these that is set:

1. The store code at the start of the path, only when "Add Store Code to Urls" is configured and the code belongs to an active store view.
2. The `___store` query parameter.
3. The `store` cookie. Only the language switcher sets it, so `___store` alone applies to that one request.
4. The default store view of the run scope.

The run scope comes from `MAGE_RUN_TYPE` and `MAGE_RUN_CODE`, which the web server sets per domain (an nginx `map`, Apache `SetEnvIf`, or a PHP file such as `app/etc/stores.php`). It sets the default store view and which store views steps 1 to 3 may pick. A store view outside that set falls back to the default.

| Run type | Default store view | Store views a code, parameter or cookie can pick |
|---|---|---|
| Not set | The default website's default | All active store views |
| `website` | That website's default | That website's |
| `group` (a store in the admin) | That store's default | That store's |
| `store` | That store view | All active store views, in any website |

Magento then looks up the rest of the path as a URL rewrite in that store view. URL keys and suffixes can differ per store view, so if Magento picks the wrong store view, the link opens the product in the wrong language or returns a 404.

That gives these setups:

| Setup | What picks the store view | Link needs `___store` |
|---|---|---|
| A domain per store view (`store` run type) | The domain | No |
| "Add Store Code to Urls" on | The store code in the path | No |
| A domain per website with one store view | The domain | No |
| A domain per website with several store views | The language switcher's cookie, or the website's default | Yes |
| One domain and no run code for several websites | The cookie, or the default website's default | Yes |
| One store view in the whole install | There is only one store view | No, and Magento never adds it |

The module can't see the web server's run codes. Base URLs don't tell either, because the storefront ignores the scheme and `index.php/`, so two store views on one host can have different base URLs and still need `___store`. So, as Magento's own product URLs do, a link for a store view other than the current one, which in the admin is every store view, asks for `___store`. Magento's URL builder then leaves it out when store codes are in URLs or the install has one store view, whether or not Single-Store Mode is on. In the other "No" rows the parameter names the store view the domain already picks.

## Store configuration

These settings change the URLs Magento generates. An integration test for each one checks that every link still opens the product page in its own store view:

| Setting | Effect on the links |
|---|---|
| Web > Url Options > Add Store Code to Urls | The store code is in the path, so no `___store` |
| Web > Search Engine Optimization > Use Web Server Rewrites = No | Links go through `index.php/` |
| Web > Base URLs (Secure) > Use Secure URLs on Storefront | Each link uses http or https as that store view's storefront does, not as the admin does |
| Catalog > Search Engine Optimization > Product URL Suffix | Each store view's own suffix, including none |
| Catalog > Search Engine Optimization > Use Categories Path for Product URLs, Generate "category/product" URL Rewrites | Links stay on the product's own URL, its canonical page |
| Catalog > Search Engine Optimization > Create Permanent Redirect for URLs if URL Key Changed | Links use the new URL, not the redirect |
| Catalog > Search Engine Optimization > Product URL Rewrite Scope | A URL key saved in one store view shows in every store view it applies to |

Links are checked the way the storefront resolves them. The base URL must be the store view's own, and `___store` must name the store view unless store codes are in URLs. The rest of the path must be a URL rewrite to the product page in that store view, or the product route.
