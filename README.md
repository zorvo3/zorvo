# Zorvopay Payment Gateway for WHMCS

Official **Zorvopay** payment gateway module for **WHMCS**, integrating `/api/checkout` and `/api/verify-payment` with server-side verification, automatic callback/webhook processing, and native WHMCS gateway logging.

## Requirements

- **WHMCS:** 8.0 or higher
- **PHP:** 7.4 or higher (`curl` & `json` extensions enabled)
- **SSL:** Valid HTTPS certificate on your WHMCS installation

## Installation

1. Upload the `modules` directory from this package into your WHMCS root directory (so files reside at):
   - `modules/gateways/zorvopay.php`
   - `modules/gateways/zorvopay/ZorvopayClient.php`
   - `modules/gateways/zorvopay/whmcs.json`
   - `modules/gateways/zorvopay/logo.png`
   - `modules/gateways/callback/zorvopay.php`
2. Log in to your **WHMCS Admin Area**.
3. Go to **Configuration > System Settings > Payment Gateways** (or **Setup > Payments > Payment Gateways**).
4. Click **All Payment Gateways** and select **Zorvopay**.
5. Configure the gateway settings:
   - **Base URL:** Your Zorvopay gateway Base URL (configured in WHMCS Admin)
   - **Checkout URL:** Full Checkout API URL (leave blank to auto-use `Base URL + /api/checkout`)
   - **API Key:** Your Zorvopay Merchant API Key (`X-API-KEY`)
6. Click **Save Changes**.

## Webhook / Callback URL

If your Zorvopay dashboard requires a static Webhook URL, set it to:
```
https://your-whmcs-domain.com/modules/gateways/callback/zorvopay.php
```

## Security & WHMCS Standards

- No hardcoded gateway URLs—all endpoints are driven by WHMCS Admin settings (`Base URL` & `Checkout URL`).
- Blocks direct file access (`if (!defined('WHMCS'))`).
- Escapes all rendered HTML outputs (`htmlspecialchars` with `ENT_QUOTES`).
- Redacts API keys in WHMCS Module Log (`logModuleCall`).
- Verifies all payments server-side against `/api/verify-payment` before crediting any invoice.
- Validates invoice existence (`checkCbInvoiceID`) and transaction uniqueness (`checkCbTransID`).
- Supports full SSL verification (`CURLOPT_SSL_VERIFYPEER` & `CURLOPT_SSL_VERIFYHOST`).

## Support & Documentation

- **Website:** https://securesoftpay.shop
- **Developer Docs:** https://securesoftpay.shop/developers.php
- **Support Portal:** https://securesoftpay.shop/contact.php
- **Support Email:** support@securesoftpay.shop
- **Terms & Conditions:** https://securesoftpay.shop/terms.php

## License

GPL-2.0-or-later
