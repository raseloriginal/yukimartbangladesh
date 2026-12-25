-- Part of the same key: what was sent with it.
ALTER TABLE idempotency_keys ADD COLUMN input text;

-- Phase 2: trips from dispatch to settlement.
-- A delivery man reaches only his own trips, and only until the partner closes them.

------------------------------------------------------------------ columns

ALTER TABLE orders ADD COLUMN finished_at timestamptz;   -- delivered or cancelled
UPDATE orders SET finished_at = updated_at WHERE status IN ('delivered', 'partially_delivered', 'cancelled');

-- The order at whose door the money was taken, so a wrong amount can be taken back exactly.
ALTER TABLE customer_ledger ADD COLUMN door_order_id bigint;
ALTER TABLE customer_ledger ADD FOREIGN KEY (partner_id, door_order_id) REFERENCES orders (partner_id, id);
CREATE INDEX ON customer_ledger (door_order_id);

ALTER TABLE returns ADD COLUMN outside boolean NOT NULL DEFAULT false;   -- left over from an outside purchase
ALTER TABLE returns ADD CHECK (outside OR point_id IS NOT NULL);
ALTER TABLE lot_movements DROP CONSTRAINT lot_movements_reason_check,
    ADD CONSTRAINT lot_movements_reason_check CHECK (reason IN ('bought', 'collected', 'handed_back', 'returned', 'outside'));
CREATE INDEX ON returns (trip_id);
CREATE INDEX ON outside_purchases (trip_id);
CREATE INDEX ON order_payments (trip_id);
CREATE INDEX ON trip_expenses (trip_id);
CREATE INDEX ON lot_movements (trip_id);
CREATE INDEX ON trips (partner_id, stage);
CREATE INDEX ON trips (delivery_man_id);

-- A wrong amount is corrected with another row, never by changing the first one.
ALTER TABLE outside_purchases DROP CONSTRAINT outside_purchases_quantity_check, DROP CONSTRAINT outside_purchases_total_paid_check,
    ADD CHECK (quantity >= 0), ADD CHECK (total_paid <> 0);
ALTER TABLE trip_expenses DROP CONSTRAINT trip_expenses_amount_check, ADD CHECK (amount <> 0);

-- He may take a submitted settlement back to correct it, until the partner confirms.
ALTER TABLE settlements DROP CONSTRAINT settlements_status_check,
    ADD CONSTRAINT settlements_status_check CHECK (status IN ('submitted', 'withdrawn', 'declined', 'confirmed'));
ALTER TABLE settlement_events DROP CONSTRAINT settlement_events_event_check,
    ADD CONSTRAINT settlement_events_event_check CHECK (event IN ('submitted', 'withdrawn', 'declined', 'confirmed'));

DO $$
DECLARE t text;
BEGIN
    FOREACH t IN ARRAY ARRAY['collections', 'outside_purchases', 'returns', 'trip_expenses', 'order_payments'] LOOP
        EXECUTE format('CREATE TRIGGER append_only BEFORE UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION app.no_change()', t);
    END LOOP;
END $$;

------------------------------------------------------------------ who the delivery man is

CREATE FUNCTION app.man_pid() RETURNS bigint LANGUAGE sql STABLE AS
$$ SELECT CASE WHEN app.role() = 'delivery_man' THEN app.pid() END $$;

CREATE FUNCTION app.my_open_trips() RETURNS bigint[] LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT coalesce(array_agg(id), '{}') FROM trips
    WHERE delivery_man_id = app.uid() AND partner_id = app.man_pid() AND stage <> 'closed' $$;

-- Products he handles now. Cost prices are open to him only for trips he is still collecting.
CREATE FUNCTION app.my_products(only_collecting boolean) RETURNS bigint[] LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    WITH mine AS (SELECT id FROM trips WHERE id = ANY (app.my_open_trips()) AND (NOT only_collecting OR stage = 'collecting'))
    SELECT coalesce(array_agg(product_id), '{}') FROM (
        SELECT i.product_id FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.trip_id IN (SELECT id FROM mine)
        UNION SELECT product_id FROM collections WHERE trip_id IN (SELECT id FROM mine)
        UNION SELECT product_id FROM outside_purchases WHERE trip_id IN (SELECT id FROM mine)
    ) x $$;

