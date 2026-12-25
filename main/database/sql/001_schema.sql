-- Yukimart schema. Money is integer paisa (bigint). Quantity is a whole number.
-- Tenant safety: child rows point to parents with (partner_id, id), so a row can
-- never be linked to another partner's record even if application code is wrong.

-- "migrate:fresh" leaves these behind.
DROP SCHEMA IF EXISTS app CASCADE;
DROP TYPE IF EXISTS user_role, order_status, point_kind;
CREATE SCHEMA app;

CREATE TYPE user_role    AS ENUM ('admin', 'partner', 'staff', 'delivery_man', 'supplier');
CREATE TYPE order_status AS ENUM ('new', 'confirmed', 'dispatched', 'out_for_delivery', 'delivered', 'partially_delivered', 'cancelled');
CREATE TYPE point_kind   AS ENUM ('supplier', 'own_store');

------------------------------------------------------------------ people

CREATE TABLE partners (
    id                bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name              text   NOT NULL,
    owner_name        text   NOT NULL,
    phone             text   NOT NULL,
    slug              text   NOT NULL UNIQUE CHECK (slug ~ '^[a-z0-9]([a-z0-9-]{1,38}[a-z0-9])$'),
    free_delivery_min bigint CHECK (free_delivery_min > 0),
    last_order_number integer NOT NULL DEFAULT 1000,
    active            boolean NOT NULL DEFAULT true,
    created_at        timestamptz NOT NULL DEFAULT now(),
    updated_at        timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT slug_not_reserved CHECK (slug NOT IN
        ('login', 'logout', 'admin', 'partner', 'trip', 'supplier', 'api', 'up', 'storage', 'build', 'images'))
);

CREATE TABLE collection_points (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    kind       point_kind NOT NULL,
    name       text NOT NULL,
    phone      text,
    lat        double precision CHECK (lat BETWEEN -90 AND 90),
    lng        double precision CHECK (lng BETWEEN -180 AND 180),
    active     boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    CHECK ((lat IS NULL) = (lng IS NULL)),
    CHECK (kind = 'own_store' OR phone IS NOT NULL)
);

CREATE TABLE users (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    role       user_role NOT NULL,
    partner_id bigint REFERENCES partners,
    point_id   bigint,
    name       text NOT NULL,
    phone      text NOT NULL UNIQUE CHECK (phone ~ '^01[0-9]{9}$'),
    password   text NOT NULL,
    active     boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    FOREIGN KEY (partner_id, point_id) REFERENCES collection_points (partner_id, id),
    CHECK ((role = 'admin') = (partner_id IS NULL)),
    CHECK ((role = 'supplier') = (point_id IS NOT NULL))
);

------------------------------------------------------------------ settings

CREATE TABLE areas (
    id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id    bigint NOT NULL REFERENCES partners,
    name          text NOT NULL,
    boundary      jsonb NOT NULL,            -- [[lat, lng], ...]
    delivery_cost bigint CHECK (delivery_cost >= 0),  -- NULL = not set (hidden from customers); 0 = free
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id)
);

CREATE TABLE slots (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    name       text NOT NULL,
    starts_at  time NOT NULL,
    ends_at    time NOT NULL,
    days       smallint[] NOT NULL CHECK (cardinality(days) > 0 AND days <@ ARRAY[0,1,2,3,4,5,6]::smallint[]),  -- 0 = Sunday
    active     boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    CHECK (ends_at > starts_at)
);

CREATE TABLE coupons (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    code       text NOT NULL,
    type       text NOT NULL CHECK (type IN ('fixed', 'percent')),
    value      bigint NOT NULL CHECK (value > 0),   -- paisa, or whole percent
    min_order  bigint NOT NULL DEFAULT 0 CHECK (min_order >= 0),
    expires_on date NOT NULL,
    active     boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    CHECK (type = 'fixed' OR value <= 100)
);
CREATE UNIQUE INDEX coupons_code ON coupons (partner_id, lower(code));

