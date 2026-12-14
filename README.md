# Laravel Inventory Dashboard API

A client-safe Laravel 13 inventory API demonstrating versioned routing, API-key authentication, controlled serialization, low-stock reporting, and transactional stock adjustments.

**Status:** runnable engineering sample using synthetic data.

## Technical highlights

- Laravel 13, PHP 8.3, Eloquent, migrations, and pagination
- Versioned REST API with Form Requests and API Resources
- API-key authentication and rate limiting
- Low-stock reporting using a database-level column comparison
- Transactional stock adjustments with row locking, negative-stock protection, and a durable movement record
- Feature tests and CI formatting checks

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Send the configured `PORTFOLIO_API_KEY` as `X-API-Key`. Request `GET /api/v1/products?low_stock=1` to retrieve items at or below their reorder level. Use `POST /api/v1/products/{product}/adjust-stock` with a non-zero `change` and a `reason` to apply a controlled adjustment.

After creation, quantity changes are accepted only through the stock-adjustment endpoint so that every accepted change produces a movement record.

## Verification

```bash
composer test
vendor/bin/pint --test
```

## Scope note

Original, client-safe showcase code only; no confidential client assets or credentials are included. The movement records are not exposed through mutation endpoints, but a production inventory system would additionally enforce immutability at the database boundary, use scoped identity tokens and authorization policies, and apply database-specific concurrency tests.
