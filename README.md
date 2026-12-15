# Intelligent Page Studio

An AI page builder sold as a hosted service (SaaS). Companies sign up, define their own page types, bring
their data, and Intelligent Page Studio writes, checks and publishes SEO pages to their website.
See [ABSTRACT.md](ABSTRACT.md) for the product and [PLAN.md](PLAN.md) for the build plan.

## Status

Step 1 of 9 is done: company workspaces, sign-up, sign-in (with email check and 2-step sign in),
roles (owner, admin, editor, viewer), team invites, workspace switching, workspace settings and an
activity log. Everything a company owns is filtered by its workspace, so one company never sees another's data.

Step 2 of 9 is done: the page-type builder. A page type is the recipe for one kind of page: the data
fields each row fills, the page address (`/{service}-in-{city}/`), heading and meta patterns, the
sections the AI writes, a writing brief and the quality rules (no boasts, no promises, times and
claims only from the data, banned words, length, facts used, keyword use). The editor shows a live
preview built from example data, the exact instructions the AI will get, and a box to test any text
against the rules. Owners and admins edit; editors and viewers can look. Starters: service in a city,
product in a city, product for an industry.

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
```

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
| Screens | `resources/views`, `app/Livewire` |
| Look (style "framed sheet") | `resources/css/app.css` |
