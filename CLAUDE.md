# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

An ERP for Agamir Alo Foundation, a social welfare organization in Bangladesh. PHP 8.2, Laravel 12, Inertia 3, React 19, Mantine 9, TypeScript, MySQL 8.

The specification is in `docs/`: PRD and accepted decisions (`01`), database (`02`), numbered business rules (`03`), permissions and addresses (`04`). Read the parts for a module before building it, and update them when a decision changes.

**Built:** Phase 2 (sign-in, users, roles, organization settings, audit log), Phase 3 (members, types, advisors, committees, teams, member import), Phase 4 (accounts, income, expenses with approval, transfers, reversals, receipts, statements), Phase 5 (monthly fees, exemptions, collection page) and Phase 6 (activities, meetings, dashboard, reports and exports, with the owner account, maintenance mode, colours and the phone app). Phases are in `docs/01-prd.md`.

**Workflow the owner requires:** build only the phase they have approved, then report and stop. Do not commit, push, deploy or start the next phase without their explicit approval. All code is written new: do not copy from Togor Bangla ERP, which is only a reference for how things should work.

## Commands

The server runs PHP 8.2, so write nothing newer (no typed class constants, no Laravel 13 attributes such as `#[Fillable]`, which Laravel 12 ignores silently) and check with `php8.2 vendor/bin/pest --parallel --processes=4`. `composer.json` pins the platform to 8.2; run Composer as `php8.2 /bin/composer`.

Node comes from nvm: run `. ~/.nvm/nvm.sh` first if `npm` is missing. The production server (Laravel Forge) builds with Node 18.20 and is not to be changed, so keep Vite 6, `laravel-vite-plugin` 1, `@vitejs/plugin-react` 4 and the `postcss-mixins` override: newer ones need Node 20 or later.

| Task | Command |
|---|---|
| Run the app | `composer run dev`, then http://localhost:8000 |
| All tests | `composer test` |
| One file or test | `vendor/bin/pest tests/Feature/UserTest.php`, `vendor/bin/pest --filter="part of the name"` |
| PHP style, analysis | `vendor/bin/pint`, `vendor/bin/phpstan analyse --memory-limit=1G` |
| Interface checks | `npm run typecheck`, `npm run lint`, `npm run format` |
| Build | `npm run build` |
| Set the owner's password | `php artisan owner:password` (asks for it; run by the owner). `--temporary` shows a one-time password instead, for the Forge panel, which cannot ask |
| End maintenance mode | `php artisan maintenance:off` |
| Check the ledger | `php artisan ledger:check` |
| Charge missing monthly fees | `php artisan fees:create-dues` (also scheduled nightly in `routes/console.php`) |
| After adding permissions | `php artisan db:seed` (safe to repeat) |
| Test the program behind "Ask AI", send it the user guide | `npm run ask-ai:test`, `npm run ask-ai:guide` (`-- --show` sends nothing) |
| Take the pictures of the user guide again | `npm run build`, then `PLAYWRIGHT=/path/to/playwright-core/index.mjs node scripts/guide-pictures.mjs` (names of pictures after it take only those). Playwright is not a package of this project |

Tests use the MySQL database `agamir_alo_test`, never SQLite, because the money rules depend on MySQL locking. It is emptied by the tests.

## Architecture

