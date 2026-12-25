<?php

namespace App\Seo;

use App\Models\GoogleConnection;
use App\Models\MapRank;
use App\Models\Workspace;
use App\Search\GoogleException;
use App\Search\Places;

/** The company in Google Maps: its place for a search, and whether its profile says what the company says. */
class MapCheck
{
    public const TERMS = 5;

    public const KM = [1, 2, 5, 10, 20];

    /** Ask Google from nine points: a square around the company, "km" apart. */
    public function measure(Workspace $workspace): void
    {
        $maps = $workspace->seo['maps'] ?? [];
        $key = GoogleConnection::first()?->places_key;
        if (! $key || empty($maps['place']) || empty($maps['terms'])) {
            throw new GoogleException('Add the key, your company and at least one search first.');
        }
        $country = strtolower($workspace->seo['company']['country'] ?? '');
        [$lat, $lng] = $this->middle($workspace, $key, $maps['place'], $country);
        foreach ($maps['terms'] as $term) {
            $ranks = [];
            foreach ([1, 0, -1] as $north) {
                foreach ([-1, 0, 1] as $east) {
                    $from = [$lat + $north * $maps['km'] / 110.574, $lng + $east * $maps['km'] / (111.32 * max(0.1, cos(deg2rad($lat))))];
                    $at = array_search($maps['place'], array_column(Places::search($key, $term, from: $from, country: $country), 'id'), true);
                    $ranks[] = $at === false ? null : $at + 1;
                }
            }
            MapRank::create(['term' => $term, 'km' => $maps['km'], 'ranks' => $ranks]);
        }
    }

    /** @return array{0: float, 1: float} */
    private function middle(Workspace $workspace, string $key, string $place, string $country): array
    {
        $at = Places::place($key, $place, 'id,location')['location'] ?? null;
        $city = $workspace->seo['company']['city'] ?? '';
        if (! $at && $city !== '') { // A company that visits its customers may hide its address.
            $at = Places::search($key, trim($city.' '.strtoupper($country)), 'places.location', country: $country)[0]['location'] ?? null;
        }
        if (! isset($at['latitude'], $at['longitude'])) {
            throw new GoogleException('Google shows no location for your company. Write your city under SEO, Settings, Your company, and we measure around it.');
        }

        return [(float) $at['latitude'], (float) $at['longitude']];
    }

    /**
     * Read the profile now and compare it. Google does not allow keeping its content, so nothing of this is saved.
     *
     * @return array{name: string, rating: ?float, reviews: int, link: ?string, points: list<array{ok: bool, text: string}>}
     */
    public function profile(Workspace $workspace): array
    {
        $key = GoogleConnection::first()?->places_key;
        $id = $workspace->seo['maps']['place'] ?? null;
        if (! $key || ! $id) {
            throw new GoogleException('Add the key and your company first.');
        }
        $p = Places::place($key, $id, 'id,displayName,formattedAddress,businessStatus,primaryTypeDisplayName,googleMapsUri,nationalPhoneNumber,internationalPhoneNumber,websiteUri,rating,userRatingCount,regularOpeningHours,photos');
        $c = $workspace->seo['company'] ?? [];
        $points = [];
        $add = function (bool $ok, string $text) use (&$points) {
            $points[] = compact('ok', 'text');
        };
        $flat = fn (string $s) => preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower($s));
        $digits = fn (string $s) => substr(preg_replace('/\D/', '', $s), -8);

        $status = $p['businessStatus'] ?? 'OPERATIONAL';
        $add($status === 'OPERATIONAL', $status === 'OPERATIONAL' ? 'Google shows the company as open.' : 'Google shows the company as closed. Correct this in your profile at once.');
        $name = (string) ($p['displayName']['text'] ?? '');
        if (filled($c['name'] ?? null)) {
            $same = $flat($name) === $flat($c['name']);
            $add($same, $same ? 'The name is the same as in your settings.' : "The name is \"$name\" at Google and \"{$c['name']}\" in your settings.");
        }
        $phone = (string) ($p['nationalPhoneNumber'] ?? $p['internationalPhoneNumber'] ?? '');
        if ($phone === '') {
            $add(false, 'No phone number is shown.');
        } elseif (filled($c['phone'] ?? null)) {
            $same = in_array($digits($c['phone']), [$digits($phone), $digits($p['internationalPhoneNumber'] ?? '')], true);
            $add($same, $same ? 'The phone number is the same as in your settings.' : "The phone number is $phone at Google and {$c['phone']} in your settings.");
        }
        $host = fn (?string $u) => preg_replace('/^www\./', '', strtolower((string) parse_url((string) $u, PHP_URL_HOST)));
        $web = $p['websiteUri'] ?? null;
        $own = $host(Report::website($workspace));
        $add($web && (! $own || $host($web) === $own), ! $web ? 'No website is linked.' : ($own && $host($web) !== $own ? 'The profile links to '.$host($web).', not to your website.' : 'It links to your website.'));
        if (filled($c['postcode'] ?? null) && filled($p['formattedAddress'] ?? null)) {
            $same = str_contains($flat($p['formattedAddress']), $flat($c['postcode']));
            $add($same, $same ? 'The postcode is the same as in your settings.' : "The address at Google does not hold your postcode {$c['postcode']}.");
        }
        $add(! empty($p['regularOpeningHours']), empty($p['regularOpeningHours']) ? 'No opening hours are shown.' : 'Opening hours are shown.');
        $photos = count($p['photos'] ?? []);
        $add($photos >= 5, $photos >= 10 ? 'There are ten or more photos.' : 'There '.($photos === 1 ? 'is 1 photo' : "are $photos photos").($photos < 5 ? '. Add your own, of your work and your people.' : '.'));
        $kind = $p['primaryTypeDisplayName']['text'] ?? null;
        $add((bool) $kind, $kind ? "The main category is \"$kind\". It decides most for which searches you are shown." : 'No main category is shown. Choose the one that fits best.');

        return ['name' => $name, 'rating' => $p['rating'] ?? null, 'reviews' => (int) ($p['userRatingCount'] ?? 0), 'link' => str_starts_with($p['googleMapsUri'] ?? '', 'https://') ? $p['googleMapsUri'] : null, 'points' => $points];
    }
}
