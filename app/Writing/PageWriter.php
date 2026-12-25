<?php

namespace App\Writing;

use App\Ai\AiException;
use App\Data\RowData;
use App\Enums\PageStatus;
use App\Models\AiConnection;
use App\Models\Page;
use App\PageTypes\PromptBuilder;
use App\Search\Asked;
use App\Support\CurrentWorkspace;

/**
 * Writes one page: ask the AI, check the answer, and send what breaks a rule back to it to fix.
 * What still breaks a rule after that is shown to the person who reviews the page.
 */
class PageWriter
{
    private const FIX_ROUNDS = 2;

    /** No new question to the AI after this. One answer may take 150 seconds, and the job ends after 540. */
    private const SECONDS = 380;

    /** @param  ?string  $note  what a reviewer asked to change in the current text */
    public function write(Page $page, ?string $note = null, ?int $userId = null): bool
    {
        $made = $this->compose($page, $note);

        return PageStore::put($page, $made['content'], $made['check'], 'ai', fn (Page $p) => $p->status === PageStatus::Writing, [
            'type_version' => $made['type_version'],
            // Data imported while the AI was writing belongs to the next version.
            'data_changed' => fn (Page $now) => $now->values != $page->values,
            'ai_model' => $made['ai_model'],
            'tokens_in' => $page->tokens_in + $made['in'],
            'tokens_out' => $page->tokens_out + $made['out'],
            'written_at' => now(),
        ], $userId);
    }

    /** The text only, not saved. @return array{content: array, check: array, type_version: int, ai_model: string, in: int, out: int} */
    public function compose(Page $page, ?string $note = null): array
    {
        $connection = AiConnection::active() ?? throw new AiException('No AI key is set. Add one under AI keys.');
        if ($page->pageType->trashed() || ! $page->pageType->isActive()) {
            throw new AiException("The page type {$page->pageType->name} is not active.");
        }
        if ($page->problems) {
            throw new AiException('The data is not complete: '.implode(' ', $page->problems));
        }

        $typeVersion = $page->pageType->version;
        $type = $page->pageType->definition();
        $workspace = app(CurrentWorkspace::class)->require();
        $company = $workspace->name;
        $row = RowData::forWriting($type, $page->values, $company);
        $asked = $type['rules']['google_questions'] && collect($type['sections'])->contains('kind', 'faq') ? Asked::about($type, $row, (string) ($workspace->seo['company']['country'] ?? '')) : [];
        $prompt = PromptBuilder::build($type, $row, $company, $asked);

        $task = $prompt['user'];
        if ($note !== null && $page->content) {
            $task .= "\n\nCURRENT PAGE:\n".self::json($page->content)."\n\nA reviewer asks for this change:\n{$note}\n\nMake that change, keep the rest as it is, follow all the rules and return the whole page.";
        }

        $best = $last = null;
        $until = microtime(true) + self::SECONDS;
        $in = $out = 0;
        $ask = $task;
        for ($round = 0; $round <= self::FIX_ROUNDS; $round++) {
            if ($round > 0 && microtime(true) > $until) {
                break; // A slow model: keep what there is before the job runs out of time.
            }
            try {
                $answer = $connection->client()->write($connection->api_key, $connection->model, $prompt['system'], $ask);
            } catch (AiException $e) {
                if ($best) {
                    break; // A usable version exists; a reviewer sees what is still wrong with it.
                }
                throw $e;
            }
            $in += $answer->tokensIn;
            $out += $answer->tokensOut;

            $content = $last ? PageContent::withEdits($type, $last, $answer->text) : PageContent::fromAi($type, $answer->text);
            if (! $content) {
                $last = null;
                $ask = $task."\n\nYour last answer was not one JSON object in the shape asked for. Return only that object.";

                continue;
            }
            $check = PageCheck::run($page, $type, $content, $company);
            $must = PageCheck::mustCount($check['issues']);
            $found = PageCheck::foundByCount($check['issues']);
            if (! $best || [$must, $found] < [$best['must'], $best['found']]) {
                $best = compact('content', 'check', 'must', 'found');
            }
            if ($must === 0 && ($found === 0 || $round > 0)) {
                break;
            }
            [$ask, $last] = $this->askToFix($task, $content, $check['issues']);
        }
        if (! $best) {
            throw new AiException("{$connection->client()->name()} did not return a page in the right format. Try again or choose another model.");
        }

        if ($type['rules']['second_look'] && microtime(true) > $until - 150) {
            $best['check']['issues'][] = ['level' => 'note', 'code' => 'editor', 'message' => 'The second look did not take place: this model answers too slowly.'];
        } elseif ($type['rules']['second_look']) {
            [$best, $read, $written] = $this->secondLook($connection, $prompt, $task, $best, fn (array $content) => PageCheck::run($page, $type, $content, $company), $type);
            $in += $read;
            $out += $written;
        }

        return ['content' => $best['content'], 'check' => $best['check'], 'type_version' => $typeVersion, 'ai_model' => $connection->client()->name().' '.$connection->model, 'in' => $in, 'out' => $out];
    }

