-- Where the partner's office is. Only the admin sets it
-- (the guard trigger on partners lets a partner change nothing but the free delivery minimum).
ALTER TABLE partners ADD COLUMN office_lat double precision CHECK (office_lat BETWEEN -90 AND 90),
                     ADD COLUMN office_lng double precision CHECK (office_lng BETWEEN -180 AND 180);
