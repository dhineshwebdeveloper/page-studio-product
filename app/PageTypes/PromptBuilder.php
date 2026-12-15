<?php

namespace App\PageTypes;

/**
 * Turns a page type and one data row into the exact instructions sent to the AI writer.
 * The builder shows this text in its preview, so a company sees what the AI is told before any page is written.
 */
class PromptBuilder
{
    /**
     * @param  array  $type  normalized page type attributes (fields, seo, sections, writing, rules, url_pattern)
     * @param  array  $row  field key => value (list fields as arrays); 'company' is filled in
     * @return array{system: string, user: string, url: string, h1: string, keyword: string}
     */
    public static function build(array $type, array $row, string $company): array
    {
        $row['company'] = $company;
        $w = $type['writing'];
        $r = $type['rules'];
        $seo = $type['seo'];

        $h1 = PageTypeSchema::fill($seo['h1_pattern'], $row);
        $keyword = trim(PageTypeSchema::fill($seo['keyword_pattern'] ?? '', $row));
        $url = PageTypeSchema::fill($type['url_pattern'], $row, true);

        $system = [];
        $system[] = "You write web pages for {$company}.";
        if ($w['about'] !== '') {
            $system[] = "About {$company}: {$w['about']}";
        }
        if ($w['audience'] !== '') {
            $system[] = "Readers: {$w['audience']}";
        }
        $system[] = "Voice: {$w['voice']}";
        $system[] = "Write in {$w['language']}.";
        $system[] = '';
        $system[] = 'Rules you must follow:';
        $system[] = '- Use only the facts in DATA and general knowledge of the trade. Never invent numbers, prices, dates, names, projects, awards or customers.';
        $system[] = '- Rephrase DATA in your own words; do not copy its sentences.';
        if ($r['no_hype']) {
            $system[] = '- No hype or boasts: no "best", "leading", "number one", "world-class", "premium quality", "cheapest".';
        }
        if ($r['no_promises']) {
            $system[] = '- Promise nothing: no "guaranteed", "always on time", "never late", "assured results".';
        }
        if ($r['delivery_times_need_data']) {
            $system[] = '- Mention a delivery, response or completion time only if DATA gives one, and then say "usually" or "typically". Never say anything is quick, fast or prompt.';
        }
        if ($r['claims_need_data']) {
            $system[] = '- Name a certificate, standard, test, warranty, lifespan or fire rating only if DATA names it.';
        }
        if ($r['banned_words']) {
            $system[] = '- Never use these words: '.implode(', ', $r['banned_words']).'.';
        }
        if ($w['extra'] !== '') {
            $system[] = '- '.$w['extra'];
        }
        $system[] = '';
        $system[] = 'Return only one JSON object in the format the user message gives. No text before or after it.';

        $user = [];
        $user[] = 'DATA:';
        foreach ($type['fields'] as $f) {
            $v = $row[$f['key']] ?? '';
            if (is_array($v)) {
                if (! $v) {
                    continue;
                }
                $user[] = "- {$f['label']}:";
                foreach ($v as $item) {
                    $user[] = "    - {$item}";
                }
            } elseif (trim((string) $v) !== '') {
                $user[] = "- {$f['label']}: {$v}";
            }
        }
        $user[] = '';
        $user[] = 'PAGE:';
        $user[] = "- Address: {$url}";
        $user[] = "- H1: {$h1}";
        if ($keyword !== '') {
            $user[] = "- Focus keyword: \"{$keyword}\". Use it naturally, at most {$r['keyword_max_uses']} times on the page.";
        }
        $user[] = "- Meta title: at most {$seo['title_max']} characters, close to \"".PageTypeSchema::fill($seo['title_pattern'], $row).'".';
        $user[] = "- Meta description: at most {$seo['description_max']} characters. {$seo['description_hint']}";
        if ($r['facts_required'] > 0) {
            $facts = collect($type['fields'])->where('is_fact', true)->pluck('label')->implode(', ');
            $user[] = "- Use at least {$r['facts_required']} different facts from: {$facts}.";
        }
        if ($r['min_words'] > 0) {
            $user[] = "- The whole page needs at least {$r['min_words']} words.";
        }
        $user[] = '';
        $user[] = 'SECTIONS, in this order:';
        foreach ($type['sections'] as $i => $s) {
            $heading = PageTypeSchema::fill($s['heading'], $row);
            $size = match ($s['kind']) {
                'text' => self::range($s['min_words'], $s['max_words']).' words of paragraphs',
                'list' => "{$s['items']} points, one or two sentences each",
                'faq' => "{$s['items']} questions with answers".($r['faq_answer_min_words'] ? " of at least {$r['faq_answer_min_words']} words" : ''),
            };
            $line = ($i + 1).". \"{$s['key']}\": heading \"{$heading}\", {$size}.";
            if ($s['instructions'] !== '') {
                $line .= ' '.PageTypeSchema::fill($s['instructions'], $row);
            }
            $user[] = $line;
        }
        $user[] = '';
        $user[] = 'Return JSON in exactly this shape:';
        $user[] = json_encode(self::shape($type['sections']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return [
            'system' => implode("\n", $system),
            'user' => implode("\n", $user),
            'url' => $url,
            'h1' => $h1,
            'keyword' => $keyword,
        ];
    }

    /** The JSON the AI must return, with one example value per section kind. */
    public static function shape(array $sections): array
    {
        $out = ['meta_title' => '...', 'meta_description' => '...', 'sections' => []];
        foreach ($sections as $s) {
            $out['sections'][$s['key']] = match ($s['kind']) {
                'text' => 'Paragraphs, separated by a blank line.',
                'list' => ['First point.', 'Second point.'],
                'faq' => [['q' => 'Question?', 'a' => 'Answer.']],
            };
        }

        return $out;
    }

    private static function range(int $min, int $max): string
    {
        return match (true) {
            $min && $max => "{$min} to {$max}",
            (bool) $min => "at least {$min}",
            (bool) $max => "at most {$max}",
            default => 'about 150',
        };
    }
}
