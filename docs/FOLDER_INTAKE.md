# Folder intake (PM kickoff)

## Why

Folder names carry free metadata (year, program or category, event, place). AI should not run until a project manager confirms those fields, so weak Drive names do not throw that signal away.

## Drive folder structure

```
v2/
  Full Year/{2026-27}/{event}
  Programs/{program}/{2026-27}/{event}
  Summer/{2026}/{event}
  Marketing/{2026}/{event}
  Alumni/{2026}/{event}
  Staff/{2026}/{event}
  Events/{2026}/{event}
  Conference/{2026}/{event}
```

- Full Year and Programs use school years (`2026-27`). The rest use a single year (`2026`).
- Full Year, Summer, Alumni and each folder under Programs become the **program**.
- Marketing, Staff, Events and Conference become the **category**.
- The place is read from the folder name, in English or Hebrew (`PD Tuesday - Ben Shemen`, `קבלת שבת - בן שמן`).
- The event tag is added when the event folder's name contains a known event. Add new events in the taxonomy.
- Avoid slashes in folder names.
- After moving or renaming folders, run `media:sync-full`: `media:sync-changes` does not update their subfolders.

## Ongoing flow (new uploads)

1. **Staff** upload photos/videos into the watched Google Drive folder.
2. **`media:sync-changes`** (manual or scheduled) indexes files, queues thumbnails, marks the folder **intake pending**, and emails PMs when `MEDIA_PM_ALERTS_ENABLED=true`.
3. **PM** opens `/intake` (from the email or the sidebar):
   - Confirm or set **year**, **program** or **category** (at least one is required), and **location** (optional).
   - Click **Confirm intake & start AI tagging**.
4. The app applies folder tags to every file in that folder and queues `TagMedia` for untagged images.
5. **PM / staff** use `/review` and the gallery to confirm or fix AI suggestions.
6. Put new folders in the structure above so the next upload drafts better hints.

## Initial archive backfill (move everything first)

Supports: dump the whole archive into Drive → index without AI → intake and check AI **one folder at a time**.

1. Deploy this app (intake-first) and ensure migrations have run on Cloud.
2. Organize Drive into the structure above. Intake is **per folder**.
3. Index without AI:
   ```bash
   php artisan media:sync-full
   ```
   Wait for the managed queue to finish thumbnail jobs.
4. If folders were previously marked **approved** (e.g. early sync + intake migration) and do not show on `/intake`:
   ```bash
   php artisan media:intake-reset-pending --dry-run
   php artisan media:intake-reset-pending
   ```
5. Open `/intake` — for each pending folder: confirm meta → start AI → check `/review` + gallery before the next folder.
6. Leave scheduler / PM emails **off** until the backfill feels good; then enable continuous sync for new uploads.

Do **not** use `media:tag` or `media:sync-changes --tagging` for the careful backfill — those bypass intake.

## Enable continuous sync + email

1. Set in Laravel Cloud:
   - `MEDIA_PM_ALERTS_ENABLED=true`
   - `MEDIA_PM_ALERT_EMAILS=pm1@talmaisrael.com,pm2@talmaisrael.com`
2. Uncomment the schedule in `routes/console.php`.
3. Ensure Cloud **Scheduler** and the **managed queue** are on.

Until then, run sync manually:

```bash
php artisan media:sync-changes
```

Emergency only (skips intake gate):

```bash
php artisan media:sync-changes --tagging
```
