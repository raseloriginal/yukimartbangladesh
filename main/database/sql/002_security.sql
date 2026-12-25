-- Who may see and write what. The website connects as yukimart_app, which owns
-- nothing, so every rule here applies to it. The current user is the setting app.user_id.

CREATE FUNCTION app.uid() RETURNS bigint LANGUAGE sql STABLE AS
$$ SELECT nullif(current_setting('app.user_id', true), '')::bigint $$;

-- These read users as the table owner, and return NULL for a switched-off user or partner.
CREATE FUNCTION app.role() RETURNS user_role LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT u.role FROM users u LEFT JOIN partners p ON p.id = u.partner_id
    WHERE u.id = app.uid() AND u.active AND coalesce(p.active, true) $$;

CREATE FUNCTION app.pid() RETURNS bigint LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT u.partner_id FROM users u JOIN partners p ON p.id = u.partner_id
    WHERE u.id = app.uid() AND u.active AND p.active $$;

-- Policies compare partner_id with (SELECT ...) of these, so they are worked out once per query.
CREATE FUNCTION app.partner_pid() RETURNS bigint LANGUAGE sql STABLE AS
$$ SELECT CASE WHEN app.role() = 'partner' THEN app.pid() END $$;

CREATE FUNCTION app.office_pid() RETURNS bigint LANGUAGE sql STABLE AS
$$ SELECT CASE WHEN app.role() IN ('partner', 'staff') THEN app.pid() END $$;

-- Login happens before we know who the user is, so it needs its own narrow door.
CREATE FUNCTION app.login_id(p text) RETURNS bigint LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT id FROM users WHERE phone = p $$;

-- Staff may take a number but may not edit the partner row.
CREATE FUNCTION app.next_order_number() RETURNS integer LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE n integer;
BEGIN
    IF app.role() IS NULL OR app.role() NOT IN ('partner', 'staff') THEN RAISE insufficient_privilege; END IF;
    UPDATE partners SET last_order_number = last_order_number + 1 WHERE id = app.pid() RETURNING last_order_number INTO n;
    RETURN n;
END $$;

------------------------------------------------------------------ triggers

CREATE FUNCTION app.no_change() RETURNS trigger LANGUAGE plpgsql AS
$$ BEGIN RAISE EXCEPTION '% is append-only', TG_TABLE_NAME; END $$;

DO $$
DECLARE t text;
BEGIN
    FOREACH t IN ARRAY ARRAY['customer_ledger', 'supplier_ledger', 'delivery_man_ledger', 'extra_cash_ledger',
                             'price_history', 'order_events', 'trip_cash_entries', 'settlement_events', 'lot_movements'] LOOP
        EXECUTE format('CREATE TRIGGER append_only BEFORE UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION app.no_change()', t);
    END LOOP;
END $$;

CREATE FUNCTION app.lock_confirmed_settlement() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status = 'confirmed' THEN RAISE EXCEPTION 'a confirmed settlement is locked'; END IF;
    RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
END $$;
CREATE TRIGGER locked BEFORE UPDATE OR DELETE ON settlements FOR EACH ROW EXECUTE FUNCTION app.lock_confirmed_settlement();

-- The partner sets only the delivery cost and the free delivery minimum. The rest belongs to the admin.
CREATE FUNCTION app.guard_admin_fields() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF session_user <> 'yukimart_app' OR app.role() = 'admin' THEN RETURN NEW; END IF;
    IF TG_TABLE_NAME = 'areas' THEN
        IF (to_jsonb(NEW) - 'delivery_cost' - 'updated_at') <> (to_jsonb(OLD) - 'delivery_cost' - 'updated_at') THEN
            RAISE insufficient_privilege; END IF;
    ELSIF current_user = 'yukimart_app' THEN
        IF (to_jsonb(NEW) - 'free_delivery_min' - 'updated_at') <> (to_jsonb(OLD) - 'free_delivery_min' - 'updated_at') THEN
            RAISE insufficient_privilege; END IF;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER guard BEFORE UPDATE ON areas    FOR EACH ROW EXECUTE FUNCTION app.guard_admin_fields();
CREATE TRIGGER guard BEFORE UPDATE ON partners FOR EACH ROW EXECUTE FUNCTION app.guard_admin_fields();

-- Every price change is recorded, whichever screen makes it.
CREATE FUNCTION app.log_selling_price() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
    IF TG_OP = 'INSERT' OR NEW.selling_price <> OLD.selling_price THEN
        INSERT INTO price_history (partner_id, product_id, old_price, new_price, user_id)
        VALUES (NEW.partner_id, NEW.id, CASE WHEN TG_OP = 'UPDATE' THEN OLD.selling_price END, NEW.selling_price, app.uid());
    END IF;
    RETURN NULL;
END $$;
CREATE TRIGGER log_price AFTER INSERT OR UPDATE ON products FOR EACH ROW EXECUTE FUNCTION app.log_selling_price();

CREATE FUNCTION app.log_cost_price() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE r supplier_products := CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
BEGIN
    IF TG_OP <> 'UPDATE' OR NEW.cost_price <> OLD.cost_price THEN
        INSERT INTO price_history (partner_id, product_id, point_id, old_price, new_price, user_id)
        VALUES (r.partner_id, r.product_id, r.point_id,
                CASE WHEN TG_OP <> 'INSERT' THEN OLD.cost_price END,
                CASE WHEN TG_OP <> 'DELETE' THEN NEW.cost_price END, app.uid());
    END IF;
    RETURN NULL;
