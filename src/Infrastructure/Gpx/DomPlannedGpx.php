<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpx;

use App\Domain\InvalidValue;
use App\Domain\Plan\GpxPlace;
use App\Domain\Plan\MeasuredWay;
use App\Domain\Plan\MovedPlace;
use App\Domain\Plan\OntoTrack;
use App\Domain\Plan\PlannedGpx;
use DOMDocument;
use DOMElement;
use DOMText;

/**
 * Changes a GPX file in its document tree: what nobody asked to change stays.
 *
 * @phpstan-type TrackPoint array{float, float, ?float}
 */
final readonly class DomPlannedGpx implements PlannedGpx
{
    private const string XMLNS = 'http://www.w3.org/2000/xmlns/';
    /** A waypoint this near to a point of the track is on it. */
    private const float ON_TRACK_METERS = 1.0;

    public function places(string $gpx): array|InvalidValue
    {
        $root = self::root($gpx);

        return $root instanceof InvalidValue
            ? $root
            : array_map(static fn (array $one): GpxPlace => $one['place'], self::waypoints($root));
    }

    public function with(string $gpx, array $places): string|InvalidValue
    {
        $root = self::root($gpx);
        if ($root instanceof InvalidValue) {
            return $root;
        }
        $document = self::document($root);
        if (Waypoint::prefixIn($root) === null) {
            $root->setAttributeNS(self::XMLNS, 'xmlns:place', Waypoint::PLACE);
        }
        $before = self::waypoints($root);
        foreach ($before as ['waypoint' => $waypoint]) {
            Waypoint::remove($waypoint->element);
        }
        // the schema has them before the routes and tracks
        $next = self::children($root, ['rte', 'trk', 'extensions'])[0] ?? null;
        $space = $next?->previousSibling;
        $next = $space instanceof DOMText ? $space : $next;
        foreach ($places as ['place' => $place, 'was' => $was]) {
            $old = $was === null ? null : $before[$was] ?? null;
            $waypoint = $old['waypoint'] ?? new Waypoint($document->createElementNS(
                $root->namespaceURI,
                $root->prefix === '' ? 'wpt' : "$root->prefix:wpt",
            ));
            $root->insertBefore($document->createTextNode("\n  "), $next);
            $root->insertBefore($waypoint->element, $next);
            if ($old === null || !$old['place']->equals($place)) {
                $waypoint->write($place);
            }
        }

        return (string) $document->saveXML();
    }

    public function forGarmin(string $gpx): string|InvalidValue
    {
        $root = self::root($gpx);
        if ($root instanceof InvalidValue) {
            return $root;
        }
        [$pieces, $elements] = self::track($root);
        if (count($elements) < 2) {
            // there is nothing to be on
            return $gpx;
        }
        $points = array_merge(...$pieces);

        $onTheWay = [];
        $isChanged = false;
        foreach (self::waypoints($root) as $one) {
            if ($one['place']->isElsewhere) {
                Waypoint::remove($one['waypoint']->element);
                $isChanged = true;
            } else {
                $onTheWay[] = $one;
            }
        }
        $moved = OntoTrack::moved(
            $pieces,
            array_column($onTheWay, 'place'),
            array_map(static fn (array $one): bool
                => !$one['waypoint']->hasFields() && self::isOnAPoint($one['place'], $points), $onTheWay),
        );
        $added = [];
        foreach ($onTheWay as $i => ['waypoint' => $waypoint, 'place' => $place]) {
            $to = $moved[$i];
            if ($to === null) {
                continue;
            }
            $isChanged = true;
            $waypoint->moveTo($to->latitude, $to->longitude);
            $waypoint->say('name', $to->name);
            $waypoint->say('desc', $to->text);
            if ($waypoint->hasFields()) {
                $waypoint->dropFields();
                $waypoint->showAs($place->kind);
            }
            if ($to->isNew) {
                $added["$to->latitude $to->longitude"] = $to;
            }
        }
        self::addPoints($elements, $added);
        if (!$isChanged) {
            return $gpx;
        }
        $prefix = Waypoint::prefixIn($root);
        if ($prefix !== null) {
            $root->removeAttributeNS(Waypoint::PLACE, $prefix);
        }

        return (string) self::document($root)->saveXML();
    }

    /**
     * @param list<DOMElement> $elements the points of the track
     * @param array<string, MovedPlace> $added
     */
    private static function addPoints(array $elements, array $added): void
    {
        // the last one first: each goes right after its point
        uasort($added, static fn (MovedPlace $a, MovedPlace $b): int => $b->along <=> $a->along);
        foreach ($added as $point) {
            $after = $elements[$point->after];
            $document = self::document($after);
            $prefix = $after->prefix === '' ? '' : "$after->prefix:";
            $element = $document->createElementNS($after->namespaceURI, "{$prefix}trkpt");
            $element->setAttribute('lat', (string) $point->latitude);
            $element->setAttribute('lon', (string) $point->longitude);
            if ($point->height !== null) {
                $height = $document->createElementNS($after->namespaceURI, "{$prefix}ele");
                $height->textContent = (string) $point->height;
                $element->append($height);
            }
            $space = $after->previousSibling;
            $after->after(
                $document->createTextNode($space instanceof DOMText && trim($space->data) === '' ? $space->data : ''),
                $element,
            );
        }
    }

    /** @param list<TrackPoint> $points */
    private static function isOnAPoint(GpxPlace $place, array $points): bool
    {
        return array_any($points, static fn (array $point): bool => abs($point[0] - $place->latitude) < 1e-4
            && MeasuredWay::meters([$point[0], $point[1]], [$place->latitude, $place->longitude])
                <= self::ON_TRACK_METERS);
    }

    /** @return list<array{waypoint: Waypoint, place: GpxPlace}> those that say where they are */
    private static function waypoints(DOMElement $root): array
    {
        $waypoints = [];
        foreach (self::children($root, ['wpt']) as $element) {
            $waypoint = new Waypoint($element);
            $place = $waypoint->place();
            if ($place !== null) {
                $waypoints[] = ['waypoint' => $waypoint, 'place' => $place];
            }
        }

        return $waypoints;
    }

    /** @return array{list<list<TrackPoint>>, list<DOMElement>} its pieces, and the element of each point */
    private static function track(DOMElement $root): array
    {
        $pieces = $elements = [];
        foreach (self::children($root, ['trk']) as $track) {
            foreach (self::children($track, ['trkseg']) as $segment) {
                $piece = [];
                foreach (self::children($segment, ['trkpt']) as $point) {
                    $position = Waypoint::position($point);
                    if ($position === null) {
                        continue;
                    }
                    $height = trim(self::children($point, ['ele'])[0]->textContent ?? '');
                    $piece[] = [...$position, is_numeric($height) ? (float) $height : null];
                    $elements[] = $point;
                }
                if ($piece !== []) {
                    $pieces[] = $piece;
                }
            }
        }

        return [$pieces, $elements];
    }

    /**
     * @param list<string> $names
     * @return list<DOMElement>
     */
    private static function children(DOMElement $of, array $names): array
    {
        $children = [];
        foreach ($of->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->localName, $names, true)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    private static function root(string $gpx): DOMElement|InvalidValue
    {
        $isQuiet = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $document = new DOMDocument();
            // entities are not replaced and nothing is loaded from elsewhere
            $isRead = $gpx !== '' && $document->loadXML($gpx, LIBXML_NONET | LIBXML_COMPACT);
            $root = $document->documentElement;

            return $isRead && $root?->localName === 'gpx'
                ? $root
                : new InvalidValue('fileId', 'NO_GPX', 'This is no GPX file.');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($isQuiet);
        }
    }

    private static function document(DOMElement $of): DOMDocument
    {
        return $of->ownerDocument ?? new DOMDocument();
    }
}
