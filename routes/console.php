<?php

use App\Billing\Billing;
use App\Billing\BillingException;
use App\Enums\PageStatus;
use App\Jobs\AskAi;
use App\Jobs\CheckMaps;
use App\Jobs\RefreshRelatedPages;
use App\Jobs\SendSeoReport;
use App\Jobs\SyncSheet;
use App\Jobs\UpdateSearchResults;
use App\Models\DataSource;
use App\Models\GoogleConnection;
use App\Models\Page;
use App\Models\SeoIssue;
use App\Models\SeoReport;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Publishing\PublishQueue;
use App\Search\UpdateFeeds;
use App\Seo\SeoWork;
use App\Support\CurrentWorkspace;
use App\Support\Running;
use App\Writing\WriteQueue;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:try {to}', function (string $to) {
    Mail::raw('This email shows that '.config('app.name').' can send email.', fn ($m) => $m->to($to)->subject('Email works'));
    $this->info(in_array(config('mail.default'), ['log', 'array'], true) ? 'Email is off (MAIL_MAILER='.config('mail.default').'). It was written to storage/logs only.' : "Sent to $to with ".config('mail.default').'. Look in the inbox and in spam.');
})->purpose('Send one test email with the settings of .env');

// One company's trouble must not stop the work of the others.
$each = function (iterable $workspaces, callable $do) {
    foreach ($workspaces as $workspace) {
        try {
            app(CurrentWorkspace::class)->run($workspace, $do);
        } catch (Throwable $e) {
            report($e);
        }
    }
};

Schedule::call(fn () => Running::scheduler())->everyMinute()->name('alive');

// What a lost job left behind. The longest job with all its tries takes about half an hour.
Schedule::call(function () {
    $old = now()->subHours(2);
    Page::withoutGlobalScopes()->where('status', PageStatus::Writing)->where('updated_at', '<', $old)->update(['status' => PageStatus::Failed, 'error' => 'Writing was interrupted. Try again.']);
    Page::withoutGlobalScopes()->where('status', PageStatus::Publishing)->where('updated_at', '<', $old)->update(['status' => PageStatus::Approved, 'publish_error' => 'Publishing was interrupted. Try again.']);
    SeoIssue::withoutGlobalScopes()->where('status', 'preparing')->where('updated_at', '<', $old)->update(['status' => 'open', 'error' => 'This was interrupted. Try again.']);
    SeoIssue::withoutGlobalScopes()->whereIn('status', ['applying', 'checking'])->where('updated_at', '<', $old)->update(['status' => 'proposed', 'error' => 'This was interrupted. Try again.']);
})->hourly()->name('interrupted')->withoutOverlapping();

// A few approved pages a day, for companies that asked for it.
Schedule::call(function () use ($each) {
    $each(Workspace::whereNotNull('seo->per_day')->get(), fn ($workspace) => PublishQueue::some((int) $workspace->seo['per_day']));
})->dailyAt('06:00')->name('pages-a-day')->withoutOverlapping();

// Deleted companies are erased for good.
Schedule::call(function () {
    Workspace::onlyTrashed()->where('deleted_at', '<', now()->subDays(config('studio.keep_deleted_days')))->get()->each->forceDelete();
})->dailyAt('04:30')->name('erase-deleted')->withoutOverlapping();

// Fresh Google Search numbers for every company, each night. Runs outside any workspace, so the data wall is lifted for the ids only.
Schedule::call(function () {
    GoogleConnection::withoutGlobalScopes()->whereNotNull('property')->pluck('workspace_id')->each(fn ($id) => UpdateSearchResults::dispatch($id));
})->dailyAt('03:00')->name('google-results')->withoutOverlapping();

Schedule::call(function () {
    DataSource::withoutGlobalScopes()->where('kind', 'sheet')->where('auto_sync', true)->get(['id', 'workspace_id'])->each(fn ($s) => SyncSheet::dispatch($s->workspace_id, $s->id));
})->dailyAt('02:00')->name('daily-sheets')->withoutOverlapping();

// Webhooks bring changes at once. This catches the ones that got lost.
Schedule::call(function () {
    foreach (Subscription::withoutGlobalScopes()->get() as $sub) {
        try {
            Billing::sync($sub->gatewayClient(), $sub->gateway_id);
        } catch (BillingException) {
            // Tomorrow again.
        }
    }
})->dailyAt('04:00')->name('billing-sync')->withoutOverlapping();

// Older pages also link to the ones that went online since.
Schedule::call(function () {
    Workspace::whereNotNull('seo->related')->pluck('id')->each(fn ($id) => RefreshRelatedPages::dispatch($id));
})->dailyAt('01:00')->name('related-pages')->withoutOverlapping();

Schedule::call(function () use ($each) {
    $each(Workspace::where('seo->weekly', true)->get(), fn () => SeoWork::start(weekly: true));
})->weeklyOn(1, '05:00')->name('weekly-seo')->withoutOverlapping();

Schedule::call(function () {
    Workspace::whereNotNull('seo->maps->place')->pluck('id')->each(fn ($id) => CheckMaps::start($id));
})->weeklyOn(1, '05:30')->name('google-maps')->withoutOverlapping();

// News of Google and Bing, once for everyone.
Schedule::call(fn () => UpdateFeeds::fetch())->dailyAt('00:30')->name('search-updates')->withoutOverlapping();

// The advisor: ask the AI assistants, then write what to do this week. After the website check of the same morning.
Schedule::call(function () use ($each) {
    $each(Workspace::where('seo->agent', true)->get(), fn ($workspace) => WriteQueue::blocked() ?: AskAi::start($workspace->id, 'advise'));
})->weeklyOn(1, '06:30')->name('seo-advisor')->withoutOverlapping();

// The monthly report: a fresh check first where the last one is old, then the email.
Schedule::call(function () use ($each) {
    $each(Workspace::whereNotNull('seo->report_to')->get(), fn () => SeoReport::where('status', 'done')->where('finished_at', '>', now()->subDays(6))->exists() ?: SeoWork::start());
})->monthlyOn(1, '05:15')->name('report-check')->withoutOverlapping();

Schedule::call(function () {
    Workspace::whereNotNull('seo->report_to')->pluck('id')->each(fn ($id) => SendSeoReport::dispatch($id));
})->monthlyOn(1, '07:30')->name('report-mail')->withoutOverlapping();