END $$;
CREATE TRIGGER log_price AFTER INSERT OR UPDATE OR DELETE ON supplier_products FOR EACH ROW EXECUTE FUNCTION app.log_cost_price();

------------------------------------------------------------------ row level security

DO $$
DECLARE t text;
BEGIN
    -- Default deny: a table with no policy for a role returns nothing to that role.
    FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = 'public'
              AND tablename NOT IN ('migrations', 'sessions', 'cache', 'cache_locks') LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
    END LOOP;

    -- Only the partner: cost prices, stock, payables, short balances, settings.
    FOREACH t IN ARRAY ARRAY['collection_points', 'supplier_products', 'price_history', 'lots', 'lot_movements',
                             'coupons', 'trip_cash_entries', 'collections', 'outside_purchases', 'returns', 'trip_expenses',
                             'order_payments', 'settlements', 'settlement_events',
                             'supplier_ledger', 'delivery_man_ledger', 'extra_cash_ledger'] LOOP
        EXECUTE format('CREATE POLICY partner_reads ON %I FOR SELECT USING (partner_id = (SELECT app.partner_pid()))', t);
    END LOOP;

    -- Partner and staff: orders and customers, and what the order form needs.
    FOREACH t IN ARRAY ARRAY['areas', 'slots', 'categories', 'products', 'customers', 'orders', 'order_items', 'order_events', 'customer_ledger', 'trips'] LOOP
        EXECUTE format('CREATE POLICY office_reads ON %I FOR SELECT USING (partner_id = (SELECT app.office_pid()))', t);
    END LOOP;

    FOREACH t IN ARRAY ARRAY['collection_points', 'supplier_products', 'coupons', 'slots', 'categories', 'products', 'lots'] LOOP
        EXECUTE format('CREATE POLICY partner_adds ON %I FOR INSERT WITH CHECK (partner_id = (SELECT app.partner_pid()))', t);
        EXECUTE format('CREATE POLICY partner_edits ON %I FOR UPDATE USING (partner_id = (SELECT app.partner_pid())) WITH CHECK (partner_id = (SELECT app.partner_pid()))', t);
    END LOOP;
    CREATE POLICY partner_removes ON supplier_products FOR DELETE USING (partner_id = (SELECT app.partner_pid()));
    CREATE POLICY partner_adds    ON lot_movements     FOR INSERT WITH CHECK (partner_id = (SELECT app.partner_pid()));
    CREATE POLICY partner_edits   ON areas             FOR UPDATE USING (partner_id = (SELECT app.partner_pid())) WITH CHECK (partner_id = (SELECT app.partner_pid()));

    FOREACH t IN ARRAY ARRAY['customers', 'orders', 'order_items', 'order_events'] LOOP
        EXECUTE format('CREATE POLICY office_adds ON %I FOR INSERT WITH CHECK (partner_id = (SELECT app.office_pid()))', t);
    END LOOP;
    FOREACH t IN ARRAY ARRAY['customers', 'orders', 'order_items'] LOOP
        EXECUTE format('CREATE POLICY office_edits ON %I FOR UPDATE USING (partner_id = (SELECT app.office_pid())) WITH CHECK (partner_id = (SELECT app.office_pid()))', t);
    END LOOP;
    CREATE POLICY office_removes ON order_items FOR DELETE USING (partner_id = (SELECT app.office_pid()));
END $$;

CREATE POLICY members_read  ON partners FOR SELECT USING (id = (SELECT app.pid()) OR (SELECT app.role()) = 'admin');
CREATE POLICY partner_edits ON partners FOR UPDATE USING (id = (SELECT app.partner_pid())) WITH CHECK (id = (SELECT app.partner_pid()));

CREATE POLICY self_reads     ON users FOR SELECT USING (id = app.uid());
CREATE POLICY partner_reads  ON users FOR SELECT USING (partner_id = (SELECT app.partner_pid()));
CREATE POLICY staff_picks_delivery_man ON users FOR SELECT USING (partner_id = (SELECT app.office_pid()) AND role = 'delivery_man');
-- The role list stops a partner from making another partner or an admin.
CREATE POLICY partner_adds   ON users FOR INSERT WITH CHECK (partner_id = (SELECT app.partner_pid()) AND role IN ('staff', 'delivery_man', 'supplier'));
CREATE POLICY partner_edits  ON users FOR UPDATE USING (partner_id = (SELECT app.partner_pid()) AND role IN ('staff', 'delivery_man', 'supplier'))
                                                WITH CHECK (partner_id = (SELECT app.partner_pid()) AND role IN ('staff', 'delivery_man', 'supplier'));

CREATE POLICY own_keys ON idempotency_keys USING (user_id = app.uid()) WITH CHECK (user_id = app.uid());

------------------------------------------------------------------ grants

REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public, app TO yukimart_app;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO yukimart_app;
GRANT INSERT, UPDATE ON collection_points, users, slots, coupons, categories, products, supplier_products, customers,
                        orders, order_items, lots, idempotency_keys TO yukimart_app;
GRANT UPDATE ON partners, areas TO yukimart_app;
GRANT INSERT ON order_events, lot_movements TO yukimart_app;
GRANT DELETE ON supplier_products, order_items TO yukimart_app;
GRANT INSERT, UPDATE, DELETE ON sessions, cache, cache_locks TO yukimart_app;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;
GRANT  EXECUTE ON ALL FUNCTIONS IN SCHEMA app TO yukimart_app;
