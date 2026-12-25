<?php

namespace App\Http\Controllers;

use App\Enums\PageStatus;
use App\Models\ActivityLog;
use App\Models\AiConnection;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Site;
use App\Support\CurrentWorkspace;

class DashboardController extends Controller
{
    public function __invoke(CurrentWorkspace $current)
    {
        $workspace = $current->require();
        $memberCount = $workspace->members()->count();
        $inviteCount = $workspace->invitations()->count();

        // Setup steps. Steps whose screens are not built yet stay open and say so.
        $typeCount = PageType::count();
        $activeTypes = PageType::where('status', 'active')->count();
        $ai = AiConnection::active();
        $site = Site::main();
        $counts = Page::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $pageCount = (int) $counts->sum();
        $steps = [
            ['label' => 'Create your workspace', 'detail' => $workspace->name, 'done' => true, 'route' => 'settings.workspace', 'action' => 'Settings'],
            ['label' => 'Add your AI key', 'detail' => $ai ? $ai->client()->name().', '.$ai->model : 'OpenAI, Claude, Gemini and more. Pages are written on your own account.', 'done' => (bool) $ai, 'route' => 'settings.ai', 'action' => $ai ? 'Open' : 'Add'],
            ['label' => 'Connect your website', 'detail' => $site?->name ?? 'WordPress, or any other system through a webhook.', 'done' => (bool) $site, 'route' => 'sites', 'action' => $site ? 'Open' : 'Connect'],
            ['label' => 'Create a page type', 'detail' => $typeCount ? $typeCount.' '.str('page type')->plural($typeCount).($activeTypes ? ", {$activeTypes} active" : ', none active yet') : 'For example "service in city": fields, sections, rules.', 'done' => $activeTypes > 0, 'route' => 'page-types', 'action' => $typeCount ? 'Open' : 'Create'],
            ['label' => 'Add your page data', 'detail' => $pageCount ? number_format($pageCount).' '.str('row')->plural($pageCount) : 'A Google Sheet or a CSV file: one row, one page.', 'done' => $pageCount > 0, 'route' => 'data', 'action' => $pageCount ? 'Open' : 'Add'],
            ['label' => 'Invite your team (if you have one)', 'detail' => $memberCount > 1 || $inviteCount > 0 ? $memberCount.' '.str('member')->plural($memberCount).($inviteCount ? ", {$inviteCount} invited" : '') : 'Editors write and check pages; admins publish.', 'done' => $memberCount > 1 || $inviteCount > 0, 'route' => 'team', 'action' => 'Invite'],
        ];
        $done = count(array_filter($steps, fn ($s) => $s['done']));

        // Where this workspace's pages are.
        $stages = [];
        foreach (PageStatus::stages() as $key => $stage) {
            $stages[] = ['key' => $key, 'label' => $stage['label'], 'what' => $stage['what'], 'count' => (int) $counts->only(array_column($stage['statuses'], 'value'))->sum()];
        }

        return view('dashboard', [
            'workspace' => $workspace,
            'steps' => $steps,
            'stepsDone' => $done,
            'stages' => $stages,
            'stageTotal' => array_sum(array_column($stages, 'count')),
            'toCheck' => count(array_filter($steps, fn ($s) => ! $s['done'] && $s['route'] !== 'team')) === 0 ? Page::where('status', PageStatus::ToCheck)->oldest('updated_at')->limit(6)->get() : null,
            'members' => $workspace->members()->orderBy('name')->limit(5)->get(),
            'memberCount' => $memberCount,
            'inviteCount' => $inviteCount,
            'activity' => ActivityLog::with('user')->latest('id')->limit(3)->get(),
        ]);
    }
}
