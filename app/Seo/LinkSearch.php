<?php

namespace App\Seo;

use App\Models\ActivityLog;
use App\Models\LinkProspect;
use App\Models\SeoConnection;
use App\Models\Workspace;

/** Compares who links to the competitors with who links to us. */
class LinkSearch
{
    public const OWN = 100;

    public const THEIRS = 50;

    /** Above this stand the giants, such as Google or Wikipedia, which nobody can ask for a link. */
    private const TOP = 70;

    /** Anyone can put a link there, or nobody can ask for one. */
    private const PLATFORMS = '/(^|\.)(google|facebook|instagram|twitter|x|linkedin|youtube|pinterest|tiktok|reddit|medium|wordpress|blogspot|tumblr|wixsite|weebly|webflow|myshopify|github|amazonaws|cloudfront|bit|t|apple|microsoft)\.[a-z.]{2,8}$/';

    /** @return int new websites */
    public function run(Workspace $workspace, string $tool): int
    {
        $client = (SeoConnection::where('tool', $tool)->first() ?? throw new SeoException('Connect this tool first.'))->client();
        $rivals = $workspace->seo['competitors'] ?? [];
        $own = SeoTool::domain((string) Report::website($workspace));
        if (! $rivals || $own === '') {
            throw new SeoException('Name your competitors under SEO, Settings first.');
        }
        $mine = $client->linking($own, self::OWN, self::TOP);
        $have = array_column($mine['rows'], 'authority', 'domain');
        // Both lists begin with the strongest. Below the end of a full list of ours we cannot know, so we say nothing there.
        $floor = $mine['full'] && $have ? min($have) : -1;

        $found = [];
        foreach ($rivals as $rival) {
            foreach ($client->linking($rival, self::THEIRS, self::TOP)['rows'] as $l) {
                if (isset($have[$l['domain']]) || $l['authority'] <= $floor || $l['domain'] === $own || in_array($l['domain'], $rivals, true) || preg_match(self::PLATFORMS, $l['domain'])) {
                    continue;
                }
                $found[$l['domain']] ??= ['authority' => $l['authority'], 'rivals' => []];
                $found[$l['domain']]['rivals'][] = $rival;
            }
        }

        foreach (LinkProspect::where('status', 'asked')->whereIn('domain', array_keys($have))->get() as $won) {
            $won->update(['status' => 'won']);
            ActivityLog::record('seo.link_won', "{$won->domain} links to you now");
        }
        LinkProspect::where('status', 'open')->whereNotIn('domain', array_keys($found))->delete();
        $known = LinkProspect::pluck('domain')->flip();
        foreach ($found as $domain => $f) {
            LinkProspect::updateOrCreate(['domain' => $domain], $f + ['tool' => $tool]);
        }

        return count(array_diff_key($found, $known->all()));
    }
}
