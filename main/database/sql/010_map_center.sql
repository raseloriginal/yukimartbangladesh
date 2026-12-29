-- The one point the admin measures every area from. A single row, for the admin only.
CREATE TABLE map_center (
    one boolean PRIMARY KEY DEFAULT true CHECK (one),
    lat double precision NOT NULL CHECK (lat BETWEEN -90 AND 90),
    lng double precision NOT NULL CHECK (lng BETWEEN -180 AND 180)
);
ALTER TABLE map_center ENABLE ROW LEVEL SECURITY;
CREATE POLICY admin_only ON map_center USING ((SELECT app.role()) = 'admin') WITH CHECK ((SELECT app.role()) = 'admin');
GRANT SELECT, INSERT, UPDATE ON map_center TO yukimart_app;
