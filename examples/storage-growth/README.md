# Which Action Scheduler table grew overnight?

**No install required to inspect this example.** These two fictional snapshots represent the same hypothetical WordPress site, captured 24 hours apart. They use the current `wp-queue-doctor/1` export schema; no customer data or real credentials are used.

- [Earlier snapshot (JSON)](earlier.json)
- [Later snapshot (JSON)](later.json)

### Reproduce locally

Clone or download this repository, then from its root (Python 3.9+):

```sh
python3 tools/compare.py examples/storage-growth/earlier.json examples/storage-growth/later.json
```

The actual comparator prints:

```text
Elapsed: 1 day, 0:00:00 (compare snapshots from the SAME site)
Table	Earlier bytes	Later bytes	Change
actionscheduler_actions	100663296	100663296	+0.00 MiB
actionscheduler_claims	32768	unknown	unknown
actionscheduler_groups	32768	32768	+0.00 MiB
actionscheduler_logs	251658240	325058560	+70.00 MiB
Database metadata estimates may lag and do not measure physical disk reclamation.
```

### Read the result

- Log table estimated data + index storage grew from **240 MiB to 310 MiB** (+70 MiB).
- The actions and groups estimates were unchanged.
- The claims table was not visible in the later capture. Its growth is **unknown**, not zero.

The log sample includes the invented hook `example_sync_catalog`; it is a lead for inspecting that hook in the native Scheduled Actions screen, not evidence that it caused the increase.

This comparison only makes sense between snapshots of the **same site**. The export does not store a site identifier or automatically enforce that requirement. Table metadata can lag and does not measure physical disk usage, reclaimable storage, or the cause of growth. Keep real exports private: hook names can reveal plugin details. The tool makes no changes to your database.

[Install the preview ZIP on staging](https://github.com/abhijeetagawane/wp-queue-doctor/releases/download/v0.1.0/WP-Queue-Doctor-0.1.0-install.zip) to capture your own snapshots.
