<?php

namespace App\Services;

use App\Exceptions\AddressGeocodingUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class AddressGeocodingService
{
    /**
     * @return array{address: string, latitude: float, longitude: float}
     */
    public function geocode(string $address): array
    {
        $address = trim($address);
        $cacheKey = 'shipping-address:'.hash('sha256', mb_strtolower($address));

        return Cache::remember($cacheKey, now()->addDay(), function () use ($address): array {
            $places = $this->request('/search', [
                'q' => $address.', Jambi, Indonesia',
                'format' => 'jsonv2',
                'limit' => 1,
                'countrycodes' => 'id',
            ]);

            return $this->location(is_array($places) ? ($places[0] ?? null) : null);
        });
    }

    /**
     * @return array{address: string, latitude: float, longitude: float}
     */
    public function reverse(float $latitude, float $longitude): array
    {
        $cacheKey = 'shipping-coordinate:'.hash('sha256', number_format($latitude, 6, '.', '').','.number_format($longitude, 6, '.', ''));

        return Cache::remember($cacheKey, now()->addDay(), function () use ($latitude, $longitude): array {
            $place = $this->request('/reverse', [
                'lat' => number_format($latitude, 7, '.', ''),
                'lon' => number_format($longitude, 7, '.', ''),
                'format' => 'jsonv2',
            ]);

            return $this->location($place);
        });
    }

    /**
     * @param  array<string, mixed>|null  $place
     * @return array{address: string, latitude: float, longitude: float}
     */
    private function location(?array $place): array
    {
        if (
            ! is_array($place)
            || ! is_numeric($place['lat'] ?? null)
            || ! is_numeric($place['lon'] ?? null)
            || ! is_string($place['display_name'] ?? null)
            || trim($place['display_name']) === ''
        ) {
            throw new AddressGeocodingUnavailableException('Alamat tidak ditemukan. Periksa alamat lengkap dan coba lagi.');
        }

        $latitude = (float) $place['lat'];
        $longitude = (float) $place['lon'];

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new AddressGeocodingUnavailableException('Peta mengembalikan koordinat yang tidak valid. Coba lagi.');
        }

        return [
            'address' => $place['display_name'],
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * @param  array<string, string|int>  $parameters
     * @return array<string|int, mixed>
     */
    private function request(string $path, array $parameters): array
    {
        try {
            $response = RateLimiter::attempt(
                'nominatim-roomstock',
                1,
                fn (): Response => Http::acceptJson()
                    ->withHeaders(['User-Agent' => config('app.name').' ('.config('app.url').')'])
                    ->connectTimeout(2)
                    ->timeout(5)
                    ->get(rtrim((string) config('services.nominatim.url'), '/').$path, $parameters),
                1,
            );
        } catch (ConnectionException $exception) {
            Log::warning('Address geocoding service failed to connect.');

            throw new AddressGeocodingUnavailableException('Layanan peta tidak dapat dihubungi. Periksa koneksi internet dan coba lagi.', previous: $exception);
        }

        if (! ($response instanceof Response)) {
            throw new AddressGeocodingUnavailableException('Tunggu sebentar sebelum mencari lokasi lagi.');
        }

        if (! $response->successful()) {
            Log::warning('Address geocoding service returned an unsuccessful response.', [
                'status' => $response->status(),
            ]);

            throw new AddressGeocodingUnavailableException('Layanan peta sedang tidak tersedia. Coba lagi sebentar.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            Log::warning('Address geocoding service returned an invalid response.');

            throw new AddressGeocodingUnavailableException('Layanan peta mengembalikan hasil yang tidak valid. Coba lagi.');
        }

        return $data;
    }
}
