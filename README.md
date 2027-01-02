# trips

A [personal-hub](https://github.com/tkotosz/personal-hub) app built with the
[Turnout](https://turnout.readthedocs.io/) framework: the owner's adventures. **Trips** of several days, each on one page
with its days, activities, places, weather and photos; long **trails** done in many outings, each on one page with how
far it is, what was done and what is ahead; and the **lakes** worth riding around, each with the laps that were ridden.

- **A trip is a name and its days.** The owner may write a text about it, a title and a note for each day, and a
  caption under a photo; choose the photos, the cover and the main photo of each day; and leave out an activity.
- **What is kept** is only that. The activities and the photos are asked from the services `activities` and `photos`
  each time a trip is opened, so a new name or a new photo shows at once. They are asked at the same time, and for all
  photos of the page together, so a trip with hundreds of them opens as fast as one with a few.
- **Small pictures** are not in the answer: it says where each is (`thumbnailPath`), an address of the service photos that
  the browser loads when it gets there. `thumbnail`, the picture itself, is deprecated and only read when a query asks for
  it. The copies for guests and for the site have the pictures in them, read when a copy is made.
- **A trail** is a name, a line from a GPX file, and the activities the owner said are part of it. How far it is, is
  measured. See "How far a trail is".
- **A lake** is a name, its water from a GPX file, and how long its loop is. The laps around it are found in the rides. See
  "What is a lap around a lake".
- **A plan** is what the owner prepares for a trip: as a whole, and day by day with its way, its times and its night. See
  "What is planned".
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): `trips`, `trip(id)` (everything its page shows, in
  one answer), and `createTrip`, `changeTrip`, `changeTripDay`, `chooseTripPhotos`, `chooseMainPhoto`, `captionTripPhoto`,
  `leaveOutTripActivity`, `shareTrip`, `stopSharingTrip`, `removeTrip`; `trail(id)`, and `createTrail`, `changeTrail`,
  `drawTrail`, `answerTrailActivity`, `noteTrailOuting`, `chooseTrailPhotos`, `chooseOutingMainPhoto`, `removeTrail`;
  `lakes` and `lake(id)`, and `saveLake`, `removeLake`, `addLap`, `changeLap`, `chooseLapPhotos`, `saveLakeList`; `adventures`,
  trips and trails in one list; `showOnSite`, `takeOffSite` for both and for the page of a lake; `tripYear(year)` and
  `tripPlan(id)`, and `changeTripPlan`, `saveTripPlanDay`, `drawTripPlanDay`, `choosePlanVersion`, `tickTripTodo`,
  `setDaysOffAllowance`.
- **For guests of a shared trip**, reached from outside: `GET /trip/<address>/data` (JSON),
  `GET /trip/<address>/photos/<name>` (WebP), `GET /trip/<address>/photos/<name>/clip` (MP4), and of its plan
  `GET /trip/<address>/files/<name>` (GPX) and `GET /trip/<address>/sights` (JSON with pictures). See "Sharing".
- **For visitors of the owner's site**: public GraphQL at `/graphql/public` (`schema/public.graphql`), asked by the
  platform's gateway for visitors: `publicAdventures`, `publicAddress`, `publicTrip`, `publicTrail`, `publicPlans`, and
  `publicLakes`, `publicLakePages`, `publicLakePage` for the lakes. And, reached from outside,
  `GET /pictures/<name>/small` and `/large` (WebP), `/preview` (JPEG) and `/clip` (MP4). See "On the owner's site".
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
- **How far down it went** (`elevationLossMeters`) is what was climbed, less what the end is higher than the start by the kept
  heights, never below 0. While the heights of an activity with a climb are not known, its day and the trip don't say it: a part of
  it would be a wrong number. Copies made by a release from before have no such field: they say nothing of it until the worker
  makes them again, within an hour.
- **New towns and summits** are those reached for the first time, as the service explore knows them. Those of an
  activity it has not looked up yet come later.
- **Photos:** the hub suggests up to six a day, evenly from what was taken at least two minutes apart, without videos.
  It suggests again when a day has other photos than before, until the owner chooses. This happens when the trip is
  opened, as nobody tells this service that new photos came.
- **The cover and the main photo of a day** are two choices, and one photo may be both. The cover stands at the top of the
  page; until the owner chooses, it is one from the middle of the trip. The main photo is the large one of its day
  (`mainPhotoId`); until the owner chooses it is null, and the page takes one itself. Neither choice makes the photos the hub
  suggested the owner's: it goes on suggesting. A choice counts while its photo is on the page, and again when it is put back.
- **Large pictures** are asked for when photos are suggested or chosen. The service photos makes them in the
  background.
- **Clips** of the videos among them are asked for in the same step. See "Videos".
- **A photo without a position** is put where the activity was at that time. Outside an activity it is in the day, but
  not on the map. One that no longer exists is left out.
- **The heights** of an activity (496 places, the same distance apart; a trip of more than one day shows each fifth of them,
  100), its places by time, how far along each is, and when it ended are read from its recording once and kept, until the activity has another recording, or a release keeps something else of
  it (`PostgresRecordings::FORMAT`). While a recording cannot be read, nothing is kept, and the trip is shown without its
  heights.
- **A trip of one day** (`Trip::isOneDay()`, nothing the owner chooses) tells more: all 496 heights, and how far along the
  day's way each photo was taken (`alongMeters`), its activities one after the other. The time of the photo decides, also
  for one that says itself where it was: on the way out and back the same place comes twice. One from before the start or
  after the end is there when it was taken within 300 meters of it: people stop the watch at the top, and then take the
  photo. Of two activities that know it, the one it was taken during counts, else the nearer one in time. Kept is a share
  of the activity's distance, as the line of a recording is a little shorter than the way.

Changes to a trip wait for each other (a lock on its row), so two at once never undo each other.

## How far a trail is

- **Its line** comes from a GPX file in the hub's files, in this service's own folder (`trips/`). Each track is a stage, with
  its `<number>` and `<name>`; every point needs a height, and a gap between two parts of a track counts as way. Each waypoint
  with a name is a stamping point. The line is kept as points about 100 meters apart. `drawTrail` gives a trail another file, for when its way was changed: the outings stay and
  are measured on the new line.
- **What counts:** a part of the trail once an outing came within 150 meters of it. A stage is done from 80% on, and then
  counts in full. A stamp is reached within 150 meters.
- **Which activities are part of it** the owner says (`answerTrailActivity`): a round trip can share half of its way
  with a trail and mean something else. The page asks about every activity of the right kind (on foot, or by bike) that was
  on a kilometer of the trail or more. It is a likely one when half of its own way was on the trail.
- **What was planned is not asked about:** an activity of the right kind that was on a kilometer of the trail or more,
  and began on a day of a trip planned on it, is part of the trail by itself. It becomes so when the trail, or the list
  of adventures, is opened, or when the trail's copy for the site is renewed. An answer of the owner is never changed,
  so what they take off stays off. On the owner's site it stands as every other outing of the trail. Outings that are
  still to come stand on the trail's page (`planned`), and one that was done names its trip (`tripId`).
- **The stages of an outing** are those it was about: half of the stage, or a kilometer that was a fifth or more of what it did
  of the trail. Starting a little before a stage counts for how far the trail is, but not as an outing of the stage before.
- **Nothing of this is kept** but the answers. Each time a page is opened, all activities are asked for in one question and compared with
  the line, which takes a tenth of a second for hundreds of them.
- **Photos** of an outing are suggested and chosen as those of a day of a trip, its main photo too.

## What is a lap around a lake

Found in the routes of the rides, without their recordings (`LapFinder`). A way goes around a lake when 90% of the water
is inside it, it comes near 75% of the shore, and its ends are close to each other. The outline is only the water the loop
goes around: where the lake goes on behind a bridge, it is cut there. In this order, a lap is:

- **a ride** about as long as the loop, with its own numbers;
- **a part of a longer ride**: the stretch of it that closes. How long it took and what was climbed are its share of those of
  the ride, so it is never the fastest. Two laps in one ride are one;
- **rides on days in a row**, each beginning near where the last one ended. Such a lap is found once the day after it is
  over, as another ride could be a part of it until then. A day without a ride ends it.

**Its water** comes from a GPX file in this service's folder (`trips/`): each track named `shore` is a closed line around a
part of the water, and tracks named `way`, if there are any, are the way to suggest. Both are kept with fewer points, and
each shore has to have water inside then.
`saveLake` takes the file, the length of the loop and the time zone; a name, a text or the place of the lake is changed
without asking any service.

**What is kept of a lap** is which rides it is made of, and what the owner said. New ones are kept when the lakes are opened,
when a lake is saved, and by the worker while the lakes or a page of one are on the site. A ride is in one lap of a lake at
most, those that were none aside. An activity that is removed and imported again has another id: a lap that lost a ride
is not shown, and holds none of its others back. Once one of these is in another lap, the lap that lost one is none any more;
what the owner had said about it is kept with it.

- `addLap`: a lap the hub did not find, from rides in any order; they are put in the order they were ridden.
- `changeLap`: it was no lap, and is not found again; or it was one after all. Its title; and why it can't be the fastest.
- `chooseLapPhotos`: its photos, from those taken on the days of its rides, and between them. The hub suggests none.
- A lake with another outline or another length is looked at anew: laps about which nothing was said are found again or are gone,
  and those the owner said something about stay. One of these that was a part of a longer ride, and can't be told from the rest
  of it any more, has the numbers of the whole ride and is not for visitors (`isOffSite`) until it can be again. When
  all of the ride is the lap now, say that it was none and add it again.

## What is planned

- **A trip has one plan or none.** It gets one with the first thing that is said about it. Nothing of it is on the trip's own
  page, in a copy for guests, or on the page of the trip on the owner's site.
- **The days are kept by their number**, not by their date: a trip that moves takes them along, and one that gets shorter
  keeps the plan of the days it lost, for when it has them again.
- **Days off are approved for the dates the trip has:** with another first or last day, whoever changes it, the approval
  (`areDaysOffApproved`) is taken back within that change. The days off themselves stay.
- **A plan is a document**, read by one reader (`Given`, `PlanHead`, `PlanDay`), whoever gives it: the app, Claude or the
  console. All that is wrong in it is said at once, each with the way to it (`day.route.line`), and then nothing is kept.
- **The plan as a whole is changed in parts** (`changeTripPlan`): what is left out stays. **A day is saved as a whole**
  (`saveTripPlanDay`) with the version that was read: when someone else changed it meanwhile, it is refused (`CHANGED`). What
  is heavy stays when it is left out: the line and the file of a way, the picture of a sight. Those of versions, other ways
  and sights are found by name. An empty text takes one away. What stands along a way (`points`) is put in the order of the
  way, and the departures of a ferry in that of the day.
- **Around a day** stand what to look out for (`warnings`), the ways to its start and home (`drives`, each `by` car,
  train, bus or ferry, with two stops or more, and with its line when somebody looked it up) and pages elsewhere
  (`links`). A drive that is given without its line
  has none. What is not settled is a to-do of the trip: the two `open` lists are deprecated, and still kept and
  answered.
- **An outing on a trail** is planned like any trip: its plan names the trail (`trailId`) and the stages it is for
  (`stages`). See "How far a trail is" for what happens once it is done.
- **A way comes from a GPX file** in this service's own folder of the hub's files, or from one that is given as text
  (`gpx`, at most 2 MB): that one is put there as it is, to the last byte (`trips/<trip>/<file name>`), once everything else
  given with it is right. The page gets at most 600 points of it. Given with a line of its own, the file is only kept: it
  may have no heights, or no track.
- **The places along a way come from the same file**, each where it really is, in the
  [planned route format](https://github.com/tkotosz/gpx/blob/main/docs/format.md). Where the way passes one and how far off it is are
  worked out, and the order of the file says which time is meant where the way comes along twice. Nothing else can say them:
  other `points`, or another `line`, than the file has are refused (`FROM_FILE`). A sight of the day is where the place of
  its name is; a change that would lose that place is refused, unless the sight is said to have none (`hasNoPlace`).
  `changeTripPlanPlaces` adds, changes and takes away places: the way gets a new file with them. `plans:check` reads all
  files again and says whether the plans still have what is in them. A file of another program gives its places, too, by
  the kinds such programs have. Only a way that is not drawn from a file is given its `points`.
- **The file for Garmin is made when it is asked for** (`tripPlanGarminFile`, and for guests `garminFile`), and never kept:
  Garmin Connect leaves out every place that is not exactly on the track, so each goes onto it there. The rules are in the
  same format. `gpx fix` of that repository follows them too, and both are tested with the example in
  `tests/Support/places/`.
- **No file in the hub is ever replaced**, as a plan may still have it: a new one of the same name gets a number
  (`mill (2).gpx`). One that a day no longer has, or that came with a change that was refused after all, stays there.
- **A ferry is no riding:** more than a kilometer between two points, in a file that has them much closer elsewhere, or
  more than a kilometer over the sea, with a point about every 100 meters, each at height 0, and closer ones on land. A file
  does not say which it is, so the distance that is given beside it counts more. A rise of less than 5 meters is none.
- **Versions** are the ways a day can go; one is chosen, and those of other days that go with it are chosen with it.
  Distances of a year (`tripYear`) come from the chosen one. A year is read from sums kept beside the days, without asking
  another service.
- **Visitors of the owner's site** read only the name, the sentence, the month and the length to ten kilometers
  (`publicPlans`), only of trips the owner allows it for (`isOnSite`), and only until the trip begins. It is a copy of its own
  (`site_plans`), which every change of the trip and its plan renews. When a release from before it moves a trip, the
  database deletes that trip's copy, until the next change.

### Filling in a plan

`plans:fill` reads one JSON document from the standard input and gives the id of the trip:

```sh
vendor/bin/turnout plans:fill < plan.json                  # makes the trip
vendor/bin/turnout plans:fill --trip=<id> < plan.json      # fills in one without a plan
vendor/bin/turnout plans:fill --trip=<id> --again < plan.json   # changes a plan: what is not in the document stays
```

```json
{
  "trip": { "name": "Silver Coast", "from": "2026-05-01", "to": "2026-05-03", "timeZone": "Europe/London" },
  "plan": { "summary": "From the gate to the mill", "todos": [{ "what": "Book the ferry", "isHard": true }] },
  "days": [{ "number": 1, "kind": "RIDE", "title": "To the mill", "route": { "fileName": "mill.gpx", "gpx": "<gpx …" } }]
}
```

`plan` is a `ChangeTripPlanInput` without `tripId`, and a day a `PlanDayInput` with its `number` (`schema/admin.graphql`).
With `--trip`, `trip` may be left out; given, it has to be as the trip is. A document with a mistake is refused as a whole,
with a list of them (exit code 2).

## Sharing

The owner gives a trip an address of 22 random characters: whoever has it sees the trip without a login. Trails can't be
shared yet.

- **A guest gets a copy**, never what the services say at that moment. It is made when the trip is shared, by the
  worker within seconds of a change, and once an hour for what changed elsewhere (another name of an activity, a large
  picture made since).
- **What is in the copy** is named field by field in `src/Application/GuestCopy.php`, and `GuestCopyTest` lists the same
  fields: a new one reaches guests only on purpose. No ids of the hub, nothing left out, no photo that is not on the
  page. Photos and notes can be kept out of it. Of a trip of one day a guest also gets when each activity ended and how far
  along the way each photo was taken; in the copy of a longer one these fields are not there.
- **Photos** have a name of their own at each address. Only those in the copy can be had.
- **The plan of the trip** is in it too, as `plan`, until the trip is over and something was done on it; then what was done
  takes its place. Its fields are named in `src/Application/GuestPlan.php`, and again in `GuestPlanTest`. Never in it: days
  off and days of work, what is still open, the log, what was left behind, and whether it is on the owner's site. Of its
  files a guest gets the GPX ones, each by a name of its own at each address, and those of ways by another one as Garmin needs
  them: others may be only the owner's. The pictures
  of the sights are apart (`/sights`), as they are most of a long plan. A plan is shared as a whole: keeping photos or notes
  out is about what was done.
- **When sharing ends** the address and the copy are deleted. That address, one that never was and a photo or a file that is
  not on the page get the same 404. Shared again, a trip gets another address.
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
  (`src/Application/`), and once more in `SiteCopiesTest`. Never in it: ids of the hub, activities left out,
  asked about or declined, virtual rides, what the temperature felt like, the country of a town. The weather is rounded (whole
  degrees and meters per second, one of eight directions): the exact values would say at which hours the owner was out.
  `/graphql/public` and the pictures read only the tables `site_pages`, `site_slugs`, `site_pictures`, `site_previews`,
  `site_plans` and `site_lakes`.
- **Only a trip of one day tells the times of a clock**: when each activity began and ended and each photo was taken, in UTC
  and to the minute, its time zone, and how far along the way each photo was. Its card has the heights of the day. Never a
  longer trip, also not while only its first day may be seen, and never a trail: `SiteCopiesTest` lists these fields apart.
  A trip that gets a second day loses them with that change.
- **What the owner takes away is gone with that change**, also while other services are down: the copy is made anew
  within it, from the trip or trail as it is now and what the services said the last time (`site_sources`, which no
  visitor's question reads). A photo that got its place from an activity taken away has no place any more. What was added
  comes with the worker, seconds later, and what changed elsewhere, or a day whose time has come, within an hour; while a large
  picture of a page is still being made, every two minutes. Shared trips and the site are one queue.
- **How a page is shown changes in the same way** (`showOnSite` for one that is on the site): its notes, its address and who
  made the trail first, then the other services are asked. When they don't answer, that stays changed, and the answer says
  that the rest follows (`isPending`).
- **Pictures** are named by a random key of the page. Taken off the site and put on again, they all have other names.
  Browsers and the proxy may keep one for five minutes.
- **A picture for links to the page** (`preview` of `publicTrip`, `publicTrail` and `publicLakePage`): a JPEG of
  1200 × 630, below 300 KB, cut out of the middle of the cover's large picture. The worker makes it when no copy has to be
  made, so the copies never wait for it, and again when the cover changes. Null until then, and while there is no large
  picture; one that can't be made is tried again after ten minutes. It goes with the cover, at once. Other sites may show
  it, unlike the other pictures.
- **Its address** (`/adventures/<slug>`) is made from its name and the year it began, or given by the owner. One it had
  before leads to it, also in `publicTrip` and `publicTrail`. An address is never given to another, not even when what
  it led to was removed.
- **The lines of a card** are simplified: nowhere farther than 60 meters from the real ones. A stage that is done is drawn
  as done from end to end, as it counts.

**Lakes** are there in two ways, each switched on its own: the list of all of them (`publicLakes`, a title, a text and for
each lake its water, one way around and the sums of its laps), and a page "Around Mirror Lake" of a lake that has one
(`showOnSite`), with its laps. Everything above holds for them too, and:

- **A lap is there only when all of its rides may be seen**: each has been over for 24 hours, and none is kept off the site
  in activities (`isOffSite`). Count, sums, the fastest time and the way drawn are made of those laps alone, so nothing tells
  of another. A lap the owner said was none is in neither.
- **Of a longer ride only the part around the lake is there**, as the rest says where the owner set out from. While that
  part can't be told, the lap is not there at all. A photo taken more than 250 meters from it has no place.
- **A ride kept off the site is gone with the next round of the worker, also while the photos are out of reach**: the page is
  made anew without it, and the rest of it waits.
- **Photos only where the owner chose them for a lap.** No suggestion is ever there, and no time of a clock: a lap has its
  days.
- **A page needs such a lap.** Without one it can't be put on; when the last one goes, or the owner says that the lake has no
  page, it is empty with that change. It is no adventure: `publicAdventures` leaves it out, `publicAddress` knows it
  (`LAKE`). Its address has no year: `around-mirror-lake`.
- **The list leads to a page** (`pageSlug`) only while there is something to see on it. That is looked up when the list is
  read, so taking a page off needs no new list.
- **The list is one row** (`site_lakes`), and whoever makes it locks that before reading the lakes: of two who do it at once,
  the later one has both changes. What the owner takes away is gone from it with the change; the worker makes it anew after
  a change and once an hour, in a round without a copy to make. Switched on, it is there once the worker has made it.
  `trips_on_site` counts the pages of lakes too, not the list.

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
`/trip/<address>/photos/<name>`, `/trip/<address>/photos/<name>/clip`, `/trip/<address>/files/<name>` and
`/trip/<address>/sights` for guests, `/pictures/<name>/<small, large,
preview or clip>` on the address of the owner's site. It has vips, for the previews.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `SERVICE_TOKEN` | This service's token for the platform's other services |
| `ACTIVITIES_URL` | The admin subgraph of `activities`, 1.24.0 or later, which says what is kept off the site (`isOffSite`); empty: `http://activities:8080/graphql/admin` |
| `EXPLORE_URL` | The admin subgraph of `explore`, which knows the towns, 0.8.0 or later; empty: `http://explore:8080/graphql/admin` |
| `PHOTOS_URL` | The admin subgraph of `photos`, 1.6.0 or later, which gives many photos by their ids (`photosById`); empty: `http://photos:8080/graphql/admin` |
| `FILES_URL` | The service `files`: the lines of trails and the files of plans in this service's own folder, where it also puts new ones, and the folder `photos` (the large pictures and the clips), which it may read; empty: `http://files:8080` |
| `SHARE_BASE_URL` | Where guests open a shared trip, without a slash at the end; empty: `https://share.localhost` |
| `SITE_BASE_URL` | The owner's public site, such as `https://example.org`; the server and `shares:renew` get the same. Empty: the hub has none, and `showOnSite` answers `NO_SITE` |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout plans:check` | By hand: whether the ways and places of all plans are those of their GPX files; it changes nothing |
| `vendor/bin/turnout plans:fill` | By hand: makes or fills in a planned trip from a document ("Filling in a plan") |
| `vendor/bin/turnout shares:renew` | Always running, once: keeps the copies of shared trips and of the owner's site up to date, the list of the lakes there too, and makes the previews of its pages |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `trips-traces` on the hub.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/` (`ShowTrip`, `CreateTrip`,
`ChoosePhotos`, …), `src/Infrastructure/` (PostgreSQL, the platform's services, GPX files, vips,
in memory), and the ways in: `src/Presentation/Http/` and `src/Presentation/Cli/` (`db:migrate`, `plans:check`, `plans:fill`,
`shares:renew`). The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`. Every trip and trail in
them is invented.
