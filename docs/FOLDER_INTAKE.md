# Folder intake (PM kickoff)

## Why

Folder names carry free metadata (year, program, place). AI should not run until a project manager confirms those fields, so weak Drive names do not throw that signal away.

## Ongoing flow (new uploads)

1. **Staff** upload photos/videos into the watched Google Drive folder.
2. **`media:sync-changes`** (manual or scheduled) indexes files, queues thumbnails, marks the folder **intake pending**, and emails PMs when `MEDIA_PM_ALERTS_ENABLED=true`.
3. **PM** opens `/intake` (from the email or the sidebar):
   - Confirm or set **year**, **program**, and **location** (program + location required).
   - Click **Confirm intake & start AI tagging**.
4. The app applies folder tags to every file in that folder and queues `TagMedia` for untagged images.
5. **PM / staff** use `/review` and the gallery to confirm or fix AI suggestions.
6. Optional: rename the Drive folder to `YYYY Program City` so the next upload drafts better hints.

## Initial archive backfill (move everything first)

Supports: dump the whole archive into Drive → index without AI → intake and check AI **one folder at a time**.

1. Deploy this app (intake-first) and ensure migrations have run on Cloud.
2. Organize Drive into sensible subfolders (`YYYY Program City` when you can). Intake is **per folder**.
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