CREATE FUNCTION app.my_customers() RETURNS bigint[] LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT coalesce(array_agg(DISTINCT customer_id), '{}') FROM orders WHERE trip_id = ANY (app.my_open_trips()) $$;

------------------------------------------------------------------ the delivery man's rows

CREATE POLICY man_reads ON trips FOR SELECT USING (delivery_man_id = app.uid() AND partner_id = (SELECT app.man_pid()));
CREATE POLICY man_moves ON trips FOR UPDATE USING (id = ANY ((SELECT app.my_open_trips())::bigint[]))
    WITH CHECK (delivery_man_id = app.uid() AND stage <> 'closed');

DO $$
DECLARE t text;
BEGIN
    -- Names, places and selling prices.
    FOREACH t IN ARRAY ARRAY['areas', 'products', 'collection_points'] LOOP
        EXECUTE format('CREATE POLICY man_reads ON %I FOR SELECT USING (partner_id = (SELECT app.man_pid()))', t);
    END LOOP;
    FOREACH t IN ARRAY ARRAY['orders', 'trip_cash_entries', 'collections', 'outside_purchases', 'returns', 'trip_expenses',
                             'order_payments', 'settlements', 'settlement_events', 'lot_movements'] LOOP
        EXECUTE format('CREATE POLICY man_reads ON %I FOR SELECT USING (trip_id = ANY ((SELECT app.my_open_trips())::bigint[]))', t);
    END LOOP;
    FOREACH t IN ARRAY ARRAY['collections', 'outside_purchases', 'returns', 'trip_expenses', 'order_payments', 'lot_movements', 'supplier_ledger', 'customer_ledger'] LOOP
        EXECUTE format('CREATE POLICY man_adds ON %I FOR INSERT WITH CHECK (user_id = app.uid() AND partner_id = (SELECT app.man_pid()) AND trip_id = ANY ((SELECT app.my_open_trips())::bigint[]))', t);
    END LOOP;
END $$;

CREATE POLICY man_edits ON orders FOR UPDATE USING (trip_id = ANY ((SELECT app.my_open_trips())::bigint[]))
    WITH CHECK (trip_id = ANY ((SELECT app.my_open_trips())::bigint[]));
CREATE POLICY man_reads ON order_items FOR SELECT USING (partner_id = (SELECT app.man_pid()) AND EXISTS (SELECT 1 FROM orders o WHERE o.id = order_id));
CREATE POLICY man_edits ON order_items FOR UPDATE USING (partner_id = (SELECT app.man_pid()) AND EXISTS (SELECT 1 FROM orders o WHERE o.id = order_id));
CREATE POLICY man_adds  ON order_events FOR INSERT WITH CHECK (user_id = app.uid() AND partner_id = (SELECT app.man_pid()) AND EXISTS (SELECT 1 FROM orders o WHERE o.id = order_id));

CREATE POLICY man_reads ON customers FOR SELECT USING (id = ANY ((SELECT app.my_customers())::bigint[]));
CREATE POLICY man_edits ON customers FOR UPDATE USING (id = ANY ((SELECT app.my_customers())::bigint[]));
CREATE POLICY man_reads ON customer_ledger FOR SELECT USING (customer_id = ANY ((SELECT app.my_customers())::bigint[]));

CREATE POLICY man_reads ON supplier_products FOR SELECT USING (partner_id = (SELECT app.man_pid()) AND product_id = ANY ((SELECT app.my_products(true))::bigint[]));
CREATE POLICY man_reads ON lots FOR SELECT USING (partner_id = (SELECT app.man_pid()) AND product_id = ANY ((SELECT app.my_products(false))::bigint[]));
CREATE POLICY man_edits ON lots FOR UPDATE USING (partner_id = (SELECT app.man_pid()) AND product_id = ANY ((SELECT app.my_products(false))::bigint[]));
CREATE POLICY man_adds  ON lots FOR INSERT WITH CHECK (partner_id = (SELECT app.man_pid()) AND source = 'outside_return' AND created_by = app.uid() AND product_id = ANY ((SELECT app.my_products(false))::bigint[]));

