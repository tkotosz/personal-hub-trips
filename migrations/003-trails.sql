-- The trails the owner put in: long ways done in many outings.
CREATE TABLE trails (
    id uuid PRIMARY KEY,
    name text NOT NULL,
    -- ON_FOOT or BY_BIKE
    kind text NOT NULL,
    time_zone text NOT NULL,
    text text NOT NULL,
    -- how long those who made it say it is
    official_meters integer,
    -- the photo the owner chose as the cover
    cover text,
    created_at timestamptz NOT NULL
);

-- Where each goes, from its file: {"stages": [{"number", "name", "meters", "points": [[latitude, longitude, height]]}],
-- "stamps": [{"name", "latitude", "longitude", "point"}]}. Only read when a trail is looked at.
CREATE TABLE trail_lines (
    trail uuid PRIMARY KEY REFERENCES trails (id) ON DELETE CASCADE,
    line text NOT NULL
);

-- The activities the owner said yes or no to.
CREATE TABLE trail_answers (
    trail uuid NOT NULL REFERENCES trails (id) ON DELETE CASCADE,
    activity text NOT NULL,
    -- 1 or 0
    is_part integer NOT NULL,
    note text NOT NULL,
    -- the photos it shows: a JSON array of ids; null while none were suggested
    photos text,
    -- how many photos it had when these were suggested; null when the owner chose them
    suggested_from integer,
    PRIMARY KEY (trail, activity)
);