------------------------------------------------------------------ products and prices

CREATE TABLE categories (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    name       text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    UNIQUE (partner_id, name)
);

CREATE TABLE products (
    id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id    bigint NOT NULL REFERENCES partners,
    category_id   bigint NOT NULL,
    name          text NOT NULL,
    unit          text NOT NULL,
    photo         text,
    selling_price bigint NOT NULL CHECK (selling_price > 0),
    active        boolean NOT NULL DEFAULT true,
    created_at    timestamptz NOT NULL DEFAULT now(),
    updated_at    timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    FOREIGN KEY (partner_id, category_id) REFERENCES categories (partner_id, id)
);

CREATE TABLE supplier_products (
    partner_id bigint NOT NULL REFERENCES partners,
    product_id bigint NOT NULL,
    point_id   bigint NOT NULL,
    cost_price bigint NOT NULL CHECK (cost_price > 0),
    PRIMARY KEY (product_id, point_id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id)
);

CREATE TABLE price_history (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    product_id bigint NOT NULL,
    point_id   bigint,        -- NULL = selling price, else that supplier's cost price
    old_price  bigint,        -- NULL = newly added
    new_price  bigint,        -- NULL = supplier no longer carries it
    user_id    bigint REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id)
);
CREATE INDEX ON price_history (product_id, id);

------------------------------------------------------------------ customers and orders

CREATE TABLE customers (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id  bigint NOT NULL REFERENCES partners,
    name        text NOT NULL,
    phone       text NOT NULL CHECK (phone ~ '^01[0-9]{9}$'),
    area_id     bigint NOT NULL,
    address     text NOT NULL,
    landmark    text NOT NULL,
    lat         double precision,
    lng         double precision,
    verified_at timestamptz,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    UNIQUE (partner_id, phone),
    FOREIGN KEY (partner_id, area_id) REFERENCES areas (partner_id, id),
    CHECK ((lat IS NULL) = (lng IS NULL))
);

CREATE TABLE trips (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id      bigint NOT NULL REFERENCES partners,
    area_id         bigint NOT NULL,
    delivery_date   date NOT NULL,
    slot_name       text NOT NULL,
    slot_starts_at  time NOT NULL,
    slot_ends_at    time NOT NULL,
    delivery_man_id bigint NOT NULL,
    stage           text NOT NULL DEFAULT 'collecting' CHECK (stage IN ('collecting', 'delivering', 'settling', 'submitted', 'closed')),
    created_by      bigint NOT NULL REFERENCES users,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    FOREIGN KEY (partner_id, area_id)         REFERENCES areas (partner_id, id),
    FOREIGN KEY (partner_id, delivery_man_id) REFERENCES users (partner_id, id)
);

