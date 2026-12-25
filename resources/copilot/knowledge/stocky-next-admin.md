# Stocky Next admin (/next)

## Where you are
The Vue admin lives under **/next/** (e.g. `/next/dashboard`, `/next/products`). The sidebar mirrors **resources/src/config/menu.js**.

## Products and quantity (qte)
Stock is stored in **product_warehouse.qte** per warehouse.

### Add stock
- **Products → Add Product** (`/next/products` create flow) when creating a new item.
- **Products → Opening Stock** import (`opening_stock_import` permission).
- **Purchases → Add Purchase** to receive supplier stock.
- **Inventory → Stock adjustment** if your role allows it.

### Why quantity shows zero
- No opening stock import and no purchase received.
- Warehouse filter on the list hides stock in another warehouse.
- Product is inactive or deleted.

## Sales dashboard zero
Dashboard cards use **sale date** and **warehouse** filters. Check the date range in the header and that sales exist in **Sales → List Sales**.

## Permissions
Menu items require permissions such as `products_view`, `Sales_view`, `Purchases_add`. If something is missing, ask a super admin to adjust roles in **Settings → Permissions**.