<?php
declare(strict_types=1);

/**
 * Interface for checking whether a coordinate is inside a geofence.
 */
interface GeofenceCheckerInterface
{
    public function isWithin(
        float $centerLat,
        float $centerLng,
        float $checkLat,
        float $checkLng,
        int $radiusMeters
    ): bool;
}