CREATE TABLE orders (
    id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id     bigint NOT NULL REFERENCES partners,
    number         integer NOT NULL,
    customer_id    bigint NOT NULL,
    source         text NOT NULL CHECK (source IN ('phone', 'web')),
    status         order_status NOT NULL,
    -- as given for this order; the saved customer may differ
    name           text NOT NULL,
    phone          text NOT NULL,
    area_id        bigint NOT NULL,
    address        text NOT NULL,
    landmark       text NOT NULL,
    lat            double precision,
    lng            double precision,
    delivery_date  date NOT NULL,
    slot_id        bigint NOT NULL,
    slot_name      text NOT NULL,
    slot_starts_at time NOT NULL,
    slot_ends_at   time NOT NULL,
    -- amounts at order time
    subtotal       bigint NOT NULL CHECK (subtotal > 0),
    coupon_id      bigint,
    coupon_code    text,           -- the coupon's terms at order time, so later edits never change old orders
    coupon_type    text,
    coupon_value   bigint,
    coupon_min     bigint,
    discount       bigint NOT NULL DEFAULT 0 CHECK (discount >= 0),
    area_cost      bigint NOT NULL CHECK (area_cost >= 0),       -- the area's cost, before free delivery
    delivery_cost  bigint NOT NULL CHECK (delivery_cost >= 0),   -- what this order pays
    total          bigint NOT NULL,
    final_total    bigint,                                       -- set at the door
    trip_id        bigint,
    cancel_reason  text,
    created_by     bigint REFERENCES users,
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    UNIQUE (partner_id, number),
    FOREIGN KEY (partner_id, customer_id) REFERENCES customers (partner_id, id),
    FOREIGN KEY (partner_id, area_id)     REFERENCES areas (partner_id, id),
    FOREIGN KEY (partner_id, slot_id)     REFERENCES slots (partner_id, id),
    FOREIGN KEY (partner_id, coupon_id)   REFERENCES coupons (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)     REFERENCES trips (partner_id, id),
    CHECK (total = subtotal - discount + delivery_cost AND total >= 0),
    CHECK (status NOT IN ('new', 'confirmed') OR trip_id IS NULL)
);
CREATE INDEX ON orders (partner_id, status);
CREATE INDEX ON orders (partner_id, delivery_date, area_id);
CREATE INDEX ON orders (customer_id);
CREATE INDEX ON orders (trip_id);

CREATE TABLE order_items (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    order_id   bigint NOT NULL,
    product_id bigint NOT NULL,
    name       text NOT NULL,
    unit       text NOT NULL,
    price      bigint NOT NULL CHECK (price > 0),
    quantity   integer NOT NULL CHECK (quantity > 0),
    taken      integer CHECK (taken BETWEEN 0 AND quantity),
    UNIQUE (order_id, product_id),
    FOREIGN KEY (partner_id, order_id)   REFERENCES orders (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id)
);

CREATE TABLE order_events (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    order_id   bigint NOT NULL,
    event      text NOT NULL,        -- a status, or 'edited' / 'slot_changed'
    note       text,
    user_id    bigint REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, order_id) REFERENCES orders (partner_id, id)
);
CREATE INDEX ON order_events (order_id, id);

------------------------------------------------------------------ own store

CREATE TABLE lots (
    id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id     bigint NOT NULL REFERENCES partners,
    point_id       bigint NOT NULL,
    product_id     bigint NOT NULL,
    quantity       integer NOT NULL CHECK (quantity > 0),
    remaining      integer NOT NULL CHECK (remaining >= 0),
    total_cost     bigint NOT NULL CHECK (total_cost >= 0),      -- exact amount paid for the lot
    remaining_cost bigint NOT NULL CHECK (remaining_cost >= 0),  -- so the units always add up to it
    bought_on      date NOT NULL,
    source         text NOT NULL DEFAULT 'bought' CHECK (source IN ('bought', 'outside_return')),
    created_by     bigint REFERENCES users,
    created_at     timestamptz NOT NULL DEFAULT now(),
    UNIQUE (partner_id, id),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id),
    CHECK (remaining <= quantity AND remaining_cost <= total_cost AND (remaining > 0 OR remaining_cost = 0))
);
CREATE INDEX ON lots (point_id, product_id, bought_on, id);

CREATE TABLE lot_movements (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    lot_id     bigint NOT NULL,
    quantity   integer NOT NULL CHECK (quantity <> 0),   -- + in, - out
    cost       bigint NOT NULL,
    reason     text NOT NULL CHECK (reason IN ('bought', 'collected', 'handed_back', 'returned')),
    trip_id    bigint,
    user_id    bigint REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, lot_id)  REFERENCES lots (partner_id, id),
    FOREIGN KEY (partner_id, trip_id) REFERENCES trips (partner_id, id)
);

------------------------------------------------------------------ trips (used from phase 2)

