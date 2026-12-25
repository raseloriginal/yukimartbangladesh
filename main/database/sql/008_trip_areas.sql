-- One trip can take the orders of several areas. area_id stays the first of them; the names are kept as they were
-- when the trip was sent. Which order is in which area is on the order itself.
ALTER TABLE trips ADD COLUMN area_names text;
UPDATE trips t SET area_names = a.name FROM areas a WHERE a.id = t.area_id;
ALTER TABLE trips ALTER COLUMN area_names SET NOT NULL;