CREATE POLICY man_adds  ON settlements FOR INSERT WITH CHECK (status = 'submitted' AND trip_id = ANY ((SELECT app.my_open_trips())::bigint[]));
CREATE POLICY man_edits ON settlements FOR UPDATE USING (trip_id = ANY ((SELECT app.my_open_trips())::bigint[])) WITH CHECK (status IN ('submitted', 'withdrawn'));
CREATE POLICY man_adds  ON settlement_events FOR INSERT WITH CHECK (user_id = app.uid() AND event IN ('submitted', 'withdrawn') AND trip_id = ANY ((SELECT app.my_open_trips())::bigint[]));

-- Row rules cannot limit columns, so this does.
CREATE FUNCTION app.man_changes_only() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF app.role() = 'delivery_man' AND (to_jsonb(NEW) - TG_ARGV::text[]) <> (to_jsonb(OLD) - TG_ARGV::text[]) THEN
        RAISE insufficient_privilege;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER man_limits BEFORE UPDATE ON trips       FOR EACH ROW EXECUTE FUNCTION app.man_changes_only('stage', 'updated_at');
CREATE TRIGGER man_limits BEFORE UPDATE ON orders      FOR EACH ROW EXECUTE FUNCTION app.man_changes_only('status', 'final_total', 'cancel_reason', 'lat', 'lng', 'finished_at', 'updated_at');
CREATE TRIGGER man_limits BEFORE UPDATE ON order_items FOR EACH ROW EXECUTE FUNCTION app.man_changes_only('taken');
CREATE TRIGGER man_limits BEFORE UPDATE ON customers   FOR EACH ROW EXECUTE FUNCTION app.man_changes_only('lat', 'lng', 'updated_at');
CREATE TRIGGER man_limits BEFORE UPDATE ON lots        FOR EACH ROW EXECUTE FUNCTION app.man_changes_only('remaining', 'remaining_cost');

------------------------------------------------------------------ the office

CREATE POLICY office_dispatches ON trips FOR INSERT WITH CHECK (partner_id = (SELECT app.office_pid()) AND created_by = app.uid() AND stage = 'collecting');
CREATE POLICY partner_edits     ON trips FOR UPDATE USING (partner_id = (SELECT app.partner_pid())) WITH CHECK (partner_id = (SELECT app.partner_pid()));
CREATE POLICY office_opens      ON trip_cash_entries FOR INSERT WITH CHECK (partner_id = (SELECT app.office_pid()) AND user_id = app.uid() AND user_role = app.role() AND kind = 'opening');
CREATE POLICY partner_adds      ON trip_cash_entries FOR INSERT WITH CHECK (partner_id = (SELECT app.partner_pid()) AND user_id = app.uid() AND user_role = 'partner');
CREATE POLICY partner_decides   ON settlements FOR UPDATE USING (partner_id = (SELECT app.partner_pid())) WITH CHECK (partner_id = (SELECT app.partner_pid()) AND status IN ('declined', 'confirmed'));

DO $$
DECLARE t text;
BEGIN
    FOREACH t IN ARRAY ARRAY['settlement_events', 'customer_ledger', 'supplier_ledger', 'delivery_man_ledger', 'extra_cash_ledger'] LOOP
        EXECUTE format('CREATE POLICY partner_adds ON %I FOR INSERT WITH CHECK (partner_id = (SELECT app.partner_pid()) AND user_id = app.uid())', t);
    END LOOP;
END $$;

GRANT INSERT, UPDATE ON trips, settlements TO yukimart_app;
GRANT INSERT ON trip_cash_entries, collections, outside_purchases, returns, trip_expenses, order_payments, settlement_events,
                customer_ledger, supplier_ledger, delivery_man_ledger, extra_cash_ledger TO yukimart_app;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;
GRANT  EXECUTE ON ALL FUNCTIONS IN SCHEMA app TO yukimart_app;