CREATE TABLE trip_cash_entries (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    trip_id    bigint NOT NULL,
    kind       text NOT NULL CHECK (kind IN ('opening', 'added')),
    amount     bigint NOT NULL CHECK (amount >= 0),
    user_id    bigint NOT NULL REFERENCES users,
    user_role  user_role NOT NULL,      -- shown on the settlement review
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id) REFERENCES trips (partner_id, id)
);
CREATE UNIQUE INDEX one_opening_per_trip ON trip_cash_entries (trip_id) WHERE kind = 'opening';

CREATE TABLE collections (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    trip_id    bigint NOT NULL,
    point_id   bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity   integer NOT NULL CHECK (quantity <> 0),   -- negative = handed back before completing
    cost       bigint NOT NULL,                          -- total for the quantity
    user_id    bigint NOT NULL REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id)    REFERENCES trips (partner_id, id),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id)
);
CREATE INDEX ON collections (trip_id, product_id, point_id);

CREATE TABLE outside_purchases (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    trip_id    bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity   integer NOT NULL CHECK (quantity > 0),
    total_paid bigint NOT NULL CHECK (total_paid > 0),
    user_id    bigint NOT NULL REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id)    REFERENCES trips (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id)
);

CREATE TABLE returns (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    trip_id    bigint NOT NULL,
    product_id bigint NOT NULL,
    point_id   bigint,                  -- NULL = kept by partner
    quantity   integer NOT NULL CHECK (quantity <> 0),
    cost       bigint NOT NULL,
    user_id    bigint NOT NULL REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id)    REFERENCES trips (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id)
);

CREATE TABLE trip_expenses (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    trip_id    bigint NOT NULL,
    amount     bigint NOT NULL CHECK (amount > 0),
    note       text NOT NULL,
    user_id    bigint NOT NULL REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id) REFERENCES trips (partner_id, id)
);

CREATE TABLE order_payments (
    id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id   bigint NOT NULL REFERENCES partners,
    order_id     bigint NOT NULL,
    trip_id      bigint NOT NULL,
    amount       bigint NOT NULL,       -- cash received; negative only in a correction
    for_order    bigint NOT NULL,
    for_old_due  bigint NOT NULL,
    user_id      bigint NOT NULL REFERENCES users,
    created_at   timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, order_id) REFERENCES orders (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)  REFERENCES trips (partner_id, id),
    CHECK (amount = for_order + for_old_due)
);

CREATE TABLE settlements (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id      bigint NOT NULL REFERENCES partners,
    trip_id         bigint NOT NULL UNIQUE,
    status          text NOT NULL CHECK (status IN ('submitted', 'declined', 'confirmed')),
    opening_cash    bigint NOT NULL,
    ordered_value   bigint NOT NULL,
    lost_discount   bigint NOT NULL,    -- কুপনের ছাড় বাদ
    delivered_value bigint NOT NULL,
    returned_value  bigint NOT NULL,
    new_due         bigint NOT NULL,
    old_due         bigint NOT NULL,
    collection      bigint NOT NULL,
    expenses        bigint NOT NULL,
    payable         bigint NOT NULL,
    cash_in_hand    bigint NOT NULL CHECK (cash_in_hand >= 0),
    difference      bigint NOT NULL,    -- + short, - over
    goods_cost      bigint NOT NULL,
    updated_at      timestamptz NOT NULL DEFAULT now(),
    created_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id) REFERENCES trips (partner_id, id),
    CHECK (ordered_value + lost_discount = delivered_value + returned_value),
    CHECK (payable = opening_cash + collection - expenses),
    CHECK (difference = payable - cash_in_hand)
);

CREATE TABLE settlement_events (
    id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id    bigint NOT NULL REFERENCES partners,
    trip_id       bigint NOT NULL,
    event         text NOT NULL CHECK (event IN ('submitted', 'declined', 'confirmed')),
    note          text,
    user_id       bigint NOT NULL REFERENCES users,
    created_at    timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, trip_id) REFERENCES trips (partner_id, id)
);

