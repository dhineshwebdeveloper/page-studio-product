<?php

return [
    // Customers type addresses (own AI servers, websites, webhooks) that this server then opens. On a public server
    // they may only point to the public internet. On a developer's computer, localhost and http are fine.
    'allow_private_hosts' => (bool) env('STUDIO_ALLOW_PRIVATE_HOSTS', env('APP_ENV') === 'local'),

    'semrush_base' => env('SEMRUSH_BASE', 'https://api.semrush.com/apis/v4'),
    'ahrefs_base' => env('AHREFS_BASE', 'https://api.ahrefs.com/v3'),

    // One website check reads at most this many pages, for at most this many seconds (below the job's timeout of 540).
    'seo_pages' => (int) env('SEO_PAGES', 200),
    'seo_seconds' => 330,

    // Questions on pages are taken from Google's search suggestions. Google does not document this address, so it can
    // stop; then pages are written with the searches from Search Console, Semrush and Ahrefs only.
    'google_suggestions' => (bool) env('GOOGLE_SUGGESTIONS', true),

    'webflow_base' => env('WEBFLOW_BASE', 'https://api.webflow.com/v2'),

    // A deleted company is kept this long, in case it was a mistake, and then erased.
    'keep_deleted_days' => (int) env('KEEP_DELETED_DAYS', 30),

    // For the terms and privacy pages. Until these are set, those pages say that they are drafts.
    'legal_name' => env('LEGAL_NAME'),
    'legal_address' => env('LEGAL_ADDRESS'),
    'contact_email' => env('CONTACT_EMAIL'),
];
