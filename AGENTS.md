# trips: a personal-hub service built with Turnout

See `README.md` for how it is laid out, run and checked. It meets personal-hub's service contract
(its `docs/architecture.md`, section 7, and `contract/`); `make contract-verify` in
personal-hub checks it. Everything runs in containers (`make test`, `make lint`), and needs only
Docker. The image has the PHP extensions the service needs (pdo_pgsql, opentelemetry), and vips (`vips-tools`) for the
previews of the owner's site; CI installs it on the runner.

**This repository builds a Docker image and knows nothing of where or how it runs.** What the image accepts is
in the README ("The image"): keep it in step with the code. Which version runs, with which settings,
containers, labels and volumes, is decided in personal-hub (`services/trips.yaml`), and so is running this
checkout on the local hub (there: `make dev service=trips`).

**A release** is a GitHub release `vX.Y.Z` on `main` (`gh release create v1.2.3 --generate-notes`): it runs the
checks and publishes `tkotosz/personal-hub-trips:X.Y.Z`, once; the tag is the only version. Its notes say
when a release needs a new setting, container or event label, which then changes in personal-hub with the version.

- Hub conventions as plain code: `src/Presentation/Http/GraphQL/` (the two subgraphs, admin and public, resolvers
  running use cases; expected problems as `userErrors`, a `BrokenPipe` as a GraphQL error),
  `src/Presentation/Http/Operations/` (health, metrics), `src/Presentation/Cli/` (`db:migrate`, `plans:check`, `plans:fill`,
  `shares:renew`),
  `config/services.php` (database, clock, logger, the runs kept, the spans).
