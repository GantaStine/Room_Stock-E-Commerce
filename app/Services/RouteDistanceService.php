<?php

namespace App\Services;

use App\Exceptions\DeliveryRadiusExceededException;
use App\Exceptions\RouteDistanceUnavailableException;
use App\Models\Branch;
use App\Models\ShippingSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RouteDistanceService
{
    private const MAX_DELIVERY_DISTANCE_KM = 50;

    /**
     * @return array{distance_km: float, shipping_fee: float}
     */
    public function quote(
        Branch $branch,
        float $destinationLatitude,
        float $destinationLongitude,
        ShippingSetting $settings,
    ): array {
        if ($branch->latitude === null || $branch->longitude === null) {
            throw new RouteDistanceUnavailableException('Lokasi cabang belum dikonfigurasi.');
        }

        $coordinates = implode(';', [
            number_format((float) $branch->longitude, 7, '.', '').','.number_format((float) $branch->latitude, 7, '.', ''),
            number_format($destinationLongitude, 7, '.', '').','.number_format($destinationLatitude, 7, '.', ''),
        ]);
        $url = rtrim((string) config('services.osrm.url'), '/').'/route/v1/driving/'.$coordinates;

        try {
            $response = Http::withHeaders([
                'User-Agent' => config('app.name').' ('.config('app.url').')',
                'Referer' => config('app.url'),
            ])
                ->connectTimeout(2)
                ->timeout(5)
                ->get($url, ['overview' => 'false']);
        } catch (ConnectionException $exception) {
            Log::warning('OSRM route estimation failed to connect.', ['branch_id' => $branch->id]);

            throw new RouteDistanceUnavailableException('Layanan perhitungan rute tidak tersedia.', previous: $exception);
        }

        $distanceMeters = $response->json('routes.0.distance');

        if (! $response->successful() || $response->json('code') !== 'Ok' ||
            ! is_numeric($distanceMeters) || $distanceMeters < 0) {
            Log::warning('OSRM returned an invalid route estimate.', [
                'branch_id' => $branch->id,
                'status' => $response->status(),
            ]);

            throw new RouteDistanceUnavailableException('Layanan perhitungan rute mengembalikan hasil yang tidak valid.');
        }

        if ($distanceMeters > self::MAX_DELIVERY_DISTANCE_KM * 1000) {
            throw new DeliveryRadiusExceededException('Alamat pengiriman berada di luar jangkauan maksimum 50 km dari toko.');
        }

        $extraKilometers = max(
            0,
            (int) ceil(($distanceMeters - ((float) $settings->included_distance_km * 1000)) / 1000),
        );
        $shippingFee = (float) $settings->base_fee
            + (float) $settings->additional_fee
            + ($extraKilometers * (float) $settings->per_kilometer_fee);

        return [
            'distance_km' => round($distanceMeters / 1000, 2),
            'shipping_fee' => round($shippingFee, 2),
        ];
    }
}