- **Pages:** route → controller → `Inertia::render('Module/Page')` → `resources/js/pages/Module/Page.tsx`. There is no JSON API; the exceptions are `/members/choices` and `/beneficiaries/choices`, which `SearchSelect` searches while someone types, `/search` for `QuickSearch`, `/ask` for `AskWindow`, `/notifications/recent` for `NoticeBell`, and `/accounts/{id}/identifier`. Props that every page gets come from `HandleInertiaRequests`; their types are in `resources/js/types.ts`.
- **Permissions:** cases of `app/Enums/Ability.php`, added phase by phase from `docs/04`. Every route in the `ready` group needs `->can(Ability::X)`, and must be added to the dataset in `tests/Feature/PermissionTest.php`, which fails when one is forgotten. `useAuth().can()` in React only hides things. Default permissions of the built-in roles are in `BuiltInRole::abilities()`; the seeder gives each one once, when the permission is new, and never overrides later changes.
- **Super Admin** passes every check through `Gate::before`, so a rule that must also bind a Super Admin (such as not approving one's own expense) cannot be a gate or policy. Put it in a service, as `app/Services/Access.php` does for giving roles.
- **Audit log:** models use the `LogsChanges` trait, which listens to model events, so never change such records with a mass query. For anything else call `Audit::write()` inside the same database transaction. Lines cannot be changed or deleted. Add new modules, events and fields to `resources/js/lib/labels.ts`, and modules to `AuditLogController::MODULES`.
- **Sign-ins:** `App\Services\SignIns` keeps each sign-in with its device, and the `tracked` middleware the pages that are opened. `Audit::write()` adds the sign-in by itself. The live site is behind Cloudflare: `$request->ip()` is right only because `bootstrap/app.php` trusts the addresses in `App\Support\Cloudflare`.
- **Money** is text such as `"1500.00"` in PHP, props and forms, and `decimal(14,2)` in MySQL. Calculate in whole paisa with `App\Support\Money`, never with floats. Show it with `formatMoney()`.
- **Ledger:** `Transactions` and `Accounts` are the only services that change money, `Transactions::takeFee()` included. Everything they do runs inside `Ledger::change()`, one lock that must be taken before any other read. Balances are always calculated by `Ledger`, never stored. Posted entries cannot be changed or deleted, only reversed.
- **Monthly fees:** `Fees` holds rules S1 to S24, also inside `Ledger::change()`. The first month of a member is `Fees::firstMonth()`, never `joined_on` by itself; their own `fee_from` goes before the month for everyone in the settings, also when it is earlier (`chargedFrom()`). A month is always its first day as text. Read what is paid and unpaid from `Fees::dues()` or `Fees::owed()`, never from the `membership_dues` table alone: advance months whose payment was reversed must not count.
- **Rules live in services:** `MemberRegister`, `Committees`, `Advisors`, `Teams`, `Responsibilities` and `Import/MemberImport` hold the numbered rules from `docs/03`. Controllers only validate and call them; never change a status, type or place directly. Refuse a change with `Refuse::when($broken, 'field', __('...'))`, which shows beside that field.
- **Locks:** a service locks the member first, then the committee or team, and does so before any other read in the transaction. Otherwise MySQL keeps showing the transaction what was there before it waited.
- **History:** a place (committee, council, team) is a dated row that is ended with `HasPeriod::end()`, never overwritten or deleted.
- **Model event listeners** must return nothing: a returned value stops the listeners after it, which once switched off the guard on posted entries.
- **NID numbers** are encrypted, found through `Member::hashNid()`, which depends on `APP_KEY`, and must never reach a log, an export or someone without `members.sensitive` (for beneficiaries, `beneficiaries.manage`). Who received help is hidden without `beneficiaries.view`: always use `Transaction::summary($sees)`.
- **Settings:** read and write through `app/Services/Settings.php`, which has the defaults, caches and logs.
- **Accounts:** people sign in with email or mobile. `EnsureAccountIsReady` signs out deactivated users and holds back those with a temporary password. Users are deactivated, never deleted.
- **The owner** is named in `config/foundation.php`. `User::isOwner()` counts as a Super Admin without the role, and is the only one: `Access` gives that role to nobody else; `Access` and the guards in `User` protect the account.
- **Users from members:** `Members/LoginCard.tsx` opens the same `UserForm` as the Users page. Users get roles, never direct permissions. Send users and roles to a page with `Access::describe()` and `roleChoices()`.
- **Forms** open in `FormModal`, which blurs the page and asks before unsaved work is lost; there are no pages for adding or editing. Controllers answer with `back()`, and `flash.link` leads to the new record. Keep the submit button inside the `<form>`. Mantine's `Affix` and `Portal` draw it elsewhere, and then it does nothing.
- **Easy screens:** most users read little. Ask one thing at a time with `StepForm` (which opens the step an error belongs to), offer choices as `ChoiceTiles`, put what is optional in `MoreDetails`, and show `DoneWindow` after money is saved. Steps of the help button are in `lib/help.ts`, pictures of choices in `lib/pictures.ts`. Do not make text smaller than the theme's `xs` or a button lower than 48 pixels on a phone.
- **User guide:** `pages/Guide/content.ts` holds the topics in both languages, not `lang/bn.json`, which every page loads. Write the name of a button as `{Take fees}`, a key of `bn.json`. When a screen changes, correct its steps and take its pictures again; the marks are in `scripts/guide-pictures.mjs` in the order of the steps. That script fills the test database with `GuideSeeder`, which refuses any other, and hides the owner's name and email. A new page in the menu needs a topic, and its address in `guide` of `lib/help.ts`.
- **Sign-in page:** `Dawn.tsx` draws the sunrise with SVG and CSS. The guest pages get the foundation's phone number from `FortifyServiceProvider`, and no other setting.
- **Lists** go in `PhoneTable`, which turns rows into cards on a phone, with the title of each column beside its value. Check new pages at 390 and 320 pixels.
- **Filters and order:** show what is chosen with `FilterChips`, dates with `PeriodChoice` (`lib/periods.ts`), and the order with `SortTitle` in a table and `SortSelect` on a phone. The server reads it with `App\Support\Sort`, which knows only the columns it is given; end every order with a unique column. Put no hidden text in a `th`, because `PhoneTable` copies it.
- **Panel for approval:** `useReview` and `ReviewPanel` go through what waits in a list. The prop `review` is `Inertia::optional`, null without the permission, and comes from the same `details()` as the page of the entry. The buttons use the addresses of that page, so the rules stay in the services.
- **Search:** `app/Services/Search.php` asks for each kind of record only with its view permission. Add a new kind there and in `QuickSearch`. `lib/recent.ts` keeps what was opened in `sessionStorage` until someone signs out.
- **Notifications** (rules N1 to N8): `Notices::hear()` listens to `Audit::write()`, inside the transaction of the change, and decides who hears of it. A notice keeps ids only; `describe()` looks up the rest with the permissions of the reader. `lib/notices.ts` has the words and pictures. A new kind of waiting work needs a kind in both, its end in `close()`, and a test in `NoticeTest`. `RemindOfTheDay` makes the reminders. Keep `/notifications/recent` outside the `tracked` group.
- **Charts** (`components/Chart.tsx`) lead to the list they are made of; the total there must be the same (`tests/Feature/ScreenTest.php`).
- **Member page:** one file for each tab beside `Members/Show.tsx`. The tab is in the address (`?tab=money`), and paper prints all of them.
- **Lines that open:** `lib/openRow.ts` makes a whole table line open its first link (`PhoneTable` has it already), so put the link of the record first. On a phone, entries and unpaid fees are `RowCard`s: show those in `phone-only` and the table in `wide-only`, which also goes on paper. `Facts short` hides empty lines on the screen only.
- **Main and seldom buttons:** the next step stands large in the page; put what is seldom needed in `MoreMenu`, and what ends or deletes a whole record too. In a line of a list use `RowButton`, which has its word beside the picture, or `RowMenu`; never a picture alone. On a phone `PageHeader` gives its buttons one size and puts the filled one first.
- **Movement** is short, done in CSS, and must stand still with `prefers-reduced-motion`. `PageLoading.tsx` shows the grey shapes while a page is on its way.
- **Logo:** always `<Logo size>`, which takes the uploaded logo, or the built-in one (`resources/js/images`), and below 80 pixels only its hands and sun. Phones notice a new app icon only when the names in `public/icons` change.
- **Parts that are off:** `app/Services/Parts.php` lists the abilities of activities and meetings. A `Gate::before` in `AppServiceProvider::register()` refuses them to everyone while the part is off (the default), Super Admins included, so always ask `can()`. `tests/Pest.php` switches the parts on for the tests.
- **Interface:** `PageHeader` takes the picture and the way back of a page from `lib/nav.ts` (`placeOf`). `actions` there are the quick actions of the dashboard and of `QuickSearch` (Ctrl + K); each leads to `?add=…`, which the page reads with `useAsked()`. Show a person with `PersonCard` or `MemberName`, and give a card that opens something the class `lift`.
- **Colours** come from `themeFor()` and the cookie `appearance` (`green.light`), read by `App\Support\Appearance` before the page is drawn. Use theme variables, never fixed colours. The font is set only in `resources/js/fonts.css`.
- **Phone app:** `public/sw.js` keeps only built files and `offline.html`, never pages with data. Change its `VERSION` when `offline.html` or the icon changes. It works only on HTTPS or localhost.
- **Pictures of reports:** `/reports/{group}` shows the reports as tiles, with the picture and sentence of each in `lib/reports.ts`; add a new report there too. On a phone the rows become `ReportCards`.
- **Read aloud:** `useSpeech` reads the steps of the help window: in Bangla from the recordings in `lib/voice`, which `recordings.json` finds by the exact sentence, and else with a voice of the device. When a Bangla sentence of `lib/help.ts` changes, it needs a new recording (ElevenLabs, voice "Shoaib Hosain - Official Bangla"), or `GuideTest` fails. Only for fixed texts, never names or amounts, as a browser may send them to its maker.
- **Ask AI:** `AskWindow` → `/ask` → `app/Services/AskAi.php` → the program on Cloudflare in `workers/ask-ai`, which answers from the user guide alone (rules Q1 to Q5). Never send it a record. It is off without `ASK_AI_URL` and `ASK_AI_TOKEN`. After changing `Guide/content.ts` or the name of a button, the owner runs `npm run ask-ai:guide`. The answer is drawn by `AnswerText`, never as HTML.
- **Fees of a member** show as `FeeCalendar` on the screen and as a table on paper.
- **Reports** are classes in `app/Services/Reports` that give rows once, for the page, print, PDF, Excel and CSV. `ReportPdf` draws the PDF with mPDF, which needs the changed Bangla font in `resources/fonts/pdf`; look at a page of the result after changing its view. `PdfViewer` shows it with pdf.js, kept at 4.8 because newer ones need Node 20.
- **Details of an amount:** a row of a report can have `details` by the place of a column (`Detail` of `Report`), as the monthly cash report has. `AmountDetails` shows them under the mouse, and on a phone a tap on the card opens them all. A file has them only when it is asked for with `details=1` (`Asked::wantsDetails()`), written out by the report itself. A row with `page` begins a new page in the PDF.
- **Serial numbers:** lists and reports count their rows (`isNumbered` of `Report`, `serial` of `MemberName` and `PersonCard`) and do not show the member number. That stays on the page of the member and where someone is chosen, because names repeat.
- **Maintenance mode** (`app/Services/Maintenance.php`) is a setting, not `artisan down`, so that Super Admins can keep working.
- **Files** are private and served through a route.

## Languages

Everything a user sees is in Bangla (default) and English. The English text is the key: `t('...')` in React, `__('...')` in PHP, with the Bangla in `lang/bn.json`. A missing key fails the type check or `tests/Unit/TextTest.php`. Write everyday Bangla on screens and formal Bangla on receipts, vouchers and finance reports; where the two differ, give the screen its own key (`Money spent` beside `Expense`). Add new validation rules and field names to `lang/bn/validation.php`. Show numbers and dates with the helpers in `resources/js/lib/i18n.ts`, and clean typed digits with `App\Support\Digits`. `t()` is fixed per page load; `app.tsx` reloads the page when the language changes.
