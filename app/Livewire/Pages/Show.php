<?php

namespace App\Livewire\Pages;

use App\Enums\PageStatus;
use App\Models\ActivityLog;
use App\Models\DataSource;
use App\Models\Page;
use App\Models\PageComment;
use App\Models\PageVersion;
use App\Publishing\PublishException;
use App\Publishing\PublishQueue;
use App\Support\CurrentWorkspace;
use App\Writing\PageCheck;
use App\Writing\PageContent;
use App\Writing\PageStore;
use App\Writing\WriteQueue;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One page: read it, correct it, ask the AI to change it, approve or reject it, and talk about it. */
class Show extends Component
{
    #[Locked]
    public string $pageId = '';

    /** The text version on this person's screen. An approval counts only for the text they saw. */
    #[Locked]
    public int $seen = 0;

    public bool $editing = false;

    public array $form = [];

    public string $note = '';

    public string $reason = '';

    public string $comment = '';

    public function mount(Page $page): void
    {
        $this->authorize('workspace.view');
        $this->pageId = $page->public_id;
        $this->seen = $page->revision;
    }

    // ---------- writing
    public function write(): void
    {
        $this->authorize('pages.edit');
        $page = $this->page();
        $why = WriteQueue::blocked()
            ?? ($page->problems ? 'The data is not complete.' : null)
            ?? ($page->pageType->trashed() || ! $page->pageType->isActive() ? "The page type {$page->pageType->name} is not active." : null);
        if ($why) {
            $this->dispatch('notify', message: $why);

            return;
        }
        $note = trim($this->note);
        if (mb_strlen($note) > 2000) {
            $this->addError('note', 'Keep this under 2,000 characters.');

            return;
        }
        if (! WriteQueue::add($page, $note !== '' ? $note : null)) {
            return;
        }
        ActivityLog::record('page.queued', ($note !== '' ? 'Asked the AI to change ' : 'Sent to the AI: ').$page->title, array_filter(['page' => $page->public_id, 'note' => $note]));
        $this->reset('note', 'editing', 'form');
    }

    public function stop(): void
    {
        $this->authorize('pages.edit');
        WriteQueue::stop(Page::where('public_id', $this->pageId));
    }

    // ---------- correcting by hand
    public function edit(): void
    {
        $this->authorize('pages.edit');
        $page = $this->page();
        if (! $page->content || $page->status->isBusy()) {
            return;
        }
        $this->seen = $page->revision;
        $sections = $page->content['sections'] ?? [];
        foreach ($page->pageType->definition()['sections'] as $s) {
            $v = $sections[$s['key']] ?? null;
            $sections[$s['key']] = match ($s['kind']) {
                'list' => implode("\n", (array) $v),
                'faq' => array_values((array) $v),
                default => (string) $v,
            };
        }
        $this->form = ['meta_title' => $page->content['meta_title'] ?? '', 'meta_description' => $page->content['meta_description'] ?? '', 'sections' => $sections];
        $this->editing = true;
    }

    public function addQuestion(string $section): void
    {
        if (is_array($this->form['sections'][$section] ?? null)) {
            $this->form['sections'][$section][] = ['q' => '', 'a' => ''];
        }
    }

    public function removeQuestion(string $section, int $i): void
    {
        if (is_array($this->form['sections'][$section] ?? null)) {
            unset($this->form['sections'][$section][$i]);
            $this->form['sections'][$section] = array_values($this->form['sections'][$section]);
        }
    }

    public function saveEdit(): void
    {
        $this->authorize('pages.edit');
        $page = $this->page();
        $content = PageContent::clean($page->pageType->definition(), $this->form);
        if ($this->put($page, $content, 'person')) {
            ActivityLog::record('page.corrected', "Corrected {$page->title}", ['page' => $page->public_id]);
            $this->reset('editing', 'form');
            $this->dispatch('notify', message: 'Saved and checked.');
        } else {
            $this->addError('form', 'Someone else, or the AI, changed this page while you were editing. Copy your text, cancel and look at the new version.');
        }
    }

    public function restore(int $revision): void
    {
        $this->authorize('pages.edit');
        $page = $this->page();
        $version = PageVersion::where('page_id', $page->id)->where('revision', $revision)->firstOrFail();
        if ($this->put($page, $version->content, 'restore')) {
            ActivityLog::record('page.restored', "Put back version $revision of {$page->title}", ['page' => $page->public_id]);
            $this->dispatch('notify', message: "Version $revision is back.");
        } else {
            $this->changedMeanwhile();
        }
    }

    private function put(Page $page, array $content, string $source): bool
    {
        $check = PageCheck::run($page, $page->pageType->definition(), $content, app(CurrentWorkspace::class)->require()->name);
        $saved = PageStore::put($page, $content, $check, $source,
            fn (Page $p) => ! $p->status->isBusy() && $p->revision === $this->seen, [], auth()->id());
        if ($saved) {
            $this->seen++;
        }

        return $saved;
    }

    // ---------- review
    public function approve(): void
    {
        $this->authorize('pages.publish');
        $this->review(PageStatus::Approved, [PageStatus::ToCheck], 'page.approved', 'Approved');
    }

