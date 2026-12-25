# Yukimart

Home-delivery platform for local partners in Bangladesh. Interface in Bangla, digits always English.

## Services

| Folder | What | State |
|---|---|---|
| `main/` | PHP 8.3 (Laravel, MVC), Tailwind, PostgreSQL 16. Owns every order, stock and money action. | Phase 1 done |
| `realtime/` | Node.js. Will only tell screens that something changed. Never touches money. | Phase 2 |
| `automation/` | Python, for later automation. | Not started |

PostgreSQL, not MySQL: partners are kept apart by Row Level Security, which MySQL does not have.

## Commands (run in `main/`)

```
composer install && npm install
npm run build                                          # or: npm run dev
php artisan migrate --database=owner                   # always with --database=owner
php artisan migrate:fresh --database=owner --seed      # wipe the dev database and load sample data
php artisan serve
php artisan test                                       # uses the separate database yukimart_test
vendor/bin/pint                                        # format PHP
```

First-time setup is in `README.md`.

## Folder structure (`main/`)

- `database/sql/001_schema.sql` tables; `002_security.sql` Row Level Security, triggers, grants. New changes go in new migrations.
- `app/Services` business actions (orders, prices, lots, logins, slots). Controllers only check input and call these.
- `app/Services/OrderTotals.php` the only place that works out an order's cost.
- `app/Support/Once.php` runs an action once per key, in one transaction. `DbUser.php` tells PostgreSQL who is asking.
- `lang/bn/ui.php` **every** word a user reads, including errors and script messages.
- `resources/views/components` building blocks; `resources/views/partner` pages; `resources/js` forms, order form, prices, map.
- `tests/Feature` runs against real PostgreSQL through the website's own database role.

## Rules that must hold

- **Access:** every business table has `partner_id` and Row Level Security. The site connects as `yukimart_app`, which owns nothing. A new table needs RLS, a policy and grants; a test fails without RLS.
- **Staff** never see cost prices, profit, settlements, supplier payments or settings, and cannot receive payment. They do see a customer's due.
- **Money** is integer paisa. People type whole taka. Never use floats. Quantities are whole numbers.
- **Never trust amounts from the browser.** Forms send `seen_total`; the server recalculates and refuses if it differs.
- Every money, stock and status action runs on the server in one transaction. Save, Deliver, Pay and Submit use `Once::run`.
- **Ledgers are append-only** (database triggers). Correct with a new entry. Confirmed settlements are locked.
- Customer ledger rows name the order they belong to, so what an order still owes is the sum of its rows.
- Orders keep the selling price from order time; collections keep the cost from collection time. Coupon terms are copied onto the order.
- The coupon is on goods only. Free delivery is judged after the discount. Percent discounts round down to whole taka.
- Area delivery cost: empty means "not set" (hidden from customers, warned about in Settings); 0 is a real cost.
- Customer slots close 15 minutes before they start. Phone orders may use a slot until it ends. Today and tomorrow only. Dispatching never closes a slot.
- Orders: new → confirmed → dispatched → out for delivery → delivered / partially delivered / cancelled. Office edits only in new and confirmed.
- An order's address is saved to the customer only when someone taps to save it.
- One selling price per product, one cost per supplier. Every price change is recorded by a trigger.
- Own-store stock is kept in lots, oldest first. A lot stores its exact total cost.
- Logins: 8-digit passwords shown once. 5 wrong tries per phone and 30 per IP in 15 minutes.
- Time zone Asia/Dhaka. Amounts grouped as ৳1,25,000.
- Colour never carries meaning alone: add a word and an icon. Light theme only.
- Build only what the owner's document describes. Work in phases and stop after each.
