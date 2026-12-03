# Baseline screenshots (before CSS split)

The local site was attempted at
`http://localhost/Kursach/public/index.php` before the CSS migration, but the
browser returned `ERR_CONNECTION_REFUSED`. PHP is not installed in this
environment, so the baseline pages could not be rendered and no placeholder
images have been added.

When the app is available, capture one screenshot per page and viewport. Use
the filenames `page-360.png`, `page-768.png`, `page-1024.png`, and
`page-1440.png` in each page subfolder (`index/`, `catalog/`, etc.).

| Page | 360px | 768px | 1024px | 1440px |
|---|---|---|---|---|
| `index.php` | pending | pending | pending | pending |
| `catalog.php` | pending | pending | pending | pending |
| `product.php` | pending | pending | pending | pending |
| `cart.php` | pending | pending | pending | pending |
| `orders.php` | pending | pending | pending | pending |
| `login.php` | pending | pending | pending | pending |
| `register.php` | pending | pending | pending | pending |
| `documents.php` | pending | pending | pending | pending |
| `manage.php` | pending | pending | pending | pending |
| `scanner.php` | pending | pending | pending | pending |
| `dashboard.php` | pending | pending | pending | pending |
| `admin.php` | pending | pending | pending | pending |
| `barcodes.php` | pending | pending | pending | pending |
| `document_print.php` | pending | pending | pending | pending |

Use the same account/data state for the before and after runs. Worker/admin
pages need authenticated accounts; use a test document for the print page.
