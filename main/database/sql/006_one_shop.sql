-- One shop. The admin keeps one list of products and gives them to partners. Each partner sets their own
-- prices for what they were given. Customers use one website, and the area they live in decides the partner.

------------------------------------------------------------------ the admin's list

DROP POLICY visitor_reads ON partners;
DROP POLICY visitor_reads ON categories;
DROP POLICY visitor_reads ON products;
DROP POLICY visitor_reads ON slots;
DROP POLICY visitor_reads ON areas;
DROP POLICY office_reads  ON categories;
DROP POLICY partner_adds  ON categories;
DROP POLICY partner_edits ON categories;
DROP POLICY partner_adds  ON products;

CREATE TABLE catalogue (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    category_id bigint NOT NULL REFERENCES categories,
    name        text NOT NULL,
    unit        text NOT NULL,
    photo       text,
    active      boolean NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now()
);

-- A row in products is now "this partner sells this", with the partner's own price. Its id stays the same,
-- so orders, stock and ledgers are untouched.
ALTER TABLE products ADD COLUMN catalogue_id bigint REFERENCES catalogue, ADD COLUMN assigned boolean NOT NULL DEFAULT true;

-- What partners had added themselves becomes the admin's list. The same name and size is one product.
CREATE TEMP TABLE moved ON COMMIT DROP AS
    SELECT p.id, p.active, lower(p.name) AS k, lower(p.unit) AS u, row_number() OVER (PARTITION BY p.partner_id, lower(p.name), lower(p.unit) ORDER BY p.id) AS n,
           (SELECT min(c2.id) FROM categories c JOIN categories c2 ON c2.name = c.name WHERE c.id = p.category_id) AS category_id
      FROM products p;
DO $$
DECLARE r record; made bigint;
BEGIN
    FOR r IN SELECT k, u, n, min(id) AS first, min(category_id) AS category_id, bool_or(active) AS active FROM moved GROUP BY k, u, n ORDER BY min(id) LOOP
        INSERT INTO catalogue (category_id, name, unit, photo, active)
        SELECT r.category_id, name || CASE WHEN r.n > 1 THEN ' (' || r.n || ')' ELSE '' END, unit, photo, true FROM products WHERE id = r.first RETURNING id INTO made;
        UPDATE products p SET catalogue_id = made, assigned = p.active FROM moved m WHERE m.id = p.id AND (m.k, m.u, m.n) = (r.k, r.u, r.n);
    END LOOP;
END $$;

ALTER TABLE products DROP COLUMN category_id, ALTER COLUMN catalogue_id SET NOT NULL, ALTER COLUMN selling_price DROP NOT NULL, ADD UNIQUE (partner_id, catalogue_id);
DELETE FROM categories c WHERE EXISTS (SELECT 1 FROM categories o WHERE o.name = c.name AND o.id < c.id);
ALTER TABLE categories DROP COLUMN partner_id, ADD UNIQUE (name);
CREATE UNIQUE INDEX catalogue_name ON catalogue (lower(name), lower(unit));

-- Name, size and photo always follow the admin's list. "active" means a customer can order it from this partner now.
CREATE FUNCTION app.follow_catalogue() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE c catalogue;
BEGIN
    SELECT * INTO c FROM catalogue WHERE id = NEW.catalogue_id;
    NEW.name := c.name;
    NEW.unit := c.unit;
    NEW.photo := c.photo;
    NEW.active := NEW.assigned AND c.active AND NEW.selling_price IS NOT NULL;
    RETURN NEW;
END $$;
CREATE TRIGGER follow_catalogue BEFORE INSERT OR UPDATE ON products FOR EACH ROW EXECUTE FUNCTION app.follow_catalogue();

CREATE FUNCTION app.catalogue_changed() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS
$$ BEGIN UPDATE products SET updated_at = now() WHERE catalogue_id = NEW.id; RETURN NULL; END $$;
CREATE TRIGGER catalogue_changed AFTER UPDATE ON catalogue FOR EACH ROW EXECUTE FUNCTION app.catalogue_changed();

-- A product has no selling price until its partner writes one.
CREATE OR REPLACE FUNCTION app.log_selling_price() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE old_price bigint := CASE WHEN TG_OP = 'UPDATE' THEN OLD.selling_price END;
BEGIN
    IF NEW.selling_price IS DISTINCT FROM old_price THEN
        INSERT INTO price_history (partner_id, product_id, old_price, new_price, user_id)
        VALUES (NEW.partner_id, NEW.id, old_price, NEW.selling_price, app.uid());
    END IF;
    RETURN NULL;
END $$;

