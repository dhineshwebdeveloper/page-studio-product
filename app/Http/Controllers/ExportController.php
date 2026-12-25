<?php

namespace App\Http\Controllers;

use App\Enums\PageStatus;
use App\Models\ActivityLog;
use App\Models\Page;
use App\Publishing\PageHtml;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Gate;
use ZipArchive;

class ExportController extends Controller
{
    /** Every approved and live page as a folder of HTML files, ready for any web server. */
    public function pages(CurrentWorkspace $current)
    {
        Gate::authorize('pages.publish');
        $workspace = $current->require();
        $query = Page::with('pageType', 'workspace')->whereIn('status', [PageStatus::Approved, PageStatus::Publishing, PageStatus::Live])->whereNotNull('content');
        if (! (clone $query)->exists()) {
            return redirect()->route('sites')->with('status', 'There are no approved pages to download yet.');
        }

        $file = tempnam(sys_get_temp_dir(), 'pages');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $count = 0;
        foreach ($query->lazyById(100) as $page) {
            $zip->addFromString(trim($page->url_path, '/').'/index.html', PageHtml::document($page, $page->content, $workspace->name));
            $count++;
        }
        $zip->close();
        ActivityLog::record('pages.exported', "Downloaded $count ".str('page')->plural($count).' as HTML');

        return response()->download($file, $workspace->slug.'-pages-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** The WordPress plugin, zipped the way WordPress wants it. */
    public function plugin()
    {
        $file = tempnam(sys_get_temp_dir(), 'plugin');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (glob(resource_path('wordpress/page-studio-connector/*')) as $path) {
            $zip->addFile($path, 'page-studio-connector/'.basename($path));
        }
        $zip->close();

        return response()->download($file, 'page-studio-connector.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
