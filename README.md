# trips

A [personal-hub](https://github.com/tkotosz/personal-hub) app built with the
[Turnout](https://turnout.readthedocs.io/) framework: the owner's adventures. **Trips** of several days, each on one page
with its days, activities, places, weather and photos; and long **trails** done in many outings, each on one page with how
far it is, what was done and what is ahead.

- **A trip is a name and its days.** The owner may write a text about it, a title and a note for each day, and a
  caption under a photo; choose the photos and the cover; and leave out an activity.
- **What is kept** is only that. The activities and the photos are asked from the services `activities` and `photos`
  each time a trip is opened, so a new name or a new photo shows at once.
- **A trail** is a name, a line from a GPX file, and the activities the owner said are part of it. How far it is, is
  measured. See "How far a trail is".
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): `trips`, `trip(id)` (everything its page shows, in
  one answer), and `createTrip`, `changeTrip`, `changeTripDay`, `chooseTripPhotos`, `captionTripPhoto`,
  `leaveOutTripActivity`, `shareTrip`, `stopSharingTrip`, `removeTrip`; `trail(id)`, and `createTrail`, `changeTrail`,
  `drawTrail`, `answerTrailActivity`, `noteTrailOuting`, `chooseTrailPhotos`, `removeTrail`; `adventures`, trips and trails
  in one list; `showOnSite`, `takeOffSite` for both.
- **For guests of a shared trip**, reached from outside: `GET /trip/<address>/data` (JSON),
  `GET /trip/<address>/photos/<name>` (WebP) and `GET /trip/<address>/photos/<name>/clip` (MP4). See "Sharing".
- **For visitors of the owner's site**: public GraphQL at `/graphql/public` (`schema/public.graphql`), asked by the
  platform's gateway for visitors: `publicAdventures`, `publicAddress`, `publicTrip`, `publicTrail`. And, reached from
  outside, `GET /pictures/<name>/small` and `/large` (WebP), `/preview` (JPEG) and `/clip` (MP4). See "On the owner's site".
- **No events:** it publishes and consumes none, so there is no outbox and no broker connection.
- `GET /health`, `GET /metrics` (`trips_trips`, `trips_trails`, `trips_shared`, `trips_on_site`, `trips_recordings`); JSON logs,
  traces, migrations in the `-migrate` container, as personal-hub's service contract asks. Kept in its own database.
- **Failed runs** kept to replay, a span for every Turnout run and stage, `runId` in the log line
  of a step that threw: see below.

## How a day is made

- **Which day:** by the trip's own time zone, set when it is made. An activity belongs to the day it started, a photo
  to the day it was taken.
- **Its title, sport and weather** are those of its longest activity, the one that went the farthest; the title until
  the owner writes one. A day without an activity has none of them.
- **Its numbers** add up all its activities. Virtual rides are never part of a trip.
- **New towns and summits** are those reached for the first time, as the service explore knows them. Those of an
  activity it has not looked up yet come later.
- **Photos:** the hub suggests up to six a day, evenly from what was taken at least two minutes apart, without videos.
  It suggests again when a day has other photos than before, until the owner chooses. This happens when the trip is
  opened, as nobody tells this service that new photos came.
- **Large pictures** are asked for when photos are suggested or chosen. The service photos makes them in the
  background.
- **Clips** of the videos among them are asked for in the same step. See "Videos".
- **A photo without a position** is put where the activity was at that time. Outside an activity it is in the day, but
  not on the map. One that no longer exists is left out.
- **The heights** of an activity (100 places, the same distance apart), its places by time and when it ended are read from
  its recording once and kept, until the activity has another recording, or a release keeps something else of
  it (`PostgresRecordings::FORMAT`). While a recording cannot be read, nothing is kept, and the trip is shown without its
  heights.

Changes to a trip wait for each other (a lock on its row), so two at once never undo each other.

## How far a trail is

- **Its line** comes from a GPX file in the hub's files, in this service's own folder (`trips/`). Each track is a stage, with
  its `<number>` and `<name>`; every point needs a height, and a gap between two parts of a track counts as way. Each waypoint
  with a name is a stamping point. The line is kept as points about 100 meters apart. `drawTrail` gives a trail another file, for when its way was changed: the outings stay and
  are measured on the new line.
- **What counts:** a part of the trail once an outing came within 150 meters of it. A stage is done from 80% on, and then
  counts in full. A stamp is reached within 150 meters.
- **Which activities are part of it** only the owner says (`answerTrailActivity`): a round trip can share half of its way
  with a trail and mean something else. The page asks about every activity of the right kind (on foot, or by bike) that was
  on a kilometer of the trail or more. It is a likely one when half of its own way was on the trail.
- **The stages of an outing** are those it was about: half of the stage, or a kilometer that was a fifth or more of what it did
  of the trail. Starting a little before a stage counts for how far the trail is, but not as an outing of the stage before.
- **Nothing of this is kept.** Each time a page is opened, all activities are asked for in one question and compared with
  the line, which takes a tenth of a second for hundreds of them.
- **Photos** of an outing are suggested and chosen as those of a day of a trip.

## Sharing

The owner gives a trip an address of 22 random characters: whoever has it sees the trip without a login. Trails can't be
shared yet.

- **A guest gets a copy**, never what the services say at that moment. It is made when the trip is shared, by the
  worker within seconds of a change, and once an hour for what changed elsewhere (another name of an activity, a large
  picture made since).
- **What is in the copy** is named field by field in `src/Application/GuestCopy.php`, and `GuestCopyTest` lists the same
  fields: a new one reaches guests only on purpose. No ids of the hub, nothing left out, no photo that is not on the
  page. Photos and notes can be kept out of it.
- **Photos** have a name of their own at each address. Only those in the copy can be had.
- **When sharing ends** the address and the copy are deleted. That address, one that never was and a photo that is not on the
  page get the same 404. Shared again, a trip gets another address.
- **A copy is only put in place while the trip is as it was read:** one that was being made while the owner took something
  away is dropped.

## On the owner's site

The owner puts a trip or a trail on their public site (`showOnSite`) and takes it off again (`takeOffSite`). Anyone can
read it there, so it says less than a shared trip:

- **A day is there once it has been over for 24 hours**, by the clocks of the trip or the trail, and each of its activities
  too: one can go on past midnight. Until then nothing of it, or of the days after it, is anywhere: no number, no line, no
  last day, no note, no photo. The same goes for an outing, and how far a trail is, is measured on the outings that may be
  seen. A trip without such a day can't be put on; a trail nothing was done of can.
- **An activity ends when its recording ends**: the time it took leaves out its pauses. While a recording can't be read,
  nobody knows when the activity ended, and its day or outing is held back. The service `activities` gives no error then,
  only no track (`track: null`), as it does for an activity written in by hand. `filePath` tells the two apart: it is null for
  one written in by hand, which ends after the time it took. One that began more than 14 days ago is over for sure, so a file
  that can never be read holds a day back no longer than that.
- **Only photos the owner chose.** What the hub only suggests is not there. `showOnSite` takes the photos the page shows the
  owner at that moment (`photos`): those the hub still suggests for their day are the owner's choice from then on, once it is on
  the site: when that is refused or fails, they stay a suggestion. Without them nothing is chosen, and a day that comes
  later has no photos there until they choose some. One the service photos has no small picture of is left out.
- **A trail is there only with the one who made it named** (`source`: a name and an `https` address): its page sends
  visitors to them for files and rules. Kept with the page, also while it is off the site, so it is asked for once
  (`siteSource`); another one is on the page at once. A trip has none.
- **Visitors get a copy**, named field by field in `SiteTripCopy`, `SiteTrailCopy` and `SiteParts`
  (`src/Application/`), and once more in `SiteCopiesTest`. Never in it: ids of the hub, clock times, activities left out,
  asked about or declined, virtual rides, what the temperature felt like, the country of a town. The weather is rounded (whole
  degrees and meters per second, one of eight directions): the exact values would say at which hours the owner was out.
  `/graphql/public` and the pictures read only the tables `site_pages`, `site_slugs`, `site_pictures` and `site_previews`.
- **What the owner takes away is gone with that change**, also while other services are down: the copy is made anew
  within it, from the trip or trail as it is now and what the services said the last time (`site_sources`, which no
  visitor's question reads). A photo that got its place from an activity taken away has no place any more. What was added
  comes with the worker, seconds later, and what changed elsewhere, or a day whose time has come, within an hour. Shared
  trips and the site are one queue.
- **How a page is shown changes in the same way** (`showOnSite` for one that is on the site): its notes, its address and who
  made the trail first, then the other services are asked. When they don't answer, that stays changed, and the answer says
  that the rest follows (`isPending`).
- **Pictures** are named by a random key of the page. Taken off the site and put on again, they all have other names.
  Browsers and the proxy may keep one for five minutes.
- **A picture for links to the page** (`preview` of `publicTrip` and `publicTrail`): a JPEG of 1200 × 630, below 300 KB,
  cut out of the middle of the cover's large picture. The worker makes it when no copy has to be made, so the copies never
  wait for it, and again when the cover changes. Null until then, and while there is no large picture; one that can't be
  made is tried again after ten minutes. It goes with the cover, at once. Other sites may show it, unlike the other pictures.
- **Its address** (`/adventures/<slug>`) is made from its name and the year it began, or given by the owner. One it had
  before leads to it, also in `publicTrip` and `publicTrail`. An address is never given to another, not even when what
  it led to was removed.
- **The lines of a card** are simplified: nowhere farther than 60 meters from the real ones. A stage that is done is drawn
  as done from end to end, as it counts.

## Videos

A clip is a copy of a video that every browser plays (MP4), made by the service photos in the background and kept in the hub's
files.

- **Asked for** with the large pictures, when a video is chosen for a day or an outing. The owner's page has its file
  (`TripPhoto.clip`); guests and visitors are told only that there is one (`hasClip`), and play it at the address of its
  picture with `/clip`. Until it is made they see the still picture. The copies learn of it as of a large picture: within an
  hour.
- **A video chosen before there were clips** has nobody who asked for its clip. The worker asks when it makes a copy the video
  is in: after the release for every shared trip and every page of the site, as all copies are made anew then, and later within an
  hour of sharing it. It asks once: the service photos keeps what was asked for, also when no clip could be made.
- **What counts for a picture counts for its clip:** only those in the copy can be had, it is gone with its photo, and
  everything else gets the same 404. Browsers keep it as long as its picture.
- **Players ask for it in parts** (`Range`), and get at most 512 KB at once, whatever they ask for; they go on by themselves.
  An answer keeps one of the server's threads until it is sent, and a player that was paused takes nothing: that much is
  sent all the same, as it fits into the buffers of the connection. Without `Range`, or with `bytes=-<number>`, an answer has
  all that was asked for. For those the server starts more threads when it needs them (`max_threads` in the
  `Caddyfile`). PHP's time limit does not count for a clip, as a download may be slow; the server ends every answer after an
  hour (`timeouts`, there too), also one that nobody takes any more. `HEAD` says how large the clip is.
- **A clip is never in memory as a whole:** it is read from the service files 512 KB at a time. The first of them can take long: a
  clip that files has no copy of at hand comes from Google Drive as a whole first. It is waited for 2 minutes.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver) is kept as a file
in `var/traces/`, on the volume `trips-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none. Every run and stage is also a span in the
traces (`tkotosz/turnout-opentelemetry`), inside the request's span.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch trips <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=trips` there; its
`make contract-verify` checks the service with the others.

## The image

`tkotosz/personal-hub-trips:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`,
`/graphql/public`, `/health`, `/metrics`, and to be routed from outside: `/trip/<address>/data`,
`/trip/<address>/photos/<name>` and `/trip/<address>/photos/<name>/clip` for guests, `/pictures/<name>/<small, large,
preview or clip>` on the address of the owner's site. It has vips, for the previews.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `SERVICE_TOKEN` | This service's token for the platform's other services |
| `ACTIVITIES_URL` | The admin subgraph of `activities`; empty: `http://activities:8080/graphql/admin` |
| `EXPLORE_URL` | The admin subgraph of `explore`, which knows the towns, 0.8.0 or later; empty: `http://explore:8080/graphql/admin` |
| `PHOTOS_URL` | The admin subgraph of `photos`, 1.5.0 or later, which makes the clips; empty: `http://photos:8080/graphql/admin` |
| `FILES_URL` | The service `files`: the lines of trails in this service's own folder, and the folder `photos` (the large pictures and the clips), which it may read; empty: `http://files:8080` |
| `SHARE_BASE_URL` | Where guests open a shared trip, without a slash at the end; empty: `https://share.localhost` |
| `SITE_BASE_URL` | The owner's public site, such as `https://example.org`; the server and `shares:renew` get the same. Empty: the hub has none, and `showOnSite` answers `NO_SITE` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout shares:renew` | Always running, once: keeps the copies of shared trips and of the owner's site up to date, and makes the previews of its pages |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `trips-traces` on the hub.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/` (`ShowTrip`, `CreateTrip`,
`ChoosePhotos`, …), `src/Infrastructure/` (PostgreSQL, the platform's services, GPX files, vips,
in memory), and the ways in: `src/Presentation/Http/` and `src/Presentation/Cli/` (`db:migrate`, `shares:renew`). The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`. Every trip and trail in
them is invented.
