<?php

namespace App\Data;

use App\Models\GoogleConnection;
use App\Search\Google;
use App\Search\GoogleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reads one tab of a Google Sheet that is shared as "Anyone with the link can view", through Google's CSV export,
 * or a private one that is shared with the company's service account.
 * Only the sheet's id is taken from what the user pastes, so the server never opens any other address.
 */
class GoogleSheet
{
    /** @return array{id: string, gid: ?string} */
    public static function fromLink(string $link): array
    {
        if (! preg_match('#^https://docs\.google\.com/spreadsheets/(?:u/\d+/)?d/([A-Za-z0-9_-]{20,120})(?:[/?\#]|$)#', trim($link), $m)) {
            throw new DataException('Paste the link of a Google Sheet. It starts with https://docs.google.com/spreadsheets/d/');
        }

        return ['id' => $m[1], 'gid' => preg_match('/[?#&]gid=(\d{1,20})/', $link, $g) ? $g[1] : null];
    }

    /** Through the company's own service account (the one of the Google results screen), if the sheet is shared with it. */
    private static function fetchPrivate(string $id, ?string $gid): string
    {
        $google = GoogleConnection::first();
        $hint = 'This sheet is private. In Google Sheets choose Share, then "Anyone with the link" as Viewer';
        if (! $google?->private_key) {
            throw new DataException("$hint.");
        }
        try {
            $rows = Google::sheet(Google::token($google->client_email, $google->private_key, 'https://www.googleapis.com/auth/spreadsheets.readonly'), $id, $gid);
        } catch (GoogleException $e) {
            throw new DataException("$hint, or share it with {$google->client_email} and turn on the Google Sheets API. {$e->getMessage()}");
        }
        $width = max(array_map('count', $rows) ?: [0]);
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, array_pad(array_map('strval', $row), $width, ''), escape: '');
        }
        rewind($out);
        $csv = stream_get_contents($out, CsvTable::MAX_BYTES + 1);
        if (strlen($csv) > CsvTable::MAX_BYTES) {
            throw new DataException('This sheet is larger than 5 MB. Split it into smaller sheets.');
        }

        return $csv;
    }

    public static function fetch(string $id, ?string $gid): string
    {
        $query = array_filter(['format' => 'csv', 'gid' => $gid], fn ($v) => $v !== null);
        try {
            $response = Http::connectTimeout(10)->timeout(30)->withOptions(['stream' => true])
                ->get('https://docs.google.com/spreadsheets/d/'.rawurlencode($id).'/export', $query);
        } catch (ConnectionException) {
            throw new DataException('Google Sheets could not be reached. Try again in a minute.');
        }

        if ($response->status() === 404 || $response->status() === 410) {
            throw new DataException('Google found no sheet at this link. Check that it was not deleted.');
        }
        if ($response->status() === 400) {
            throw new DataException('Google could not open this tab of the sheet. Open the tab and copy its link again.');
        }
        // A private sheet answers with a sign-in page instead of the data.
        if (in_array($response->status(), [401, 403], true) || ($response->ok() && ! str_contains(strtolower($response->header('Content-Type')), 'csv'))) {
            return self::fetchPrivate($id, $gid);
        }
        if (! $response->ok()) {
            throw new DataException("Google Sheets answered with an error ({$response->status()}). Try again in a minute.");
        }

        $body = $response->toPsrResponse()->getBody();
        $csv = '';
        while (! $body->eof()) {
            $csv .= $body->read(65536);
            if (strlen($csv) > CsvTable::MAX_BYTES) {
                throw new DataException('This sheet is larger than 5 MB. Split it into smaller sheets.');
            }
        }

        return $csv;
    }
}