ALTER TABLE catalogue ENABLE ROW LEVEL SECURITY;
CREATE POLICY everyone_reads ON categories FOR SELECT USING (true);
CREATE POLICY everyone_reads ON catalogue  FOR SELECT USING (active OR (SELECT app.role()) = 'admin');
CREATE POLICY admin_adds  ON categories FOR INSERT WITH CHECK ((SELECT app.role()) = 'admin');
CREATE POLICY admin_adds  ON catalogue  FOR INSERT WITH CHECK ((SELECT app.role()) = 'admin');
CREATE POLICY admin_edits ON catalogue  FOR UPDATE USING ((SELECT app.role()) = 'admin') WITH CHECK ((SELECT app.role()) = 'admin');
GRANT SELECT, INSERT, UPDATE ON catalogue TO yukimart_app;

-- A partner writes prices, and nothing else, on the products they were given.
REVOKE INSERT, UPDATE ON products FROM yukimart_app;
GRANT  UPDATE (selling_price, updated_at) ON products TO yukimart_app;
REVOKE UPDATE ON categories FROM yukimart_app;

-- Which partner has which product. The admin does not see cost prices.
CREATE FUNCTION app.assigned() RETURNS TABLE (partner_id bigint, catalogue_id bigint, priced boolean) LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT p.partner_id, p.catalogue_id, p.selling_price IS NOT NULL FROM products p WHERE p.assigned AND app.role() = 'admin' $$;

-- Gives a partner exactly these products. One that is taken away keeps its prices, history and old orders.
CREATE FUNCTION app.assign_products(p_partner bigint, p_ids bigint[]) RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF app.role() IS DISTINCT FROM 'admin' THEN RAISE insufficient_privilege; END IF;
    INSERT INTO products (partner_id, catalogue_id) SELECT p_partner, c.id FROM catalogue c WHERE c.id = ANY (p_ids) ORDER BY c.id
        ON CONFLICT (partner_id, catalogue_id) DO UPDATE SET assigned = true, updated_at = now() WHERE NOT products.assigned;
    UPDATE products SET assigned = false, updated_at = now() WHERE partner_id = p_partner AND assigned AND catalogue_id <> ALL (p_ids);
END $$;

------------------------------------------------------------------ no more links per partner, one row of order numbers

DROP TRIGGER slug_stays ON partners;
DROP FUNCTION app.slug_stays();
DROP FUNCTION app.shop_coupon(text), app.shop_orders(text), app.shop_placed(uuid), app.shop_place(jsonb), app.order_card(orders);
DROP FUNCTION app.shop_pid();

CREATE SEQUENCE app.order_numbers AS integer START 1001;
SELECT setval('app.order_numbers', greatest(1000, (SELECT max(last_order_number) FROM partners)));
ALTER TABLE partners DROP COLUMN slug, DROP COLUMN last_order_number;

CREATE OR REPLACE FUNCTION app.next_order_number() RETURNS integer LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF app.role() IS NULL OR app.role() NOT IN ('partner', 'staff') THEN RAISE insufficient_privilege; END IF;
    RETURN nextval('app.order_numbers');
END $$;

------------------------------------------------------------------ orders from places no partner serves yet: the admin sees them

CREATE TABLE requests (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    number     integer NOT NULL UNIQUE,
    status     text NOT NULL DEFAULT 'waiting' CHECK (status IN ('waiting', 'given', 'cancelled')),
    name       text NOT NULL,
    phone      text NOT NULL,
    area_name  text NOT NULL,
    address    text NOT NULL,
    landmark   text NOT NULL,
    lat        double precision,
    lng        double precision,
    items      jsonb NOT NULL,              -- [{catalogue_id, name, unit, price, quantity}], price = the lowest one now
    total      bigint NOT NULL CHECK (total > 0),   -- goods only, a first idea for the customer
    order_id   bigint UNIQUE REFERENCES orders,     -- once a partner has it
    web_key    uuid NOT NULL UNIQUE,
    web_input  text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CHECK ((status = 'given') = (order_id IS NOT NULL))
);
CREATE INDEX ON requests (phone);
ALTER TABLE requests ENABLE ROW LEVEL SECURITY;
CREATE POLICY admin_reads ON requests FOR SELECT USING ((SELECT app.role()) = 'admin');
CREATE POLICY admin_edits ON requests FOR UPDATE USING ((SELECT app.role()) = 'admin') WITH CHECK ((SELECT app.role()) = 'admin');
GRANT SELECT, UPDATE ON requests TO yukimart_app;

------------------------------------------------------------------ the website

