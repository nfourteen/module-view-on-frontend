# Changelog

All notable changes to this module are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this module
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- A "View On Frontend" button on the admin product edit page that opens the product's storefront
  page in a new tab, in the store view the admin picks.
- Store views where the product has no page are greyed out, with the reason: store view disabled,
  product disabled or product not visible.
- `ProductPreviewUrlInterface` for storefronts Magento's own URLs don't describe, such as a headless
  frontend, and `StoreViewConditionInterface` for your own reasons a store view has no page.
