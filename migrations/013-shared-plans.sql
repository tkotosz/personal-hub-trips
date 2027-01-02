-- What guests get of a plan, besides what is in the copy itself.

-- A JSON object: the GPX files in the hub by the names guests know them by, as `pictures`.
ALTER TABLE trip_shares ADD COLUMN files text;
-- A JSON array: the pictures of the sights, day by day. Null where no plan is shown.
ALTER TABLE trip_shares ADD COLUMN sights text;

-- The copies there are, are made anew soon: with the plan.
UPDATE trip_shares SET copied_state = NULL;
