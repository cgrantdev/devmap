# Peptidemap

[peptidemap.com](https://peptidemap.com) compares research peptide prices across vendors. It has product and compare pages, vendor pages with coupon codes, an encyclopedia of compounds, a peptide calculator, guides and a blog. It also has a dashboard for vendors and an admin for staff.

This is the starting point for anyone working on the code. Read it before your first pull request.

## Stack

- Laravel 12 on PHP 8.3 or 8.4
- Inertia 2 with Vue 3.5, built by Vite 6
- Tailwind CSS 4, with the theme tokens in `resources/css/app.css`
- SQLite for local work and for tests

## Run it locally

You need PHP 8.3 or newer, Composer and Node 22.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
composer run dev
```

`composer run dev` starts four things together: the site at http://localhost:8000, a queue worker, a log viewer and Vite.

The seeder creates a local admin login (see `database/seeders/DatabaseSeeder.php`) and loads the blog and encyclopedia content. A fresh database has no vendors, products or prices. `DemoVendorsSeeder` adds fictional vendors, but they only show on demo.peptidemap.com. Ask Colin if you need real data.

## How changes go live

**`main` is the live site.** Every push to `main` deploys to peptidemap.com in about a minute, via Laravel Forge. The deploy builds the front end and runs `php artisan migrate --force`. It runs even when the tests fail, so a mistake on `main` is fixed with another commit.

1. Work on a branch and open a pull request against `main`.
2. Wait for the tests (next section), then squash-merge.
3. Check your change on the live site. A failed migration doesn't stop the deploy and doesn't show an error anywhere obvious. Look at the page or the data you changed.

### Pushing and pull requests

- To push, you need to be a collaborator on the repo (Colin sends the invite). Git on your computer must also be signed in as that same GitHub account.
- If a push says permission denied, run `gh auth status` to see which account git is using. Sign in as the right one with `gh auth login`, then run `gh auth setup-git`.
- Pull requests show up at https://github.com/cgrantdev/devmap/pulls. Collaborators can merge their own there with **Squash and merge**, and merging into `main` puts it live.

## Tests

GitHub Actions runs on every pull request and every push to `main` ([tests.yml](.github/workflows/tests.yml)). It checks the syntax of every PHP file and builds the front end. Then it runs PHPUnit on PHP 8.3 and 8.4 against an in-memory SQLite database.

`main` isn't green yet: 39 older tests fail (December 2026). Until those are fixed, a pull request must not add any new failures. This lists a run's failing tests, to compare with the latest run on `main`:

```bash
gh run list --branch main --limit 1
gh run view <run-id> --log-failed | grep -oE 'Tests\\[^ :]+::test_[A-Za-z0-9_]+' | sort -u
```

To run the tests locally, use `composer test`, or `php artisan test --filter=SomeTest`.

The repo is public, so the CI logs are public too. CI has no secrets and the tests use fake keys. Keep it that way.

## Before you push PHP

- Run `npm run lint:php`. It parses every PHP file without needing PHP installed; add paths to check only those files. One parse error breaks every page that loads that file.
- Never write `?>` in a `//` or `#` comment. PHP reads it as the end of the code even there. That took product pages down on 11 Nov 2026.

## Where things are

| Path | What's there |
|---|---|
| `routes/web.php` | Every web route: public pages, `/account`, `/vendor` (vendor dashboard), `/admin` (staff and the SEO agency), `/api/bot` (Discord bot), `/api/vendor` |
| `routes/console.php` | The scheduler: vendor syncs, price snapshots, price-drop alerts, the weekly email |
| `app/Http/Controllers/` | `Frontend`, `Admin`, `Vendor`, `Api`, `Auth` |
| `app/Services/` | Vendor store checks and imports (`Catalog/`), reviews, Search Console, growth numbers |
| `app/Content/EducationalContentPublisher.php` | Publishes guides and blog posts from `resources/content/` |
| `app/Support/` | Shared helpers, such as `SafeHtml` (cleans HTML typed into the admin) and `ApprovedMedicines` |
| `resources/js/Pages/` | Inertia pages: `Frontend`, `Admin`, `Vendor`, `Auth` |
| `resources/js/Pages/Layouts/ModernLayout.vue` | Wraps every public page: top bar, header, footer and the site popup. `SITE_POPUP` there picks the Discord invite or the email card. |
| `resources/js/components/ui/` | UI building blocks ([README](resources/js/components/ui/README.md)) |
| `database/migrations/` | The schema **and content**: many migrations update encyclopedia, guide, blog and SEO changelog rows |
| `discord-bot/` | The Discord bot, a separate Node app ([README](discord-bot/README.md)) |
| `docs/vendor-certifications.md` | How vendor badges are checked |
| `docs/affiliate-management.md` | The affiliates dashboard: who can see it, and where the GoAffPro key goes |

## House rules

### SEO copy belongs to the SEO agency

Our SEO agency writes page titles, meta descriptions, H1s, intros and FAQs in `/admin/seo` and the page editors, and the structured data is built from them. Don't change any of these in code without checking with Colin.

- Where agency copy exists, it replaces the default. Never show both.
- FAQ structured data comes only from FAQs shown on the page, so the counts always match.
- Log every change search engines can see in the SEO changelog (`/admin/seo/changelog`). Do it with a migration that inserts `seo_changes` rows carrying the commit's short SHA. Example: `database/migrations/2026_12_15_120000_log_vendor_price_table_removal_december_15.php`.

### Content migrations

Migrations update the encyclopedia, guide and blog text. Before writing a field, each one checks that the field still holds the text it expects (a sha256 check). If someone has edited it in the admin since, the migration logs a guard-mismatch warning and leaves the field alone. Keep that pattern:

- For guides and posts, call `EducationalContentPublisher::syncOnly([...])` with only the slugs you're changing.
- Never call `EducationalContentPublisher::sync()`. It overwrites every post, including the agency's edits.

### Wording

- Products on the site are sold for research use only. That means no "grey market" or "black market" wording, no court cases, and no headings about therapy or treating people.
- Encyclopedia regulatory sections cover approval status and WADA status only.
- Compounds that are approved medicines get the approved-medicine notice (`app/Support/ApprovedMedicines.php`), not "not approved for human use".
- Anything vendors read, such as emails and the vendor dashboard, uses plain words with no field names or jargon.

### Secrets

- The repo is public. Anyone can read anything committed, including old commits and commit messages.
- Never commit `.env`, passwords, API keys or tokens. `.env.example` lists the settings with no secret values; keep it that way.
- Staff enter vendors' API keys and keyed feed links on the vendor's admin page. They never go in code, migrations, logs or chat.

### Discord

The Discord server is a chatroom: nothing posts to it automatically, from the site or from the bot. The bot doesn't update when the site deploys. It needs a manual pull and restart on the server ([discord-bot/README.md](discord-bot/README.md)).

### Design

- Use the logo's colours and the theme tokens in `resources/css/app.css`.
- Keep the homepage hero light. Use navy backgrounds only where there are no photos.
- Check every change at 375px wide (a small phone) as well as on desktop.

### Business calls

Ask Colin before building anything that changes what visitors see or click. That includes sort order, hiding or featuring vendors, and popups.
