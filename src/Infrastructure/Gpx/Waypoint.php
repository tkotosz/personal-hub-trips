<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpx;

use App\Domain\Plan\GpxPlace;
use App\Domain\Plan\PlaceKind;
use DOMDocument;
use DOMElement;
use DOMText;

/** One <wpt> of a GPX file as a place, as `docs/format.md` of github.com/tkotosz/gpx has it. */
final readonly class Waypoint
{
    /** What the format adds to GPX. */
    public const string PLACE = 'https://github.com/tkotosz/gpx/place/1';

    /** The order the GPX schema asks for. */
    private const array ORDER = [
        'ele', 'time', 'magvar', 'geoidheight', 'name', 'cmt', 'desc', 'src', 'link', 'sym', 'type', 'fix', 'sat',
        'hdop', 'vdop', 'pdop', 'ageofdgpsdata', 'dgpsid', 'extensions',
    ];

    public function __construct(public DOMElement $element)
    {
    }

    /** @return ?array{float, float} latitude and longitude; null when it does not say */
    public static function position(DOMElement $element): ?array
    {
        [$latitude, $longitude] = [$element->getAttribute('lat'), $element->getAttribute('lon')];

        return is_numeric($latitude) && is_numeric($longitude) ? [(float) $latitude, (float) $longitude] : null;
    }

    public function hasFields(): bool
    {
        return $this->fields() !== [];
    }

    /** @return ?GpxPlace null when it does not say where it is */
    public function place(): ?GpxPlace
    {
        $position = self::position($this->element);
        if ($position === null) {
            return null;
        }
        $fields = $this->fields();
        $turnoff = $fields['turnoff'] ?? null;
        $turnoffAt = $turnoff === null ? null : self::position($turnoff);
        $meters = $turnoff?->getAttribute('meters') ?? '';

        return new GpxPlace(
            PlaceKind::tryFrom(strtolower(trim($fields['kind']->textContent ?? '')))
                ?? PlaceKind::called([$this->text('cmt'), $this->text('sym'), $this->text('type')]),
            $this->text('name'),
            $position[0],
            $position[1],
            $this->text('desc'),
            trim($fields['opening']->textContent ?? ''),
            trim($this->child('link')?->getAttribute('href') ?? ''),
            $turnoffAt === null ? null : [
                'latitude' => $turnoffAt[0],
                'longitude' => $turnoffAt[1],
                'meters' => is_numeric($meters) && $meters >= 0 ? (float) $meters : null,
            ],
            isset($fields['elsewhere']),
        );
    }

    /** Writes the place into it. What else it has stays. */
    public function write(GpxPlace $place): void
    {
        $this->moveTo($place->latitude, $place->longitude);
        $this->say('name', $place->name);
        $this->say('desc', $place->note);
        $this->showAs($place->kind);
        $link = $this->child('link');
        if ($link?->getAttribute('href') !== $place->url) {
            self::remove($link);
            if ($place->url !== '') {
                $this->add('link')->setAttribute('href', $place->url);
            }
        }

        $this->dropFields();
        $this->field('kind', $place->kind->value);
        if ($place->opening !== '') {
            $this->field('opening', $place->opening);
        }
        if ($place->turnoff !== null) {
            $turnoff = $this->field('turnoff');
            $turnoff->setAttribute('lat', (string) $place->turnoff['latitude']);
            $turnoff->setAttribute('lon', (string) $place->turnoff['longitude']);
            if ($place->turnoff['meters'] !== null) {
                $turnoff->setAttribute('meters', (string) $place->turnoff['meters']);
            }
        }
        if ($place->isElsewhere) {
            $this->field('elsewhere');
        }
    }

    public function moveTo(float $latitude, float $longitude): void
    {
        $this->element->setAttribute('lat', (string) $latitude);
        $this->element->setAttribute('lon', (string) $longitude);
    }

    /** The names other programs have for the kind. */
    public function showAs(PlaceKind $kind): void
    {
        $this->say('cmt', $kind->forRideWithGps());
        $this->say('type', $kind->forGarmin());
    }

    /** Sets the text of an element in it. An empty one takes the element away. */
    public function say(string $name, string $text): void
    {
        $child = $this->child($name);
        if ($text === '') {
            self::remove($child);
        } elseif ($child === null || trim($child->textContent) !== $text) {
            $child ??= $this->add($name);
            $child->textContent = $text;
        }
    }

    /** Takes away what the format adds, and the extensions when nothing else is in them. */
    public function dropFields(): void
    {
        foreach ($this->fields() as $field) {
            self::remove($field);
        }
        $extensions = $this->child('extensions');
        if ($extensions?->firstElementChild === null) {
            self::remove($extensions);
        }
    }

    /** With the space before it. */
    public static function remove(?DOMElement $element): void
    {
        $space = $element?->previousSibling;
        if ($space instanceof DOMText && trim($space->data) === '') {
            $space->remove();
        }
        $element?->remove();
    }

    /** @return array<string, DOMElement> what the format adds, by name */
    private function fields(): array
    {
        $fields = [];
        foreach ($this->child('extensions')->childNodes ?? [] as $field) {
            if ($field instanceof DOMElement && $field->namespaceURI === self::PLACE) {
                $fields[(string) $field->localName] ??= $field;
            }
        }

        return $fields;
    }

    private function field(string $name, string $text = ''): DOMElement
    {
        $extensions = $this->child('extensions') ?? $this->add('extensions');
        $prefix = self::prefixIn($extensions) ?? 'place';
        $field = self::document($extensions)->createElementNS(self::PLACE, "$prefix:$name");
        $field->textContent = $text;
        $this->put($field, $extensions, null);

        return $field;
    }

    private function text(string $name): string
    {
        return trim($this->child($name)->textContent ?? '');
    }

    private function child(string $name): ?DOMElement
    {
        foreach ($this->element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                return $child;
            }
        }

        return null;
    }

    private function add(string $name): DOMElement
    {
        $prefix = $this->element->prefix;
        $added = self::document($this->element)
            ->createElementNS($this->element->namespaceURI, $prefix === '' ? $name : "$prefix:$name");
        $later = array_slice(self::ORDER, (int) array_search($name, self::ORDER, true) + 1);
        $next = null;
        foreach ($this->element->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->localName, $later, true)) {
                $next = $child;
                break;
            }
        }
        $this->put($added, $this->element, $next);

        return $added;
    }

    /** On a line of its own, when the others are. */
    private function put(DOMElement $element, DOMElement $parent, ?DOMElement $next): void
    {
        $document = self::document($parent);
        $other = $next ?? $parent->lastElementChild;
        $space = $other?->previousSibling;
        $space = $space instanceof DOMText && trim($space->data) === '' ? $space->data : '';
        if ($next !== null) {
            $parent->insertBefore($element, $next);
            $parent->insertBefore($document->createTextNode($space), $next);
        } elseif ($other !== null) {
            $other->after($document->createTextNode($space), $element);
        } else {
            $parent->append($element);
        }
    }

    /** @return ?string the one the file has for what the format adds */
    public static function prefixIn(DOMElement $element): ?string
    {
        $prefix = $element->lookupPrefix(self::PLACE);

        return $prefix === '' ? null : $prefix;
    }

    private static function document(DOMElement $of): DOMDocument
    {
        return $of->ownerDocument ?? new DOMDocument();
    }
}
