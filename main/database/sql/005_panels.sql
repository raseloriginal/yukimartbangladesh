-- Phase 4: the supplier's read-only panel, and the admin who adds partners and draws areas.

------------------------------------------------------------------ the supplier

CREATE FUNCTION app.supplier_point() RETURNS bigint LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT point_id FROM users WHERE id = app.uid() AND app.role() = 'supplier' $$;

CREATE POLICY supplier_reads ON supplier_ledger   FOR SELECT USING (point_id = (SELECT app.supplier_point()));
CREATE POLICY supplier_reads ON supplier_products FOR SELECT USING (point_id = (SELECT app.supplier_point()));

-- The products table also holds the selling price, so it stays closed to suppliers. This gives the names only.
CREATE FUNCTION app.supplier_goods() RETURNS TABLE (id bigint, name text, unit text, photo text, active boolean)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT p.id, p.name, p.unit, p.photo, p.active FROM products p WHERE p.id IN (
        SELECT product_id FROM supplier_products WHERE point_id = app.supplier_point()
        UNION SELECT product_id FROM supplier_ledger WHERE point_id = app.supplier_point())
$$;

------------------------------------------------------------------ the admin: partners, their logins, and areas. Nothing else.

CREATE POLICY admin_adds  ON partners FOR INSERT WITH CHECK ((SELECT app.role()) = 'admin');
CREATE POLICY admin_edits ON partners FOR UPDATE USING ((SELECT app.role()) = 'admin') WITH CHECK ((SELECT app.role()) = 'admin');

CREATE POLICY admin_reads ON users FOR SELECT USING ((SELECT app.role()) = 'admin' AND role = 'partner');
CREATE POLICY admin_adds  ON users FOR INSERT WITH CHECK ((SELECT app.role()) = 'admin' AND role = 'partner');
CREATE POLICY admin_edits ON users FOR UPDATE USING ((SELECT app.role()) = 'admin' AND role = 'partner')
                                       WITH CHECK ((SELECT app.role()) = 'admin' AND role = 'partner');

CREATE POLICY admin_reads ON areas FOR SELECT USING ((SELECT app.role()) = 'admin');
CREATE POLICY admin_adds  ON areas FOR INSERT WITH CHECK ((SELECT app.role()) = 'admin');
CREATE POLICY admin_edits ON areas FOR UPDATE USING ((SELECT app.role()) = 'admin') WITH CHECK ((SELECT app.role()) = 'admin');

-- Printed QR codes hold the link, so not even the admin can change it.
CREATE FUNCTION app.slug_stays() RETURNS trigger LANGUAGE plpgsql AS
$$ BEGIN RAISE EXCEPTION 'the link of a shop never changes'; END $$;
CREATE TRIGGER slug_stays BEFORE UPDATE ON partners FOR EACH ROW WHEN (NEW.slug <> OLD.slug) EXECUTE FUNCTION app.slug_stays();

-- "offline" is a page now.
ALTER TABLE partners DROP CONSTRAINT slug_not_reserved, ADD CONSTRAINT slug_not_reserved CHECK (slug NOT IN
    ('login', 'logout', 'admin', 'partner', 'trip', 'supplier', 'api', 'up', 'storage', 'build', 'images', 'offline'));

GRANT INSERT ON partners, areas TO yukimart_app;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;
GRANT  EXECUTE ON FUNCTION app.supplier_point(), app.supplier_goods() TO yukimart_app;
