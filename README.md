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

5. Optional: live updates. Without this, open screens look for changes once a minute.
   Put one long random text in `REALTIME_SECRET` in `main/.env`, copy `realtime/.env.example` to `realtime/.env`
   and put the same text there. Then, in another terminal:

   ```
   cd realtime
   npm start
   ```

   If you do not run it, leave `REALTIME_URL` empty in `main/.env`.

After pulling a new phase: `composer install && npm install && npm run build && php artisan migrate --database=owner`.
To start again from fresh sample data: `php artisan migrate:fresh --database=owner --seed` (deletes everything in it).

The customer website is at `/{link}`: http://localhost:8000/upashahar for the sample shop. No login.

The QR code (partner panel, সেটিংস → সময়, খরচ ও কুপন) contains `APP_URL`. **Set `APP_URL` to your real `https` address
before you print any QR code.**

Phones give their location only to `localhost` or an `https` address, so test the maps and the "use my location" button on
the computer, or put the site behind https.

## Sample logins

All use your `SEED_PASSWORD`. Numbers start with 010, which no operator uses, so nobody real gets a call.

| Who | Phone |
|---|---|
| Admin | 01000000001 |
| Partner | 01012345678 |
| Staff | 01022345678 |
| Delivery man, সুমন | 01032345678 |
| Delivery man, রফিক | 01042345678 |
| Supplier, রহমান স্টোর | 01052345671 |
| Supplier, মায়ের দোয়া স্টোর | 01052345672 |

## The first admin on a live server

Do not load the sample data there. Make the Super Admin login on the server; the password is shown once:

```
php artisan yukimart:admin 01XXXXXXXXX "নাম"
```

The same command gives an existing admin a new password. The admin then adds partners and draws their areas.

## Install on a phone

The site can be put on the home screen like an app: in Chrome, menu → "Install app"; in Safari, Share → "Add to Home Screen".
The delivery man, supplier, staff and partner install it from the login page, a customer from the shop's own page.
Phones allow this only on an `https` address (or `localhost`). Without internet it shows a "no internet" page and
opens again by itself; orders and amounts are never kept on the phone.

## Tests

`cd main && php artisan test`. They use the separate database `yukimart_test`.
`cd realtime && npm test` for the realtime service.
