# TateWBS CMS — IONOS Ultimate Linux shared hosting

Primary target, not a separate incompatible CMS. Keep merging upstream Vvveb and retain the official builder, API and extension ecosystem. Build release packages off-host; no root, Docker, resident workers or production npm builds.

## Target and constraints
- Upstream installer requires PHP 8.3+. Test 8.3/8.4. CLI and domain PHP can differ.
- IONOS is migrating existing MySQL databases to MariaDB 11.8 LTS; use mysqli and the supplied database host/port, not assumed localhost. Test older MariaDB versions if present.
- IONOS documents 262,144 file/directory entries per shared-hosting contract, across all sites. Check the Webspace tile; local free-space readings are not quota.
- Preserve site config, media, plugins, themes and backups. Use separate databases or verified prefixes and distinct site directories.

## Read-only preflight
From SSH in a staging site's root, using the actual supported PHP binary:
```sh
php8.3 tatewbs/ionos/preflight.php
php8.3 tatewbs/ionos/preflight.php --count-files
```
Optional count is bounded, per site, and does not follow symlinks. Checks CLI extensions, effective limits and paths without reading credentials. It does not prove web PHP compatibility. Without SSH, use IONOS and CMS status tools; do not publish phpinfo or public diagnostics. Check actual database version in phpMyAdmin using SELECT VERSION();. Do not rename the order table.

## PHP settings
Review php.ini.example and merge desired settings with the existing site php.ini. Start with 256 MiB memory, 64 MiB upload, 80 MiB POST and 60 seconds, subject to contract ceilings. Do not use unlimited limits. Larger transfers use SFTP/SSH or approved hosting tools. Set DEBUG false in production env.php, and confirm private logging. IONOS says contracts created on/after July 21, 2026 inherit root php.ini; earlier contracts require separate settings or links. Verify admin and installer settings. Avoid blanket symlink creation across unrelated directories.

## Updates — staging only until release gates pass
1. Back up database and files, pause writes, store a recoverable copy outside webroot. Verify restore.
2. Check contract-wide file/storage quota, PHP, database version and permissions before extraction.
3. Build a pinned, versioned artifact off-host without node_modules, development caches or customer data.
4. For 1.0.8.6 repair the exact installed updater first. Do not overwrite it with 1.0.9.0 source indiscriminately.
5. Test prefixed/unprefixed migrations, partial failure and retry on a restored staging database. DDL may auto-commit; rollback requires both files and DB.
6. Smoke-test login, builder, marketplace, API permissions, forms, custom themes, and checkout where relevant.
7. Promote only a signed tested release. Independent update channel, streamed verified downloads, resumable stages and automatic full rollback remain pending. Native updater still points upstream.
8. If cron is needed, use per-site SSH cron with supported CLI PHP and absolute working directory; avoid overlapping jobs and public privileged endpoints.

## Official IONOS references (checked 2026-12-31)
- https://www.ionos.com/help/hosting/setting-up-mysql-databases/mysql-databases-migration-to-mariadb-118/
- https://www.ionos.com/help/hosting/managing-disk-space/maximum-number-of-files-in-ionos-hosting/
- https://www.ionos.com/help/hosting/using-php-for-web-projects/which-php-settings-can-i-change/
- https://www.ionos.com/help/hosting/using-php-for-web-projects/applying-php-settings-to-all-subdirectories/
- https://www.ionos.com/help/hosting/backing-up-and-restoring-a-mysql-database/backing-up-and-restoring-mysql-and-mariadb-databases-using-ssh/
- https://www.ionos.com/help/hosting/cron-jobs/cron-job-manager/
