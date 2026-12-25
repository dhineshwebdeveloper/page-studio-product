<?php

namespace App\Http\Controllers;

use App\Billing\Billing;

/** The public website of the product itself. */
class SiteController extends Controller
{
    private const PAGES = ['home', 'pricing', 'docs', 'terms', 'privacy'];

    public function home()
    {
        return auth()->check() ? redirect()->route('dashboard') : view('site.home', $this->shared());
    }

    public function page(string $page)
    {
        return view("site.$page", $this->shared());
    }

    public function sitemap()
    {
        $draft = ! config('studio.legal_name');
        $pages = array_filter(self::PAGES, fn ($p) => ! $draft || ! in_array($p, ['terms', 'privacy'], true));
        $urls = implode('', array_map(fn ($p) => '<url><loc>'.e(route($p)).'</loc></url>', $pages));

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>', 200, ['Content-Type' => 'application/xml']);
    }

    public function robots()
    {
        return response("User-agent: *\nDisallow: /invitations/\nDisallow: /livewire/\n\nSitemap: ".route('sitemap')."\n", 200, ['Content-Type' => 'text/plain']);
    }

    private function shared(): array
    {
        return ['paid' => Billing::isOn(), 'plans' => config('billing.plans'), 'months' => config('billing.trial_months'), 'mail' => config('studio.contact_email'), 'legal' => config('studio.legal_name')];
    }
}
