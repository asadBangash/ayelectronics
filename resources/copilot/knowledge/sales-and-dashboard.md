# Dashboard and sales metrics

## Dashboard location
Open **Dashboard** from the sidebar after login (route `/dashboard`).

## How sales totals are calculated
Dashboard sales for the selected period use **Sale** records where `deleted_at` is null and `sale_type` is not opening balance. Totals use `grand_total`, shipping, and `exchange_rate` similar to the dashboard controller.

## Why total sales might show zero
- **Date range**: dashboard defaults to current month; no sales in that range shows zero.
- **Warehouse filter**: if a warehouse filter is applied, only sales for that warehouse count.
- **Staff access**: some roles only see **their own** sales when general setting **staff_access** is `own`.
- **No sales created**: use **POS** or **Sale → Add Sale** to record sales.

## Purchases on dashboard
Purchases use **Purchase** records in the same date window. Zero purchases means no purchase documents were saved in that period (stock-in is separate from sales).

## Reports
Additional breakdowns live under **Reports** in the sidebar (permission required per report type).