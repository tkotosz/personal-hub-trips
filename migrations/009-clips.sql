-- The clips of videos, which others can play.

-- A JSON object: the files of the clips by the names guests know the videos by, as `pictures`.
ALTER TABLE trip_shares ADD COLUMN clips text;
-- The file of the clip of a video; null until it is made, and for a photo.
ALTER TABLE site_pictures ADD COLUMN clip text;

-- The copies there are, are made anew soon: with that.
UPDATE trip_shares SET copied_state = NULL;
UPDATE site_pages SET copied_state = NULL WHERE is_on = 1;
