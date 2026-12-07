# Fasmir Motors deployment

## Domain without `/public`

The preferred and most secure setup is to point the domain's document root to this project's `public` directory:

```text
/home/account/fasmir_motors/public
```

Set the production URL in `.env` without a trailing `/public` segment:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com
```

If shared hosting only permits the domain to point at the project root, keep the root `.htaccess` included with this project. It internally serves requests from `public` and redirects old `/public/...` URLs to clean URLs.

After uploading, run:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan optimize
npm ci && npm run build
```

Ensure `storage` and `bootstrap/cache` are writable by the web server. Do not upload the local `.env`; create a production `.env` on the server.

## Owner daily summary SMS

Run the migrations, then open **SMS Center → Owner Daily Summary** (also linked from Daily Closing). Save the owner's mobile number, select the report sections, and optionally change the initial PIN `0000`. The PIN is stored as a hash and opens only the read-only owner report. Incorrect attempts are limited; sessions expire after 30 minutes.

In SMS Provider Settings enable the gateway and automatic SMS, and enter valid Textit credentials. Enable manual SMS for date-selected sends. `APP_URL` must be the live HTTPS address (`https://demo.fasmirmotors.lk`) so the owner can open the link on a phone. The initial owner number is `0762472822`; it can be changed in Owner Daily Summary settings. The report data always covers the workshop, even if the sender has selected the helmet shop.

The server must run Laravel's scheduler every minute. In the hosting control panel's cron jobs, use the server's PHP path and application path:

```cron
* * * * * cd /home/account/fasmir_motors && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

If the other application schedules must remain off, schedule only the owner task instead:

```cron
*/5 * * * * cd /home/account/fasmir_motors && /usr/bin/php artisan owner-summary:send --scheduled >> storage/logs/owner-summary-scheduler.log 2>&1
```

For hosting with a **15-minute minimum** (including the Fasmir Motors live hosting), use the owner-only job below in cPanel. Set Minute to `*/15` and Hour, Day, Month and Weekday to `*`. The command field contains only the text after the five schedule fields. Use the PHP version assigned to the domain in MultiPHP Manager:

```cron
*/15 * * * * cd /home/fasmirmo/public_html/demo.fasmirmotors.lk && /usr/local/bin/ea-php84 artisan owner-summary:send --scheduled >> storage/logs/owner-summary-scheduler.log 2>&1
```

A 15-minute schedule includes the 8:00 PM tick. Its successful heartbeat stays healthy for 20 minutes. Do not configure both this job and another scheduler for the same task.

Use one approach. The owner command checks Sri Lanka time, starts at **8:00 PM Asia/Colombo**, and catches up later that evening after a brief outage. A successful automatic send is not repeated for the same date. Provider failures retry at 15-minute intervals, at most three attempts per date, then require a manual send after fixing the gateway. Check the scheduler heartbeat on the setup screen and delivery status in SMS Logs. A sleeping or offline computer cannot deliver SMS; production scheduling belongs on an always-running server.

Manual sends accept a date on or before today, always save a fresh report snapshot, and do not suppress the automatic evening send. Existing links retain their original snapshots. Parts-only sales use bill dates; receipts use payment dates and exclude non-cash staff deductions and already received advances, which appear separately. Queue and stock figures reflect report generation time rather than a reconstructed historical closing balance.

For a command-line check (sends a real SMS if configured):

```bash
php artisan owner-summary:send --date=2026-12-07
```
