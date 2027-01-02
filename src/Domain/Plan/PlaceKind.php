<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use function Safe\preg_replace;

/**
 * What a place on the way is: the names it has in a GPX file, as `docs/format.md` of github.com/tkotosz/gpx says. In a
 * plan it stands in capitals, as the schema's PlanPointKind has it.
 */
enum PlaceKind: string
{
    case Water = 'water';
    case Bakery = 'bakery';
    case Shop = 'shop';
    case Camp = 'camp';
    case Sight = 'sight';
    case Swim = 'swim';
    case Bike = 'bike';
    case Ferry = 'ferry';
    case Tunnel = 'tunnel';
    case Stamp = 'stamp';
    case Shelter = 'shelter';
    case Warning = 'warning';
    case Parking = 'parking';
    case Food = 'food';
    case View = 'view';

    /**
     * The names that programs have for kinds of places, in <cmt>, <sym> and <type>. What is none of the others is a
     * sight, but a name that is known still decides before the next one is looked at.
     */
    private const array NAMES = [
        'water' => ['water', 'drinking water', 'water source'],
        'swim' => ['swimming', 'swimming area', 'beach'],
        'ferry' => ['ferry', 'boat ramp'],
        'food' => [
            'food', 'restaurant', 'fast food', 'pizza', 'coffee', 'cafe', 'bar', 'pub', 'winery',
        ],
        'shop' => [
            'convenience store', 'store', 'shopping center', 'supermarket', 'grocery store', 'shopping',
            'department store',
        ],
        'camp' => ['camping', 'campground', 'campsite', 'rv park'],
        'shelter' => [
            'lodging', 'hotel', 'hostel', 'shelter', 'lodge', 'residence', 'hut', 'rest stop', 'rest area',
            'picnic area', 'aid station',
        ],
        'view' => ['viewpoint', 'scenic area', 'overlook'],
        'warning' => [
            'caution', 'danger', 'alert', 'obstacle', 'steep incline', 'sharp curve', 'danger area',
            'skull and crossbones',
        ],
        'tunnel' => ['tunnel'],
        'stamp' => ['control', 'checkpoint'],
        'bike' => ['bike shop', 'car repair'],
        'parking' => ['parking', 'parking area'],
        'sight' => [
            'shower', 'anchor', 'marina', 'monument', 'castle', 'museum', 'church', 'summit', 'mountain pass', 'park',
            'forest', 'hospital', 'first aid', 'medical facility', 'pharmacy', 'flag', 'start', 'stop', 'finish',
            'segment start', 'segment end', 'bike parking', 'bikeshare', 'bike trail', 'restroom', 'toilet', 'gas',
            'gas station', 'transit', 'transport', 'bus stop', 'ground transportation', 'train station', 'railway',
            'trailhead', 'trail head', 'atm', 'bank', 'library', 'telephone', 'bridge', 'geocache', 'geocache found',
            'information', 'info', 'star',
        ],
    ];

    /** @param list<string> $names what is in <cmt>, <sym> and <type>, in this order */
    public static function called(array $names): self
    {
        foreach ($names as $name) {
            $name = mb_trim(preg_replace('/[^\p{L}\d]+/u', ' ', mb_strtolower($name)));
            $name = str_starts_with($name, 'flag ') ? 'flag' : $name;
            foreach (self::NAMES as $kind => $known) {
                if (in_array($name, $known, true)) {
                    return self::from($kind);
                }
            }
        }

        return self::Sight;
    }

    /** In a plan. */
    public function inPlan(): string
    {
        return strtoupper($this->value);
    }

    /** The name Ride with GPS has for it. */
    public function forRideWithGps(): string
    {
        return match ($this) {
            self::Water => 'water',
            self::Bakery, self::Food => 'food',
            self::Shop => 'convenience_store',
            self::Camp => 'camping',
            self::Sight => 'monument',
            self::Swim => 'swimming',
            self::Bike => 'bike_shop',
            self::Ferry => 'ferry',
            self::Tunnel, self::Warning => 'caution',
            self::Stamp => 'control',
            self::Shelter => 'rest_stop',
            self::Parking => 'parking',
            self::View => 'viewpoint',
        };
    }

    /** The name Garmin has for it. */
    public function forGarmin(): string
    {
        return match ($this) {
            self::Water => 'water',
            self::Bakery, self::Food => 'food',
            self::Shop => 'store',
            self::Camp => 'campsite',
            self::Sight, self::View => 'overlook',
            self::Swim, self::Parking => 'generic',
            self::Bike => 'service',
            self::Ferry => 'transport',
            self::Tunnel => 'tunnel',
            self::Stamp => 'checkpoint',
            self::Shelter => 'shelter',
            self::Warning => 'danger',
        };
    }

    /** What a device shows of it, where the name does not say it. Empty: the name is enough. */
    public function word(): string
    {
        return match ($this) {
            self::Sight, self::Tunnel, self::Warning => '',
            self::Bike => 'Bike help',
            default => ucfirst($this->value),
        };
    }

    /** @return list<string> names that say only the kind, and words a name may begin with that say it once more */
    public function generic(): array
    {
        return match ($this) {
            self::Water => ['water', 'drinking water', 'water tap', 'tap'],
            self::Shop => ['shop', 'supermarket'],
            self::Camp => ['camp', 'campsite', 'camping', 'kamp', 'autokamp', 'avtokamp', 'autocamp'],
            self::View => ['view', 'viewpoint'],
            self::Swim => ['swim', 'beach', 'plaža'],
            self::Bike => ['bike help', 'bike shop', 'bike repair stand', 'repair stand'],
            self::Ferry => ['ferry', 'boat'],
            self::Sight, self::Tunnel, self::Warning => [],
            default => [$this->value],
        };
    }
}
