-- The large photo of a day of a trip, and of an outing on a trail, where the owner chose one. In tables of their own: a
-- release that knows nothing of them writes `trip_days` and `trail_answers` anew with each change, and would lose them
-- there.
CREATE TABLE trip_main_photos (
    trip uuid NOT NULL REFERENCES trips (id) ON DELETE CASCADE,
    day text NOT NULL,
    photo text NOT NULL,
    PRIMARY KEY (trip, day)
);

CREATE TABLE trail_main_photos (
    trail uuid NOT NULL REFERENCES trails (id) ON DELETE CASCADE,
    activity text NOT NULL,
    photo text NOT NULL,
    PRIMARY KEY (trail, activity)
);
