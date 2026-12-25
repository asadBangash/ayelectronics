# Admin navigation and modules

## Core modules (sidebar)
- **Dashboard**: KPIs, charts, recent activity.
- **Products**: product list, create product, barcodes, adjustments, stock count.
- **Purchase**: supplier purchases (stock in).
- **Sale / POS**: sales and point of sale.
- **Transfer**: move stock between warehouses.
- **People**: customers, suppliers, users, billers.
- **Reports**: sales, purchase, warehouse, payment reports.
- **Settings**: general settings, warehouses, currencies, taxes, roles.

## Roles
Users have a **role_id** and Spatie-style permissions per module (e.g. `products-index`, `purchases-add`). If a menu item is missing, the role may not have that permission.

## Product list actions
From **All Products**, actions typically include view, edit, duplicate, delete. Use **Create product** or **Import products** at the top of the list.

## Getting help from Copilot
Ask what page you are on (URL or menu name). Copilot can use your current page context and read-only tools to check stock or sales for your account.