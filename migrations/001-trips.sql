-- The trips the owner made: only what they decided. Activities and photos stay in their services.
CREATE TABLE trips (
    id uuid PRIMARY KEY,
    name text NOT NULL,
    first_day text NOT NULL,
    last_day text NOT NULL,
    time_zone text NOT NULL,
    text text NOT NULL,
    -- the photo the owner chose as the cover
    cover text,
    -- the activities that are not part of it: a JSON array of ids
    left_out text NOT NULL,
    created_at timestamptz NOT NULL
);

-- The days something was decided about.
CREATE TABLE trip_days (
    trip uuid NOT NULL REFERENCES trips (id) ON DELETE CASCADE,
    day text NOT NULL,
    title text NOT NULL,
    note text NOT NULL,
    -- the photos it shows: a JSON array of ids; null while none were suggested
    photos text,
    -- how many photos the day had when these were suggested; null when the owner chose them
    suggested_from integer,
    PRIMARY KEY (trip, day)
);

CREATE TABLE trip_captions (
    trip uuid NOT NULL REFERENCES trips (id) ON DELETE CASCADE,
    photo text NOT NULL,
    caption text NOT NULL,
    PRIMARY KEY (trip, photo)
);

-- What was read once from the files of activities.
CREATE TABLE recordings (
    activity text PRIMARY KEY,
    -- read again when the activity has another one
    version text NOT NULL,
    -- JSON arrays: meters, and [second, latitude, longitude]
    heights text NOT NULL,
    places text NOT NULL
);