- Runs: the runs where a step threw are kept in `var/traces/` (`Traces`: no values, 200 a
  pipeline), a named volume in production (README "Failed runs"); every run and stage is a span
  (`Spans`, the container's `Observer`), nested in the request's span; the kernel's log line for a
  step that threw carries `runId` beside `traceId`. Use cases run from resolvers through
  `Pipelines::run()`, so they are kept, logged and traced as requests are. The tests keep no runs
  (`TestContainer`: `Traces => null`). The volume is listed in `personal-hub.writable-volumes` there.
- **What guests of a shared trip get** is named field by field in `GuestCopy`, of its plan in `GuestPlan`, and again in their tests. Never give them a
  read model as it is, an id of the hub, or an answer that depends on another service. Only the endpoints in
  `src/Presentation/Http/Shared/` and `Site/` are routed from outside, by their exact paths (personal-hub's
  `services/trips.yaml` and `services/site.yaml`).
- **What visitors of the owner's site get** is named the same way in `SiteTripCopy`, `SiteTrailCopy` and `SiteParts`,
  for lakes in `SiteLakeCopy`, `SiteLakesCopy` and `SiteLakeParts`, and again in `SiteCopiesTest`. `PostgresPublicPages`
  reads only `site_pages`, `site_slugs`, `site_pictures`, `site_previews`, `site_plans` and `site_lakes` (a test drops the
  other tables). Whatever a copy says comes from the days and activities that are `isLongOver()`: a number taken from
  anything else tells where the owner is now. An end that is not known (`Activity::$endedAt` is null) is never taken for an
  early one. Clock times, and how far along the way a photo was taken, are only in the copy of a trip of one day
  (`Trip::isOneDay()`, never "one day in the copy": a longer trip under way has one too); that of a longer one has no such
  key. A photo's place comes from `SiteSource::placeOf()`: it may be a point on the way of an activity that was taken away.
- **No trail is on the site without the one who made it named** (`TrailSource`): `showOnSite` refuses it, the table too, and
  `SiteTrailCopy` makes no copy of one. It is kept with the page, also while that is off the site.
- **What the owner takes away is gone from the site within that change**, without asking a service: `FindTrip::change()`,
  `FindTrail::change()` and `FindLake::change()` have the copy made anew (`SiteCopies::follow()`). Change a trip, a trail or a
  lake through these, and let a use case that takes something away ask no other service first (`ShowOnSite`:
  `KeepSettings`, and only then the services).
- **Visitors see a lap only when each of its rides `isLongOver()` and none `isOffSite`** (`SiteLakeParts::seen()`), and every
  number of a lake is made of those laps. A change of a lake or its laps calls `SiteCopies::follow()` within it, a new lake too,
  and a removal `SiteCopies::followRemoval()`: the page and the list are both made anew.
- **Who puts something on the site waits for a change of it, also while it is off** (`SitePages::rebuild()` locks the row either
  way): else a copy made before the change would be kept after it, and show what was taken away.
- **A lake gets its page under the lake's lock** (`KeepPage`): one whose `hasPage` goes meanwhile gets none.
- **When only the photos don't answer, a lake's page still follows its rides** (`FollowRides`, `SitePages::rebuildWith()`).
- **The list of the lakes has no state** (`SiteLakes`): whoever writes it asks the services first, then locks its row, and only
  then reads the lakes (`$make`). Read none of them before the lock: what was taken away in between would come back.
- **A lake's page has no card and no position** (SQL `NULL`): every list of adventures, of a release from before too, leaves out
  what has none. `PublicSubgraph` takes the id of each lake out of the list (`PublicLakeList`) before it answers.
- **Only photos the owner saw become chosen**: the app says which (`showOnSite`, `photos`). What is stored as a suggestion is
  not what they saw: the worker and every change of a trip may suggest others. And only once it is on the site (`PutOn`): a
  user error means that nothing changed.
- **The previews come after the copies.** A copy names its cover (`PublicCopy::cover()`), and the stores of the pages keep
  `site_previews` in step with it: one of another cover, or of another file, is gone with that. The worker makes the
  missing ones (`MakePreview`) only in a round without a copy or a list of the lakes to make; no failure of theirs breaks a round.
- **A clip is streamed, never read as a string** (`Clips`, not `Files`), and no answer to a player is longer than
  `ClipAnswer::PART`: it has to fit into the connection's buffers, or a few paused players stop the whole service.
- Every change of a trip or its plan moves the state of its share on, and that of a trip, a trail or a lake the state of its page on the
  site (`SiteState`, called by `PostgresTrips`, `PostgresTrails` and `PostgresLakes`). A copy counts only for the state it was
  made of.
- The service publishes and consumes no events: no outbox, no broker connection, no event labels. A
  change that needs events takes them from the service template on purpose.
- **It keeps only what the owner decided.** What an activity or a photo is comes from its service each time; only the
  recordings are kept, as reading one means reading its whole file (`Recordings`). When what is kept of one changes, count
  `PostgresRecordings::FORMAT` up: a migration can't do it, as the older release still writes after it.
- **The cover and the main photo of a day or an outing are separate choices**: none stands in for the other, in no read model
  and no copy. `mainPhotoId` is null where the owner chose none; which one is large then, the pages decide.
- A trip is changed only through `Trips::change()`, a trail through `Trails::change()`, a lake with its laps through
  `Lakes::change()`: it locks it, reads it and keeps the change. Never read one, change it and put it back: the app sends
  several changes at once.
- **A plan is changed only through `TripPlans::changePlan()`**, under the lock of its trip; use cases go through
  `FindPlan`. New files and what is read from the hub come before the lock: `FindPlan::changeAsGiven()` reads what was
  given once to find every mistake, puts the files into the hub, and reads it again under the lock. It may still be
  refused there, so a file is only ever added to the hub (`Files::put()`), never replaced.
- **A plan has one reader**: `Given` with `PlanHead` and `PlanDay`, for GraphQL, the console and the store. A new field goes
  there, into the schema's type and its input, and into `InventedPlan`, which the end-to-end test compares with what is
  read again. What is kept stays readable, for the release before too: a new field of a stored document is never one that is
  needed, and `Given::stored()` passes over what it does not know and all limits. What is accepted passes its own checks
  when it is read again (`GivenTest`).
- **The places of a way come from its GPX file and nowhere else** (`PlacesOnWay`, made by `DrawnWay::along()`). `elsewhere` of a
  kept way is null while its file does not say where its places are; only then do `points` and the positions of sights count
  as given. What writes places writes a new file (`PlannedGpx::with()`) and draws the way from that.
- **The rules for places on the track** (`MeasuredWay`, `OntoTrack`) are those of `docs/format.md` in github.com/tkotosz/gpx, where
  `gpx fix` has them too: change them in both, with the example in `tests/Support/places/`, which is the same there.
- **What the site says of a plan** is `PublicPlan` and nothing else: four fields and the moment it is no longer said.
  `StoredPlan::follow()` renews it with every change of a trip or its plan. Never say more of a trip that is still to come.
- **A planned outing becomes part of its trail** in `PlannedOutings::take()`, called by whoever measures all activities
  anyway (`ShowTrail`, `ShowAdventures`). It answers only for activities without an answer.
- What a year shows comes from `StoredPlan::trips()`, two questions to the database. No activity or photo is asked for it.
- **How far a trail is, is measured each time** (`Corridor`, `TrailProgress`), never kept or declared. The points of a
  trail are counted from its start through all of its stages (`TrailLine::points()`); those of a stage from 0.
- **A lap around a lake is kept as what was decided about it** (`Lap`): which rides it is made of, and what the owner said.
  How far, how long and where it went is asked each time. `DrawnLake` makes laps, sums, the fastest one and the way to draw in
  one place, from the activities it is given: for the owner all of them, for visitors only those they may see.
- **A lap that was a part of a ride is never taken for all of it** (`Lap::$isPart`, `FoundLap::$isLostPart`): the whole way
  leads to a door. With another outline or length it may not be found again; then it is not for visitors. The same for where
  its photos were taken (`SiteLakeCopy::placeOf()`).
- **The rule for a lap is `LapFinder` with `Shore`**, and looks for the stretch of a ride that closes, as a lake is often
  ridden around on the way to somewhere else. Its limits and the order in which parts of a ride are tried were found on real
  routes, which are not in this repository: another order finds other parts. Don't change one without trying it on real ones.
  Each ride is read once for where it went (`LineBox`), and compared point by point only with the lakes it may be near.
- **A new lap is kept in `TakeLaps`**, called by whoever has all activities anyway (`ShowLakes`, `SaveLake`). It is looked for
  outside the lake's lock and kept under it, and only if the lake still has the loop it was looked for with and none of its
  rides is in a lap by now: the page and the worker ask at the same moment. What the owner said about a lap is never
  touched by it. Another outline or length takes away only the laps nothing was said about. A lap that lost a ride holds
  none of its others back (`Lake::withoutLapsThatLostARide()`), and goes only for a lap that has one of them (`withNewLap()`).
- **What is on the site is of one of three kinds** (`AdventureKind`). Tell them apart with a `match` without a `default`: a
  lake taken for a trip empties its page.
- The platform's services are asked only through `Activities` and `Photos`. One that does not answer as expected is a
  `SourceUnavailable`, and nothing is shown or changed; only missing recordings leave a trip without its heights.
- **A page asks for all it needs before it waits.** What `Photos` is asked comes as an `Asked`: the question is on its way,
  `answer()` waits for it. That works as all services are asked with one HTTP client (`config/services.php`). Never ask in
  a loop over days, outings or photos. `ManyPhotosTest` counts the questions for 600 photos.
- **A photo has no picture with it**, only where it is (`thumbnailPath`). The pictures themselves take seconds
  (`Photos::thumbnails()`): only copies for others read them (`ReadThumbnails`), and a query that selects `thumbnail`.
- Ids that go into a query as text are `HubId`s, which hold no quotes.
- **This repository is public:** tests, examples, commit messages and pull requests use invented trips, trails, places
  and dates. No log line says where a trip went, and no exception, as those are logged: `HubFiles::put()` leaves out the
  address, which has the name of the file. The files trails are made from are never in it.
- Layers: `src/Domain/` (the model, the interfaces of what it needs), `src/Application/<UseCase>/`
  (a use case: a command in, a domain result or domain errors out; `Data/`, `Component/`,
  `Error/`, and `ReadModel/` for one that only reads), `src/Infrastructure/` (adapters of the
  domain's interfaces and of the read models, listed in the adapters' phpat rule), and the ways in,
  `src/Presentation/Http/` and `src/Presentation/Cli/`. Dependencies point inward, checked by
  PHPStan (`tests/Architecture/Layers.php`, phpat): what the inner layers may use is listed;
  a package or PHP class a layer needs is added there, on purpose.
- The application over HTTP is one pipeline (`src/Presentation/Http/Api.php`): endpoints named in
  `Pipeline::choose(...)` by class, listed by hand, then what is left answered. Nothing is found
  by scanning: an endpoint answers requests only once `Api` names it. Console commands are listed
  by hand in `src/Presentation/Cli/Cli.php`.
- An endpoint, a use case, a command, and a flow several share, is a class making its pipeline:
  the flow returned by `__invoke()`, its `@return` naming the errors it can give, its steps named
  by class (`->pipe(MakeTrip::class)`). The kernel has the container make every class named; a
  class's dependencies go in its own constructor, never passed along.
- A console command is marked `#[Command('group:name', …)]`: from its input class (constructor
  parameters marked `#[Argument]` / `#[Option]`) to an `Outcome`, every error answered
  (`SomethingBroke` last).
- Steps are small classes with typed `__invoke()`. A domain error is a value returned, never an
  exception thrown.
- A value with a rule is a value object (`Name`: a private constructor, `from()` giving the
  value or a domain error, `asString()`, `equals()`); what holds one holds a valid one. Every
  dependency is required: no optional constructor argument with a default object.
- PHP's functions that fail by returning `false` are called as their `Safe\` versions
  (`use function Safe\fopen;`); PHPStan reports one that isn't. An adapter catches Safe's
  exceptions and throws what its interface promises. Where `false` is an answer, PHP's own
  function stays, the rule silenced on that line with the reason.
- The container builds classes from their constructors. `config/services.php` defines only what
  it can't build: an interface's class, a class built from settings.
- Tests, five kinds, one example of each to copy (README "Testing"):
  - business rules only as scenarios in `features/` (Behat, the `application` suite: the use
    cases on the application's container with the in-memory adapters, `tests/TestContainer.php`),
    in the business's words; one feature and one context per use case (`tests/Application/`),
    shared contexts for steps more than one feature uses, the last use case's result in
    `LastResult`, every context listed in `behat.php`; no base contexts; contexts take services as
    typed step or constructor parameters (Behat autowires them; no container lookups in steps),
    check with `webmozart/assert`;
  - unit tests (`tests/Unit/`) for a component's edges;
  - a port test for each endpoint and command (`tests/Ports/`): the translation only, the use
    case replaced by a stand-in (`StandIn::giving(...)`, `Pipelines::with([UseCase::class => ...])`):
    the command it received, and each result and error answered;
  - a contract test for each interface the application tests fake (`tests/Contract/`): the same
    cases for the in-memory and the real adapter, through a data provider;
  - end to end (`tests/EndToEnd/`): a few, through the booted kernel.
  A behavior is tested at one level only. The conventions are tested too
  (`tests/Architecture/ConventionsTest.php`, PHPUnit): every context is listed in `behat.php`,
  every endpoint is named in `Api` and every command in `Cli`; a failure names the line to write.
  A service that drops a convention deletes its test.
- `composer.lock` is committed. CI (`.github/workflows/ci.yml`) installs from it and audits it
  (`composer audit --locked`), weekly too. Composer runs on the host (it needs git for the VCS
  repositories): `composer require … --ignore-platform-req=ext-opentelemetry
  --ignore-platform-req=ext-pdo_pgsql`.
- Check every change with `make test` (Behat, PHPUnit) and `make lint` (PHPStan level max,
  strict rules, the layers; PHPCS: PSR-12, and classes imported with `use`, root-namespace ones
  too: `use RuntimeException;`, never `\RuntimeException`; `vendor/bin/phpcbf` fixes what it
  reports, long lines are wrapped by hand).

## Finding your way

Read the service's shape and its runs as text before opening files (`vendor/bin/turnout`, on the
host after `composer install`, or in the dev container: `docker compose -f compose.test.yaml run --rm trips-lint
vendor/bin/turnout …`; on the host, PHP warns that the opentelemetry
extension is missing: harmless here):

- `vendor/bin/turnout map`: every route and console command, one block each: its stages with
  their file and line, the errors each stage gives, what answers them, and `⚡` on a stage that may
  throw. `turnout map <text>` shows only the routes and commands whose name, path or class holds
  the text; `--no-files` leaves the files out. Each GraphQL endpoint is one route: the use cases its
  resolvers run are in `AdminSubgraph`, `LakeResolvers`, `PlanResolvers` and `PublicSubgraph` (`src/Presentation/Http/GraphQL/`).
- `vendor/bin/turnout runs`: the runs kept in `var/traces/`, newest first, one line each: when,
  the label, the outcome (a value, which error, or broken) and the stage that broke. `--failed`
  shows the failed runs only.
- `vendor/bin/turnout run <id>`: one run, stage by stage, nested stages indented, each with its
  rail and its time, and where a stage threw, the exception with its file and line. Production
  keeps no values.
- `runs` and `run` take `--traces <folder>` for runs copied from elsewhere: production's, copied
  by personal-hub's `bin/run-fetch` (README "Failed runs"). A log line's `runId` names the run.
- `vendor/bin/turnout view`: the same on boards, in the browser, for a person to look at.

## Pitfalls

Each with what to do instead. Add one when you find it; one fixed in Turnout or the SDK leaves the
list.

- Behat: one step text has one definition, whatever its keyword. A method marked `#[Given]` and
  `#[When]` with the same text is defined twice and fails every scenario; give it one of them, or
  two different texts ("the owner corrected", "the owner corrects").
- PHPStan reads no `@param` PHPDoc on an arrow function, so a handler typed there loses what the
  PHPDoc said (`Invalid<InvalidName>` read as `Invalid`). A handler taking `Invalid<X>`, or
  anything only PHPDoc can say, is a class with a typed `__invoke()`, or a named function.
- `Pipeline::validateAll()` gives each part's value with its type widened: a part giving a
  `non-empty-string` arrives as `string`. The step after it takes the wider type, and checks the
  value again where the narrower one matters (a value object's `from()`).
- The container builds a use case's steps when `Pipelines::run()` resolves it, before its run
  starts: a dependency that can't be built (the database not there when `PDO` is made) throws from
  `Pipelines::run()`, and no run of the use case is kept. Over HTTP the request's run is kept (the
  GraphQL stage broke).
- vips differs between the image and CI's Ubuntu: `vips thumbnail` takes `--export-profile` on both, `--output-profile`
  only on the newer one.
