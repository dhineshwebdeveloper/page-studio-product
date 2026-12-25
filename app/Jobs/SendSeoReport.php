<?php

namespace App\Jobs;

use App\Mail\SeoReportMail;
use App\Models\ActivityLog;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Sends the report to everyone the company chose, once a month. */
class SendSeoReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $workspaceId) {}

    public function handle(CurrentWorkspace $current): void
    {
        if (! $workspace = Workspace::find($this->workspaceId)) {
            return;
        }
        $current->run($workspace, function () use ($workspace) {
            $month = now()->format('Y-m');
            if (($workspace->seo['report_sent'] ?? null) === $month || ! ($to = $workspace->seo['report_to'] ?? [])) {
                return;
            }
            $mails = array_filter(array_map(fn ($email) => ($m = SeoReportMail::for($workspace, $email)) ? [$email, $m] : null, $to));
            if (! $mails) {
                return; // Nothing has been checked yet.
            }
            // First, so that a report never goes out twice.
            $workspace->forceFill(['seo' => ['report_sent' => $month] + $workspace->seo])->save();
            foreach ($mails as [$email, $mail]) {
                Mail::to($email)->queue($mail);
            }
            ActivityLog::record('seo.report_sent', 'Sent the monthly SEO report to '.implode(', ', $to));
        });
    }
}