-- A visitor has no login. They read the product list, and everything else only through the functions below.
-- The admin uses the same functions to hand a request to a partner.
CREATE FUNCTION app.visitor() RETURNS boolean LANGUAGE sql STABLE AS
$$ SELECT app.uid() IS NULL AND current_setting('app.shop', true) = '1' $$;
CREATE FUNCTION app.shopping() RETURNS boolean LANGUAGE sql STABLE AS
$$ SELECT app.visitor() OR app.role() IS NOT DISTINCT FROM 'admin' $$;

-- Areas open to customers, with the phone and free delivery minimum of whoever serves them. No partner names.
CREATE FUNCTION app.shop_areas() RETURNS TABLE (id bigint, name text, delivery_cost bigint, partner_id bigint, phone text, free_delivery_min bigint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT a.id, a.name, a.delivery_cost, a.partner_id, p.phone, p.free_delivery_min FROM areas a JOIN partners p ON p.id = a.partner_id
     WHERE a.delivery_cost IS NOT NULL AND p.active AND app.shopping() ORDER BY a.id
$$;
CREATE FUNCTION app.shop_prices() RETURNS TABLE (partner_id bigint, catalogue_id bigint, product_id bigint, price bigint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT r.partner_id, r.catalogue_id, r.id, r.selling_price FROM products r WHERE r.active AND r.partner_id IN (SELECT partner_id FROM app.shop_areas()) $$;
CREATE FUNCTION app.shop_slots() RETURNS SETOF slots LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT s.* FROM slots s WHERE s.active AND s.partner_id IN (SELECT partner_id FROM app.shop_areas()) $$;

-- One coupon, only for someone who knows its name.
CREATE FUNCTION app.shop_coupon(p_area bigint, p_code text) RETURNS TABLE (id bigint, code text, type text, value bigint, min_order bigint, expires_on date)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT c.id, c.code, c.type, c.value, c.min_order, c.expires_on FROM coupons c
    WHERE c.partner_id = (SELECT partner_id FROM app.shop_areas() a WHERE a.id = p_area) AND c.active AND lower(normalize(c.code)) = lower(normalize(p_code))
$$;

-- What anyone who knows a phone number may see. No name, address, location, phone or due of the customer.
-- shop_phone is the partner's own number, the one to call.
CREATE FUNCTION app.order_card(o orders) RETURNS jsonb LANGUAGE sql STABLE SET search_path = public AS $$
    SELECT jsonb_build_object(
        'number', o.number, 'status', o.status, 'date', o.delivery_date,
        'slot_name', o.slot_name, 'slot_starts_at', o.slot_starts_at, 'slot_ends_at', o.slot_ends_at,
        'discount', CASE WHEN o.status = 'partially_delivered' THEN 0 ELSE o.discount END,
        'delivery_cost', o.delivery_cost,
        'total', CASE WHEN o.status = 'partially_delivered' THEN o.final_total ELSE o.total END,
        'shop_phone', (SELECT phone FROM partners WHERE id = o.partner_id),
        'items', (SELECT jsonb_agg(jsonb_build_object('name', i.name, 'unit', i.unit, 'price', i.price, 'quantity', n.quantity, 'photo', p.photo) ORDER BY i.id)
                    FROM order_items i JOIN products p ON p.id = i.product_id
                    CROSS JOIN LATERAL (SELECT CASE WHEN o.status = 'partially_delivered' THEN i.taken ELSE i.quantity END AS quantity) n
                   WHERE i.order_id = o.id AND n.quantity > 0))
$$;

-- The same card for a request: no day, time or delivery cost yet.
CREATE FUNCTION app.request_card(r requests) RETURNS jsonb LANGUAGE sql STABLE SET search_path = public AS $$
    SELECT jsonb_build_object('number', r.number, 'status', CASE r.status WHEN 'cancelled' THEN 'cancelled' ELSE 'new' END, 'date', NULL, 'discount', 0,
        'delivery_cost', NULL, 'total', r.total, 'shop_phone', NULL,
        'items', (SELECT jsonb_agg(jsonb_build_object('name', i->'name', 'unit', i->'unit', 'price', i->'price', 'quantity', i->'quantity', 'photo', c.photo) ORDER BY n)
                    FROM jsonb_array_elements(r.items) WITH ORDINALITY AS x (i, n) LEFT JOIN catalogue c ON c.id = (i->>'catalogue_id')::bigint))
$$;

CREATE FUNCTION app.shop_orders(p_phone text) RETURNS SETOF jsonb LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT card FROM (
        SELECT o.number, app.order_card(o) AS card FROM orders o WHERE o.phone = p_phone AND app.visitor()
        UNION ALL
        SELECT r.number, app.request_card(r) FROM requests r WHERE r.phone = p_phone AND r.status <> 'given' AND app.visitor()
    ) all_orders ORDER BY number DESC
$$;
CREATE INDEX ON orders (phone);

-- The order placed with this key, for the phone that placed it. A second tap waits here for the first.
ALTER TABLE orders ADD UNIQUE (web_key);
CREATE FUNCTION app.shop_placed(p_key uuid) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE result jsonb;
BEGIN
    IF NOT app.visitor() THEN RETURN NULL; END IF;
    PERFORM pg_advisory_xact_lock(hashtextextended(p_key::text, 0));
    SELECT app.order_card(o) || jsonb_build_object('phone', o.phone, 'address', o.address, 'area', a.name, 'input', o.web_input)
      INTO result FROM orders o JOIN areas a ON a.id = o.area_id WHERE o.web_key = p_key;
    IF result IS NULL THEN
        SELECT app.request_card(r) || jsonb_build_object('phone', r.phone, 'address', r.address, 'area', r.area_name, 'input', r.web_input)
          INTO result FROM requests r WHERE r.web_key = p_key;
    END IF;
    RETURN result;
END $$;

-- Writes the order for the partner of its area. The amounts were worked out by the website's server, never by the browser.
CREATE FUNCTION app.shop_place(d jsonb) RETURNS bigint LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    r orders := jsonb_populate_record(NULL::orders, d);
    shop bigint := (SELECT partner_id FROM app.shop_areas() a WHERE a.id = r.area_id);
    c customers;
    new_id bigint;
BEGIN
    IF shop IS NULL THEN RAISE insufficient_privilege; END IF;

    -- A number that is already saved keeps its name, address and location. The order carries what was typed now.
    INSERT INTO customers (partner_id, name, phone, area_id, address, landmark, lat, lng)
    VALUES (shop, r.name, r.phone, r.area_id, r.address, r.landmark, r.lat, r.lng)
    ON CONFLICT (partner_id, phone) DO NOTHING;
    SELECT * INTO c FROM customers WHERE partner_id = shop AND phone = r.phone;

    -- The same address as before: the delivery man can use the saved pin.
    IF r.lat IS NULL AND c.area_id = r.area_id AND lower(c.address) = lower(r.address) THEN
        r.lat := c.lat;
        r.lng := c.lng;
    END IF;

    INSERT INTO orders (partner_id, number, customer_id, source, status, name, phone, area_id, address, landmark, lat, lng,
                        delivery_date, slot_id, slot_name, slot_starts_at, slot_ends_at,
                        subtotal, coupon_id, coupon_code, coupon_type, coupon_value, coupon_min, discount, area_cost, delivery_cost, total, web_key, web_input)
    VALUES (shop, coalesce(r.number, nextval('app.order_numbers')), c.id, 'web', 'new', r.name, r.phone, r.area_id, r.address, r.landmark, r.lat, r.lng,
            r.delivery_date, r.slot_id, r.slot_name, r.slot_starts_at, r.slot_ends_at,
            r.subtotal, r.coupon_id, r.coupon_code, r.coupon_type, r.coupon_value, r.coupon_min, r.discount, r.area_cost, r.delivery_cost, r.total, r.web_key, r.web_input)
    RETURNING id INTO new_id;
    INSERT INTO order_items (partner_id, order_id, product_id, name, unit, price, quantity)
    SELECT shop, new_id, i.product_id, i.name, i.unit, i.price, i.quantity FROM jsonb_populate_recordset(NULL::order_items, d->'items') i;
    INSERT INTO order_events (partner_id, order_id, event) VALUES (shop, new_id, 'new');
    RETURN new_id;
END $$;

-- An order from a place no partner serves yet.
CREATE FUNCTION app.shop_request(d jsonb) RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE r requests := jsonb_populate_record(NULL::requests, d);
BEGIN
    IF NOT app.visitor() THEN RAISE insufficient_privilege; END IF;
    INSERT INTO requests (number, name, phone, area_name, address, landmark, lat, lng, items, total, web_key, web_input)
    VALUES (nextval('app.order_numbers'), r.name, r.phone, r.area_name, r.address, r.landmark, r.lat, r.lng, r.items, r.total, r.web_key, r.web_input);
END $$;

REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;
GRANT  EXECUTE ON FUNCTION app.visitor(), app.shopping(), app.assigned(), app.assign_products(bigint, bigint[]), app.shop_areas(), app.shop_prices(), app.shop_slots(),
                           app.shop_coupon(bigint, text), app.shop_orders(text), app.shop_placed(uuid), app.shop_place(jsonb), app.shop_request(jsonb) TO yukimart_app;
