-- A trip of one day tells its times, and where along the way its photos are. The copies there are, are made anew soon:
-- with that.
UPDATE trip_shares SET copied_state = NULL;
UPDATE site_pages SET copied_state = NULL WHERE is_on = 1;
