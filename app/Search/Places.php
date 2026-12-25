<?php

namespace App\Search;

use Illuminate\Support\Facades\Http;

/** Google Maps, through the Places API (New) and the company's own key. */
class Places
{
    private const BASE = 'https://places.googleapis.com/v1';

    /**
     * What Google Maps finds for a search, best first. Asking for "places.id" only is the cheapest call Google has.
     *
     * @param  ?array{0: float, 1: float}  $from  latitude and longitude of the person who searches
     * @return list<array>
     */
    public static function search(string $key, string $query, string $fields = 'places.id', ?array $from = null, string $country = ''): array
    {
        return Google::send(fn () => self::http($key, $fields)->post(self::BASE.'/places:searchText', array_filter([
            'textQuery' => $query, 'pageSize' => 20, 'includePureServiceAreaBusinesses' => true, 'regionCode' => $country,
            'locationBias' => $from ? ['circle' => ['center' => ['latitude' => $from[0], 'longitude' => $from[1]], 'radius' => 500.0]] : null,
        ])))->json('places') ?? [];
    }

    public static function place(string $key, string $id, string $fields): array
    {
        return Google::send(fn () => self::http($key, $fields)->get(self::BASE.'/places/'.rawurlencode($id)))->json() ?? [];
    }

    private static function http(string $key, string $fields)
    {
        return Http::asJson()->acceptJson()->timeout(30)->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => $fields]);
    }
}
