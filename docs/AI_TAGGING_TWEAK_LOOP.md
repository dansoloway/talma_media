# AI tagging tweak loop

How to improve AI photo tagging without MCP or ad-hoc chat wiring. Production tagging stays in Laravel jobs (`TagMedia` → Anthropic or OpenAI via Prism). This loop is for iterating on the prompt safely.

## Pieces

| Piece | Where |
| --- | --- |
| System prompt (versioned) | `resources/ai-prompts/media-tagging/{version}.txt` |
| Active version | `MEDIA_AI_PROMPT_VERSION` in `.env` (default `v1`) |
| Model / threshold | `MEDIA_AI_MODEL`, `MEDIA_AI_CONFIDENCE_THRESHOLD` in `.env` |
| Score vs staff tags | `php artisan media:evaluate-prompt` |
| Apply a new prompt | `php artisan media:tag --stale` |
| One-photo preview | `php artisan media:tag --dry-run --id=` |
| Human feedback | Review queue at `/review` (confirm / reject suggestions) |

Ground truth for scoring:

- **Positive gold:** tags with `status = confirmed` or `source = manual`
- **Negative gold:** tags with `status = rejected` (AI must not re-propose these)

Manual tags and rejected tags are never overwritten on re-tag.

## Switching provider

```env
MEDIA_AI_PROVIDER=openai
MEDIA_AI_MODEL=gpt-6.1-terra
OPENAI_API_KEY=
```

- Use `MEDIA_AI_PROVIDER=anthropic` with a Claude model to switch back.
- Compare both on the same reviewed photos before a large run: `php artisan media:evaluate-prompt --limit=20`.
- **Student photos:** in OpenAI's data controls, keep sharing of inputs and outputs **disabled** for the project behind the key. OpenAI's free *daily tokens* require that sharing, so do not use them here. Prepaid or promotional credits do not.
- Photos already tagged on the current prompt version are not re-tagged by `--stale` when only the provider changes.

## Workflow

1. **Confirm a sample**  
   Tag a batch, then confirm/reject in `/review` until you have ~20 photos with solid gold tags.

2. **Edit the prompt**  
   Copy the current file and change the copy:
   ```bash
   cp resources/ai-prompts/media-tagging/v1.txt resources/ai-prompts/media-tagging/v2.txt
   # edit v2.txt
   ```
   Set in `.env`:
   ```env
   MEDIA_AI_PROMPT_VERSION=v2
   ```

3. **Score without writing**  
   ```bash
   php artisan media:evaluate-prompt --limit=20 --verbose-diff
   ```
   Or a fixed set:
   ```bash
   php artisan media:evaluate-prompt --ids=12,15,18 --verbose-diff
   php artisan media:tag --dry-run --id=12
   ```

4. **Read the metrics**  
   - **Precision** — of what the model proposed, how much matched gold  
   - **Recall** — of the gold tags, how much the model recovered  
   - **Rejected re-proposed** — should stay near **0** (staff rejects must stick)  
   - **Missed / extra** — guide the next prompt edit (people, activity, environment, composition, etc.)

Taxonomy source of truth: `docs/tagging schema - Sheet1.csv` (seeded by `TagTaxonomySeeder`).
Staff can add more values in `/admin` or from a photo's details. Re-running the seeder keeps those values; list a tag in `RETIRED_TAGS` to remove it.

## Staff upload + PM intake (intake-first)

AI tagging does **not** run on sync. PMs must confirm folder metadata first so program/location are not lost when Drive names are weak.

1. Staff upload into Drive (ideally folders named `YYYY Program City`).
2. `media:sync-changes` indexes files, queues thumbnails, marks the folder **intake pending**, and (if enabled) emails PMs.
3. PM opens `/intake`, confirms year / program / location, clicks **Confirm intake & start AI tagging**.
4. App applies folder tags and queues `TagMedia` for untagged images.
5. PM later uses `/review` for AI suggestions; optionally rename the Drive folder for the next drop.

Enable alerts when the schedule is on:

- `MEDIA_PM_ALERTS_ENABLED=true`
- `MEDIA_PM_ALERT_EMAILS=pm1@talmaisrael.com,...`

Keep alerts/schedule off until you are ready for continuous sync.

5. **Roll out if better**  
   ```bash
   php artisan media:tag --stale --limit=50
   php artisan queue:work   # if not already running
   ```
   Then review again in `/review`. Bump `--limit` or drop it once the sample looks good.

6. **Keep the version**  
   Leave `MEDIA_AI_PROMPT_VERSION` on the winner. Photos store `prompt_version` so `--stale` only re-tags outdated ones.

## Useful commands

```bash
# Untagged / missing caption
php artisan media:tag --limit=20

# Everything still on an old prompt version
php artisan media:tag --stale --limit=50

# Force re-tag regardless of current version
php artisan media:tag --force --id=42

# Run inline (no queue)
php artisan media:tag --stale --limit=5 --sync

# Preview one photo (no DB write) + gold comparison if present
php artisan media:tag --dry-run --id=42
```

## Rules worth not breaking

- Privacy: roles/groups only — never name individuals (enforced in the prompt file).
- Taxonomy is data: allowed values come from `tag_categories` / `tags`, not hard-coded in the prompt.
- Validate AI JSON against the taxonomy before writing (`AiTagResponseValidator`).
- Prefer Drive thumbnail (~1600 px) over originals for cost and HEIC handling.
- Log each call in `tag_runs` (`model`, `prompt_version`, tokens, status).

## When to stop tweaking

You are done with a prompt version when, on a reviewed sample:

1. Precision and recall are acceptable for your use case  
2. Rejected tags are almost never re-proposed  
3. Staff spend more time browsing than fixing tags  

Then run `--stale` across the archive (watch cost / rate limits; Batch API for large backfills is fine later).
