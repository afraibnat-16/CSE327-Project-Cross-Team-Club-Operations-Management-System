<?php

namespace App\Enums;

/** The six places a booth can go in the second-floor arena. */
enum BoothLocation: string
{
    case NacFront = 'NAC-Front';
    case NacMiddle = 'NAC-Middle';
    case NacBack = 'NAC-Back';
    case SacFront = 'SAC-Front';
    case SacMiddle = 'SAC-Middle';
    case SacBack = 'SAC-Back';

    // The text shown on screen (same as the saved value).
    public function label(): string
    {
        return $this->value;
    }

    /** @return string[] the values for a drop-down list */
    public static function options(): array
    {
        return array_map(fn (self $location) => $location->value, self::cases());
    }
}
