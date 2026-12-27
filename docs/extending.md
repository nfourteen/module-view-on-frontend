# Extending

## Preview URLs

Replace `Nfourteen\ViewOnFrontend\Api\ProductPreviewUrlInterface` with a `di.xml`
preference when Magento's own URLs don't describe the storefront, such as a headless frontend. A
store view your implementation returns no URL for gets the product route,
`catalog/product/view/id/<id>`.

## Conditions

Each reason comes from a `Nfourteen\ViewOnFrontend\Api\StoreViewConditionInterface`.
`failures()` gets every candidate store view at once and returns the failing ones with their reason,
so answer with a fixed number of queries. The first condition a store view fails gives its reason;
an empty reason shows "Product page unavailable". Add your own in `di.xml`:

```xml
<type name="Nfourteen\ViewOnFrontend\Model\PreviewableStoreViews">
    <arguments>
        <argument name="conditions" xsi:type="array">
            <item name="shared_catalog" xsi:type="object">Vendor\Module\Model\StoreViewCondition\SharedCatalog</item>
        </argument>
    </arguments>
</type>
```

## Markup and styles

An admin theme can override `Nfourteen_ViewOnFrontend::control/button/split.phtml`
and `view/adminhtml/web/css/source/_module.less`. Another module can replace or remove the button by
its name, `viewOnFrontend`, in its own `product_form.xml`.

The template opens the list with the `dropdown` widget, through `data-mage-init` and
`data-toggle="dropdown"` on both halves of the button. Core's split button template uses the
`Magento_Ui/js/grid/controls/button/split` init instead, which this template doesn't load. An
override must keep both attributes, or the list only opens on hover, through the CSS.
