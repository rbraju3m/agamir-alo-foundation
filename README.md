# Agamir Alo Foundation ERP

The management system of আগামীর আলো ফাউন্ডেশন: members, committees, teams, activities and money.

The plan is in [docs/](docs/01-prd.md). Built so far: sign-in, users, roles, settings, audit log, members, committees, advisors, teams, member import, accounts, income, expenses with approval, transfers, receipts, monthly fees, activities, meetings, dashboard and reports. It can be installed on a phone like an app.

## Setup

Needs PHP 8.2 or newer (with bcmath, gd, intl, mbstring, pdo_mysql, xml and zip), Composer, Node 18.20 or newer (20.19 or newer for `npm run lint`) and MySQL 8.

1. Create two MySQL databases, `agamir_alo` and `agamir_alo_test`, and a user who may use databases named `agamir_alo%`.
2. Copy `.env.example` to `.env` and fill in `DB_PASSWORD`.
3. Run `composer run setup`.
4. Run `php artisan owner:password` to set the password of the owner's account, named in `config/foundation.php`. Where nothing can be typed, as in the Commands panel of Laravel Forge, use `php artisan owner:password --temporary`: it shows a password that must be changed at the first sign-in.
5. Run `composer run dev` and open http://localhost:8000.

Serve it over HTTPS: a phone installs the app only then.

If maintenance mode was left on and nobody can sign in, run `php artisan maintenance:off`.

On a server, cron must run `php artisan schedule:run` every minute. It charges the monthly fees each night. Without it, use the button on the Monthly fees page or run `php artisan fees:create-dues`; missed months are made up for.
