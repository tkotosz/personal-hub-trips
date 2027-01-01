-- A release that knows nothing of `site_plans` may change a trip, when the service goes back to it. What the site said of
-- the trip is then deleted, as it would say so while the owner is away. Whoever knows the table writes it after the trip.
CREATE FUNCTION forget_site_plan() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    DELETE FROM site_plans WHERE trip = NEW.id;
    RETURN NULL;
END
$$;

CREATE TRIGGER forget_site_plan AFTER UPDATE ON trips FOR EACH ROW
    WHEN ((OLD.name, OLD.first_day, OLD.last_day, OLD.time_zone)
        IS DISTINCT FROM (NEW.name, NEW.first_day, NEW.last_day, NEW.time_zone))
    EXECUTE FUNCTION forget_site_plan();
