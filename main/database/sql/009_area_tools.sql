-- The admin can close an area for a while, or delete one that nobody has used yet.
ALTER TABLE areas ADD COLUMN active boolean NOT NULL DEFAULT true;

CREATE POLICY admin_deletes ON areas FOR DELETE USING ((SELECT app.role()) = 'admin');
GRANT DELETE ON areas TO yukimart_app; -- customers, orders and trips hold on to their area (foreign keys)

-- A closed area is not on the website. Prices, times, coupons, boundaries and web orders all follow this list.
CREATE OR REPLACE FUNCTION app.shop_areas() RETURNS TABLE (id bigint, name text, delivery_cost bigint, partner_id bigint, phone text, free_delivery_min bigint)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
    SELECT a.id, a.name, a.delivery_cost, a.partner_id, p.phone, p.free_delivery_min FROM areas a JOIN partners p ON p.id = a.partner_id
     WHERE a.delivery_cost IS NOT NULL AND a.active AND p.active AND app.shopping() ORDER BY a.id
$$;
