# Repository Guidelines

## Project Structure & Module Organization

Location Chantier is a PHP 8.4+ equipment rental application with a Vue 3 frontend. `public/index.php` routes API requests and serves the Vue shell in `templates/vue/app.php`. Framework components live in `src/Core/`. HTTP handlers, business logic, persistence, and domain objects live in `src/Controller/`, `src/Service/`, `src/Repository/`, and `src/Entity/`, respectively. Routes and service wiring live in `config/`.

Frontend code lives in `public/assets/js/`, with Vue components, Pinia stores, and API clients in `components/`, `stores/`, and `api/`. Styles live in `public/assets/css/`. PHP tests live in `tests/Unit/` and `tests/Integration/`.

## Build, Test, and Development Commands

- Run `composer install` and `npm install` to install dependencies.
- Copy `.env.example` to `.env` and configure `APP_ENV=dev` and the MySQL settings from `config/database.php`, including `DB_NAME` and `DB_USER`. Keep credentials out of Git.
- Create the MySQL database, then run `composer migrate` to apply the versioned schema and default categories. Back up an existing database before upgrading it.
- Run `composer start` to serve `http://localhost:8000` and `npm run dev` in a separate terminal to serve assets on port 5173. Run `npm run build` to generate assets and the Vite manifest in `public/dist/`.

## Coding Style & Naming Conventions

Use four spaces in PHP, typed signatures, PascalCase class names, and camelCase methods. Match paths to Composer’s PSR-4 namespaces (`App\` maps to `src/`, `Tests\` to `tests/`). Use PascalCase for Vue components such as `EquipmentForm.vue` and follow the surrounding JavaScript formatting.

## Testing Guidelines

Name PHPUnit 11 files `*Test.php` and prefix test methods with `test`. Run `php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Unit` on a fresh clone, or `composer test` with a local `phpunit.xml` configured for `tests/Unit/`. Service configuration tests need a reachable MySQL database. Run pricing integration tests with `php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Integration/PricingStrategy`. Run `php tests/Integration/client-regression.php` with PHP 8.4 and PDO SQLite enabled to avoid a PHP 8.5 deprecation. Add regression coverage for behavior changes.

## Commit & Pull Request Guidelines

Use short, descriptive commit subjects like `fix client create`, following the existing history. In pull requests, summarize the behavior change and verification, link related issues when available, and include screenshots for visible UI changes.
