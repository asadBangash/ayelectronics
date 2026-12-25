# Products and stock quantity

## What the Quantity column means
The **All Products** list shows stock in **warehouses**, not a field you type on the list. Values come from the `product_warehouse` table (per warehouse) and the product `qty` field is updated when stock movements are recorded.

## Adding quantity when creating a product
1. Go to **Products → Create product** (or **+ Create product**).
2. Fill name, code, cost, price, category, brand, unit, etc.
3. Scroll to **Initial Stock** and **check the box**.
4. Enter quantity in the **qty** column for each warehouse row.
5. Save the product.

**Requirements**
- At least one **active warehouse** must exist.
- **Initial Stock does not work** if **This product has variant** or **batch / expiry** is enabled.

## Adding quantity for existing products (showing 0.00)
- **Purchase → Add Purchase**: normal stock-in from a supplier.
- **Products → Add Adjustment** (if your role has adjustment permission): quick correction.
- **Products → Stock Count**: bulk physical count workflow.

## Product import
**Import products** (CSV) creates catalog lines with **qty = 0**. After import, add stock via **Purchase** or **Initial Stock** only applies at create time, not import.

## Variant and batch products
Use **Purchase** (and batch/variant lines as required). Do not rely on Initial Stock on the create form.

## Troubleshooting zero quantity
Common causes verified by the system:
- Initial Stock was not used at create time.
- CSV import without a follow-up purchase.
- No purchase or adjustment posted yet.
- Warehouse filter on the product list hiding stock in another warehouse.