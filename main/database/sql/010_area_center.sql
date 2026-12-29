-- The heart of an area: where its delivery man collects the goods. Only the admin sets it
-- (the guard trigger on areas lets a partner change nothing but the delivery cost).
ALTER TABLE areas ADD COLUMN center_lat double precision CHECK (center_lat BETWEEN -90 AND 90),
                  ADD COLUMN center_lng double precision CHECK (center_lng BETWEEN -180 AND 180);