    /**
     * Small mistakes are corrected in their place, so the rest of the text stays word for word.
     * A page that is too short or a near copy is written again as a whole.
     *
     * @return array{string, ?array} what to ask, and the text the answer is put into
     */
    private function askToFix(string $task, array $content, array $issues): array
    {
        $lines = implode("\n", array_map(fn ($i) => '- '.$i['message'].(($i['same'] ?? []) ? ' Do not use these phrases again: "'.implode('", "', $i['same']).'".' : ''), $issues));
        $whole = (bool) array_intersect(array_column($issues, 'code'), ['similar', 'too_short', 'missing_section', 'facts']);
        $how = $whole ? 'Fix each one, change nothing else that is fine, and return the whole page:'
            : 'Fix each one with as few changed words as you can. Return a JSON object in the same shape that holds only the parts you changed ("meta_title", "meta_description", or a section under "sections"; a list always with all its items):';

        return [$task."\n\nYOUR LAST VERSION:\n".self::json($content)."\n\nIt breaks these rules. $how\n$lines", $whole ? null : $content];
    }

    /** The AI reads the page again as a strict editor. What it finds wrong is corrected once. @return array{array, int, int} */
    private function secondLook(AiConnection $connection, array $prompt, string $task, array $best, callable $check, array $type): array
    {
        $system = 'You are a strict editor. You check a web page that another writer made, before a person approves it. Return only JSON.';
        $ask = $prompt['user']."\n\nTHE PAGE TO CHECK:\n".self::json($best['content'])."\n\nDo not write the page. Look for:\n"
            ."1. must: a fact, number, place or claim that DATA does not give and that is not plain general knowledge; a promise; a wrong name; a sentence that makes no sense.\n"
            ."2. should: sentences that would fit any page, repetition, clumsy language, an answer that does not answer its question.\n"
            .'Return {"must": ["what is wrong and the exact correction"], "should": ["..."]}, at most 6 in each, empty lists if the page is fine.';
        $in = $out = 0;
        try {
            $answer = $connection->client()->write($connection->api_key, $connection->model, $system, $ask);
            $in += $answer->tokensIn;
            $out += $answer->tokensOut;
            $said = PageContent::json($answer->text);
            $list = fn ($k) => array_slice(array_values(array_filter(array_map(fn ($v) => is_string($v) ? mb_substr(trim($v), 0, 400) : '', (array) ($said[$k] ?? [])), 'strlen')), 0, 6);
            [$must, $should] = [$list('must'), $list('should')];
            if ($must) {
                [$fix, $last] = $this->askToFix($task, $best['content'], array_map(fn ($m) => ['code' => 'editor', 'message' => $m], $must));
                $answer = $connection->client()->write($connection->api_key, $connection->model, $prompt['system'], $fix);
                $in += $answer->tokensIn;
                $out += $answer->tokensOut;
                $content = PageContent::withEdits($type, $last, $answer->text);
                $again = $content ? $check($content) : null;
                if ($again && PageCheck::mustCount($again['issues']) <= $best['must']) {
                    $best = ['content' => $content, 'check' => $again] + $best;
                    $must = [];
                }
            }
            foreach (['must' => $must, 'note' => $should] as $level => $messages) {
                foreach ($messages as $m) {
                    $best['check']['issues'][] = ['level' => $level, 'code' => 'editor', 'message' => "Second look: $m"];
                }
            }
        } catch (AiException) {
            $best['check']['issues'][] = ['level' => 'note', 'code' => 'editor', 'message' => 'The second look did not take place: the AI service did not answer.'];
        }

        return [$best, $in, $out];
    }

    private static function json(array $v): string
    {
        return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
