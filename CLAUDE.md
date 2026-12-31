# Yukimart

Home-delivery platform for local partners in Bangladesh. Interface in Bangla, digits always English.

One shop for everyone: the main address (`/`) is the customer website and shows **every** product. The area a customer chooses decides the partner, and so the prices, times and delivery cost. Panels: `/admin`, `/partner`, `/delivery`, `/supplier`, each with its own login page. A partner has no link of their own. **Only the admin adds products** and assigns them to partners; a partner only sets selling and cost prices.

## Services

| Folder | What | State |
|---|---|---|
| `main/` | PHP 8.3 (Laravel, MVC), Tailwind, PostgreSQL 16. Owns every order, stock and money action. | All 4 phases done |
| `realtime/` | Node.js, no packages. Tells open screens that something changed (server-sent events). No database, no names, no amounts. | Done |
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
php artisan yukimart:admin 01XXXXXXXXX "Name"          # the first admin, or a new password for one
```

Realtime: `cd realtime && npm start`, `npm test`. The website works without it (pages check once a minute).

Live: a push to the branch `live` runs `.github/workflows/live.yml` (tests, then `deploy/receive.sh` on the CloudPanel server). `deploy/server-setup.sh` prepares the server, `deploy/nginx.tpl` is its site template. Never push to `live` unless the owner asks. Every route needs its own name, because the live server caches the routes.

First-time setup is in `README.md`.

## Folder structure (`main/`)

- `database/sql/001_schema.sql` tables; `002_security.sql` Row Level Security, triggers, grants. New changes go in new migrations.
- `app/Services` business actions (orders, prices, lots, logins, slots). Controllers only check input and call these.
- `app/Services/OrderTotals.php` the only place that works out an order's cost.
- `app/Support/Once.php` runs an action once per key, in one transaction. `DbUser.php` tells PostgreSQL who is asking.
- `app/Services/TripService.php` dispatch, collection, outside purchase; `DeliveryService.php` the door, payments, returns; `SettlementService.php`; `LedgerService.php` money received and paid by the partner; `Stock.php` the only place that moves goods and supplier payables.
- `app/Services/TripGoods.php` units per product on a trip; `TripTotals.php` the settlement numbers. Both are worked out from the rows, never stored until a settlement is submitted.
- `database/sql/006_one_shop.sql` the product list, assigning, requests, and every function the website reads through.
- `app/Services/CatalogueService.php` the admin's products and who sells what. `ProductService.php` a partner's prices.
- `app/Services/ShopService.php` the customer website: coupon, placing an order, check order. `Http/Middleware/Shop.php` makes the request a visitor.
- `app/Services/SupplierAccount.php` what a supplier sees. `AdminService.php` partners, areas, and orders from places without a partner (`requests`); new partner logins are in `LoginService.php`.
- `app/Http/Controllers/AppController.php` install manifests (one for the shop, one per panel) and the offline page; `public/sw.js` the service worker.
- Brand: `components/logo.blade.php` is the only copy of the logo; icons and the link-share picture are in `public/images/app` (from the owner's logo kit), `public/favicon.ico` beside them.
- `app/Support/Limit.php` counts tries (logins, order lookups, web orders).
- `app/Services/Live.php` tells `realtime/` after a commit.
- `lang/bn/ui.php` **every** word a user reads, including errors and script messages.
- `resources/views/components` building blocks; `resources/views/partner` and `resources/views/trip` (delivery man) and `resources/views/shop` (customer), `supplier` and `admin` pages; `resources/js` forms, order form, prices, maps, the delivery man's pages, live reload. `shop.js` is the customer website's own small script; `totals.js` is the on-screen copy of `OrderTotals.php`; `areas.js` draws areas; `geometry.js` is the on-screen copy of `app/Support/Shape.php` (size, crossing, overlap); `assign.js` ticks products; `smooth.js` the loading bar and forms above the keyboard; `refresh.js` brings the open page up to date without opening it again, `live.js` shows the button that says something changed.
- `tests/Feature` runs against real PostgreSQL through the website's own database role.

## Rules that must hold

- **Access:** every business table has `partner_id` and Row Level Security. The site connects as `yukimart_app`, which owns nothing. A new table needs RLS, a policy and grants; a test fails without RLS.
- The partner panel adds only delivery men. Existing office staff logins (role `staff`) keep working.
- **Staff** never see cost prices, profit, settlements, supplier payments or settings, and cannot receive payment. They do see a customer's due.
- **Money** is integer paisa. People type whole taka. Never use floats. Quantities are whole numbers.
- **Never trust amounts from the browser.** Forms send `seen_total`; the server recalculates and refuses if it differs.
- Every money, stock and status action runs on the server in one transaction. Save, Deliver, Pay and Submit use `Once::run`.
- **Products:** `catalogue` is the admin's list (name, size, photo, category). A row in `products` is "this partner sells this": same id everywhere in orders, stock and ledgers, `assigned`, and the partner's own `selling_price` (empty = not set yet). Triggers copy name, unit and photo, and work out `active` = assigned, switched on and priced. The website may only update `selling_price` there. Taking a product away keeps its prices and history.
- **Visitors** have no login. `DbUser::visitor()` lets the database show the product list; areas, prices, slots, customers, orders and coupons are reached only through the `app.shop_*` functions in `006_one_shop.sql`. The page never shows a partner's name or id.
- The bag and web orders use `catalogue` ids; phone orders use `products` ids. Before an area is chosen the lowest price is shown ("৳70 থেকে"). A product the area's partner does not have cannot be ordered there.
- The shop asks for the area first (popup: phone location, or the list). Without an area nothing goes into the bag. On the first visit it asks for the location at once. The phone compares it with `app.shop_boundaries()` itself and takes the area it is inside, else the nearest within 5 km; that location is never sent or saved. Checkout's "আমি এখন এই ঠিকানায় আছি" is separate.
- "অন্য এলাকা" (area_id 0): the order goes to `requests`, seen only by the admin, who gives it to a partner. It becomes a New order at that partner's prices with the same number.
- Order numbers are one sequence for the whole platform.
- Check order (`app.order_card`) gives number, date, slot, items, total and status. Never add a name, address, phone, location or due to it. The placed page shows the typed address only to the browser that placed the order.
- A web order never changes a saved customer and never reveals that the number is known. A web order without a location takes the saved pin only when the address is the same.
- Guests have no user, so a web order keeps its key in `orders.web_key` instead of `Once`. A changed form with a used key shows the first order.
- Check order limits: 10 new lookups an hour per phone, 60 per IP. The same number in the same browser is not counted again.
- Web orders: 5 an hour per phone number. Retries, refused orders and phone orders are not counted.
- **Suppliers** only read: their own ledger rows and cost prices. Product names come from `app.supplier_goods()`, because `products` holds the selling price. They also read the note of a payment.
- **The admin** reaches only products, who sells what, partners, partner logins, areas and `requests`, never a partner's business data or cost prices. An area with customers or orders cannot move to another partner. A moved area loses its delivery cost.
- Two areas never share ground and a boundary never crosses itself: `AdminService::checkShape` refuses it when a boundary changes. Corners near a neighbour snap to its line. A closed area (`areas.active`) is off the website only; phone orders go on. Only an area nobody has used can be deleted.
- Maps are Leaflet with Google's map tiles (`resources/js/leaflet.js`, `MAP_TILE_URL`, default Google roadmap). No OpenStreetMap, no place search.
- The area tool (taken from the old Yukimart): pick a tool (corner by corner, rectangle, circle), draw, then name it in a box. A tap on a saved area offers change or delete. A tap on the map does nothing until a tool is picked.
- Each area has its own center (`areas.center_lat/lng`), where its delivery man collects the goods. Only the admin sets it, first when drawing a new area. The area page shows the straight-line distance from it to the farthest corner.
- A partner has an office pin (`partners.office_lat/lng`), asked for when the admin adds them. Only the admin sets it.
- Log out is only on each panel's settings page (`components/account.blade.php`); every panel has a সেটিংস entry.
- On a phone the shop's bag opens as a sheet over the products (`shop/_bag.blade.php`, also used by `/bag`). Lines are rewritten in place; coming back with the back button re-reads the bag without reloading (checkout still reloads).
- A product ticked "per order" (`catalogue.per_order`, copied to `products`) is weighed out in one packet for each order. `Packets.php` numbers them by order number; the delivery man sees the list when collecting and the packet number at the door. Money and stock rules do not change.
- The shop keeps the last customer's name, phone, address and pin on that phone (`localStorage`, key `me`), never by IP and never on the server for this. Checkout shows them in one card with change and forget. The half-typed checkout itself stays per tab. Checkout does not ask the area again: it is told in one line (or in that card) and the list opens only on change.
- Install: the button and the card show only when the browser offers a one-tap install (`pwa.js`); no written instructions.
- The service worker keeps only scripts, fonts and pictures. Never let it keep a page: pages hold names and amounts.
- A trip takes one or more areas of one day and slot (`area_ids`). `trips.area_id` is only the first; show `trips.area_names`, and an order's own area for each stop.
- Links are fetched when a finger touches them (speculation rules in `base.blade.php`), so a GET must never change anything. `DropPrefetched` throws fetched pages away after every save.
- After a save on the same page, and on a tap of the new-data button, `refresh.js` changes only what differs. A page whose script keeps its own numbers is listed there (`OWN_STATE`) and is opened afresh. A live change never moves the page by itself.
- Choosing areas on the dispatch page brings the page up to date where it is: `refresh.js` leaves the area map's element alone and `trip-map.js` draws it again.
- Lock order: trip, then order, then customer. Every trip action starts with `TripService::lock($id, [stages])`.
- A key that comes again with other input is refused, never answered with the first result.
- Trip stages: collecting → delivering → submitted → closed. A declined or withdrawn settlement goes back to delivering.
- A delivery man reaches only his own open trips, and cost prices only while collecting. A trigger limits which columns he may change.
- Total payable = opening cash + collection − expenses. Ordered + lost coupon discount = delivered + returned + still out.
- Goods handed back leave at the cost they came at, newest first. Own-store goods go back into the lots they came from.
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

## Agreed while planning (all built)

- Phase 2: at the door, money pays the current order first; only the extra clears old dues, oldest first. Receive payment also clears oldest first.
- Phase 2: if an order shrinks after an outside purchase, hand back supplier units first. Only leftover outside units go to the own store or "kept by partner". The expense stays as paid, and the exact total is kept in paisa.
- Phase 2: record who entered the opening cash (partner or staff) and show it on the settlement review. Only the partner adds cash later.
- Phase 2: a lost coupon is its own settlement line, "কুপনের ছাড় বাদ". A delivery man may have two open trips, settled separately. He can correct payments, returns, expenses and cash until the settlement is confirmed.
- Phase 3: C6 shows the status steps without times or the delivery man's name.
- Phase 3: the check order limit counts new lookups only (about 10 an hour per phone, 60 per IP), not a refresh of the same number on the same device.
- Phase 3: a phone number typed at checkout never reveals a saved name, address or due.
- Phase 4: the admin creates partners and draws areas. The supplier panel is read-only.
- Every phase ends with the tests, a list of the undrawn screens built, and their screenshots at phone and desktop width. Undrawn screens use only the fields the document names.