------------------------------------------------------------------ ledgers (append-only)

CREATE TABLE customer_ledger (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id  bigint NOT NULL REFERENCES partners,
    customer_id bigint NOT NULL,
    order_id    bigint NOT NULL,        -- the order whose due this raises or clears
    amount      bigint NOT NULL CHECK (amount <> 0),   -- + owes more, - owes less
    type        text NOT NULL CHECK (type IN ('order_due', 'collected_by_delivery_man', 'received_by_partner', 'correction')),
    entry_date  date NOT NULL,
    note        text,
    trip_id     bigint,
    user_id     bigint REFERENCES users,
    created_at  timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, customer_id) REFERENCES customers (partner_id, id),
    FOREIGN KEY (partner_id, order_id)    REFERENCES orders (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)     REFERENCES trips (partner_id, id)
);
CREATE INDEX ON customer_ledger (customer_id);
CREATE INDEX ON customer_ledger (order_id);

CREATE TABLE supplier_ledger (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id bigint NOT NULL REFERENCES partners,
    point_id   bigint NOT NULL,
    amount     bigint NOT NULL CHECK (amount <> 0),    -- + partner owes more, - owes less
    type       text NOT NULL CHECK (type IN ('collected', 'handed_back', 'returned', 'paid', 'correction')),
    entry_date date NOT NULL,
    note       text,
    trip_id    bigint,
    product_id bigint,
    quantity   integer,
    user_id    bigint REFERENCES users,
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, point_id)   REFERENCES collection_points (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)    REFERENCES trips (partner_id, id),
    FOREIGN KEY (partner_id, product_id) REFERENCES products (partner_id, id)
);
CREATE INDEX ON supplier_ledger (point_id, entry_date);

CREATE TABLE delivery_man_ledger (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id      bigint NOT NULL REFERENCES partners,
    delivery_man_id bigint NOT NULL,
    amount          bigint NOT NULL CHECK (amount <> 0),   -- + owes the partner
    type            text NOT NULL CHECK (type IN ('short', 'received', 'correction')),
    entry_date      date NOT NULL,
    note            text,
    trip_id         bigint,
    user_id         bigint REFERENCES users,
    created_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, delivery_man_id) REFERENCES users (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)         REFERENCES trips (partner_id, id)
);
CREATE INDEX ON delivery_man_ledger (delivery_man_id);

CREATE TABLE extra_cash_ledger (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partner_id      bigint NOT NULL REFERENCES partners,
    delivery_man_id bigint NOT NULL,
    trip_id         bigint NOT NULL,
    amount          bigint NOT NULL CHECK (amount <> 0),
    type            text NOT NULL CHECK (type IN ('over', 'correction')),
    entry_date      date NOT NULL,
    note            text,
    user_id         bigint REFERENCES users,
    created_at      timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY (partner_id, delivery_man_id) REFERENCES users (partner_id, id),
    FOREIGN KEY (partner_id, trip_id)         REFERENCES trips (partner_id, id),
    CHECK (type <> 'correction' OR note IS NOT NULL)
);

------------------------------------------------------------------ protection and framework

CREATE TABLE idempotency_keys (
    user_id    bigint NOT NULL REFERENCES users,
    key        uuid NOT NULL,
    action     text NOT NULL,
    result     jsonb,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, key)
);

CREATE TABLE sessions (
    id            varchar(255) PRIMARY KEY,
    user_id       bigint,
    ip_address    varchar(45),
    user_agent    text,
    payload       text NOT NULL,
    last_activity integer NOT NULL
);
CREATE INDEX ON sessions (user_id);
CREATE INDEX ON sessions (last_activity);
CREATE TABLE cache       (key varchar(255) PRIMARY KEY, value text NOT NULL, expiration bigint NOT NULL);
CREATE TABLE cache_locks (key varchar(255) PRIMARY KEY, owner varchar(255) NOT NULL, expiration bigint NOT NULL);
