-- The trips everyone with the address can see, each with the copy those guests get.
CREATE TABLE trip_shares (
    trip uuid PRIMARY KEY REFERENCES trips (id) ON DELETE CASCADE,
    address text NOT NULL UNIQUE,
    -- 1 or 0
    with_photos integer NOT NULL,
    with_notes integer NOT NULL,
    shared_at timestamptz NOT NULL,
    -- goes up with every change of the trip or of what is shown
    state integer NOT NULL,
    -- the copy: null until it is made; what it was made of, and when
    content text,
    -- a JSON object: the files of its large pictures by the names guests know
    pictures text,
    copied_state integer,
    copied_at timestamptz,
    -- when it was last tried to make it anew
    tried_at timestamptz
);
