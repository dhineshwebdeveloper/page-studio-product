<?php

namespace App\Publishing;

use App\Data\RowData;
use App\Models\Page;
use App\PageTypes\PageTypeSchema;
use App\Seo\Company;

/** A page's text as clean HTML. Everything is escaped here, so no publisher has to. */
class PageHtml
{
    /** The sections, without the page's main heading. */
    public static function body(Page $page, array $content, string $company): string
    {
        // As approved. Pages written before headings were kept take them from the page type.
        $outline = $page->outline;
        if (! $outline) {
            $type = $page->pageType->definition();
            $row = RowData::forWriting($type, $page->values, $company);
            $outline = array_map(fn ($s) => ['key' => $s['key'], 'heading' => PageTypeSchema::fill($s['heading'], $row)], $type['sections']);
        }
        $html = [];
        foreach ($outline as $s) {
            $v = $content['sections'][$s['key']] ?? null;
            if (! $v) {
                continue;
            }
            $html[] = '<h2>'.e($s['heading']).'</h2>';
            if (! is_array($v)) {
                foreach (explode("\n\n", $v) as $p) {
                    $html[] = '<p>'.e($p).'</p>';
                }
            } elseif (is_array($v[0] ?? null)) {
                foreach ($v as $qa) {
                    $html[] = '<h3>'.e($qa['q'] ?? '').'</h3>';
                    $html[] = '<p>'.e($qa['a'] ?? '').'</p>';
                }
            } else {
                $html[] = "<ul>\n".implode("\n", array_map(fn ($li) => '<li>'.e($li).'</li>', $v))."\n</ul>";
            }
        }

        if ($links = RelatedPages::for($page)) {
            $html[] = '<h2>'.e(RelatedPages::heading()).'</h2>';
            $html[] = "<ul>\n".implode("\n", array_map(fn ($p) => '<li><a href="'.e($p->live_url).'">'.e($p->title).'</a></li>', $links))."\n</ul>";
        }

        return implode("\n", $html);
    }

    /** The page in the words of schema.org: what it is, who stands behind it, and its questions and answers. */
    public static function schema(Page $page, array $content): array
    {
        $faq = [];
        foreach ($content['sections'] as $v) {
            foreach (is_array($v) ? $v : [] as $qa) {
                if (is_array($qa) && filled($qa['q'] ?? null) && filled($qa['a'] ?? null)) {
                    $faq[] = ['@type' => 'Question', 'name' => $qa['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa['a']]];
                }
            }
        }

        return ['@context' => 'https://schema.org', '@type' => $faq ? ['WebPage', 'FAQPage'] : 'WebPage', 'name' => $page->title]
            + array_filter(['description' => $content['meta_description'], 'publisher' => Company::schema($page->workspace, false), 'mainEntity' => $faq]);
    }

    /** With every < and > escaped, so no text in it can end the script. */
    public static function schemaJson(Page $page, array $content): string
    {
        return json_encode(self::schema($page, $content), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function schemaTag(Page $page, array $content): string
    {
        return '<script type="application/ld+json">'.self::schemaJson($page, $content).'</script>';
    }

    /** A whole file that works on any web server. */
    public static function document(Page $page, array $content, string $company): string
    {
        $title = e($content['meta_title'] ?: $page->title);
        $description = e($content['meta_description']);
        $h1 = e($page->title);
        $body = self::body($page, $content, $company);
        $schema = self::schemaTag($page, $content);

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{$title}</title>
        <meta name="description" content="{$description}">
        {$schema}
        <style>body{max-width:70ch;margin:0 auto;padding:24px 16px;font:17px/1.6 system-ui,sans-serif;color:#1a1a1a}h1,h2,h3{line-height:1.25}</style>
        </head>
        <body>
        <main>
        <h1>{$h1}</h1>
        {$body}
        </main>
        </body>
        </html>

        HTML;
    }
}
