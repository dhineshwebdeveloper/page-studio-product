<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\CurrentWorkspace;

class DashboardController extends Controller
{
    public function __invoke(CurrentWorkspace $current)
    {
        $workspace = $current->require();
        $memberCount = $workspace->members()->count();
        $inviteCount = $workspace->invitations()->count();

        // Setup steps. Steps whose screens are not built yet stay open and say so.
        $typeCount = \App\Models\PageType::count();
        $activeTypes = \App\Models\PageType::where('status', 'active')->count();
        $steps = [
            ['label' => 'Create your workspace', 'detail' => $workspace->name, 'done' => true, 'route' => 'settings.workspace', 'action' => 'Settings'],
            ['label' => 'Invite your team', 'detail' => $memberCount > 1 || $inviteCount > 0 ? $memberCount.' '.str('member')->plural($memberCount).($inviteCount ? ", {$inviteCount} invited" : '') : 'Editors write and check pages; admins publish.', 'done' => $memberCount > 1 || $inviteCount > 0, 'route' => 'team', 'action' => 'Invite'],
            ['label' => 'Add your AI key', 'detail' => 'OpenAI or Gemini. Pages are written on your own account.', 'done' => false, 'route' => null],
            ['label' => 'Connect your website', 'detail' => 'WordPress first; Webflow and Shopify later.', 'done' => false, 'route' => null],
            ['label' => 'Create a page type', 'detail' => $typeCount ? $typeCount.' '.str('page type')->plural($typeCount).($activeTypes ? ", {$activeTypes} active" : ', none active yet') : 'For example "service in city": fields, sections, rules.', 'done' => $activeTypes > 0, 'route' => 'page-types', 'action' => $typeCount ? 'Open' : 'Create'],
            ['label' => 'Add your page data', 'detail' => 'A Google Sheet or a CSV file: one row, one page.', 'done' => false, 'route' => null],
        ];
        $done = count(array_filter($steps, fn ($s) => $s['done']));

        // Where this workspace's pages are. No page tables exist yet, so every stage is a real 0.
        $stages = [
            ['label' => 'Waiting', 'count' => 0, 'what' => 'Data rows not written yet'],
            ['label' => 'Writing', 'count' => 0, 'what' => 'AI is researching and writing'],
            ['label' => 'To check', 'count' => 0, 'what' => 'Waiting for a person to review'],
            ['label' => 'Live', 'count' => 0, 'what' => 'Published on your website'],
            ['label' => 'Rejected', 'count' => 0, 'what' => 'Turned down in review'],
        ];

        return view('dashboard', [
            'workspace' => $workspace,
            'steps' => $steps,
            'stepsDone' => $done,
            'stages' => $stages,
            'stageTotal' => array_sum(array_column($stages, 'count')),
            'members' => $workspace->members()->orderBy('name')->limit(5)->get(),
            'memberCount' => $memberCount,
            'inviteCount' => $inviteCount,
            'activity' => ActivityLog::with('user')->latest('id')->limit(3)->get(),
        ]);
    }
}
