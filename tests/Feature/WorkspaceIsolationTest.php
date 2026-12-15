<?php

use App\Models\ActivityLog;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

it('shows each workspace only its own rows', function () {
    $a = owner('Company A')->currentWorkspace;
    $b = owner('Company B')->currentWorkspace;
    $current = app(CurrentWorkspace::class);

    ActivityLog::record('test', 'A did something', [], $a);
    ActivityLog::record('test', 'B did something', [], $b);

    $current->set($a);
    expect(ActivityLog::pluck('description')->all())->toContain('A did something')->not->toContain('B did something');

    $current->set($b);
    expect(ActivityLog::pluck('description')->all())->toContain('B did something')->not->toContain('A did something');
});

it('shows nothing when no workspace is set (fails closed)', function () {
    $a = owner()->currentWorkspace;
    ActivityLog::record('test', 'secret', [], $a);

    app(CurrentWorkspace::class)->set(null);
    expect(ActivityLog::count())->toBe(0);
});

it('refuses to save a row without a workspace or into another workspace', function () {
    $a = owner('A')->currentWorkspace;
    $b = owner('B')->currentWorkspace;

    app(CurrentWorkspace::class)->set(null);
    expect(fn () => (new ActivityLog(['action' => 'x', 'description' => 'x']))->save())->toThrow(RuntimeException::class);

    app(CurrentWorkspace::class)->set($a);
    $log = new ActivityLog(['action' => 'x', 'description' => 'x']);
    $log->workspace_id = $b->id;
    expect(fn () => $log->save())->toThrow(RuntimeException::class);
});

it('restores the previous workspace after run()', function () {
    $a = owner('A')->currentWorkspace;
    $b = owner('B')->currentWorkspace;
    $current = app(CurrentWorkspace::class);
    $current->set($a);

    $inside = $current->run($b, fn () => $current->id());

    expect($inside)->toBe($b->id)->and($current->id())->toBe($a->id);
});

it('does not let a user open another company\'s workspace', function () {
    $alice = owner('Alice Co');
    $bob = owner('Bob Co');

    $this->actingAs($alice)->post(route('workspaces.switch', $bob->currentWorkspace))->assertNotFound();
    expect($alice->fresh()->current_workspace_id)->toBe($alice->current_workspace_id);
});

it('gives each workspace a unique slug', function () {
    $one = owner('Same Name')->currentWorkspace;
    $two = owner('Same Name')->currentWorkspace;

    expect($one->slug)->toBe('same-name')->and($two->slug)->toBe('same-name-2');
});
