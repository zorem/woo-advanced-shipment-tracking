---
name: ast-shipment-tracking
description: Manage shipment tracking on a WooCommerce store with Advanced Shipment Tracking. Use to look up the tracking on an order, find orders still waiting for tracking, report shipments by carrier or date, add or remove tracking numbers, find the right carrier name and review the tracking settings.
---

# Advanced Shipment Tracking

Advanced Shipment Tracking (AST) records the carrier, tracking number and shipped date on WooCommerce orders, adds the tracking to customer emails and My Account, and can move orders to Shipped (Completed), Partially Shipped or Updated Tracking. Use its tools for the work below. Tool names may carry a prefix, for example `ast-get-tracking`.

| Tool | Use it to | Changes anything |
|---|---|---|
| `get-tracking` | See the tracking on one order | No |
| `list-orders-missing-tracking` | List orders waiting for tracking | No |
| `list-shipments` | List and count shipments, by carrier or date range | No |
| `list-shipping-carriers` | Find the exact carrier name or slug | No |
| `get-settings` | See the tracking settings and their values | No |
| `add-tracking` | Add a tracking number to an order | Yes, can email the customer |
| `delete-tracking` | Remove one tracking number from an order | Yes, cannot be undone |

If a tool is not available, the connection may be read-only or may not include it. Say so and do not look for another way to make the change. If customer names come back as `[masked]`, the connection hides customer data. Say so, and do not try to work around it.

## Orders

- `order_id` takes the order number the store shows (for example `1234` or `#1234`). Custom order numbers work too.
- Dates are YYYY-MM-DD. Shipped dates are the day the parcel went out, not the order date.

## Look up tracking

1. Call `get-tracking` with the order number.
2. Each shipment has a carrier, tracking number, tracking link and shipped date. An empty `shipments` list means no tracking yet.
3. Give the customer-facing tracking link when someone asks where a parcel is.

## Find orders waiting for tracking

- `list-orders-missing-tracking` lists Processing orders with no tracking, newest first. Set `status` (for example `on-hold`) to look in another status.
- `count` covers only the page returned (20 orders by default). Use `per_page` (up to 100) and `page` to go through them all before you say how many orders are waiting.
- If the result has a `note`, only recent orders were checked. Say so.

## Report on shipments

- Use `list-shipments`. Set `carrier` to narrow to one carrier, and `shipped_after` / `shipped_before` for a period.
- `total_shipments`, `total_orders` and `carriers` count every match, not just the page returned. Use them to answer "how many".
- Always say which dates and carrier the numbers cover. If the result has a `note`, the totals cover recent orders only.

## Add tracking

1. Find the carrier with `list-shipping-carriers`. Use its `name` or `slug`. If nothing matches, ask the person: the carrier may be turned off or missing under **Shipping Carriers**.
2. Confirm the order, carrier and tracking number with the person.
3. Ask whether the order status should change. `mark_order_as` takes:
   - `none` (default): only adds the tracking.
   - `shipped`: moves the order to Completed (shown as Shipped when that is turned on). WooCommerce emails the customer.
   - `partial_shipped` / `updated_tracking`: only when that custom status is on (see `get-settings`, section `order_statuses`). Emails the customer.
4. Call `add-tracking`. A tracking number already on the order is refused.
5. Report the shipment and the order status that came back.

For several orders, show the full list first and get a yes. Add them one at a time, then list any that failed and why.

## Remove tracking

1. Call `get-tracking` to see the shipments.
2. Confirm which one with the person. Removing cannot be undone, and the order status does not change back.
3. Call `delete-tracking` with `tracking_id` or `tracking_number`. If the order has more than one shipment, one of them is required.

## When a tool returns an error

| Error | What to do |
|---|---|
| No order was found with that number | Check the order number with the person. |
| No shipping carrier with that name is set up | Use `list-shipping-carriers`, with `include_disabled` if needed. |
| That tracking number is already on this order | Nothing to add. Show the order's tracking. |
| That custom order status is turned off | Use `none` or `shipped`, or ask the person to turn the status on in the settings. |
| This order has more than one shipment | Ask which tracking number to remove. |

## What these tools cannot do

Send the person to **WooCommerce > Shipment Tracking** in the WordPress admin for these:

- Changing settings: **Settings** tab. `get-settings` only reads them.
- Adding, editing or turning carriers on and off: **Shipping Carriers** tab.
- Importing tracking from a CSV file: **CSV Import** tab.
- Live delivery status (in transit, delivered): that needs TrackShip.
