# Intelligent Page Studio

An AI page builder sold as a hosted service (SaaS). Companies sign up, define their own page types, bring
their data, and Intelligent Page Studio writes, checks and publishes SEO pages to their website.
See [ABSTRACT.md](ABSTRACT.md) for the product and [PLAN.md](PLAN.md) for the build plan.

## Status

Company workspaces, sign-up, sign-in (with email check and 2-step sign in),
roles (owner, admin, editor, viewer), team invites, workspace switching, workspace settings and an
activity log. Everything a company owns is filtered by its workspace, so one company never sees another's data.

The page-type builder. A page type is the recipe for one kind of page: the data
fields each row fills, the page address (`/{service}-in-{city}/`), heading and meta patterns, the
sections the AI writes, a writing brief and the quality rules (no boasts, no promises, times and
claims only from the data, banned words, length, facts used, keyword use). The editor shows a live
preview built from example data, the exact instructions the AI will get, and a box to test any text
against the rules. Owners and admins edit; editors and viewers can look. Starters: service in a city,
product in a city, product for an industry.

Data. Rows come from a Google Sheet (shared as "Anyone with the link"), a CSV file or
a form. Columns are matched to fields on screen. The page address tells rows apart, so a new sync updates
pages and never makes copies or deletes any.

AI writing with the company's own key for one of 10 AI services
(OpenAI, Claude, Gemini, OpenRouter, Mistral, Groq, DeepSeek, xAI, Together AI, Cerebras) or any custom service in
OpenAI's format. Pages are written in a queue,
checked against the page type's rules and against the workspace's other pages, and sent back to the AI up to
twice to fix what breaks a rule.

Review. Editors correct, comment, reject or send a page back to the AI; owners and
admins approve. Every text is kept in the page's history.

Publishing: WordPress (our plugin is in `resources/wordpress`; the Websites screen offers it as a download), Webflow,
Shopify, any system through a signed webhook, or an HTML download.

Google results: clicks, views, position and searches from Search Console, phone speed from PageSpeed, and advice per page.

SEO work: the website is checked (own crawler, plus Semrush and Ahrefs when connected), the AI writes new titles,
descriptions and texts, an owner or admin approves, the change goes online, and the live page is read again to prove it.
Titles, descriptions, links and image texts can be fixed on other pages of a connected WordPress, Shopify or Webflow
website, whole texts on pages made here. An advisor reads the numbers, the main pages and the official news of Google and
Bing and says what to do next; "AI answers" shows whether ChatGPT, Claude and Google name the company.

Billing: Stripe and Razorpay with free months and plan limits. Without `STRIPE_*` or `RAZORPAY_*` keys it is off and
everything is free. Plans are in `config/billing.php`.

The product website is at `/`, with `/pricing`, `/docs`, `/terms` and `/privacy`. Terms and privacy are drafts, hidden
from search engines until `LEGAL_NAME` is set.

Nightly and weekly work (Google numbers, sheets, billing, SEO) needs Laravel's scheduler: `php artisan schedule:work`,
or cron. To put this online, see [DEPLOY.md](DEPLOY.md).

Addresses that customers type (websites, webhooks, custom AI) may only point to the public internet over https.
With `APP_ENV=local` localhost is allowed too; `STUDIO_ALLOW_PRIVATE_HOSTS` overrides that.

Writing rules for Google and AI answers are switches of a page type (`app/PageTypes/RuleChecker.php`, `app/Search/Asked.php`). `GOOGLE_SUGGESTIONS=false` stops the reading of Google's search suggestions.

## Stack

PHP 8.3, Laravel 12, Livewire 3, Fortify, Tailwind CSS 4 (Vite), MySQL 8, Pest.

## Run it locally

Needs PHP 8.3, Composer, Node 22 and MySQL 8.

```bash
composer install
npm install
cp .env.example .env          # then set DB_* for your MySQL
php artisan key:generate
php artisan migrate
npm run build                 # or: npm run dev
php artisan serve
php artisan queue:work --timeout=0   # in a second window: writes the pages
```

On this Windows computer, `C:\xampp\page-studio-start.bat` starts Apache, MySQL 8.4, the queue and the timer, and opens
http://localhost:8090. That site has its own config, `C:\xampp\apache\conf\extra\httpd-page-studio.conf`, and runs
on PHP 8.3 from the `tools` folder in the user folder, because XAMPP's own PHP 8.0 is too old for Laravel 12.

Demo data (sample people and companies, local only):

```bash
php artisan migrate:fresh --seed --seeder=DemoSeeder
# sign in as priya@coastalsolar.example / demo-password-1
```

Emails (invites, password reset, email check) go to `storage/logs/laravel.log` until a mail service is set.

## Tests

```bash
php vendor/bin/pest
```

Tests use the MySQL database `intelligent_page_studio_test` (see `phpunit.xml`).

## Where things are

| What | Where |
| --- | --- |
| Workspace data wall | `app/Models/Concerns/BelongsToWorkspace.php`, `app/Support/CurrentWorkspace.php` |
| Picks the workspace per request | `app/Http/Middleware/SetCurrentWorkspace.php` |
| Roles and what each may do | `app/Enums/Role.php` (checked through Gates in `AppServiceProvider`) |
| Sign-up creates the workspace | `app/Actions/Fortify/CreateNewUser.php` |
| Invites | `app/Actions/Team/InviteMember.php`, `app/Http/Controllers/InvitationController.php` |
| Page types: checks and cleaning | `app/PageTypes/PageTypeSchema.php` |
| Page types: starters | `app/PageTypes/Starters.php` |
| Instructions sent to the AI | `app/PageTypes/PromptBuilder.php` |
| Quality rules on written pages | `app/PageTypes/RuleChecker.php` |
| Builder screens | `app/Livewire/PageTypes/`, `resources/views/livewire/page-types/` |
| Reading sheets and CSV, importing rows | `app/Data/` |
| AI companies (add one here) | `app/Ai/` |
| Writing, checks, near-copies, saving text | `app/Writing/`, `app/Jobs/WritePage.php` |
| Page stages | `app/Enums/PageStatus.php` |
| Data, pages and review screens | `app/Livewire/Data/`, `app/Livewire/Pages/` |
| Publishing | `app/Publishing/`, `resources/wordpress/` |
| SEO check, tools, fixes | `app/Seo/`, `app/Jobs/RunSeoReport.php`, `app/Jobs/SeoFixJob.php` |
| Searches, content plan, SEO report | `app/Seo/Searches.php`, `app/Jobs/MakeSeoPlan.php`, `app/Livewire/Seo/` |
| Advisor, AI answers, news of search engines | `app/Seo/Advisor.php`, `app/Seo/AiAnswers.php`, `app/Search/UpdateFeeds.php` |
| Google Maps, links from other websites, monthly email | `app/Seo/MapCheck.php`, `app/Seo/LinkSearch.php`, `app/Mail/SeoReportMail.php` |
| Fixes on other pages of a website | `app/Publishing/EditsPages.php`, `app/Publishing/HtmlEdits.php` |
| Structured data, links between pages | `app/Publishing/PageHtml.php`, `app/Publishing/RelatedPages.php`, `app/Seo/Company.php` |
| Billing | `app/Billing/`, `config/billing.php` |
| Product website | `resources/views/site/`, `resources/css/site.css`, `resources/js/site.js`, pictures in `public/site` |
| Screens | `resources/views`, `app/Livewire` |
| Look (style "framed sheet") | `resources/css/app.css` |
