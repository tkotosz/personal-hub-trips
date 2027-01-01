-- The picture of each page on the owner's site that stands beside a link to it elsewhere. The public API reads this
-- table too. There is none while there is no cover, or no large picture of it.
CREATE TABLE site_previews (
    -- the picture it is made of: with that one it goes
    name text PRIMARY KEY REFERENCES site_pictures (name) ON DELETE CASCADE,
    -- a page has one
    adventure uuid NOT NULL UNIQUE REFERENCES site_pages (adventure) ON DELETE CASCADE,
    -- the file of the large picture it is made of
    file text NOT NULL,
    -- JPEG in Base64; null until it is made
    jpeg text,
    -- when it was last tried to make it
    tried_at timestamptz
);

-- The copies there are get theirs soon, and not only when they are an hour old.
UPDATE site_pages SET copied_state = NULL WHERE is_on = 1;
