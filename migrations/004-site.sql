-- What is on the owner's site. The public API reads these three tables and nothing else.

-- A page for each trip or trail that is or was on the site.
CREATE TABLE site_pages (
    -- the id of the trip or the trail: with that one the page goes
    adventure uuid PRIMARY KEY,
    trip uuid REFERENCES trips (id) ON DELETE CASCADE,
    trail uuid REFERENCES trails (id) ON DELETE CASCADE,
    -- 1 or 0: one that was taken off keeps its slug
    is_on integer NOT NULL,
    -- the last part of its address
    slug text NOT NULL,
    -- 1 or 0
    with_notes integer NOT NULL,
    published_at timestamptz NOT NULL,
    -- what the names of its pictures are made with: another one each time it is put on
    picture_key text NOT NULL,
    -- who made the trail, and their website; null for a trip. Kept while it is off the site
    source_name text,
    source_url text,
    -- goes up with every change of the trip or the trail, and of what is shown
    state integer NOT NULL,
    -- the copy: null until it is made, while it has nothing to show, and when it is off. What a list of adventures needs,
    -- and what the page needs, as JSON
    card text,
    content text,
    -- where it is in the list: the highest one first
    position text,
    -- what the copy was made of, and when; null when it has to be made anew
    copied_state integer,
    copied_at timestamptz,
    -- when it was last tried to make it anew
    tried_at timestamptz,
    CHECK (adventure = COALESCE(trip, trail) AND (trip IS NULL OR trail IS NULL)),
    -- no trail is on the site without the one who made it named
    CHECK (is_on = 0 OR trail IS NULL OR source_name IS NOT NULL),
    CHECK ((source_name IS NULL) = (source_url IS NULL))
);

-- Every slug there ever was: it leads to its page, also after the page got another one, and is never given to another.
CREATE TABLE site_slugs (
    slug text PRIMARY KEY,
    -- null when the trip or the trail was removed
    adventure uuid REFERENCES site_pages (adventure) ON DELETE SET NULL DEFERRABLE INITIALLY DEFERRED
);

-- The pictures of the photos in the copies, and no other.
CREATE TABLE site_pictures (
    -- 32 hexadecimal characters nobody can guess
    name text PRIMARY KEY,
    adventure uuid NOT NULL REFERENCES site_pages (adventure) ON DELETE CASCADE,
    -- WebP in Base64
    thumbnail text NOT NULL,
    -- the file of the large one; null until it is made
    file text
);
CREATE INDEX site_pictures_adventure ON site_pictures (adventure);

-- Not public: what the services said about the activities and the photos when a copy was made. With it a copy is made
-- anew at once when the owner changes something, also while those services are down.
CREATE TABLE site_sources (
    adventure uuid PRIMARY KEY REFERENCES site_pages (adventure) ON DELETE CASCADE,
    source text NOT NULL
);
