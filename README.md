# Custom Product Validation

**Version:** 1.0.5

WordPress plugin for **WooCommerce** product verification: customers check authenticity with unique validation IDs. Frontend forms use **Elementor** widgets; verification runs over **AJAX** with a success popup (print-friendly).

## Requirements

- WordPress 5.0+
- WooCommerce 3.0+
- Elementor (to place verification widgets on pages)
- PHP 7.2+

## Installation

1. Install and activate **WooCommerce** and **Elementor**.
2. Upload the plugin folder to `/wp-content/plugins/` (or install via **Plugins → Add New**).
3. Activate **Custom Product Validation**.
4. Use **Product Validations** in the admin menu, or **Products → Edit → Product Data → General** to set validation data.
5. In Elementor, add **Product Validation** or **ICON COA Verification** to your page.

## Adding validation IDs

- **Option A:** Products → edit product → **Product Data → General** — set validation ID (and optional Autograph, Date, Event).
- **Option B:** **Product Validations → Add/Edit Validation ID** — pick a product and enter the same fields.

Entries sync to the **Product Validations** list automatically.

## Elementor widgets

| Widget | Description |
|--------|-------------|
| **Product Validation** | Compact form: label, prefixed input, button |
| **ICON COA Verification** | Card layout with imagery and verify button |

Widget settings include **Input Prefix** (default `ICON - `), redirect URLs, and optional popup imagery.

## Features (summary)

- Custom post type `product_validation` for validation records
- WooCommerce product meta + sync to validation posts
- AJAX validation (`validate_product_id`)
- Shared verified popup (`#cpv-shared-popup`) with print styles
- Optional success / error / “verify another” redirects
- Admin: Manage Fields, Settings (colors, etc.)
- Order details, thank-you, and emails can show validation ID

## Main files

```
custom product verification/
├── custom-product-validation.php   # Bootstrap, CPT, AJAX, popup HTML, admin
├── add-validation.php              # Add/Edit Validation admin screen
├── elementor/
│   ├── widget-product-validation.php
│   └── widget-icon-coa-verification.php
├── assets/
│   ├── css/frontend.css            # Forms, popup, mobile, print
│   └── css/js/frontend.js          # AJAX, popup, loading UI
└── readme.txt                      # WordPress.org-style readme
```

## Security

- AJAX uses WordPress nonces
- Input is sanitized on save and in AJAX handlers

## License

GPL v2 or later

## Changelog

### 1.0.5
- Maintenance and UI updates (popup, mobile layout, print/PDF, styling)
- Documentation aligned with plugin header version

### 1.0.0
- Initial release (custom post type, WooCommerce fields, Elementor widgets, AJAX popup, orders/emails)

See `readme.txt` for WordPress.org-style **Stable tag** and full notes.
