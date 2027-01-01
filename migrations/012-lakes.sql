-- Lakes worth riding around. Outline and way are simplified when they are saved: to loop / 4000, between 5 and 30 meters.
CREATE TABLE lakes (
    id uuid PRIMARY KEY,
    name text NOT NULL,
    loop_meters integer NOT NULL,
    time_zone text NOT NULL,
    text text NOT NULL,
    -- 1 or 0: whether "Around X" is a thing of its own
    has_page integer NOT NULL,
    -- the place to visit in explore
    spot text,
    -- JSON arrays of encoded lines: closed rings of the water its loop goes around, and the way suggested ([]: none)
    outline text NOT NULL,
    way text NOT NULL,
    created_at timestamptz NOT NULL
);

-- A ride, or rides on days in a row, around a lake: found by the hub or added by the owner. Its numbers are never kept.
CREATE TABLE lake_laps (
    id uuid PRIMARY KEY,
    lake uuid NOT NULL REFERENCES lakes (id) ON DELETE CASCADE,
    -- a JSON array of ids, the first ride first
    activities text NOT NULL,
    -- 0: the owner said that it was none
    is_lap integer NOT NULL,
    is_by_hand integer NOT NULL,
    -- 1: it is a part of a longer ride. The rest of that ride is not for visitors, whatever outline the lake gets
    is_part integer NOT NULL,
    -- empty: it has the name of its first ride
    title text NOT NULL,
    -- why it does not count as the fastest; null: it may be
    not_fastest text,
    -- a JSON array of the chosen ones; null: none
    photos text
);
CREATE INDEX lake_laps_lake ON lake_laps (lake);

-- A lake's page is on the site as a trip or a trail is.
ALTER TABLE site_pages ADD COLUMN lake uuid REFERENCES lakes (id) ON DELETE CASCADE;
ALTER TABLE site_pages DROP CONSTRAINT site_pages_check;
ALTER TABLE site_pages ADD CONSTRAINT site_pages_one
    CHECK (num_nonnulls(trip, trail, lake) = 1 AND adventure = COALESCE(trip, trail, lake));

-- The list as visitors get it: one row, locked by whoever writes it before anything else is read. The public API reads
-- `content` only while is_on = 1.
CREATE TABLE site_lakes (
    is_only integer PRIMARY KEY DEFAULT 1 CHECK (is_only = 1),
    title text NOT NULL,
    text text NOT NULL,
    is_on integer NOT NULL,
    content text,
    -- as site_sources.source
    source text,
    -- null when it has to be made anew
    copied_at timestamptz
);
INSERT INTO site_lakes (title, text, is_on) VALUES ('Lakes', '', 0);
