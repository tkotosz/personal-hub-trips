-- When each recording ended, also where it does not say where it was. Null in those kept before: their last place says it.
ALTER TABLE recordings ADD COLUMN ended_at timestamptz;

-- An empty one was kept also when the file could not be read: nobody knew then when the activity ended. They are read again.
DELETE FROM recordings WHERE places = '[]';

-- The copies there are, are made anew soon: with that, and with the weather rounded.
UPDATE site_pages SET copied_state = NULL WHERE is_on = 1;
