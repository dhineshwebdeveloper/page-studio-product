<?php

namespace App\Livewire\Seo;

use App\Jobs\AskAi;
use App\Models\ActivityLog;
use App\Models\AiAnswer;
use App\Models\GoogleConnection;
use App\Seo\AiAnswers;
use App\Support\CurrentWorkspace;
use App\Writing\WriteQueue;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Whether AI assistants name the company when a customer asks them. */
#[Title('AI answers')]
class Answers extends Component
{
    public const NAMES = ['openai' => 'ChatGPT', 'anthropic' => 'Claude'];

    public string $questions = '';

    public function mount(): void
    {
        $this->authorize('workspace.view');
    }

    public function save(): void
    {
        $this->authorize('pages.edit');
        $this->resetErrorBag();
        $lines = preg_split('/\R/', $this->questions, -1, PREG_SPLIT_NO_EMPTY);
        $all = AiAnswers::clean($lines);
        if (! $all || count(array_filter(array_map('trim', $lines))) > AiAnswers::QUESTIONS) {
            $this->addError('questions', $all ? 'Up to '.AiAnswers::QUESTIONS.' questions.' : 'Write whole questions, one per line.');

            return;
        }
        $w = app(CurrentWorkspace::class)->require();
        $w->forceFill(['seo' => ['ai' => ['questions' => $all] + ($w->seo['ai'] ?? [])] + ($w->seo ?? [])])->save();
        $this->questions = implode("\n", $all);
        ActivityLog::record('seo.ai_questions', 'Changed the questions for AI assistants');
        $this->dispatch('notify', message: 'Saved.');
    }

    public function ask(): void
    {
        $this->start('');
    }

    public function suggest(): void
    {
        $this->questions = '';
        $this->start('suggest');
    }

    private function start(string $then): void
    {
        $this->authorize('pages.edit');
        if ($why = WriteQueue::blocked()) {
            $this->dispatch('notify', message: $why);

            return;
        }
        AskAi::start(app(CurrentWorkspace::class)->require()->id, $then);
    }

    public function render()
    {
        $w = app(CurrentWorkspace::class)->require();
        $state = AskAi::state($w->id);
        $saved = $w->fresh()->seo['ai']['questions'] ?? [];
        if ($this->questions === '' && $state !== 'running' && $this->getErrorBag()->isEmpty()) {
            $this->questions = implode("\n", $saved); // also after the AI wrote them
        }

        return view('livewire.seo.answers', [
            'google' => GoogleConnection::first(), 'now' => AiAnswer::round(), 'before' => AiAnswer::round(1), 'saved' => $saved, 'tz' => $w->timezone,
            'assistants' => AiAnswers::assistants()->map(fn ($c) => self::NAMES[$c->provider])->unique()->values(),
            'running' => $state === 'running', 'error' => $state === 'running' ? null : $state,
            'blocked' => WriteQueue::blocked(), 'canEdit' => auth()->user()->can('pages.edit'),
        ]);
    }
}
