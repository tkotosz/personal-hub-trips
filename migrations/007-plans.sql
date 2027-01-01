-- What the owner planned for a trip, as documents: PlanHead and PlanDay say what is in them.
CREATE TABLE trip_plans (
    trip uuid PRIMARY KEY REFERENCES trips (id) ON DELETE CASCADE,
    -- a JSON object: the plan of the trip as a whole
    plan text NOT NULL
);

-- By the number of the day, so a trip that moves takes them along. One the trip no longer has is kept.
CREATE TABLE trip_plan_days (
    trip uuid NOT NULL REFERENCES trip_plans (trip) ON DELETE CASCADE,
    number integer NOT NULL,
    -- counted up with each change
    version integer NOT NULL,
    -- a JSON object
    day text NOT NULL,
    -- what a year says of it, by its chosen version: a year is read without the documents
    is_ride integer NOT NULL,
    distance_meters integer NOT NULL,
    climb_meters integer NOT NULL,
    -- a simplified line, encoded; null without one
    outline text,
    PRIMARY KEY (trip, number)
);

-- The pictures of sights, and no others: a day names them.
CREATE TABLE trip_plan_pictures (
    trip uuid NOT NULL REFERENCES trip_plans (trip) ON DELETE CASCADE,
    name text NOT NULL,
    -- WebP in Base64
    webp text NOT NULL,
    PRIMARY KEY (trip, name)
);

-- How many days off work the owner has in a year.
CREATE TABLE days_off (
    year integer PRIMARY KEY,
    allowance integer NOT NULL
);

-- What the owner's site says of trips that are still to come, and nothing else of a plan. The public API reads it.
CREATE TABLE site_plans (
    trip uuid PRIMARY KEY REFERENCES trips (id) ON DELETE CASCADE,
    name text NOT NULL,
    summary text,
    -- such as 2026-06
    month text NOT NULL,
    distance_meters integer NOT NULL,
    -- the midnight its first day begins with: from then on it is not read
    begins_at timestamptz NOT NULL
);
