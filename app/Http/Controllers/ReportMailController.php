<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Support\Facades\URL;

/** Lets someone without an account stop the monthly report. Mail programs open links by themselves, so only the button counts. */
class ReportMailController extends Controller
{
    public static function link(Workspace $workspace, string $email): string
    {
        return URL::signedRoute('report-mail.stop', ['workspace' => $workspace->public_id, 'reader' => sha1(mb_strtolower($email))]);
    }

    public function show(string $workspace)
    {
        return view('site.report-mail', ['company' => Workspace::where('public_id', $workspace)->firstOrFail()->name, 'done' => false]);
    }

    public function stop(string $workspace, string $reader)
    {
        $w = Workspace::where('public_id', $workspace)->firstOrFail();
        $left = array_values(array_filter($w->seo['report_to'] ?? [], fn ($e) => sha1(mb_strtolower($e)) !== $reader));
        $w->forceFill(['seo' => ['report_to' => $left] + ($w->seo ?? [])])->save();

        return view('site.report-mail', ['company' => $w->name, 'done' => true]);
    }
}
