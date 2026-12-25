<?php

namespace App\Mail;

use App\Http\Controllers\ReportMailController;
use App\Livewire\Seo\Answers;
use App\Models\Workspace;
use App\Seo\ReportData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The monthly report for one reader. Holds finished sentences, so it can be sent later without looking anything up. */
class SeoReportMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [60, 600, 3600];

    /** @param  array{company: string, website: string, checked: string, numbers: list<array>, summary: ?string, lists: array<string, list<string>>}  $report */
    public function __construct(public array $report, public string $stop) {}

    /** Call inside the workspace. */
    public static function for(Workspace $workspace, string $email): ?self
    {
        $d = ReportData::for($workspace);
        if (! $d['last']) {
            return null;
        }
        $path = fn (string $u) => parse_url($u, PHP_URL_PATH) ?: '/';
        $numbers = array_values(array_filter([
            $d['last']->score !== null ? ['Website health', $d['last']->score.' of 100', null] : null,
            ['Problems solved in 30 days', number_format($d['done']->count()), null],
            $d['now'] ? ['Clicks from Google, 28 days', number_format($d['now']['clicks']), ReportData::change($d['now']['clicks'], $d['before']['clicks'] ?? null)] : null,
            $d['now'] ? ['Seen in Google, 28 days', number_format($d['now']['impressions']), ReportData::change($d['now']['impressions'], $d['before']['impressions'] ?? null)] : null,
        ]));

        return new self([
            'company' => $workspace->name, 'website' => $d['last']->url, 'checked' => $d['last']->finished_at->timezone($d['tz'])->format('j F Y'), 'numbers' => $numbers, 'summary' => $d['last']->summary,
            'lists' => array_filter([
                'Solved in the last 30 days' => $d['done']->take(10)->map(fn ($i) => $i->heading().': '.$path($i->url))->values()->all(),
                'Next' => $d['open']->take(5)->map(fn ($i) => $i->heading().': '.$path($i->url))->all(),
                'Pages with more visitors' => $d['winning']->map(fn ($r) => $path($r->url).": {$r->prev_clicks} to {$r->clicks} clicks")->values()->all(),
                'Pages with fewer visitors' => $d['losing']->map(fn ($r) => $path($r->url).": {$r->prev_clicks} to {$r->clicks} clicks")->values()->all(),
                'Searches you follow' => $d['tracked']->take(10)->map(fn ($k) => "{$k->term}: place {$k->position}")->all(),
                'AI answers' => array_merge($d['ai'] ? ['Google showed you '.number_format($d['ai']['impressions']).' times in its AI answers in 28 days, '.number_format($d['ai']['prev_impressions']).' in the 28 days before'] : [],
                    $d['answers']->groupBy('provider')->map(fn ($g, $p) => (Answers::NAMES[$p] ?? $p).' named you in '.$g->filter(fn ($a) => $a->named || $a->linked)->count()." of {$g->count()} answers")->values()->all()),
                'Google Maps' => $d['maps']->map(fn ($m) => "{$m['now']->term}: among the first three from {$m['now']->top()} of 9 points around you")->all(),
            ]),
        ], ReportMailController::link($workspace, $email));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "SEO report for {$this->report['company']}, ".now()->format('F Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.seo-report', text: 'mail.seo-report-text');
    }
}
