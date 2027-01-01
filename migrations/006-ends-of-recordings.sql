-- When each recording ended, also where it does not say where it was. Null in those kept before: they are read again (the
-- format in `PostgresRecordings`).
ALTER TABLE recordings ADD COLUMN ended_at timestamptz;

-- The copies there are, are made anew soon: with that, and with the weather rounded.
UPDATE site_pages SET copied_state = NULL WHERE is_on = 1;
