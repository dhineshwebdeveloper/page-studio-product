<?php

namespace App\Seo;

/** The kinds of problem the report can hold. */
class Kinds
{
    public const ALL = [
        'snippet' => ['name' => 'Search title and description', 'advice' => 'Change the title and description in the SEO settings of this page.'],
        'text' => ['name' => 'Page text', 'advice' => 'Add what people who search for this want to know. Use facts only you have.'],
        'site_fell' => ['name' => 'The whole website lost visitors', 'advice' => 'Look at the Advisor for a Google update in these weeks, and check that the website was reachable. Do not rewrite single pages for this.'],
        'page_broken' => ['name' => 'Page does not open', 'advice' => 'Bring the page back, or send visitors on to the page that replaced it, and take it out of the sitemap.'],
        'noindex' => ['name' => 'Hidden from Google', 'advice' => 'The page tells Google to leave it out. Turn off "noindex" for it in your SEO plugin or website settings.'],
        'canonical' => ['name' => 'Points Google to another page', 'advice' => 'The canonical address names another page, so Google may leave this one out. Correct it if that is not what you want.'],
        'h1' => ['name' => 'Main heading', 'advice' => 'A page needs one main heading (H1). This is usually set in the theme or page builder.'],
        'images' => ['name' => 'Images without a description', 'advice' => 'Write a short alternative text for each image where your website keeps them.'],
        'link_broken' => ['name' => 'Links to missing pages', 'advice' => 'Correct or remove these links. They are in the menu, the footer, a page builder or another system than WordPress.'],
        'link_redirect' => ['name' => 'Links that take a detour', 'advice' => 'Link straight to the last address.'],
        'orphan' => ['name' => 'Needs links from other pages', 'advice' => 'Mention this page on related pages of your website and link to it there.'],
        'deep' => ['name' => 'Hard to reach', 'advice' => 'Link to this page from the menu or from a page close to the home page.'],
        'duplicate' => ['name' => 'Almost the same as another page', 'advice' => 'Give each page something of its own, or join the two and send visitors of the weaker one on to the other.'],
        'cannibal' => ['name' => 'Two pages for one search', 'advice' => 'Choose one page for this search. Join the texts there, and let the other page answer something else or send its visitors on.'],
        'robots' => ['name' => 'Shut out of search or AI answers', 'advice' => 'Change the rule in robots.txt, or the robots setting of the page. In WordPress an SEO plugin usually has an editor for this file.'],
        'sitemap' => ['name' => 'Sitemap', 'advice' => 'Turn on the sitemap in your website or SEO plugin, and name it in robots.txt.'],
        'schema' => ['name' => 'Company details for Google and AI', 'advice' => 'Fill in your company details under SEO, Settings. Then we can add them to your WordPress home page.'],
        'setup' => ['name' => 'Page settings', 'advice' => 'This is set in the theme or template of the website.'],
        'slow' => ['name' => 'Slow answer', 'advice' => 'Use page caching, and ask your hosting company why the server needs so long.'],
        'audit' => ['name' => 'Reported by your SEO tool', 'advice' => 'Open the site audit in the tool to see how to solve it.'],
    ];

    /** Solved with small edits in the texts of the website, without the AI. */
    public const EDITS = ['link_broken', 'link_redirect', 'orphan'];

    /** Written by the AI, so they need a key. */
    public const WITH_AI = ['snippet', 'text', 'images'];

    public const FIXABLE = [...self::WITH_AI, 'schema', ...self::EDITS];

    /** Problems that only Google or a ranking tool can show are gone. */
    public const RANKING = ['few_clicks', 'page_two', 'keywords', 'decay', 'unseen', 'site_fell'];
}
