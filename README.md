# WP Queue Doctor

A small, privacy-conscious read-only diagnostic for WordPress sites using Action Scheduler. Find storage pressure and which hooks dominate recent actions or logs, before making any destructive database changes.

**If your `actionscheduler_logs` or `actionscheduler_actions` table keeps growing**, start here. Queue Doctor helps you inspect the problem before treating a database size alert as a reason to delete records or run repair SQL.

**[Try the storage comparison example →](examples/storage-growth/README.md)** See the actual CLI output for a synthetic 24-hour log-table increase, or download the two example snapshots and reproduce it locally without WordPress.

## What makes this different?

The existing Action Scheduler admin and WP-CLI tools are excellent for managing jobs. Queue Doctor does not replace them or attempt to fix the database. It combines a metadata-only storage snapshot with bounded samples of recent action and log attribution, and exports a portable JSON report. Compare exports across two times using the included offline Python tool.

## Requirements

WordPress 6.2+, PHP 7.4+, MySQL/MariaDB, and Action Scheduler with the standard custom tables. Site administrator privileges. Legacy custom-post-type storage is not supported. WordPress multisite is supported on a per-site basis; it is not a network-wide scanner. WordPress 6.2 is required for wpdb identifier placeholders.

## Install and use

1. Download the [ready-to-install plugin ZIP (v0.1.0 preview)](https://github.com/abhijeetagawane/wp-queue-doctor/releases/download/v0.1.0/WP-Queue-Doctor-0.1.0-install.zip). No renaming or unpacking required. See the [release notes and checksum](https://github.com/abhijeetagawane/wp-queue-doctor/releases/tag/v0.1.0).
2. In WordPress, go to Plugins → Add New → Upload Plugin and upload that ZIP. Activate on staging first.
3. Open Tools → Queue Doctor.
4. Review the table sizes, recent failed hooks, overdue pending sample, and most frequent recently logged hooks.
5. Download a fresh JSON snapshot, save privately, then capture again after an interval.
6. For the optional offline comparison tool, download or clone the full source repository (the install ZIP contains only the plugin). Compare using Python 3.9+:

```sh
python3 tools/compare.py earlier.json later.json
```

Snapshots must come from the same site. The tool does not include site identity and cannot detect mismatched inputs. Metadata sizes and estimates may lag; they are not exact counts or physical disk usage. Sampled rows are the highest action IDs or log IDs within a capped sample of 1,500. They are **not representative of all jobs**, and sampled hook counts do not prove growth rates, recurrence, causation, or failure rates. The 15-minute overdue flag is an advisory threshold only; schedules, cron settings and workload matter.

## Privacy and scope

Reads only on the Tools page and a nonce-protected, admin-only export. No telemetry, no frontend script, no scheduled collection, no remote requests, no stored reports, no SQL mutation and no automatic repair or cleanup. WordPress itself may perform its normal scheduled or housekeeping work during a request independently of this plugin. The exports exclude credentials, site URLs, action IDs, arguments and log messages. Hook names can still reveal custom plugin details, so inspect before sharing.

If metadata or samples cannot be read, the plugin reports unavailable values and does not pretend they're zero. Table names use the current site's configured prefix. Exported table names omit that prefix.

## Diagnose safely

### A worked example (synthetic data)

Suppose a database is running out of space and the log table grows much faster than the other Action Scheduler tables. A first snapshot shows an estimated 240 MiB for logs; a second snapshot from the same site shows 310 MiB. A recurring `example_sync_catalog` hook dominates the newest log sample.

1. Compare the two snapshots to identify which table grew in the interval.
2. Check the actual action status and log history for that hook using **Tools → Scheduled Actions** (or the Action Scheduler screen provided by your plugin).
3. Determine whether normal workload, repeated errors, or delayed housekeeping explains the pattern. The sample alone cannot establish causation.
4. Review the responsible plugin's official guidance. Make a verified backup before performing any cleanup using supported tools.

[Inspect both fictional JSON snapshots and reproduce the comparison](examples/storage-growth/README.md). These numbers and hook names are invented for demonstration. Queue Doctor does not automatically repair, truncate or optimize tables.


Check which plugin owns a repeated failed or overdue hook; examine its scheduled action logs in the native screen, rather than guessing from the hook name. Investigate timeouts, runner health, plugin defects and backlog before cleaning. Keep current Action Scheduler versions and consult the vendor's documented tooling. Back up and verify your backup before deletion, repair or optimization. Queue Doctor intentionally does not perform these operations.

Sources:
- [Action Scheduler admin guide](https://actionscheduler.org/admin/)
- [Action Scheduler WP-CLI guide](https://actionscheduler.org/wp-cli/)
- [Action Scheduler custom table schema](https://github.com/woocommerce/action-scheduler/blob/trunk/classes/schema/ActionScheduler_StoreSchema.php)
- [Example real-world storage issue](https://wordpress.org/support/topic/action-scheduler-5gb-gla-jobs-update_products-process_item/)

## Test and contribute

```sh
php -l wp-queue-doctor.php
php -l includes/snapshot.php
php tests/test_snapshot.php
python3 -m unittest discover -s tests -p 'test_*.py'
```

Tests exercise pure aggregation, query shapes, missing tables, errors, and restoration of the database error-display setting using a fake wpdb interface. They are not a replacement for integration testing with WordPress and MySQL. Please reproduce bugs on a staging site with sanitized reports, state WordPress/PHP/Action Scheduler versions, and never include secrets or action payloads.

Version 0.1.0 is a first public candidate. Report only verified limitations and reproducible findings. GPL-2.0-or-later. Independent project, not affiliated with WooCommerce or WordPress.

A disposable WordPress + MySQL + Action Scheduler integration check has passed in [GitHub Actions](https://github.com/abhijeetagawane/wp-queue-doctor/actions/runs/51671701373). This is evidence for the tested environment, not a guarantee of compatibility with every production site or plugin.
