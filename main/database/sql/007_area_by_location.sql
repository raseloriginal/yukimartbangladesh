-- The shop asks the customer's location to find their area. The phone compares it with these outlines itself,
-- so the location is never sent or saved. Only open areas, as in app.shop_areas().
CREATE FUNCTION app.shop_boundaries() RETURNS TABLE (id bigint, boundary jsonb) LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS
$$ SELECT a.id, a.boundary FROM areas a WHERE a.id IN (SELECT s.id FROM app.shop_areas() s) ORDER BY a.id $$;

REVOKE EXECUTE ON FUNCTION app.shop_boundaries() FROM PUBLIC;
GRANT  EXECUTE ON FUNCTION app.shop_boundaries() TO yukimart_app;
