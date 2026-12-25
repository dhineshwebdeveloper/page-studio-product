<?php

namespace App\Support;

use Livewire\ComponentHook;

/**
 * A screen remembers the company it was opened for. If the person has switched to another company since, in another
 * tab or on another device, its buttons do nothing: without this an old tab would save one company's key in another.
 */
class KeepsWorkspace extends ComponentHook
{
    public function dehydrate($context): void
    {
        $context->addMemo('workspace', app(CurrentWorkspace::class)->id());
    }

    public function hydrate($memo): void
    {
        $was = $memo['workspace'] ?? null;
        if ($was !== null && $was !== app(CurrentWorkspace::class)->id()) {
            session()->flash('status', 'You are in another workspace now, so nothing was changed. This is '.(app(CurrentWorkspace::class)->get()?->name ?? 'a new page').'.');
            abort(409);
        }
    }
}
