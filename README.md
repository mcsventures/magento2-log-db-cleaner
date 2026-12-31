# Magento 2 Log and DB Cleaner

Free Magento 2 module from M-Connect Media. It trims old rows from report tables that Magento never fully cleans, and it rotates oversized files in `var/log`. It does a dry run by default and changes nothing until you ask it to.

- Product page: [mconnectmedia.com/magento-2-log-db-cleaner.html](https://www.mconnectmedia.com/magento-2-log-db-cleaner.html)
- Background and manual cleanup steps: [Magento database cleanup guide](https://www.mconnectmedia.com/blog/magento-database-cleanup/)

## The problem

Magento has cleanup cron jobs for many tables, but a few keep growing for the life of the store:

| Table or folder | What Magento does | What is left behind |
|---|---|---|
| `report_event` | After the daily visitor cleanup, deletes guest events whose visitor row is gone | Every event logged for a customer account, forever |
| `report_viewed_product_index` | Deletes guest rows whose visitor row is gone | Every "recently viewed" row for customer accounts |
| `report_compared_product_index` | Same as above | Every "recently compared" row for customer accounts |
| `var/log/*.log` | Nothing. Magento writes to these files but never rotates them | `system.log`, `exception.log`, `debug.log` and others grow until the disk fills, unless the server has logrotate set up |

On an older store with steady customer traffic, `report_event` can become one of the largest tables in the database. That makes backups bigger and slower, and the report queries that read it get slower too.

## What this module does

- Deletes rows older than a set number of days from `report_event` (by `logged_at`), `report_viewed_product_index` and `report_compared_product_index` (by `added_at`). Guest and customer rows are both removed once they are older than the limit.
- Gzips any `var/log/*.log` file larger than the size limit to `<name>-<Ymd-His>.log.gz` (UTC time), then empties the original file. Archives created this way are deleted after a set number of days.
- Deletes in batches of 1,000 rows by primary key (select 1,000 ids, delete those ids, repeat). Each batch is a short query, so the table is never locked for long.
- Stops after a time budget (120 seconds by default). The next run carries on from there.
- Skips a table or column that does not exist, so it is safe on stores where a module has been removed.
- Writes every real cleanup to `var/log/log_db_cleaner.log`.
- Holds a lock while it runs, so the cron job and the CLI command never delete at the same time.
- Adds the `bin/magento mconnect:cleanup` command and a daily cron job.

Everything is off after install. The cron job does nothing until you turn on the main switch and at least one target.

### Magento already cleans these

We checked the Magento 2.4.8 source and left these alone, because Magento's own cron jobs already handle them. Change the setting shown if you want a different retention.

| Data | Magento cron job | Setting |
|---|---|---|
| `customer_visitor` | `visitor_clean`, daily at 00:00 | Rows older than 24 hours plus `web/cookie/cookie_lifetime` are deleted |
| `admin_user_session` | `security_clean_admin_expired_sessions`, daily | Rows not updated for 24 hours are deleted (fixed in code) |
| `magento_bulk` and `magento_operation` | `bulk_cleanup`, every minute | `system/bulk/lifetime`, 60 days by default. Operations go with their bulk through a foreign key |
| `cron_schedule` | `clean_cron_schedule` and the cron runner | `system/cron/<group>/history_success_lifetime` and `history_failure_lifetime` |
| `quote` (abandoned carts) | `sales_clean_quotes`, daily | `checkout/cart/delete_quote_after`, 30 days by default |
| Captcha attempts, expired OAuth tokens, password reset requests, persistent sessions | `captcha_delete_old_attempts`, `expired_tokens_cleanup`, `security_clean_password_reset_request_event_records`, `persistent_clear_expired` | Their own settings |

If one of these tables is still large on your store, the usual cause is that Magento cron is not running. Check that before adding any other cleanup.

## What it does not do

- It does not run `OPTIMIZE TABLE`. InnoDB keeps the freed space inside the table file for new rows. The file on disk only shrinks after an `OPTIMIZE TABLE` or a dump and restore, which you should plan for a quiet hour.
- It does not touch orders, customers, products, quotes, or anything listed under "Magento already cleans these".
- It does not touch sub folders of `var/log` such as `var/log/debug`, or `.gz` files that do not match its own naming pattern.
- Deleted rows cannot be brought back. Take a database backup before the first `--execute`.
- Reports > Products > Views, the dashboard "Most Viewed Products" tab, and "Refresh Lifetime Statistics" for the Products Viewed report all read `report_event`. After a cleanup they only cover the days you keep. Already aggregated report data stays until you refresh lifetime statistics, so refresh recent statistics only, or set Keep Days to cover the history you need.
- Magento's own Recently Viewed and Recently Compared widgets lose nothing. They read the shopper's browser storage, or `catalog_product_frontend_action` when "Synchronize widget products with backend storage" is on, and the module touches neither. Only a theme or extension that still uses the old `Magento_Reports` blocks loses items older than Keep Days.
- In the Admin, the "Recently Viewed Products" and "Recently Compared Products" boxes on the Create New Order page read `report_event`. After a cleanup of that table they only cover the days you keep.
- When the module rotates a log file, a line written in the instant between the copy and the truncate can be lost. If the server already rotates `var/log` with logrotate, leave the log target off.

## Settings

Stores > Configuration > M-Connect Media > Log and DB Cleaner. All settings are global (default scope).

| Config path | Default | Meaning |
|---|---|---|
| `mconnect_log_db_cleaner/general/enabled` | 0 | Main switch for the cron job. The CLI command ignores it |
| `mconnect_log_db_cleaner/general/cron_expr` | `30 3 * * *` | When the cron job runs, in the store's configured timezone |
| `mconnect_log_db_cleaner/general/time_budget_seconds` | 120 | A run stops deleting after this many seconds |
| `mconnect_log_db_cleaner/report_event/enabled` | 0 | Clean `report_event` |
| `mconnect_log_db_cleaner/report_event/keep_days` | 90 | Keep this many days |
| `mconnect_log_db_cleaner/report_viewed_product_index/enabled` | 0 | Clean `report_viewed_product_index` |
| `mconnect_log_db_cleaner/report_viewed_product_index/keep_days` | 90 | Keep this many days |
| `mconnect_log_db_cleaner/report_compared_product_index/enabled` | 0 | Clean `report_compared_product_index` |
| `mconnect_log_db_cleaner/report_compared_product_index/keep_days` | 90 | Keep this many days |
| `mconnect_log_db_cleaner/log_files/enabled` | 0 | Rotate `var/log/*.log` |
| `mconnect_log_db_cleaner/log_files/max_mb` | 100 | Rotate files larger than this |
| `mconnect_log_db_cleaner/log_files/keep_days` | 30 | Delete rotated `.log.gz` archives older than this |

You can also set them from the shell, for example:

```bash
bin/magento config:set mconnect_log_db_cleaner/report_event/enabled 1
bin/magento config:set mconnect_log_db_cleaner/general/enabled 1
```

## The CLI command

```bash
bin/magento mconnect:cleanup                               # dry run, all targets
bin/magento mconnect:cleanup --target=report_event         # dry run, one target
bin/magento mconnect:cleanup --execute                     # delete, enabled targets only
bin/magento mconnect:cleanup --execute --target=log_files  # delete, this target even if disabled
```

| Command | Which targets | Deletes |
|---|---|---|
| no options | All four, enabled or not | No |
| `--target=<code>` | That one | No |
| `--execute` | Only targets with Enabled = Yes | Yes |
| `--execute --target=<code>` | That one, even if its Enabled is No | Yes |

The main switch `general/enabled` only controls the cron job. The time budget applies to the CLI command as well. Target codes: `report_event`, `report_viewed_product_index`, `report_compared_product_index`, `log_files`.

The dry run prints one row per target. The format looks like this (your numbers will differ):

```text
DRY RUN: nothing is deleted. Add --execute to delete.
+-------------------------------+---------+-----------+--------------+--------------+-----------------------------------------+
| Target                        | Enabled | Keep days | Would remove | Current size | Note                                    |
+-------------------------------+---------+-----------+--------------+--------------+-----------------------------------------+
| report_event                  | no      | 90        | <rows>       | <size>       | older than <date> UTC                   |
| report_viewed_product_index   | no      | 90        | <rows>       | <size>       | older than <date> UTC                   |
| report_compared_product_index | no      | 90        | <rows>       | <size>       | older than <date> UTC                   |
| log_files                     | no      | 30        | <files>      | <size>       | <n> file(s) over 100 MB to rotate (...) |
+-------------------------------+---------+-----------+--------------+--------------+-----------------------------------------+
Cron runs only when general/enabled is Yes, and only for targets with Enabled = yes.
```

"Current size" is data plus index size from `information_schema`, which is an estimate for InnoDB. For `log_files` it is the total size of `*.log` and `*.log.gz` in `var/log`. A table that does not exist shows `skipped` with the reason in the note.

With `--execute`, the command prints the rows or files removed per target and whether the target finished or stopped at the time budget. When it stopped, run it again.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9 |
| PHP | 7.4 or later, with the zlib extension (needed only for the log file target) |

<!-- mcm-screenshots:start -->
## Video guide

[![Log Db Cleaner for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Log Db Cleaner for Magento 2: Pick what gets cleaned](docs/cleaner-settings.png)
*Pick what gets cleaned* Each report table and the var/log folder has its own switch and keep-days value. Everything is off after install, and the daily cron job runs only when you turn it on.

![Log Db Cleaner for Magento 2: A dry run shows what would go](docs/dry-run.png)
*A dry run shows what would go* bin/magento mconnect:cleanup without options deletes nothing. It counts rows older than 90 days in each table and log files over the size limit, here 748 rows and debug.log.

![Log Db Cleaner for Magento 2: Cleanup with --execute](docs/execute.png)
*Cleanup with --execute* Adding --execute deletes the old rows in batches of 1,000 within a time budget, gzips debug.log, and writes a summary line per target to var/log/log_db_cleaner.log.

![Log Db Cleaner for Magento 2: Rows and logs after cleanup](docs/after-cleanup.png)
*Rows and logs after cleanup* The report tables keep only the last 90 days of rows, debug.log starts empty next to its gzip archive, and a second dry run finds nothing left to remove.

![Log Db Cleaner for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## Install with Composer

The module is on [Packagist](https://packagist.org/packages/mconnect/module-log-db-cleaner), so Composer finds it without extra settings.

```bash
composer require mconnect/module-log-db-cleaner:^1.0
bin/magento module:enable Mconnect_LogDbCleaner
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/LogDbCleaner`, then run the same `bin/magento` commands as above.

## Check that it works

1. Back up the database.
2. Run the dry run and read the numbers:

   ```bash
   bin/magento mconnect:cleanup
   ```

3. Clean one target by hand and look at the log:

   ```bash
   bin/magento mconnect:cleanup --execute --target=report_compared_product_index
   tail var/log/log_db_cleaner.log
   ```

4. Run the dry run again. "Would remove" for that target is now 0.
5. To use the cron job, turn on the targets you want and the main switch, then check that it is scheduled:

   ```bash
   bin/magento config:set mconnect_log_db_cleaner/general/enabled 1
   bin/magento cache:flush
   mysql -e "SELECT job_code, status, scheduled_at FROM cron_schedule WHERE job_code = 'mconnect_log_db_cleaner'" your_db
   ```

## Uninstall

```bash
bin/magento module:disable Mconnect_LogDbCleaner
composer remove mconnect/module-log-db-cleaner
bin/magento setup:upgrade
bin/magento cache:flush
```

The module adds no database tables. Its settings stay in `core_config_data` under `mconnect_log_db_cleaner/` until you delete them.

## Need help with your store?

M-Connect Media builds and maintains Magento 2 stores and extensions. If your database or server is slowing the store down, our team can find the cause and fix it. See our [Magento speed optimization](https://www.mconnectmedia.com/magento-speed-optimization) and [Magento support plans](https://www.mconnectmedia.com/magento-support-services), or [contact us](https://www.mconnectmedia.com/contact).

If a third-party module keeps filling the database, a [Magento code audit](https://www.mconnectmedia.com/magento-code-audit) will name it and our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can fix it.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- Spam Registration Blocker: [GitHub](https://github.com/mcsventures/magento2-spam-registration-blocker), [product page](https://www.mconnectmedia.com/magento-2-spam-registration-blocker.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)
- Cron Watchdog: [GitHub](https://github.com/mcsventures/magento2-cron-watchdog), [product page](https://www.mconnectmedia.com/magento-2-cron-watchdog.html)
- Security Headers: [GitHub](https://github.com/mcsventures/magento2-security-headers), [product page](https://www.mconnectmedia.com/magento-2-security-headers.html)

- Layered Navigation Noindex: [GitHub](https://github.com/mcsventures/magento2-layered-nav-noindex) | [Product page](https://www.mconnectmedia.com/magento-2-layered-nav-noindex.html)

- CMS Script Watch: [GitHub](https://github.com/mcsventures/magento2-cms-script-watch) | [Product page](https://www.mconnectmedia.com/magento-2-cms-script-watch.html)

- Admin Account Alert: [GitHub](https://github.com/mcsventures/magento2-admin-account-alert) | [Product page](https://www.mconnectmedia.com/magento-2-admin-account-alert.html)

- CSP Report Collector: [GitHub](https://github.com/mcsventures/magento2-csp-report-collector) | [Product page](https://www.mconnectmedia.com/magento-2-csp-report-collector.html)

- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log) | [Product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)

- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel) | [Product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: https://www.mconnectmedia.com/magento-2-extensions.html

## License

MIT. See [LICENSE](LICENSE). This module is free and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-log-db-cleaner/issues).
