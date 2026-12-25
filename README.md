# Yukimart

You need PHP 8.3 (pdo_pgsql, gd, intl, mbstring), Composer, Node 22 and PostgreSQL 16.

## First time

1. Choose two database passwords and create the databases:

   ```
   cat scripts/setup-db.sh | sudo -u postgres env DB_OWNER_PASSWORD='first' DB_PASSWORD='second' bash
   ```

2. In `main/`, copy `.env.example` to `.env` and fill in the lines marked `<-- fill in`:
   the same two passwords, and `SEED_PASSWORD`, 8 digits, which becomes the password of every sample login.

3. Then:

   ```
   cd main
   composer install
   npm install && npm run build
   php artisan key:generate
   php artisan storage:link
   php artisan migrate --database=owner --seed
   php artisan serve
   ```

4. Open http://localhost:8000

## Sample logins

All use your `SEED_PASSWORD`. Numbers start with 010, which no operator uses, so nobody real gets a call.

| Who | Phone |
|---|---|
| Partner | 01012345678 |
| Staff | 01022345678 |

Delivery man, supplier and admin logins exist, but their panels come in phases 2 and 4.

## Tests

`cd main && php artisan test`. They use the separate database `yukimart_test`.
