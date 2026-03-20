<?php
declare(strict_types=1);

/**
 * Geofence implementation using haversine distance over the Earth's surface.
 */
final class HaversineGeofenceChecker implements GeofenceCheckerInterface
{
    use GeoMathTrait;

    public function isWithin(
        float $centerLat,
        float $centerLng,
        float $checkLat,
        float $checkLng,
        int $radiusMeters
    ): bool {
        $distance = $this->distanceMeters($centerLat, $centerLng, $checkLat, $checkLng);
        return $distance <= max(0, $radiusMeters);
    }
}

