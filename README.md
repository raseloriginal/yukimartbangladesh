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

The customer website is the main address: http://localhost:8000. It shows every product; no login. The panels are at `/admin`, `/partner`, `/delivery` and `/supplier`.

Phones give their location only to `localhost` or an `https` address, so test the maps and the "use my location" button on
the computer, or put the site behind https.

## Sample logins

All use your `SEED_PASSWORD`. Numbers start with 010, which no operator uses, so nobody real gets a call.

| Who | Phone |
|---|---|
| Admin | 01000000001 |
| Partner, sells everything | 01012345678 |
| Partner, packed goods only | 01012345679 |
| Staff | 01022345678 |
| Delivery man, সুমন | 01032345678 |
| Delivery man, রফিক | 01042345678 |
| Supplier, রহমান স্টোর | 01052345671 |
| Supplier, মায়ের দোয়া স্টোর | 01052345672 |

## Live server (CloudPanel) and automatic deployment

Whatever reaches the branch `live` on GitHub is tested, and goes to https://yukimart.normaldesk.site only if every test
passes. If a step on the server fails, the version before it is put back. The database is saved before each deployment
(the last 10 are kept in `/home/yukimart/deploy/backups`, on the same server).

Once, to prepare it:

1. DNS: an A record `yukimart.normaldesk.site` with the server's IP address. With Cloudflare: "DNS only".
2. On the server, as root:

   ```
   git clone https://github.com/raseloriginal/yukimartbangladesh /root/yukimart-setup
   bash /root/yukimart-setup/deploy/server-setup.sh yukimart.normaldesk.site
   ```

   It makes the CloudPanel site, PostgreSQL, the passwords, the realtime service, the certificate, and a key that can only
   deliver a new version. It is safe to run again.
3. In GitHub, Settings → Secrets and variables → Actions: add `DEPLOY_SERVER` and `DEPLOY_KEY`, which the script printed.
4. Make the branch `live` from the version you want online. The Actions page shows the progress.
5. Make the first admin, on the server:

   ```
   cd /home/yukimart/htdocs/yukimart.normaldesk.site && sudo -u yukimart php8.3 artisan yukimart:admin 01XXXXXXXXX "নাম"
   ```

Without the GitHub secrets, a version can also go online from the server itself: `cd /root/yukimart-setup && git pull && bash deploy/deploy-here.sh yukimart.normaldesk.site`.

Later: bring your changes into `live`, and they go online. GitHub's machines must be able to reach the server's SSH port.
If you change files in `deploy/`, pull in `/root/yukimart-setup` and run the setup script again.

## The first admin on a live server

Do not load the sample data there. Make the Super Admin login on the server; the password is shown once:

```
php artisan yukimart:admin 01XXXXXXXXX "নাম"
```

The same command gives an existing admin a new password. The admin then adds products, partners and areas, and assigns products to each partner. The partner logs in at `/partner` and sets prices.

## Install on a phone

The site can be put on the home screen like an app: in Chrome, menu → "Install app"; in Safari, Share → "Add to Home Screen".
The delivery man, supplier, staff and partner install it from their own login page, a customer from the main page.
Phones allow this only on an `https` address (or `localhost`). Without internet it shows a "no internet" page and
opens again by itself; orders and amounts are never kept on the phone.

## Tests

`cd main && php artisan test`. They use the separate database `yukimart_test`.
`cd realtime && npm test` for the realtime service.
