<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RoutingService
{
    private const CACHE_TTL_MINUTES = 10;

    /**
     * Compute road route via OSRM with Laravel cache keyed by rounded coordinates,
     * falling back cleanly to Haversine straight-line distance/ETA if unavailable.
     */
    public function getRoute(float $fromLat, float $fromLng, float $toLat, float $toLng): array
    {
        $cacheKey = sprintf(
            'osrm_route:%.4f,%.4f:%.4f,%.4f',
            $fromLat,
            $fromLng,
            $toLat,
            $toLng
        );

        return Cache::remember($cacheKey, now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($fromLat, $fromLng, $toLat, $toLng) {
            $fallbackKm = $this->haversineKm($fromLat, $fromLng, $toLat, $toLng);
            $fallbackMin = max(3, (int) round(($fallbackKm / 28) * 60));

            $fallback = [
                'distance_km'  => $fallbackKm,
                'duration_min' => $fallbackMin,
                'coordinates'  => [
                    [$fromLat, $fromLng],
                    [$toLat, $toLng],
                ],
                'is_fallback'  => true,
                'source'       => 'haversine',
            ];

            try {
                $url = sprintf(
                    'https://router.project-osrm.org/route/v1/driving/%s,%s;%s,%s?overview=full&geometries=geojson',
                    $fromLng,
                    $fromLat,
                    $toLng,
                    $toLat
                );

                $res = Http::timeout(4)->acceptJson()->get($url);
                if (! $res->successful()) {
                    return $fallback;
                }

                $route = $res->json('routes.0');
                if (! is_array($route) || empty($route['geometry']['coordinates'])) {
                    return $fallback;
                }

                $coords = array_map(
                    fn ($pair) => [(float) $pair[1], (float) $pair[0]],
                    $route['geometry']['coordinates']
                );

                return [
                    'distance_km'  => round(((float) $route['distance']) / 1000, 1),
                    'duration_min' => max(1, (int) round(((float) $route['duration']) / 60)),
                    'coordinates'  => $coords,
                    'is_fallback'  => false,
                    'source'       => 'osrm',
                ];
            } catch (\Throwable) {
                return $fallback;
            }
        });
    }

    public function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 1);
    }
}
