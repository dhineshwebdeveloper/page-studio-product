<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ReportMailController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SwitchWorkspaceController;
use App\Livewire\ActivityList;
use App\Livewire\Billing\Index as BillingIndex;
use App\Livewire\Data\Import as DataImport;
use App\Livewire\Data\Index as DataIndex;
use App\Livewire\Pages\Index as PageIndex;
use App\Livewire\Pages\RowForm as PageRowForm;
use App\Livewire\Pages\Show as PageShow;
use App\Livewire\PageTypes\Editor as PageTypeEditor;
use App\Livewire\PageTypes\Index as PageTypeIndex;
use App\Livewire\Search\Index as SearchIndex;
use App\Livewire\Seo\Advice as SeoAdvisor;
use App\Livewire\Seo\Answers as SeoAnswers;
use App\Livewire\Seo\Index as SeoIndex;
use App\Livewire\Seo\Keywords as SeoKeywords;
use App\Livewire\Seo\Links as SeoLinks;
use App\Livewire\Seo\Maps as SeoMaps;
use App\Livewire\Seo\Plan as SeoPlan;
use App\Livewire\Seo\Summary as SeoSummary;
use App\Livewire\Seo\Tools as SeoTools;
use App\Livewire\Settings\AiKeys;
use App\Livewire\Sites\Index as SiteIndex;
use App\Livewire\Team\Members;
use App\Livewire\Workspace\Create as CreateWorkspace;
use App\Livewire\Workspace\Settings as WorkspaceSettings;
use Illuminate\Support\Facades\Route;

// The product's own website.
Route::get('/', [SiteController::class, 'home'])->name('home');
foreach (['pricing', 'docs', 'terms', 'privacy'] as $page) {
    Route::get("/$page", [SiteController::class, 'page'])->defaults('page', $page)->name($page);
}
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SiteController::class, 'robots']);

Route::post('/webhooks/{gateway}', BillingWebhookController::class)->name('webhooks.billing');

// Invite links work for guests and signed-in users.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');

// The monthly report also goes to people without an account.
Route::middleware('signed')->group(function () {
    Route::get('/report-mail/{workspace}/{reader}', [ReportMailController::class, 'show'])->name('report-mail.stop');
    Route::post('/report-mail/{workspace}/{reader}', [ReportMailController::class, 'stop']);
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/workspaces/create', CreateWorkspace::class)->name('workspaces.create');

    Route::middleware('workspace')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/page-types', PageTypeIndex::class)->name('page-types');
        Route::get('/page-types/{pageType}', PageTypeEditor::class)->name('page-types.edit');
        Route::get('/data', DataIndex::class)->name('data');
        Route::get('/data/new', DataImport::class)->name('data.new');
        Route::get('/data/{source}', DataImport::class)->name('data.edit');
        Route::get('/pages', PageIndex::class)->name('pages');
        Route::get('/pages/export', [ExportController::class, 'pages'])->name('pages.export');
        Route::get('/pages/new', PageRowForm::class)->name('pages.new');
        Route::get('/pages/{page}', PageShow::class)->name('pages.show');
        Route::get('/pages/{page}/data', PageRowForm::class)->name('pages.data');
        Route::get('/websites', SiteIndex::class)->name('sites');
        Route::get('/websites/wordpress-plugin', [ExportController::class, 'plugin'])->name('sites.plugin');
        Route::get('/seo', SeoIndex::class)->name('seo');
        Route::get('/seo/searches', SeoKeywords::class)->name('seo.keywords');
        Route::get('/seo/plan', SeoPlan::class)->name('seo.plan');
        Route::get('/seo/advice', SeoAdvisor::class)->name('seo.advice');
        Route::get('/seo/ai', SeoAnswers::class)->name('seo.ai');
        Route::get('/seo/maps', SeoMaps::class)->name('seo.maps');
        Route::get('/seo/links', SeoLinks::class)->name('seo.links');
        Route::get('/seo/report', SeoSummary::class)->name('seo.report');
        Route::get('/seo/tools', SeoTools::class)->name('seo.tools');
        Route::get('/billing', BillingIndex::class)->name('billing');
        Route::get('/google', SearchIndex::class)->name('google');
        Route::get('/settings/ai', AiKeys::class)->name('settings.ai');
        Route::get('/team', Members::class)->name('team');
        Route::get('/settings/workspace', WorkspaceSettings::class)->name('settings.workspace');
        Route::get('/activity', ActivityList::class)->name('activity');
        Route::view('/profile', 'profile')->name('profile');
        Route::delete('/profile', [AccountController::class, 'destroy'])->middleware('throttle:6,1')->name('profile.delete');
        Route::post('/workspaces/{workspace}/switch', SwitchWorkspaceController::class)->name('workspaces.switch');
    });
});