    public function reject(): void
    {
        $this->authorize('pages.edit');
        $this->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Say why, so the next version is better.']);
        if ($this->review(PageStatus::Rejected, [PageStatus::ToCheck, PageStatus::Approved], 'page.rejected', 'Rejected', ['reject_reason' => trim($this->reason)])) {
            $this->reset('reason');
        }
    }

    public function publish(): void
    {
        $this->authorize('pages.publish');
        $page = $this->page();
        if ($why = PublishQueue::blocked()) {
            $this->dispatch('notify', message: $why);
        } elseif ($page->revision !== $this->seen || ! PublishQueue::add($page)) {
            $this->changedMeanwhile();
        } else {
            ActivityLog::record('page.publishing', "Sent {$page->title} to the website", ['page' => $page->public_id, 'revision' => $page->revision]);
        }
    }

    public function takeOffline(): void
    {
        $this->authorize('pages.publish');
        $page = $this->page();
        if (! $page->isOnline() || $page->status->isBusy()) {
            return;
        }
        try {
            // Without its website there is nothing left to call; only our own record changes.
            $page->site?->publisher()->takeOffline($page);
        } catch (PublishException $e) {
            $this->dispatch('notify', message: 'Still online: '.$e->getMessage());

            return;
        }
        Page::whereKey($page->id)->update(['live_revision' => null, 'live_url' => null, 'published_at' => null]);
        Page::whereKey($page->id)->where('status', PageStatus::Live)->update(['status' => PageStatus::Approved]);
        ActivityLog::record('page.offline', "Took {$page->title} offline", ['page' => $page->public_id]);
        $this->dispatch('notify', message: 'This page is offline.');
    }

    /** Back to "To check" from approved, rejected, or a rewrite that failed. */
    public function reopen(): void
    {
        $this->authorize('pages.edit');
        $this->review(PageStatus::ToCheck, [PageStatus::Approved, PageStatus::Rejected, PageStatus::Failed], 'page.reopened', 'Sent back to check:', ['reject_reason' => null, 'error' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
    }

    /** The status and version are part of the update, so nobody approves a text they did not see. */
    private function review(PageStatus $to, array $from, string $action, string $verb, array $extra = []): bool
    {
        $page = $this->page();
        $done = Page::whereKey($page->id)->whereNotNull('content')->whereIn('status', $from)->where('revision', $this->seen)
            ->update($extra + ['status' => $to, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
        if (! $done) {
            $this->changedMeanwhile();

            return false;
        }
        ActivityLog::record($action, "$verb {$page->title}", array_filter(['page' => $page->public_id, 'revision' => $this->seen, 'reason' => $extra['reject_reason'] ?? null]));

        return true;
    }

    private function changedMeanwhile(): void
    {
        $this->seen = $this->page()->revision;
        $this->dispatch('notify', message: 'This page changed in the meantime. Look at the new version first.');
    }

    public function addComment(): void
    {
        $this->authorize('pages.edit');
        $this->validate(['comment' => ['required', 'string', 'max:3000']], ['comment.required' => 'Write something first.']);
        PageComment::create(['page_id' => $this->page()->id, 'user_id' => auth()->id(), 'body' => trim($this->comment)]);
        $this->reset('comment');
    }

    public function delete()
    {
        $page = $this->page();
        $this->authorize($page->content ? 'pages.publish' : 'pages.edit');
        if ($page->status->isBusy() || $page->isOnline()) {
            $this->dispatch('notify', message: $page->isOnline() ? 'Take this page offline first.' : 'This page cannot be deleted now.');

            return null;
        }
        DataSource::forget([$page]);
        $page->delete();
        ActivityLog::record('page.deleted', "Deleted the page {$page->title}");
        session()->flash('status', "{$page->title} was deleted.");

        return $this->redirectRoute('pages');
    }

    private function page(): Page
    {
        return Page::with('pageType', 'reviewer', 'dataSource', 'site')->where('public_id', $this->pageId)->firstOrFail();
    }

    public function render()
    {
        $page = $this->page();
        if (! $this->editing) {
            $this->seen = $page->revision;
        }
        $user = auth()->user();

        return view('livewire.pages.show', [
            'page' => $page,
            'type' => $page->pageType->definition(),
            'comments' => PageComment::with('user')->where('page_id', $page->id)->oldest('id')->get(),
            'versions' => PageVersion::with('user')->where('page_id', $page->id)->latest('revision')->limit(20)->get(['id', 'workspace_id', 'page_id', 'revision', 'source', 'user_id', 'created_at']),
            'next' => ($waiting = Page::where('status', PageStatus::ToCheck)->whereKeyNot($page->id))->clone()->oldest('updated_at')->first(['id', 'workspace_id', 'public_id', 'title']),
            'waiting' => $waiting->count(),
            'canEdit' => $user->can('pages.edit'),
            'canPublish' => $user->can('pages.publish'),
            'blocked' => WriteQueue::blocked(),
            'noSite' => PublishQueue::blocked(),
        ])->title($page->title);
    }
}
