# Changelog

## 5.1.0 - 2026-10-07

- Corrected the Marx logo asset reference and checkout presentation for classic and Blocks checkout.
- Removed the unsupported refund capability declaration.
- Limited Marx gateway diagnostics and callback logging to the enabled Debug Log setting.
- Added explicit compatibility declaration for WooCommerce High-Performance Order Storage (HPOS).

## 5.0.0 - 2026-10-05

- Add WooCommerce Checkout Blocks support while preserving the classic checkout integration.
- Expose the existing card, AMEX, and Pay by Bank options in the Checkout Blocks payment component.
- Normalize supported Sri Lankan mobile formats to `+94xxxxxxxxx` before creating a Marx order.
- Send the normalized `customerMobile` value for card and bank-account payment methods when valid.
- Omit `customerMobile` for empty or unsupported phone values

## 4.0.1 - 2026-10-04

- Removed `customerMobile` from the Marx IPG order-creation payload.
- Customer phone data remains available to WooCommerce locally.

## 4.0.0 - 2026-10-04

- Initial Marx IPG payment gateway release for WooCommerce.
