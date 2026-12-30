<?php

declare(strict_types=1);

namespace App\Domain;

/** What the sky was like, as the services weather and activities say it. */
enum Sky: string
{
    case Clear = 'CLEAR';
    case MostlyClear = 'MOSTLY_CLEAR';
    case PartlyCloudy = 'PARTLY_CLOUDY';
    case Overcast = 'OVERCAST';
    case Fog = 'FOG';
    case Drizzle = 'DRIZZLE';
    case Rain = 'RAIN';
    case HeavyRain = 'HEAVY_RAIN';
    case Showers = 'SHOWERS';
    case FreezingRain = 'FREEZING_RAIN';
    case Snow = 'SNOW';
    case HeavySnow = 'HEAVY_SNOW';
    case Thunderstorm = 'THUNDERSTORM';
    case Unknown = 'UNKNOWN';
}
