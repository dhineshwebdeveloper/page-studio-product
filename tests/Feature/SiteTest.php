<?php

it('shows the public website to visitors and the app to users', function () {
    config(['studio.legal_name' => null, 'studio.contact_email' => null]);
    foreach (['/' => 'becomes one page', '/pricing' => 'Pay by pages written', '/docs' => 'X_PAGE_STUDIO_SIGNATURE', '/terms' => 'This is a draft', '/privacy' => 'This is a draft'] as $url => $text) {
        $this->get($url)->assertOk()->assertSee($text);
    }
    $this->get('/terms')->assertSee('noindex');
    $this->get('/')->assertDontSee('noindex')->assertSee('no card is asked for');
    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'));
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/docs'), false)->assertDontSee(url('/terms'), false);
    actAs(owner());
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/pricing')->assertOk();
});

it('shows the company, the prices and the card once they are set', function () {
    config(['studio.legal_name' => 'Example Ltd', 'studio.contact_email' => 'hello@example.com', 'billing.plans.starter.usd' => 29,
        'billing.stripe.secret' => 'sk', 'billing.stripe.webhook_secret' => 'wh', 'billing.plans.starter.stripe' => 'price_1']);
    $this->get('/terms')->assertSee('Example Ltd')->assertDontSee('noindex')->assertDontSee('This is a draft');
    $this->get('/sitemap.xml')->assertSee(url('/terms'), false);
    $this->get('/pricing')->assertSee('$29');
    $this->get('/')->assertSee('mailto:hello@example.com', false);
});

it('has a picture file for every picture on the home page', function () {
    preg_match_all('#/site/([\w-]+\.webp)#', $this->get('/')->getContent(), $m);
    expect($m[1])->not->toBeEmpty();
    foreach (array_unique($m[1]) as $file) {
        expect(public_path("site/$file"))->toBeFile();
    }
});
