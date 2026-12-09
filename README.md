# Agilixbiz storefront

A responsive Laravel storefront inspired by Agilixbiz, with category browsing, featured products, live search, and a client-side shopping bag.

## Run locally

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

The storefront catalog is stored in the database; `php artisan migrate --seed` creates the tables and sample products and categories. Sessions and cache use local file storage by default. Product imagery is served from Unsplash.

Create the first administrator using `php artisan agilix:admin:create`. The command prompts for a name, email, and a confirmed password (minimum 12 characters). Sign in at `/admin/login` to manage products and categories.

Product and category images can be uploaded from the admin forms (JPG, PNG, or WebP, up to 2 MB). Files are stored on Laravel's public disk under `storage/app/public`, and their paths are saved in the catalog database. Create the public storage symlink once with `php artisan storage:link` so uploaded images load in the storefront. Existing external image URLs continue to work.

The shopping bag and search are front-end interactions. Checkout, order management, and payment processing are not implemented yet.

## Database configuration

SQLite is the default for local development. If your local `.env` uses `DB_CONNECTION=mysql`, Laravel requires a MySQL database and valid account credentials. Create the database, configure a dedicated application user with access to it, and set `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Avoid using the MySQL `root` account for the application. Then run:

```bash
php artisan config:clear
php artisan migrate --seed
```

Use the database credentials and database service configured for your deployment in production; do not switch a production database to SQLite to work around an authentication error.

## Tests

```bash
php artisan test
```
