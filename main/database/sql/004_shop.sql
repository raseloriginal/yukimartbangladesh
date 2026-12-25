-- Phase 3: the customer website. A visitor has no login. The website names the shop by its
-- link (setting app.shop), and then sees only that shop's catalogue. Customers, orders and
-- coupons stay closed: the functions below are the only doors, and each gives as little as it can.

-- The key the customer's phone made for this order, and what was sent with it.
ALTER TABLE orders ADD COLUMN web_key uuid, ADD COLUMN web_input text, ADD UNIQUE (partner_id, web_key);
CREATE INDEX ON orders (partner_id, phone);

CREATE FUNCTION app.shop_pid() RETURNS bigint LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT id FROM partners WHERE slug = current_setting('app.shop', true) AND active AND app.uid() IS NULL $$;

CREATE POLICY visitor_reads ON partners   FOR SELECT USING (id = (SELECT app.shop_pid()));
CREATE POLICY visitor_reads ON categories FOR SELECT USING (partner_id = (SELECT app.shop_pid()));
CREATE POLICY visitor_reads ON products   FOR SELECT USING (partner_id = (SELECT app.shop_pid()) AND active);
CREATE POLICY visitor_reads ON slots      FOR SELECT USING (partner_id = (SELECT app.shop_pid()) AND active);
CREATE POLICY visitor_reads ON areas      FOR SELECT USING (partner_id = (SELECT app.shop_pid()) AND delivery_cost IS NOT NULL);

-- One coupon, only for someone who knows its name.
CREATE FUNCTION app.shop_coupon(p_code text) RETURNS TABLE (id bigint, code text, type text, value bigint, min_order bigint, expires_on date)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT c.id, c.code, c.type, c.value, c.min_order, c.expires_on FROM coupons c
    WHERE c.partner_id = app.shop_pid() AND c.active AND lower(normalize(c.code)) = lower(normalize(p_code))
$$;

-- What anyone who knows a phone number may see. No name, address, location, phone or due.
CREATE FUNCTION app.order_card(o orders) RETURNS jsonb LANGUAGE sql STABLE SET search_path = public AS $$
    SELECT jsonb_build_object(
        'number', o.number, 'status', o.status, 'date', o.delivery_date,
        'slot_name', o.slot_name, 'slot_starts_at', o.slot_starts_at, 'slot_ends_at', o.slot_ends_at,
        'discount', CASE WHEN o.status = 'partially_delivered' THEN 0 ELSE o.discount END,
        'delivery_cost', o.delivery_cost,
        'total', CASE WHEN o.status = 'partially_delivered' THEN o.final_total ELSE o.total END,
        'items', (SELECT jsonb_agg(jsonb_build_object('name', i.name, 'unit', i.unit, 'price', i.price, 'quantity', n.quantity, 'photo', p.photo) ORDER BY i.id)
                    FROM order_items i JOIN products p ON p.id = i.product_id
                    CROSS JOIN LATERAL (SELECT CASE WHEN o.status = 'partially_delivered' THEN i.taken ELSE i.quantity END AS quantity) n
                   WHERE i.order_id = o.id AND n.quantity > 0))
$$;

CREATE FUNCTION app.shop_orders(p_phone text) RETURNS SETOF jsonb LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT app.order_card(o) FROM orders o WHERE o.partner_id = app.shop_pid() AND o.phone = p_phone ORDER BY o.number DESC $$;

-- The order placed with this key, for the phone that placed it. A second tap waits here for the first.
CREATE FUNCTION app.shop_placed(p_key uuid) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE result jsonb;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended(p_key::text, 0));
    SELECT app.order_card(o) || jsonb_build_object('phone', o.phone, 'address', o.address, 'area', a.name, 'input', o.web_input)
      INTO result FROM orders o JOIN areas a ON a.id = o.area_id
     WHERE o.partner_id = app.shop_pid() AND o.web_key = p_key;
    RETURN result;
END $$;

-- Writes the order. The amounts were worked out by the website's server, never by the browser.
CREATE FUNCTION app.shop_place(d jsonb) RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    shop bigint := app.shop_pid();
    r orders := jsonb_populate_record(NULL::orders, d);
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

    UPDATE partners SET last_order_number = last_order_number + 1 WHERE id = shop RETURNING last_order_number INTO r.number;
    INSERT INTO orders (partner_id, number, customer_id, source, status, name, phone, area_id, address, landmark, lat, lng,
                        delivery_date, slot_id, slot_name, slot_starts_at, slot_ends_at,
                        subtotal, coupon_id, coupon_code, coupon_type, coupon_value, coupon_min, discount, area_cost, delivery_cost, total, web_key, web_input)
    VALUES (shop, r.number, c.id, 'web', 'new', r.name, r.phone, r.area_id, r.address, r.landmark, r.lat, r.lng,
            r.delivery_date, r.slot_id, r.slot_name, r.slot_starts_at, r.slot_ends_at,
            r.subtotal, r.coupon_id, r.coupon_code, r.coupon_type, r.coupon_value, r.coupon_min, r.discount, r.area_cost, r.delivery_cost, r.total, r.web_key, r.web_input)
    RETURNING id INTO new_id;
    INSERT INTO order_items (partner_id, order_id, product_id, name, unit, price, quantity)
    SELECT shop, new_id, i.product_id, i.name, i.unit, i.price, i.quantity FROM jsonb_populate_recordset(NULL::order_items, d->'items') i;
    INSERT INTO order_events (partner_id, order_id, event) VALUES (shop, new_id, 'new');
END $$;

REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;
GRANT  EXECUTE ON FUNCTION app.shop_pid(), app.shop_coupon(text), app.shop_orders(text), app.shop_placed(uuid), app.shop_place(jsonb) TO yukimart_app;
