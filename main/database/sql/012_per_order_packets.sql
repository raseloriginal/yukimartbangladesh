-- Loose goods such as rice are weighed out for each order when they are collected. The admin ticks which.
ALTER TABLE catalogue ADD COLUMN per_order boolean NOT NULL DEFAULT false;
ALTER TABLE products ADD COLUMN per_order boolean NOT NULL DEFAULT false; -- follows the admin's list

CREATE OR REPLACE FUNCTION app.follow_catalogue() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE c catalogue;
BEGIN
    SELECT * INTO c FROM catalogue WHERE id = NEW.catalogue_id;
    NEW.name := c.name;
    NEW.unit := c.unit;
    NEW.photo := c.photo;
    NEW.per_order := c.per_order;
    NEW.active := NEW.assigned AND c.active AND NEW.selling_price IS NOT NULL;
    RETURN NEW;
END $$;
