<?php

namespace App\Seo;

/** The rules of a robots.txt, read the way Google reads them: the most exact agent, then the longest rule. */
class Robots
{
    /** What AI assistants find websites with. The bots that only collect training material (GPTBot, ClaudeBot, Google-Extended) are left out: shutting those out costs no visitors. */
    public const AI = ['OAI-SearchBot' => 'ChatGPT', 'Claude-SearchBot' => 'Claude', 'PerplexityBot' => 'Perplexity'];

    /** @var array<string, list<array{bool, string}>> agent => rules (allowed, pattern) */
    private array $groups = [];

    public function __construct(string $text)
    {
        $agents = [];
        $open = false;
        foreach (preg_split('/\R/', $text) as $line) {
            if (! preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#]*)/i', $line, $m)) {
                continue;
            }
            $value = trim($m[2]);
            if (strtolower($m[1]) === 'user-agent') {
                $agents = $open ? [...$agents, strtolower($value)] : [strtolower($value)];
                $open = true;
                $this->groups[strtolower($value)] ??= [];

                continue;
            }
            $open = false;
            if ($value !== '') {
                foreach ($agents as $a) {
                    $this->groups[$a][] = [strtolower($m[1]) === 'allow', $value];
                }
            }
        }
    }

    public function allows(string $path, string $agent = 'Googlebot'): bool
    {
        $best = -1;
        $allowed = true;
        foreach ($this->groups[strtolower($agent)] ?? $this->groups['*'] ?? [] as [$allow, $rule]) {
            $regex = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '#')).'#';
            if (preg_match($regex, $path) && (strlen($rule) > $best || (strlen($rule) === $best && $allow))) {
                $best = strlen($rule);
                $allowed = $allow;
            }
        }

        return $allowed;
    }

    /** @return list<string> AI assistants that may not even read the home page, though Google may */
    public function shutsOut(): array
    {
        return $this->allows('/') ? array_values(array_filter(self::AI, fn ($name, $bot) => ! $this->allows('/', $bot), ARRAY_FILTER_USE_BOTH)) : [];
    }
}
