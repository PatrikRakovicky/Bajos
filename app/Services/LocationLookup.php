<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class LocationLookup
{
    public function fromIp(?string $ip): ?string
    {
        if (! config('services.geolocation.enabled')) {
            return null;
        }

        if (! $this->isPublic($ip)) {
            if (app()->environment('production')) {
                return null;
            }

            $ip = $this->isPublic(config('services.geolocation.dev_ip')) ? config('services.geolocation.dev_ip') : null;
        }

        $url = $ip === null ? 'https://get.geojs.io/v1/ip/geo.json' : "https://get.geojs.io/v1/ip/geo/{$ip}.json";

        return Cache::remember('geo:ip:'.hash('sha256', $ip ?? 'self'), now()->addDay(), function () use ($url): ?string {
            try {
                $data = Http::timeout(3)->acceptJson()->get($url)->throw()->json();
            } catch (Throwable $e) {
                report($e);

                return null;
            }

            return filled($data['city'] ?? null) ? (string) $data['city'] : null;
        });
    }

    public function fromCoordinates(float $latitude, float $longitude): ?string
    {
        if (! config('services.geolocation.enabled') || abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        $latitude = round($latitude, 2);
        $longitude = round($longitude, 2);

        return Cache::remember("geo:coords:{$latitude},{$longitude}", now()->addWeek(), function () use ($latitude, $longitude): ?string {
            try {
                $address = Http::timeout(4)
                    ->withUserAgent(config('app.name').' marketplace ('.config('app.url').')')
                    ->acceptJson()
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'zoom' => 10,
                        'accept-language' => 'sk',
                    ])
                    ->throw()
                    ->json('address', []);
            } catch (Throwable $e) {
                report($e);

                return null;
            }

            foreach (['city', 'town', 'village', 'municipality'] as $key) {
                if (filled($address[$key] ?? null)) {
                    return (string) $address[$key];
                }
            }

            return null;
        });
    }

    private function isPublic(?string $ip): bool
    {
        return filled($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
