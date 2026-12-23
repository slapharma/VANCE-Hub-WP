# CLAUDE.md — Vance HealthHub WP

**Live site:** https://vancehealthhub.co.uk
  (the legacy `https://gastrohealthhub.com` Hostinger account is dormant — TLS errors;
   `https://www.vancehealthhub.com` is a frameset wrapper pointing at the `.co.uk`
   and is NOT a hosting target.)
**Repo:** https://github.com/slapharma/VANCE-Hub-WP (this one)
**Theme path (in repo):** `wp-content/themes/vance-health-hub/`
**Theme path (on server):** `~/domains/vancehealthhub.co.uk/public_html/wp-content/themes/vance-health-hub/`
  (renamed from `~/domains/gastrohealthhub.com/...` during the domain swap — all earlier
   handover commands referencing the old path must be rewritten.)
**Host:** Hostinger, SSH `u767439438@82.29.185.3` port 65002, key `~/.ssh/hostinger_sla`
**Other domains on the same Hostinger account:** `vancemedical.co.uk`, `ibdhealthhub.com` (do not touch).

This repo consolidates and replaces the earlier `.gemini/SLAHealthHub` working tree and the archived `slapharma/SLAHealthHub` GitHub repo. The authoritative context for every decision below is [REBRAND-HANDOVER.md](docs/reference/REBRAND-HANDOVER.md) — **read that first** before any non-trivial work.

---

## Load-bearing constraints — break any of these and the site silently breaks

### 1. Theme folder is `vance-health-hub` (renamed 2026-08-18 from `sla-health-hub`)
The rename is done — repo, server folder, `wp_options.template`/`stylesheet`, the
`theme_mods_*` option key, and all in-DB `themes/sla-health-hub` URLs were migrated in one
window. See [TODO-RENAME.md](docs/reference/TODO-RENAME.md) for the sequence that was executed and the
rollback path.

The coupling that made it risky still exists, so treat any *further* slug change the same
way: the folder name must stay in lockstep with the `Text Domain:` header in `style.css`,
the ~600 `esc_html__(..., 'vance-health-hub')` call sites, `wp_options.template`,
`wp_options.stylesheet`, and the `theme_mods_vance-health-hub` option key. Changing the
folder alone breaks theme activation and silently empties every customizer setting.

### 2. DO NOT rename `_sla_*` user/post meta keys
92 call sites across `inc/dashboard-functions.php` + `functions.php`. Every user's profile image, bookmarks, notes, saved searches, quiz results, calculator history lives under these keys. Renaming orphans all user data. Form fields submit as `vance_*` and the handler translates back to `_sla_*` on write — keep that translation.

### 3. DO NOT touch `vance_get_theme_mod()` in `functions.php`
The legacy prefix is assembled via `implode('', array('s','l','a','_'))` **on purpose** to survive bulk text-replace passes. A naïve rename rewrites the literal and the customizer fallback silently returns defaults — every admin-saved logo, URL, social link disappears from the frontend with zero error.

### 4. NEVER run a bare `SLA` → `Vance` search-replace
It clobbers `SLA Pharma` (the parent entity kept unchanged per legal decision) and `translateX` substrings inside CSS. Use full-phrase substitutions:
- `SLA Health Ltd` → `Vance Medical Foods Ltd`
- `SLA Health` → `Vance Medical`
- `SLA Health Hub` → `Vance Medical Hub`
- `SLAHealthHub` → `VanceMedicalHub`

Only `\bSLA\b` (word-boundary) is safe as a bare pattern.

**2026-12-01: the company is now "Vance Medical Ltd"** (was "Vance Medical Foods Ltd";
"Vance Medical Foods" became "Vance Medical"). The email address `team@vancemedicalfoods.co.uk`
and the `vancemedicalfoods.co.uk` domain are NOT part of the rename and stay as they are. The
same change moved tool, page and menu wording from IBD to Gastro: IBD is one condition among
IBS, UC and diverticular disease, not the site's focus. Condition text, the condition registry
and the stored keys (`ibd-recipes`, `ibd_diagnosis`, `_vance_discount_ibd_note`, `ibd_type`)
keep "ibd". The discounts page is `/gastro-discounts/` and each scheme is under
`/gastro-discount/`; the old `/ibd-discounts/` and `/ibd-discount/<name>/` addresses 301 there
(`inc/retired-redirects.php`, `inc/discount-cpt.php`). The template file name
`page-ibd-discounts.php` is kept because the page's `_wp_page_template` meta binds to it.

### 5. Corner radius is a token scale — never hard-code a radius, never re-square a card
The site was originally authored square. It now runs on a three-step scale defined once in
`assets/css/main.css` `:root`, taken from the homepage spotlight hero:

| Token | Value | Used for |
|---|---|---|
| `--radius-control` | 6px | buttons, icon tiles, chips, badges, avatars |
| `--radius-field` | 10px | inputs, selects, search bars, dropdown menus |
| `--radius-surface` | 14px | cards, panels, modals, banners, media boxes |
| `--radius-pill` | 999px | deliberately-round pills and toggles |
| `--radius-article` | 0 | **article cards only** |

`--radius-md` and `--radius-lg` are kept as aliases of control/surface so the ~43 older call
sites inherit the scale. Two rules:

1. **Article cards are the one square exception, enforced in exactly one block** — the
   "Article cards stay square" rule at the end of `main.css`. It sits last on purpose: several
   of those selectors are also styled earlier with `var(--radius-lg)`, and at equal specificity
   the later rule wins. Add or remove post tiles *there*, never by scattering `border-radius: 0`
   into the component. That block is also why a `.va-fl-featured` or `.bento-cell-*` renders
   square while its neighbours round.
2. **`border-radius: 0` inside a `@media (max-width: …)` is usually correct** — six rules square
   a modal/sheet/iframe when it goes full-bleed on mobile. Don't "fix" those.

PHP files use `var(--radius-*, Npx)` with a literal fallback because several render where
`main.css` is absent: the wp-login screen, admin message threads, and tool embeds.

### 6. Cross-file contracts — rename both sides in the same commit
| Contract | Server | Client |
|---|---|---|
| AJAX action names | `wp_ajax_vance_*` | `action: 'vance_*'` in fetch/ajax calls |
| Nonces | `check_ajax_referer('vance_dashboard_nonce', 'nonce')` | `wp_create_nonce('vance_dashboard_nonce')` |
| REST routes | `register_rest_route('vance-health/v1', ...)` | `fetch('/wp-json/vance-health/v1/ai-chat', ...)` |
| postMessage types | `if (e.data.type === 'VANCE_SAVE_MALNUTRITION_RESULT')` | `parent.postMessage({ type: 'VANCE_SAVE_MALNUTRITION_RESULT', ... })` |

### 7. Minified JS tool bundles are text-rewritten in place
`assets/tools/ai-widget/index-*.js`, `assets/tools/blood-test/index-*.js`, `assets/tools/malnutrition-calculator/index-*.js` are Vite build artifacts from the (separate) `temp_calc/` and `temp_malnutrition_calc/` React sources. The rebrand strings/colors/message types were patched directly into the bundles. If anyone rebuilds from source, the brand will revert — re-run the `LOCAL/vance_*.py` transformers on the source before build, or port the substitution lists into the build step.

---

## Settled — do NOT re-investigate these

Three items sat under a "CRITICAL outstanding work" heading for months after they
had been fixed. Checked on 2026-09-01 and all three are done:

- **Exposed OpenRouter API key** — gone. No hard-coded key anywhere in
  `wp-content/`; `inc/askai-functions.php:1010` reads
  `vance_get_theme_mod( 'vance_askai_api_key', '' )`, which is exactly what the
  old note prescribed. The one grep hit left is a `placeholder=` attribute on an
  admin form.
- **`siteurl` / `home` on `http://`** — both are `https://vancehealthhub.co.uk`.
- **Legacy domains in the database** — no published content contains
  `slahealth.co.uk`, `gastrohealthhub.com` or `vancemedical.co.uk`. A search for
  `sla-health-hub` returns 281 rows, but every one is a `customize_changeset`
  post — Customizer autosave records holding the old theme_mod namespace. They
  are inert. Two option rows (`cmplz_options`, `acf_site_health`) still mention
  the old domains; low impact, worth a look when someone is next in Complianz.

### Security: exposed SSH deploy key — rotation UNCONFIRMED
On 2026-06-24 a misdirected manual deploy (run from the repo root) left the whole
repo root sitting in the live, web-served theme dir, exposing a **private SSH key**
(`.deploy_key`) plus the handover docs and compliance `.docx` files publicly over
HTTPS. The stray files were removed and the deploy command was replaced with
`git archive` (see Deploy workflow), which cannot ship untracked files at all.

**Whether the key was ever rotated is not recorded anywhere, and cannot be told
from the repo.** Confirm before assuming it was:
1. Generate a new keypair locally.
2. On the Hostinger server, replace the old public key in `~/.ssh/authorized_keys`; remove the leaked one.
3. Update the `HOSTINGER_SSH_KEY` GitHub Actions secret with the new private key.
4. Update local `~/.ssh/hostinger_sla`.
5. Confirm both the manual deploy and the GitHub Actions deploy still authenticate.

`.deploy_key` is gitignored, so it was never in the GitHub repo — the website was the only leak vector.

### ~~WP admin: bind the Turn Evidence page template~~ — DONE
Verified live 2026-08-28. The page is bound and published, but at slug
**`get-started-today`** (page id 398), not `turn-evidence-into-action` — that slug
404s. Anything referring to the old URL is stale.

### ~~Customizer controls missing for new evidence page~~ — DONE
`customizer-pages.php` registers ~110 `vance_evidence_*` settings, the full hero set
included. Verified 2026-08-28.

### ~~Editorial: 66 wrong citations in the patient guides~~ — RESOLVED 2026-09-01
Found by resolving all 635 DOIs on the site: 23 did not exist and 43 resolved to a
different paper than the citation named — right journal, right year, wrong article,
with the stated year matching the real paper in 40 of the 43. Not a typo pattern; a
mistyped DOI 404s rather than landing on a plausible neighbour. Clean before 24 July
2026 (1 bad in 88 refs), 12.4% after (65 in 525), with references per article rising
4.2 → 6.6 at the same point.

**26 were repaired** — re-queried against CrossRef on their own reference text and
accepted only where title, first author and year all agreed, with every replacement
confirmed to resolve before it was written. **40 could not be traced to a real paper
and were removed whole**, each article keeping four to eight references.
`wp vance citations` now reports 595 of 595 correct.

**What is still open:** removing a reference does not repair the sentence it was
supporting. Around 25 articles now carry claims with nothing behind them. That is an
editorial job, and it is the largest piece of unfinished work on the site.

**If you ever bulk-substitute DOIs again:** replace the specific occurrence, not
every match. Doing a `str_replace` over `post_content` broke a correct citation in
*10 of the Best Foods for a Happy, Healthy Gut*, which cited two papers from the
same journal where the identifier being corrected was legitimately attached to the
second one. The checker caught it on the next run.

---

## Outstanding work — as at 2026-09-01

Ordered by what costs most to leave alone.

1. **No named medical reviewer.** `inc/medical-review.php` ships the whole
   mechanism — an editor box, a visible line, `reviewedBy` and `lastReviewed` on
   the schema — and sets it on nothing, on purpose. Meanwhile `/about-us/` badges
   the site **"Clinician Approved"** and claims a "peer-reviewed clinical evidence
   base". That claim is not currently evidenced, which is a CAP/ASA exposure and
   not only an SEO one. One real clinician with a real qualification turns it on,
   one article at a time.
2. **Claims left unsourced.** See the citation item above: ~25 articles carry
   assertions whose reference was removed.
3. **Search Console and GA4 are connected and returning data.** Do not re-diagnose
   this. A `missing_required_scopes` error from `get_data()` almost certainly means
   the caller built the module before `wp_set_current_user()` — Site Kit binds the
   OAuth client to the current user at construction, so a module built as user 0 has
   no token no matter what is stored. Set the user first, then construct:

   ```php
   wp_set_current_user( 1 );                       // module ownerID
   $ctx     = new \Google\Site_Kit\Context( WP_PLUGIN_DIR . '/google-site-kit/google-site-kit.php' );
   $modules = new \Google\Site_Kit\Core\Modules\Modules( $ctx );
   $modules->get_module( 'search-console' )->get_data( 'searchanalytics', $args );
   ```

   Baseline on 2026-09-01, trailing 90 days: **6 clicks, 668 impressions**, 150
   queries and 70 pages with any impressions at all. Almost everything sits between
   position 40 and 90. Three queries are inside the top 20, all of them variants of
   the one clinical abstract that ranks — "the global burden of inflammatory bowel
   disease" at position 7. That page is the site's only click.
4. **Eleven scaffolded pages are still empty.** Noindexed and out of the sitemap
   (see `inc/seo-archive-robots.php`), so they do no harm, but they are still
   published and blank. Two are the same page twice: `/contribute/` against
   `/contribute-to-the-hub/`, `/podcast-guest/` against
   `/become-a-podcast-guest-on-the-hub/`. Write one of each and retire the other
   through `vance_retired_redirects()`.
5. **87 titles still run past 60 characters**, down from 150. The 16 worst — the
   clinical abstracts, up to 182 characters — have hand-written SEO titles, and
   dropping the site-name suffix fixed 45 more. The rest need writing individually.
6. **Google Tag Manager is 170 KB**, now the single largest asset on the site.
7. **No PageSpeed API key**, so there is no Core Web Vitals baseline. The keyless
   quota is shared and exhausted.
8. **No keyword or backlink source.** Nothing competitive can be done without one.
9. **15 recipe taxonomy archives are noindexed but still in the sitemap.** AIOSEO
   free ships no Term model and its sitemap query joins the post table only, so
   there is no supported way to exclude a term. Google fetches each once and drops
   it. Do not try to fix this with `aioseo_sitemap_exclude_terms` — see below.

---

## AIOSEO on this install — three traps

The plugin works, but its own options object misbehaves here, and two of its
filters do not have the shape you would expect. All three cost a live incident
before being written down.

1. **Its options object cannot be trusted for reads or writes.** Nested paths
   return `null` for values that demonstrably exist — that is why
   `inc/seo-archive-robots.php` exists at all, and why the title suffix is stripped
   in `inc/seo-title.php` rather than by setting the title format. The per-content-
   type formats are not even in the stored option; the plugin builds that structure
   at runtime. **Prefer a filter to a setting, every time.**
2. **`aioseo_schema_output` passes the whole `@graph`, not one node.** Treating the
   argument as a single node is a silent no-op: a list has no `@type` key, the guard
   returns early, and the property never reaches the page while every unit test that
   hands the function one node passes. `inc/medical-schema.php` has it right and is
   the file to copy.
3. **Never register `aioseo_sitemap_exclude_posts` / `_exclude_terms`.**
   `excludedObjectIds()` checks `has_filter()` before its early return, so merely
   registering a callback pushes it into
   `aioseo()->options->sitemap->{$type}->advancedSettings->{$option}` — which is
   null here. `array_merge()` throws, sitemap generation dies partway, and
   `vance_recipe-sitemap.xml` disappears. To keep a post out of the sitemap, write
   the stored `robots_noindex` / `robots_default` columns through the plugin's own
   `Post` model; the sitemap query reads those directly.

---

## Icons: Dashicons is not loaded for visitors

`inc/frontend-assets.php` dequeues Dashicons for logged-out users — 34.7 KB of
admin icon font that no public page used. Logged-in users keep it for the admin bar.

**If a glyph turns into a tofu box, this is why.** Max Mega Menu draws its dropdown
arrow and mobile close button as private-use-area characters from that font, and
nothing in the markup says so — there is no `dashicons` class anywhere, only a
`font-family` on a pseudo-element. A crawl for `class="dashicons"` finds nothing and
proves nothing. Both are now drawn from borders and a Latin-1 character instead (see
"Mega menu arrows" in `main.css`).

MegaMenu's icon picker also uses Dashicons, so assigning an icon to a menu item in
its settings will produce a tofu box. To check for others, read the computed
`font-family` of every `::before` and `::after` on a rendered page — markup
inspection cannot see this class of dependency.

---

## Citation checking

`inc/citation-check.php` resolves every DOI in a post against CrossRef about
30 seconds after publish and writes the verdict to a **Citations** column on the
Posts list and a table in the editor sidebar. It flags, it never blocks — a
network call between the publishing pipeline and a successful save would turn a
CrossRef outage into a content outage.

```bash
ssh -i ~/.ssh/hostinger_sla -p 65002 u767439438@82.29.185.3 "cd ~/domains/vancehealthhub.co.uk/public_html && wp vance citations --quiet-ok"
```

`--post=<id>` for one article, `--refresh` to ignore the 30-day cache. **Exits
non-zero when anything is wrong**, so it can gate a deploy.

### How a verdict is made

Each DOI gets one status. `ok` means the paper matches the citation. `mismatch` means the DOI opens a different paper. `missing` means CrossRef returned 404. `unchecked` means CrossRef could not be reached or did not give a usable answer. Only `mismatch` and `missing` count as bad.

The checks run in this order. The code is in `vance_citation_reference()` and `vance_citation_verdict()`, with its helpers beside them.

1. **Find the reference.** The reference is the text from the last block break (a list item, paragraph, div, table cell, heading or blank line), or from the previous DOI, up to this DOI. It must hold the numbers of a printed citation, such as `2021;15(6)` or `15(6):879`. If it does not, there is no reference: it is a bare "DOI:" label, or a sentence that links to its source. The checker then uses the 320 characters before the DOI as context, and it skips step 3.
2. **Measure the title.** The checker takes the words of the CrossRef title that are longer than four letters and are not stopwords. It counts how many of them appear in the reference. The post title counts too, and the higher share wins. That share is the overlap, from 0 to 1. An overlap below 0.20 is a `mismatch`.
3. **Check the details.** This step runs only when there is a reference.
   - **The author is named.** The first author's family name appears in the reference, ignoring accents. Any distinctive part of the name counts, so "Cappellini" matches "Cappellini MD".
     - With an overlap below 0.90, the first page must not differ. The year is not checked.
     - With an overlap of 0.90 or more, the DOI is a `mismatch` only when the first page and the year both differ.
   - **The author is not named.** The overlap must be two thirds or more, and neither the first page nor the year may differ. A common title needs the author to confirm it.
   - **CrossRef gives no author,** for example a group. Neither the first page nor the year may differ. The overlap needs only 0.20, because an unknown author is not a wrong author.
   - **The first page differs** when the reference holds a volume and page pair, such as `68(4):1234`, and the CrossRef first page is not in it as a whole number. Only plain page numbers of two to five digits are checked. Article numbers of online-only papers are not checked.
   - **The year differs** when the reference gives years and none of them is within one year of the CrossRef year. Online and print dates often differ by a year.

**Evidence.** On 2026-12-15 the checker ran on the 1,350 DOIs on the site. Each answer was checked by hand. The old title-only rule flagged 11 of the 28 wrong DOIs, and 6 of those were 404s. The current rule flags all 28, with no new false alarm. With the most similar other paper put into each of 1,227 references, the old rule flagged 4 and the current rule flagged 1,198.

### Known limits

- A `missing` verdict means CrossRef returned 404. It does not prove that the DOI is not registered anywhere. Some DOIs belong to other agencies, which CrossRef does not hold. For example, `10.23750/abm.v89i9-S.7924` is registered at doi.org.
- A DOI written as a hand-made link is counted twice. Each copy gets its own row.
- A correct DOI with one wrong detail in its reference is not always reported. When the author and the full title agree, one wrong detail passes.

Three things to know before changing it:

1. **The paper's title may legitimately be in the post title rather than the
   reference line.** The clinical abstract posts summarise one paper and put its
   title in the heading. Dropping that allowance turns 43 real mismatches into 48
   reported ones — it was the false positive in the first pass of the audit.
2. **Cache asymmetry is deliberate.** A hit caches 30 days because registered
   metadata never changes; a 404 caches only 3, because a DOI can be registered
   after an article quotes it; a transport failure is not cached at all, or one
   CrossRef wobble reads as a bad citation for a month.
3. **`inc/citation-links.php` is a separate concern** — it makes the DOIs
   clickable at display time. The checker reuses its punctuation helper, so it is
   required first in `functions.php`. Neither rewrites `post_content`.

---

## Recipe labels

On 2026-09-18 the 90 recipes' tags were rebuilt from Daisy Gershon's spreadsheet
(`Recipe-Tag-Descriptor-Chart-Daisy Edit.xlsx`, Google Drive id
`1oi3jzOYtc2CcWFYEjOcV7f2gsHsey5dq`), which is the source of truth for which
recipe carries which label — not the theme, not the database.

One taxonomy, `vance_recipe_tag`, 14 terms, in two layers. The split lives only
in `vance_recipe_label_model()` in `inc/recipe-frontend.php`; a term whose slug
isn't in that registry is never shown, whatever it's assigned to in the database.

- **8 core** — the only labels offered as hub filters: Gluten Free, Dairy Free,
  Vegetarian, Vegan-Friendly, Low Fibre, High Fibre, High Protein, Low FODMAP.
- **6 descriptors** — chips on a recipe card, not filters: No onion, No garlic,
  Easy to digest, Nutrient dense, Refined sugar free, Omega-3 Rich.

Three terms are assigned but never rendered on purpose: the condition terms
`ibd` (79), `ibs` (11), `ulcerative-colitis` (9). Whether readers should be able
to filter by condition is Daisy's open decision, not a bug. Six retired terms
(`garlic-free`, `onion-free`, `oat-free`, `mediterranean-style`,
`anti-inflammatory-breakfast-smoothies`, `5-ingredient-meals-for-busy-days`) are
left in the taxonomy unassigned (count 0) rather than deleted.

Live counts after the 2026-09-18 apply: Gluten Free 70, Dairy Free 57,
Vegetarian 53, Vegan-Friendly 26, Low Fibre 8, High Fibre 59, High Protein 52,
Low FODMAP 14, No onion 67, No garlic 62, Easy to digest 17, Nutrient dense 63,
Refined sugar free 89, Omega-3 Rich 23.

Rules from Daisy's handover, worth knowing before touching an assignment:
labels describe the recipe as written, not an aspiration; don't add Low FODMAP
to any recipe that doesn't already carry it (14 recipes are on it, pending
dietitian sign-off against Monash); Low Fibre / High Fibre / High Protein are
formulas run against the nutrition meta, so editing a recipe's nutrition means
re-checking it against the sheet, not just trusting the existing term; five
recipes (3015, 4315, 4321, 4325, 4298) have a queried fibre figure and carry no
fibre label until it's recalculated.

**Re-applying after the spreadsheet changes:** regenerate `tools/recipe-labels.json`
from the sheet, copy it and `tools/apply-recipe-labels.php` to the server, then:

```bash
wp eval-file apply-recipe-labels.php <labels.json> <backup-dryrun.json>        # dry run
wp eval-file apply-recipe-labels.php <labels.json> <backup.json> apply     # write; new backup path, it refuses to overwrite one
```

Arguments are positional on purpose — `wp eval-file` swallows `--flags`, so a
`--dry-run` flag would never reach the script. It checks all 90 ids and titles
and the expected per-label counts against the database before writing anything,
backs up the previous assignments first, and after writing, verifies from the
database rather than from what it just sent. It exits non-zero on any mismatch.
The expected counts are hard-coded in the script itself and in
`tests/recipe-labels.test.php` — both must be updated together with the JSON
whenever the sheet changes, or the next apply will refuse to run. The pre-change
backup of the old assignments is `tools/recipe-tags-backup-2026-09-18.json`.

---

## Deploy workflow

**Use `git archive`, not `tar` on the working tree.** Run it from anywhere in the
repo; there is no working directory to get wrong.

```bash
git archive --format=tar HEAD:wp-content/themes/vance-health-hub | gzip -n | \
ssh -i ~/.ssh/hostinger_sla -p 65002 u767439438@82.29.185.3 \
  "set -e; \
   THEME=~/domains/vancehealthhub.co.uk/public_html/wp-content/themes/vance-health-hub; \
   cd \"\$THEME\"; \
   tar --warning=no-file-changed -czf \"\$THEME/../vance-health-hub-pre-deploy-\$(date +%Y-%m-%d-%H%M).tar.gz\" . || true; \
   tar xzf -; \
   echo 'DEPLOY_OK'"
```

Three reasons this replaced the old `tar`-the-working-tree command, all of them
things that actually went wrong:

1. **The repo lives inside a Google Drive folder.** Drive touches files while tar
   is reading them, so `tar` prints `file changed as we read it` and exits 1. On
   2026-08-31 that killed one deploy at the pipe and, on the retry, made the
   server-side backup return non-zero so `set -e` aborted before the extract. The
   `|| true` and `--warning=no-file-changed` above are for the backup step only —
   a warning while snapshotting must not stop the deploy.
2. **`git archive` reads the object store, not the disk**, so nothing can perturb
   it mid-stream, and it ships the **committed** tree — exactly what CI ships. The
   old command shipped the working tree, so the two paths could disagree.
3. **It cannot leak untracked files.** The 2026-06-24 incident — a deploy run
   from the repo root that published `.deploy_key`, the handover docs and the
   compliance `.docx` files over HTTPS — is impossible here, because untracked
   files are not in the archive at all. The directory guard and the long
   `--exclude` list existed to prevent that and are no longer needed.

⚠ It ships **HEAD**, so commit first. `git status --porcelain wp-content/themes/vance-health-hub`
should be empty before you run it, or you will deploy something other than what
you are looking at.

⚠ **`DEPLOY_OK` not printing does not mean the deploy failed**, and printing does
not prove the right bytes arrived. Verify by content:

```bash
cd wp-content/themes/vance-health-hub && md5sum inc/page-hero-spotlight.php assets/css/main.css
```

then the same on the server. Files this repo wrote with LF will differ from the
CRLF `git archive` produces — compare with `tr -d '\r'` before calling it a
mismatch.

After deploy: purge Hostinger cache (hPanel → Cache Manager → Purge All), LiteSpeed plugin cache if installed, and bump the `wp_enqueue_style` version string in `functions.php` if CSS changed.

Full deploy/rollback commands and the three-layer cache order are in [REBRAND-HANDOVER.md §5](docs/reference/REBRAND-HANDOVER.md).

### Plugin deploy (vhh-annotations)

The annotations companion plugin lives at `wp-content/plugins/vhh-annotations/` and deploys separately. Run this **only** from that directory (same guard pattern as the theme):

```bash
# Abort unless the current dir really is the plugin dir.
if [ ! -f vhh-annotations.php ] || ! grep -q 'Plugin Name' vhh-annotations.php; then
  echo 'ABORT: run this from wp-content/plugins/vhh-annotations/'; exit 1
fi
TSTAMP=$(date +%Y-%m-%d-%H%M) && \
tar czf - --exclude='./.git' --exclude='./.claude' . | \
ssh -i ~/.ssh/hostinger_sla -p 65002 u767439438@82.29.185.3 \
  "set -e; \
   PLUGIN=~/domains/vancehealthhub.co.uk/public_html/wp-content/plugins/vhh-annotations; \
   mkdir -p \"\$PLUGIN\" && cd \"\$PLUGIN\" && \
   if [ -f vhh-annotations.php ]; then tar czf \"\$PLUGIN/../vhh-annotations-pre-deploy-${TSTAMP}.tar.gz\" .; fi && \
   tar xzf - && \
   echo 'PLUGIN_DEPLOY_OK'"
```

First deploy only — activate over SSH: `cd ~/domains/vancehealthhub.co.uk/public_html && wp plugin activate vhh-annotations`. The feature ships with its master toggle **off** (Appearance → Customize → Article Annotations); activation alone changes nothing user-visible. CI (`.github/workflows/deploy.yml`) also ships the plugin automatically on pushes touching it.

---

## Smoke tests after any deploy
- Front page loads with teal primary (`#008080`)
- Header logo ~25% larger than stock (225px desktop)
- `/ask-ai/` heading reads **"VANCE Ai"** (not "Ask AI" — that wording is stale) and
  chat sends/receives (REST route `wp-json/vance-health/v1` + customizer API key)
- `/get-started-today/` renders the evidence pillars (NOT `/turn-evidence-into-action/`,
  which 404s)
- The recipe hub is at **`/gastro-meal-planner/`** (NOT `/ibd-recipies/`, which 404s,
  and not `/gastro-recipies/`, which 301s). It lists every published `vance_recipe`,
  and its hero's white band counts the collection live — one cell for the total and
  one per meal slot, from `vance_page_hero_spotlight_recipe_stats()`. A wrong count
  means the query changed, not that a value went stale.
- Every **category archive** shows the light spotlight hero (`inc/category-hero.php`):
  eyebrow pill, teal headline, and a white band of live facts — Articles / Topics /
  Last added. The numbers are computed per request, so a wrong one means the query
  changed, not that a value went stale. Check a top-level section
  (`/category/content-gastro-living/`) AND a sub-category
  (`/category/food-nutrition/`): the sub-category must show a breadcrumb, inherit the
  parent's photograph, and NOT repeat the parent's name in the pill. Below 768px the
  band stays on **one row** — long values switch to a short form (`Aug 2025`, not
  `August 2025`) via `vance_hero_band_value()`; the full text is still in the markup
  for a screen reader, just visually hidden. Every spotlight hero, this one included,
  now has two Customizer checkboxes — "Show the white band on mobile" and "Show the
  floating card on mobile" — both defaulting ON, so a fresh install should show no
  difference from before.
- `/gastro-health-explained/` and all seven condition pages show the light spotlight hero
  (`inc/gi-hero.php`): purple eyebrow, teal CTA, and the lobby's seven condition chips on
  **two** rows **on desktop**. Three rows means the copy column narrowed — check, don't
  "fix" the split. Below 768px the chips switch to **one horizontally-scrolling row**
  instead — two (or three) rows there means the phone CSS in `main.css` didn't load.
- Dashboard → Profile edit saves (AJAX nonce + `_sla_*` meta round-trip)
- Malnutrition calculator completes (postMessage contract)
- WP Customizer opens and saves cleanly
- **Menu arrows render as chevrons**, not tofu boxes — Dashicons is dequeued for
  visitors and the arrows are drawn in CSS. Three visible indicators on desktop.
- **Article DOIs are links.** `wp vance citations` should report 595 ok and exit 0.
- **Recipe hub's Recipe Tags dropdown lists exactly the 8 core labels** (no
  descriptors, no condition terms). Cards show descriptor chips underneath.
  `?tags=low-fodmap` shows 14 of the 90 recipes.
- **Articles show their condition chips** under the copy (`va-article-conditions`)
  and carry `about` → `MedicalCondition` in the schema. 143 of 149 do; six general
  pieces deliberately show nothing.
- **Every image has a real alt.** The homepage should report 27 images, 27
  described, none empty. If card thumbnails come back empty, a template is
  discarding `_wp_attachment_image_alt` again — see `inc/thumbnail-alt.php`.
- **`og:image` is present on every page**, falling back to
  `assets/img/og-default.jpg` where AIOSEO has none.
- **The Customizer shows 25 theme panels.** The VanceHubClub panel comes first and
  has twelve numbered sections, from "1. On or off" to "12. Flare plan (health data)".
  The other 24 are grouped Site / Home / Content / Section / Pages / Members /
  Website Functions. No panel called "Hero
  Overlays" or "Advanced" — those are the old names; see "Customizer
  structure" above.
- **VanceHubClub home page (`?vhh_layout=hub`).** Open the home page as an administrator with
  `?vhh_layout=hub`. With no home page setting saved, the hero and the three facts show first.
  Then each block with data shows, in the default order: Tools, Inside the Hub, Conditions,
  Community and recipes, Promo block, From the library, Latest by section, More to read, Join block.
  A block with no data prints nothing. Inside the Hub stays hidden until a member tile has a title.
  Community and recipes stays hidden until a community quote exists.
- **The VanceHubClub look is unchanged with nothing saved.** Open the home page with
  `?vhh_layout=hub` as an administrator, and again in a private window as a visitor. The visitor
  header shows "Sign in" and "Join free". The member bar shows the built-in line, for example
  "125 members", once the member total reaches the threshold in section 6. The hero shows the
  standard photo.
- **The Customizer shows twelve VanceHubClub sections.** Open Customize and the VanceHubClub panel.
  Sections 1 to 12 appear in order, from "1. On or off" to "12. Flare plan (health data)". Section 9
  is "Member dashboard: text".
- **The member bar switch works.** In Customize, section 6 "Header and member bar", change "Show the
  member bar". The preview shows the bar on and off. Do not publish a change unless you mean to.
- **Site layout shows three choices.** In Customize, section 1 "On or off", the Site layout radio shows
  "Classic (VanceHealthHub)", "VanceHubClub for members only" and "VanceHubClub".
- **Reset buttons are where they should be.** Sections 2 to 10 each end with "Reset this section". Sections
  1, 11 and 12 do not have one. Check that the button does not publish anything until you select Publish.
- **The community page still shows its poll with nothing saved.** As a member, open `/community/` with the
  Community switch on and an active poll. The poll shows in the side column. With no active poll, no poll
  block shows.
- **The member popup opens once.** With `vance_member_popup` on, sign in as a member who has a next step, and open an article. The popup bursts open in the centre of the screen after the first scroll, over a dimmed page. "Not now", the close button, Escape and a click on the dimmed page each close it. A reload does not open it again before the frequency has passed.
- **One popup per page view.** On a page where two popups could open, only one opens after the first scroll.
- **The guide popup opens once.** With `vance_guide_popup` on and a guide chosen, open an article as a visitor who is not signed in. Scroll to the middle of the article. A card slides in at the edge of the screen. Enter an address that you own and press the button. The message starts "Thank you." Check the inbox for the guide. Reload the page and scroll again. The card does not return. The send is real, so use an address you can read.
- **The save popup opens when the mouse leaves at the top.** With `vance_save_popup` on, open an article as a visitor, in a desktop browser at least 1024 px wide. Wait 5 seconds. Move the mouse out through the top of the window. A dialog opens. "No thanks" closes it, and it does not return before the frequency has passed.

A quick way to run most of this: fetch every URL in the sitemap and assert on
content, not status codes. All 217 returned 200 with zero PHP notices on
2026-09-01.

---

## Repo structure
```
.
├── CLAUDE.md                 ← this file
├── README.md                 ← where each kind of file goes
├── docs/                     ← design/implementation notes
│   ├── reference/            ← rebrand handover, folder rename record
│   ├── handovers/  plans/  audits/
│   ├── ASK_AI_REDESIGN.md
│   ├── DISCOVERY_SUITE_IMPLEMENTATION.md
│   ├── IMPLEMENTATION_SUMMARY.md
│   └── UI_UPDATES_SUMMARY.md
├── wp-content/
│   ├── themes/
│   │   └── vance-health-hub/   ← the actual WordPress theme
│   └── plugins/
│       └── vhh-annotations/  ← highlight/comment companion plugin (see Plugin deploy)
└── LOCAL/                    ← gitignored, one-shot transformer scripts
```

### The SEO includes, and which problem each one solves

All are required from `functions.php` and all exist because a setting either did
not work or did not exist. Load order matters where noted.

| File | Does |
|---|---|
| `inc/seo-archive-robots.php` | Noindexes tag, date and author archives, the eleven unwritten pages, and undescribed recipe terms. Self-healing: write the page or the term description and it indexes again. Author archive is gated on the author having a bio. Hooks both core `wp_robots` and `aioseo_robots_meta`: AIOSEO is inactive (since 2026-11-30), and an inactive plugin's filter never runs. Never put a rule in only one of the two. |
| `inc/seo-title.php` | Strips the ` - Vance Health Hub` suffix from titles. Front page keeps its brand-first title. |
| `inc/citation-links.php` | Makes the 635 DOIs clickable at display time. Nothing rewrites `post_content`. |
| `inc/citation-check.php` | Resolves every DOI against CrossRef on publish; `wp vance citations`. **Requires citation-links.php first** — reuses its punctuation helper. |
| `inc/medical-review.php` | `reviewedBy` + a visible review line. Ships empty on purpose. |
| `inc/article-conditions.php` | `about` → `MedicalCondition` and the condition chips under an article. **Requires medical-schema.php first** — reuses its registry and `#medicalcondition` @id. |
| `inc/social-image.php` | Default `og:image` / `twitter:image`, and `og:site_name` as a name rather than name-plus-tagline. |
| `inc/frontend-assets.php` | Dequeues Dashicons for visitors; defers the Google sign-in client to first interaction or idle. |
| `inc/thumbnail-alt.php` | `vance_thumbnail_alt()` — the featured image's alt, for the card templates that build their own `<img>` from a thumbnail URL. |

Two conventions worth keeping. **Everything is display-time**: none of these
rewrite stored content, so backing any of them out is deleting a `require` line.
And **everything degrades to the previous behaviour** rather than inventing data —
an image with no alt still renders `alt=""`, a post with no reviewer renders
nothing, an article with no confident condition match gets no chip.

`inc/hero-mobile.php` is loaded the same way but is not an SEO include: it holds
the phone-only "show on mobile" band/card switches and the band's short labels,
shared by every `.vhh-hero-spotlight` family (homepage, page heroes, category
archives, GI heroes, policy documents). It is required early in `functions.php`
(line 37) because the category, GI, legal and page hero files call its helpers
behind `function_exists()` and fall back to the plain full-text render if it is
ever missing. `inc/customizer-structure.php` is loaded right after
`inc/customizer-gi-health.php` and is also not an SEO include: it decides where
every Customizer panel and section appears on screen, not what those panels
contain. See "Customizer structure" below.

### VanceHubClub preview mode — `inc/hub-preview.php`

Required in `functions.php` before the `hub-*` files, and by each of them. Every
`vance_hub_*_active()` asks `vance_hub_preview_query()` (`'hub'`, `'classic'` or
`''`): an admin's `?vhh_layout=` wins, else preview mode gives `'hub'`, else the
saved switches decide. Preview mode is on for:

- **an admin** with the `_vance_hub_preview` user meta (VanceHubClub admin page or
  "Club preview" in the admin bar, nonce + `edit_theme_options`);
- **a share link** `/?vhh_preview=<token>` (option `vance_hub_preview_share`,
  14 days). It sets the HttpOnly cookie `vance_hub_preview` = HMAC of the token.
  The cookie is checked against the current token on every request, so "New
  link" / "Turn sharing off" kills every cookie.

Presentation only: no capability, no login bypass. Preview responses send
`nocache_headers()`, `litespeed_control_set_nocache`, `X-Robots-Tag` and a
`wp_robots` noindex. The state is decided on `init`; the test harnesses never
fire it, so preview mode is off in them.

**Cache caveat.** A page cache that serves a cached classic page bypasses PHP.
The cookie is added through LSCWP's documented `litespeed_vary_curr_cookies`
(X-LiteSpeed-Vary header on each response) and `litespeed_vary_cookies` (the
`.htaccess` Cache-Vary rule, written only when LSCWP rewrites `.htaccess`, e.g.
on a settings save). After deploy: purge every cache and re-save LSCWP settings.
Not verified on the live server yet; Hostinger's own cache layer is untested.

### Flare plan — `inc/hub-flare-plan.php`

The Flare Management Plan: a member's own plan for a flare. The card title is "My Flare Management Plan". It shows in the Health Profile tab of the VanceHubClub dashboard, on the sub-tab "Flare plan". `page-dashboard.php` calls `vance_hub_flare_plan_data()` and prints the card with `vance_hub_flare_plan_html()`. The card is not in the dashboard home render or in `vance_hub_dashboard_features_data()`. The daily check-in card and the dashboard home link to it through `vance_hub_flare_plan_shortcut_url()`.

This is health data. The card records the member's own words. It gives no advice, no score and no verdict.

- **Sub-tab:** `hsub=flare`, in the bar `nav.vhd-subtabs`. The link shows only when `vance_hub_flare_plan_data()` returns data. A `vance_flare` result code in the URL opens this sub-tab when no `hsub` is set. The card needs the VanceHubClub dashboard on (`vance_hub_dashboard_active()`). With the dashboard off, the card does not show. The other sub-tabs are not described here.
- **Switch:** `vance_hub_dash_flare_plan`, label "Show the flare plan", in the Customize section "Flare plan (health data)" (`vance_hub_sec_flare`). Default OFF, from `vance_hub_switch_default()` in `inc/hub-layout.php`. The comment there says health-data cards stay off until the privacy policy covers them. Turn it on only after the policy covers the plan. The switch does not hide the "Manage my data" tab.
- **Urgent help text:** theme mod `vance_hub_flare_plan_urgent`. It has no default. A clinician must write or approve it. An agent must not write it. While it is empty, the card does not show, and every save and flare action is refused.
- **Gates:** `vance_hub_flare_plan_can()`. `view`, `save` and `log` (flare start and end) need `vance_hub_flare_plan_available()`: the switch on AND the urgent text set. `delete` and removing one log entry need only a logged-in member.
- **Read-only card:** shown when the card is not available AND a plan is stored. It shows the plan, the documents, the log history with a remove control on each row, the urgent text when set, and the delete box. It has no edit form, no flare start or end, and no data from other tools.

**Storage**

- `_sla_flare_plan`, v2. Keys: `v` (2), `updated`, `signs`, `actions`, `contacts` (the notes), `team` (up to 6 rows of `name`, `role`, `tel`, `hours`), `medicines`, `told`, `triggers`, `helps`, `questions`, `review_on` (Y-m-d or empty), `sections_on` (optional section ids), `docs` (up to 5 document ids).
- A v1 value (`updated`, `signs`, `actions`, `contacts`) reads without loss. `vance_hub_flare_plan_normalise()` fills the other keys. The next save writes v2. A value with no `updated` is damaged and reads as no plan.
- `_sla_flare_log`: rows `{id, start, end, helped}`, newest first, at most 50. Dates are Y-m-d in the site time zone. `end` is empty while the flare is open. `helped` is at most 500 characters.
- Agreement: `_sla_consent_flare_plan` ('1' while agreed), `_sla_consent_flare_plan_at`, `_sla_consent_flare_plan_text` (the wording agreed to), and `_sla_consent_flare_plan_withdrawn_at` (set on delete). Built by `vance_hub_checkin_consent_keys( 'flare_plan' )`.
- Draft: transient `vance_flare_draft_<user id>`, 600 seconds. Caps: 4000 characters per text, 200 per contact value.
- Never rename these keys. The `_sla_` prefix stays (CLAUDE.md, constraint 2).

**Sections** (`vance_hub_flare_plan_sections()`)

| id | type | core | on the appointment sheet |
|---|---|---|---|
| `signs`, `actions` | text | yes | yes |
| `contacts` | contact rows and notes | yes | yes |
| `medicines`, `told`, `questions` | text | no | yes |
| `triggers`, `helps` | text | no | no |
| `review_on` | date | no | no |

- Label and help text: theme mods `vance_hub_flare_sec_<id>_label` and `vance_hub_flare_sec_<id>_hint`. Empty means the default. Optional sections also have `vance_hub_flare_sec_<id>_on` (default on).
- A section with content always shows. An "off" hides a section only from members who have nothing in it. Stored content is never hidden or erased.
- The plan is not in `vance_known_tool_slugs()`. That list opens the generic save handlers.

**Save** (`vance_hub_flare_plan_handle_post()`)

- Form: nonce action `vance_hub_flare_plan`, nonce field `vance_hub_flare_nonce`, action field `vance_hub_flare_do`. Texts: `vhd_flare[<id>]`. Contact rows: `vhd_flare_team[0..5][name|role|tel|hours]`. Optional sections: `vhd_flare_on[]`, with marker `vhd_flare_on_sent`. Documents: `vhd_flare_docs[]`, with marker `vhd_flare_docs_sent`.
- Merge rule: a field the form does not send keeps its stored value. A field the form sends empty clears it. The section list and the document list replace the stored list only when their marker is present. The contact rows replace the stored rows when `vhd_flare_team` is present. An older form does not erase the sections it never showed.

**Save order**

- Order: nonce (a failure gives `expired`), then the gate (`failed`, or `kept` for a delete whose lock is busy), then the member lock (`vance_hub_checkin_lock()`, one per member, shared with check-ins), then the action. An unknown action gives `invalid` and takes no lock.
- Save checks, in this order: no text and no contact row (`invalid`; a review date alone does not count), a text over its limit (`toolong`), a review date that is not a real Y-m-d date (`baddate`), more than 5 documents (`toomany`), no agreement and no `vhd_consent` tick (`consent`), agreement wording changed (`changed`).
- Refused text is never cut. A refused save writes nothing, not even the agreement.
- A valid save records the agreement, then writes the plan and reads it back. If the write fails, the old plan and the old agreement are put back, and the result is `failed`.

**Result codes** (`?vance_flare=<code>`; each code has one fixed message)

- Warnings: `consent`, `invalid`, `toolong`, `baddate`, `toomany`, `expired`, `failed`, `changed`, `kept` (a delete could not start, or removed nothing), `partial` (some data deleted, some still stored), `noplan`, `flare_open` (a flare is already open), `flare_none` (no open flare, or no such log row).
- Success: `saved`, `deleted`, `flare_started`, `flare_started_trimmed` (the log held 50 rows, so the oldest row went), `flare_ended`, `flare_removed`.

**Draft**

- After a save or flare end that does not succeed, the typed text is kept for 600 seconds and filled into the form once. After a failed nonce, it is kept only when `vance_hub_flare_plan_same_origin_request()` says the request came from this site (Sec-Fetch-Site, then Origin, then Referer). A form on another site cannot fill the plan.

**Flare log**

- Start: `vance_hub_flare_do=flare_start` adds a row with today's date and no end. End: `flare_end`, with optional text in `vhd_flare_helped`, sets the end to today, or to the start date when today is earlier. Remove: `flare_remove`, with the row id in `vhd_flare_row` and a required tick box.
- Start and end need a stored plan and an agreement to the wording in use (`noplan`, `changed`). Remove needs only a logged-in member.
- The log keeps 50 rows. A start on a full log drops the oldest row (`flare_started_trimmed`).
- The card shows the five newest rows and the total ("N flares logged"). Days count the first and the last day. An open flare counts up to today.

**Delete** (`vance_hub_flare_plan_delete_all()`)

- Order: flare log, then plan, then the agreement flag, then the withdrawal time. Each part is read back. The draft is deleted. The agreement time and wording stay as a record.
- Works with the switch off. The card's "Manage my flare plan data" box and the "Manage my data" tab (`inc/hub-data-manage.php`, flare group) both call it.
- Consent text: `vance_hub_flare_plan_consent` (empty uses the default). The agreement stores the wording it was given. `vance_hub_checkin_consent_ok()` compares it exactly with the wording in use. A member who agreed to older wording is asked again.

**Data from other tools** (`inc/hub-flare-plan-sources.php`)

Each part is read through its own gate, for the current user only. The server copies nothing into the plan. Only the member's own save writes the plan.

- `profile`: `_sla_clinical_profile`. Gate: `_sla_consent_health` is set. `medication` feeds `medicines`, `trigger_foods` feeds `triggers`, `appointment_questions` feeds `questions`, and `next_appointment` feeds `review_on` (a real Y-m-d date only).
- `condition`: `condition_type` in `_sla_healthcare_quiz_results`. Gate: `_sla_consent_health`. It uses `vance_condition_vocabulary()`. It gives a link only when exactly one condition matches and `vance_condition_page()` finds a published page for it.
- `reading`: the number of article ids in `_sla_reading_list`, with a link to the Reading List tab. Gate: current user, and the Reading List tab is on.
- `documents`: `vance_user_docs_get()`. Gate: My Documents is on (`vance_hub_flare_plan_docs_open()`). Only the id and the title are read.
- Copy buttons ("From my health profile", in the edit form): each button copies one profile value into the section it names, then opens that section (`initCopy` in `assets/js/hub-flare-plan.js`). A date field is never replaced. Text goes on a new line, unless it is already there. A value that does not fit is not copied. No network call. Nothing is saved until the member saves.
- Kept documents: up to 5 ids in `docs`. Ownership is checked at save (`vance_hub_flare_plan_docs_member_ids()`) and at render (`vance_hub_flare_plan_docs_resolve()`). A deleted document drops out of the card. The card shows titles and reader links only.
- Links ("More in my Hub"): the condition page and the reading list. The read-only card shows neither.
- Shortcut: `vance_hub_flare_plan_shortcut_url()` returns `?tab=health-profile&hsub=flare#vhd-flare` for the check-in card and the dashboard home. It returns an empty string when the card would not show.

**Card layout** (saved plan)

- Group "In a flare now": the flare log, "How am I today?", and the sections `signs` and `actions` (default labels "My early signs" and "What I do first").
- Group "My plan": the progress bar, the optional sections with content, the documents, the links, the last-change date, the print buttons, and "Edit my plan".
- Group "For my appointment", closed by default: the appointment sheet. It shows only when the agreement is current.
- Group "Urgent help and my contacts" (`data-vhd-group="contacts"`, class `vhd-flare__now`): the urgent text, then the contact rows and notes. It is always the last group and always closed when the page opens, in the full view and the read-only view. Clifton set this on 2026-11-27. Do not move it up or open it by a rule. The wallet card (print only) follows it.
- "Manage my flare plan data": the delete box, below the last group. The member must tick it first.
- Print of the plan follows the same order, so the urgent help and the contacts print last.
- Open state: "In a flare now" is open by default. After a save, a refused save, a flare end or a kept draft, "My plan" opens instead. "Edit my plan" opens after a flare end, when the agreement is missing, or when a draft is kept.
- New plan: a step-by-step builder (`data-vhd-wizard`). It shows the three core sections, one per step, then a last step with the agreement box and "Save my plan". The edit form adds "More sections", the profile panel and the documents box.
- Progress: counts the three core sections, plus each optional text section the member chose that is on or has content. The review date is not counted. A stale note shows when the review date has passed, or when the plan was last changed 183 days ago or more.
- "How am I today?": three sliders (tummy pain, bowel symptoms, tiredness; 0 to 4). The compare button needs all three moved. It shows today's values, the last check-in values when there is one, and a line that points to the plan. It saves nothing, sends nothing and gives no verdict.
- Appointment sheet (`vance_hub_flare_sheet_data()`): saved data only. It holds the next appointment, questions and medication from the profile (gate: `_sla_consent_health`), the plan sections marked for the sheet, document titles, the five newest flares, up to 14 check-ins (gate: check-in switch and check-in agreement), and the latest nutrition-check score (no risk label).

**Print**

- Three targets: `plan` (the card), `sheet` (the appointment sheet) and `wallet` (the wallet card: contacts, notes and urgent text, 90 mm wide, `aria-hidden`).
- The buttons ("Print my plan", "Print appointment sheet", "Print wallet card") are hidden in the markup. `assets/js/hub-flare-plan.js` shows them, so no button shows without the script.
- On `beforeprint`, the script adds `vhd-printing` to `<html>`, marks the target `vhd-print-target` and each ancestor `vhd-print-path`. The plan print opens every group, and the sheet print opens the sheet group. On `afterprint` the script removes the marks and closes the groups it opened.
- The layout is `@media print` in `assets/css/hub-dashboard.css`, in the flare rules at the end of the file. It prints black on white at 12 pt. The print header (`.vhd-flare__printhead`) gives the title "My Flare Management Plan", the member's name and "Printed on <date>".
- No html2pdf, on purpose. The site loads html2pdf from a CDN for another feature. A health record must not go through it. The member saves a PDF from the browser print window ("Save as PDF").
- The header date in the markup is the day the page was made. Before each print the script writes the day of the print into `.vhd-flare__printdate`.
- The script loads when `vance_hub_flare_plan_available()` is true, or when the member has a stored plan (`vance_hub_dashboard_enqueue_assets()` in `inc/hub-dashboard.php`). So the read-only card can print the plan and the wallet card.

**Privacy**

- Exporter `vance-flare-plan` (`vance_hub_flare_plan_export()`): last change, the three core texts, contact rows, optional sections with content, document titles, each flare row with "what helped", and the agreement record (agreed on, wording, and withdrawn on when the agreement is not in force).
- Eraser `vance-flare-plan` (`vance_hub_flare_plan_erase()`): deletes every key in `vance_hub_flare_plan_all_meta_keys()` and the draft. It takes the member lock first. When the lock is busy, it erases nothing and asks for a second run.
- Page cache: `vance_hub_flare_plan_no_cache()` sends no-cache headers and sets `DONOTCACHEPAGE` on the dashboard for logged-in members.

**Tests** (`tests/hub-flare-plan.test.php`)

- Run `cd tests; php hub-flare-plan.test.php`. It is plain PHP. No WordPress install is needed.
- It exits 1 when any check fails, and it lists each failure. When all checks pass, the last line reads `OK - N checks passed.` On 2026-11-27 N was 1157.
- `tests/hub-flare-enqueue.test.php` checks when the script loads: card available, read-only card, and no card.
- A known bug is a check the code fails today. The run lists it after the results as `KNOWN BUG`. It is not counted as a failure. When a bug is fixed, its check passes silently, so make it a normal check then.
- Two known bugs are listed: an appointment sheet with nothing in it still shows the appointment group, and the sheet shows the impossible date 2027-02-30 as a real day. The sources reject that date. The sheet does not.

**Do not**

- Rename a meta key, the nonce action, a form field, a theme mod id or an agreement key.
- Change the default agreement wording (`vance_hub_flare_plan_consent_text()`) without a decision. Every member is asked again.
- Write clinical text or default urgent help text. A clinician writes it.
- Add a score, a verdict, advice or an alert to the card, the sheet or the wallet card.
- Read another store without its gate, or copy a value from another store into `_sla_flare_plan` on the server.
- Add the plan to `vance_known_tool_slugs()`. That list opens the generic save handlers.
- Patch `inc/hub-flare-plan.php`, its script or its CSS with a script or a heredoc. Use Edit or Write.

### VanceHubClub home page settings — `inc/hub-home-settings.php`

The Customizer sets what the VanceHubClub home page shows. `front-page-hub.php` prints the page.
`inc/hub-home-settings.php` holds the registries and readers. Its controls sit in sections 2 to 4
of the VanceHubClub panel. The member tiles (section 5) are in `inc/hub-layout.php`.

- **Blocks.** Nine blocks can move or hide: `tools`, `inside`, `conditions`, `community`, `promo`,
  `library`, `sections`, `more`, `join`. The labels are in `vance_hub_home_blocks()`. The hero, the
  three facts and the member bar always print first. They are not in the list.
- **Block order.** The setting is `vance_hub_block_order`. It holds block ids separated by commas,
  in print order, for example `tools,library,join`. Unknown and repeated ids are dropped. An empty
  value hides every block.
- **Never saved.** A setting that was never saved is not the same as one saved empty. A never-saved
  setting gives `vance_hub_block_order_default()`: all nine blocks, minus any block whose retired
  switch is saved off. A saved empty value hides all nine blocks.
- **Retired switches.** `vance_hub_show_promo`, `vance_hub_show_sections` and `vance_hub_show_more`
  have no control. Their settings stay registered, so a value saved earlier stays valid and the reader
  can still read it. A saved "off" still hides its block until the block order is saved once. After
  that, the block order decides and the switches are ignored.
- **Fixed data order.** The article blocks query in this order: library, then Latest by section,
  then More to read. Each later query skips the articles that came before it, so no article appears twice.
  A block that is off runs no query and adds no article. A block that is not in the order runs no query at all.
- **More to read.** Three columns, one per source, in this order: Patient Downloads (the posts in the
  `patient-handouts` category, linked to `/patient-downloads/`), Gastro Recipes (the `vance_recipe` post
  type, linked to `/gastro-meal-planner/`) and UK Discounts & Access (the `vance_discount` post type, linked
  to `/gastro-discounts/`). Each column shows the newest items, with a small thumbnail to the right of the
  title. `vance_hub_more_columns()` reads them. A column with nothing in it is left out, and with no column
  the block prints nothing. Each column is its own newest N and skips nothing, so a recent handout can show
  in the library and here, and recipes can show in the recipe block too. This is on purpose. Picture rules: a
  discount shows its featured image when it has one (`inc/discount-cpt.php` supports it), else the scheme
  logo from the static lookup in `inc/discount-data.php`, else no picture. A Patient Downloads item shows its
  featured image, else a download icon tile. Only the home page column reads the discount featured image;
  the discounts page and the scheme page do not.
- **Counts.** Five numbers. Each has a default, a smallest and a largest value, in `vance_hub_home_counts()`:
  - `vance_hub_count_sections`: 3, from 1 to 6. Articles in each Latest by section column.
  - `vance_hub_count_more`: 3, from 1 to 6. Items in each More to read column.
  - `vance_hub_count_library`: 5, from 2 to 7. Library articles, one large and a list. Each list row shows a thumbnail to the right of the title when the article has a featured image.
  - `vance_hub_count_recipes`: 2, from 1 to 4. Recipes in each recipe list.
  - `vance_hub_count_quotes`: 4, from 1 to 4. Community quotes.
  A value outside the range goes to the nearest limit. A value that is not a number gives the default.
- **Texts.** There are 22 texts, in `vance_hub_home_text_defaults()`. They cover the hero (4), the
  Self-Assessment card (4), the facts (6), the Join block for visitors (5) and the Join block for
  members (3). An empty text, or one with only spaces, shows the default.
- **Hero photo.** Section 2 also holds the hero photo control, `vance_hub_hero_image`, at priority 70.
  Its reader and its rules are in "VanceHubClub look settings" below.
- **Fixed note.** The note under the Self-Assessment button, "You can change any answer later. This is
  not a diagnosis.", is fixed in `front-page-hub.php`. It is not a setting. Keep it fixed. It is a
  safety statement.
- **Tool cards.** The home page has four card slots. Each slot has a tool (`vance_hub_tool_{n}_pick`),
  and optional title, text, button, link and image. The defaults are Self-Assessment, Nutrition check,
  Meal planner and Discounts and benefits, in that order. "Hide this card" removes that card.
  An empty field keeps the standard wording of the tool. A custom image takes its alt text from the
  media library, so an image with no alt text prints an empty alt. With every slot hidden, the Tools
  block prints nothing.
- **Home page only.** `vance_hub_home_tools()` builds the home page cards. `vance_hub_tools()` keeps
  the standard list. The article sidebar (`inc/hub-article.php`) and the member dashboard
  (`inc/hub-dashboard.php`) read `vance_hub_tools()`, so the slots do not change them.
- **`vance_hub_join_href()`.** It returns `#vhub-join` when the Join block prints and the visitor is not
  signed in. Otherwise it returns the sign-up page. The member bar uses it, so the link never points at
  an anchor that is not on the page.
- **Add a block.** Add its id and label to `vance_hub_home_blocks()`. The Customizer control and the
  admin screen read that list. Add a `case` for it in the loop in `front-page-hub.php`. If it needs
  articles, add its query to the data phase in the fixed order. Then update the block lists in
  `tests/hub-customizer.test.php` (section 8) and `tests/hub-admin.test.php` (section 5).
- **Add a text.** Add a row to `vance_hub_home_text_defaults()`: default, label, group and type
  (`text` or `textarea`). Use an existing group, or add the group to the `$where` list in
  `vance_hub_home_customize_register()`. Print the text with `vance_hub_home_text()`. The test checks
  exactly 22 texts, so update `tests/hub-customizer.test.php` too.
- **Add a count.** Add a row to `vance_hub_home_counts()`: default, smallest, largest and label. Read it
  with `vance_hub_count()`. The test checks exactly five counts, so update `tests/hub-customizer.test.php`.
- **Tests.** Run `cd tests && php hub-layout.test.php`, `php hub-customizer.test.php`,
  `php hub-admin.test.php` and `php hub-golive.test.php`.
- **Byte-identical rule.** With no new setting saved, the home page must not change. To check this,
  run `hub-layout.test.php` before and after your change, each time with `VHH_DUMP_DIR` set to an
  existing empty folder. The suite writes each rendered page as `home-1.html`, `home-2.html` and so
  on. Compare the two folders file by file. The files must match byte for byte. Use the same test file
  for both runs. For example: `cd tests && VHH_DUMP_DIR=/path/to/before php hub-layout.test.php`.

### Scheduled go-live — `inc/hub-golive.php`

- **The setting.** `vance_hub_golive_at` holds the switch time as `YYYY-MM-DDTHH:MM`, for example
  `2026-07-01T09:30`. Seconds are accepted and dropped. An invalid value saves as empty. The time is in
  the site time zone (`wp_timezone()`). An empty value means no planned change.
- **The control.** Section 1, "On or off": "Go-live date and time" (a date and time field).
- **Two triggers.** Both call `vance_hub_golive_run()`:
  - `init`, priority 20, on every request. With no date saved, the run costs one theme mod read. This
    trigger decides.
  - The WP-Cron event `vance_hub_golive_event`. The Customizer save plans it for the saved time
    (`customize_save_after`). It helps a site with little traffic. A missed event does not stop the
    switch, because the `init` trigger still decides.
- **What a switch writes.** The run switches when the time has passed and the layout is not already
  `hub`. It writes, in this order:
  1. `vance_home_layout` to `hub`;
  2. removes `vance_hub_golive_at`;
  3. `vance_hub_golive_done_at` to the current time.
  It then fires `litespeed_purge_all` and the action `vance_hub_went_live`. It writes nothing else. It
  never turns on the daily check-in (`vance_hub_dash_checkin`) or the flare plan
  (`vance_hub_dash_flare_plan`). Those hold health data and keep their own state.
- **Decisions.** `vance_hub_golive_decide()` returns one of four values: `none` (no valid date), `wait`
  (the time is in the future), `switch` (the time has come and the layout is not `hub`) and `clear`
  (the layout is already `hub`). On `clear`, the run removes the date at once, even when its time is
  still in the future.
- **Customizer preview guard. Never remove it.** `vance_hub_golive_run()` returns `none` while
  `is_customize_preview()` is true. In the preview, a theme mod reads as its unsaved value. Without
  this guard, an administrator who types a date and does not publish it would make a real, saved switch.
- **Page cache.** The switch fires `litespeed_purge_all`, which reaches the LiteSpeed Cache plugin only.
  A page that the page cache serves never reaches WordPress. The Hostinger cache is a separate layer, and
  the theme cannot purge it. After the go-live time, purge the Hostinger cache by hand (hPanel → Cache
  Manager → Purge All). Otherwise visitors can see the classic home page until that cache expires. This
  is not verified on the live server.
- **`vance_hub_golive_done_at`.** The Unix time of the last switch. Only the run sets it, and nothing
  clears it. The admin screen shows "VanceHubClub went live by schedule on ..." while the layout is `hub`
  and this value is set. That line also shows after a later manual switch to `hub`.
- **Safe to run twice.** Each write sets or removes one value, so a second run decides `none`. Two
  overlapping runs can write the same values again. Only the purge and the action can fire twice, and
  both are harmless twice.
- **Past time.** A time that is already past switches the site on the next request. There is no
  confirmation step.
- **Stale changeset.** A Customizer changeset that was drafted before the switch and still holds
  `vance_home_layout` set to classic puts the site back to classic if someone publishes it later.
- **Tests.** Run `cd tests && php hub-golive.test.php`.

### VanceHubClub look settings — `inc/hub-look-settings.php`

The Customizer sets the hero photo, the header buttons and links, the member bar and the wording
of the member dashboard home screen. The file holds the registries and the readers. Its controls
sit in three sections of the VanceHubClub panel: the hero photo in section 2, the header and member
bar in section 6, and the dashboard text in section 9. `functions.php` loads the file after
`inc/hub-home-settings.php`.

- **Hero photo.** The setting is `vance_hub_hero_image`, an attachment id. The control is in section 2,
  "Home page: blocks and counts", at priority 70. It is a media control when WordPress provides
  `WP_Customize_Media_Control`. Otherwise it is a number field. `vance_hub_hero_image()` returns the
  photo that `front-page-hub.php` prints. With no id, or with an id that gives no image, the page uses
  the theme photo `about/community-support.jpg` and its built-in alt text. A chosen photo uses the
  `large` size of the attachment. Its alt text comes from the media library, and an empty alt text stays
  empty. A missing width or height falls back to 800 or 650. The alt text is the attachment's
  `_wp_attachment_image_alt` meta. The media library stores it in its "Alternative Text" field.
- **Header buttons and search.** Section 6, priorities 40 to 70. The four texts are
  `vance_hub_text_signin` ("Sign in"), `vance_hub_text_join` ("Join free"), `vance_hub_text_myhub`
  ("My Hub", for members) and `vance_hub_text_search` (the search box hint). The template is
  `template-parts/header-hub.php`.
- **Header links.** Section 6, priorities 80 to 100. The three settings are `vance_hub_link_signin`
  (default `/login/`), `vance_hub_link_join` (default `/login/?tab=signup`) and `vance_hub_link_myhub`
  (default `/dashboard/`). A valid link is either an address that starts with `http://` or `https://`
  and has a host, or a site path that starts with one `/`. A site path goes through `home_url()`, so
  it works on a site in a sub-folder. A link with a space, a backslash, a control character or another
  scheme (for example `javascript:`) is refused. A refused value saves as empty, so the default is used.
  `vance_hub_link_myhub` changes the header button only. See the member bar below.
- **Member bar switch.** `vance_hub_member_bar`, section 6, priority 15, labelled "Show the member bar".
  It is on by default. Off hides the purple bar. It does not change the Founding Member line in the Join
  block of the home page. The reader is `vance_hub_member_bar_mode()` in `inc/hub-layout.php`.
- **Member bar texts.** Section 6, priorities 110 to 150. There are five texts:
  - `vance_hub_text_bar_total`: the member total. It must contain `{count}`. The built-in line is
    "1 member" or "N members", chosen by the number.
  - `vance_hub_text_bar_week`: the new members. It must contain `{count}`. The built-in line is
    "N joined this week". The line shows only when at least one member joined in the last seven days.
  - `vance_hub_text_bar_founding`: the Founding Member line. It must contain `{date}`. The built-in line
    is "Join by {date} and keep the Founding Member mark." The same line shows in the Join block of the
    home page.
  - `vance_hub_text_bar_link_visitor`: the link for visitors (default "See what members get").
  - `vance_hub_text_bar_link_member`: the link for members (default "Go to My Hub").

  The member link always goes to `/dashboard/`. The `vance_hub_link_myhub` setting does not change it.
  For the three lines with a built-in sentence, the default is empty. An empty text, a text with only
  spaces, or a text without its marker gives the built-in sentence. The two link texts always have a
  default, so they never fall back to the built-in sentence.
- **Member dashboard: text.** Section 9, "Member dashboard: text" (`vance_hub_sec_dashboard_text`,
  priority 90). There are 15 texts, read in `inc/hub-dashboard.php`:
  - `vance_hub_text_dash_hello`: the greeting. Use `{name}`. The built-in line is "Hello, {name}". A
    greeting without `{name}` gives the built-in line.
  - `vance_hub_text_dash_welcome`: the welcome line in the side menu card. `{name}` is optional. The
    built-in line is "Welcome back" and the first name of the member. For a member with no first name,
    `{name}` and the punctuation just before it are removed. The line still shows.
  - `vance_hub_text_dash_step_label`: the small label above the next step (default "Your next step").
  - Four next steps, each with a title, a text and a button: Self-Assessment (`vance_hub_text_dash_survey_*`),
    Health Profile (`vance_hub_text_dash_profile_*`), meal plan (`vance_hub_text_dash_plan_*`) and
    nutrition check (`vance_hub_text_dash_check_*`).
- **Empty means default.** For every text, an empty value, a value of only spaces and a value that is
  not a string give the default. The reader is `vance_hub_look_text()`. The member bar and the
  greeting use the built-in sentences described above.
- **Templates keep their literals.** Each caller checks `function_exists()` before it calls this file.
  The header, the member bar, the dashboard and the home page hero use the wording they had before, when
  the file is not loaded.
- **Not editable on purpose.** These strings never get a setting:
  - health and safety wording: consent text, disclaimers, "not a diagnosis" and the urgent help text;
  - the fixed note under the Self-Assessment button on the home page (`front-page-hub.php`);
  - the name "VANCE-Ai" on the header button;
  - screen-reader labels, for example "Menu", "Open search" and "Search the Hub" in the header.
- **Back it out.** Delete the `require_once` line for `inc/hub-look-settings.php` in `functions.php`.
  The templates print their literals again. Saved values stay in the database and do no harm. The
  member bar still reads its saved switch, so a saved "off" still hides the bar. `inc/hub-brand.php`
  does not need this file.
- **Tests.** Run `cd tests && php hub-look-settings.test.php`. It renders the header, the member bar,
  the home page and the dashboard through the real templates, with stubs. It exits 1 when a check fails.
- **Known limits.**
  - A custom member bar total or week line uses one form for every number. "1 members" shows for one
    member. The built-in lines use the singular and the plural.
  - The member bar link always goes to `/dashboard/`. A custom member bar link text does not change
    the address.
  - The tests do not load `WP_Customize_Media_Control`. They test the number field fallback of the
    hero photo control, not the media control.
  - The tests replace `esc_url_raw()` with a stub that returns its input. The shape check of a link is
    tested. The real `esc_url_raw()` result is not.

### VanceHubClub brand colours — `inc/hub-brand.php`

The Customizer sets three brand colours for the VanceHubClub pages. The colours change the seven hub
stylesheets. The stylesheet files do not change. The file holds the colour functions, the map of
properties, the Customizer controls and the output.

- **The three settings.** Section 6, "Header and member bar", priorities 160, 170 and 180:
  - `vance_hub_color_teal`, default `#008080`: buttons, links and tool cards.
  - `vance_hub_color_navy`, default `#0A1929`: headings, the dark hero and the dashboard side menu.
  - `vance_hub_color_purple`, default `#6B489E`: member and account things.

  A value is `#RGB` or `#RRGGBB`. The saved value is upper case `#RRGGBB`. Any other value gives the default.
- **Contrast guard.** White text on a brand colour must reach a contrast ratio of 4.5:1. The validator
  `vance_hub_validate_brand_color()` refuses a pale colour when an administrator saves it. The Customizer
  shows "This colour is too pale for white text. Choose a darker colour." The reader
  `vance_hub_brand_color()` gives the default for a stored value that is too pale or is not a colour.
- **How the stylesheets get the colour.** Each hub stylesheet declares its brand colours as custom
  properties on one selector. `vance_hub_brand_map()` lists them. For each stylesheet on the page with
  a changed colour, `vance_hub_brand_enqueue()` adds one rule with `wp_add_inline_style()` on the same
  handle. The rule uses the same selector and the same property names. It comes later in the page, so
  it wins.

  | Stylesheet | Handle | Selector | Property prefix |
  |---|---|---|---|
  | `assets/css/hub-home.css` | `vance-hub-home` | `.vhub` | `--vhub-` |
  | `assets/css/hub-article.css` | `vance-hub-article` | `body.vhub-article` | `--vhub-` |
  | `assets/css/hub-tool-result.css` | `vance-hub-tool-result` | `.vhub-tr` | `--vhub-` |
  | `assets/css/hub-header.css` | `vance-hub-header` | `body.vhub-header` | `--vhh-` |
  | `assets/css/hub-dashboard.css` | `vance-hub-dashboard` | `.vhd` | `--vhd-` |
  | `assets/css/hub-dashboard-tabs.css` | `vance-hub-dashboard-tabs` | `body.vhd-tabs` | `--vhdt-`, and `--dash-primary`, `--dash-sidebar`, `--dash-border` |
  | `assets/css/hub-community.css` | `vance-hub-community` | `.vcom` | `--vcom-` |

- **Brand shades are custom properties.** Each brand shade in those seven files is a custom property
  in its own block. The rules read it with `var()`. Some rules keep a literal fallback inside `var()`,
  for example `var(--vhh-teal, #008080)`. The fallback applies only when the property is not set.
- **Adding a shade.** A new literal brand shade needs two things: a custom property in the stylesheet
  block, and an entry in `vance_hub_brand_map()` under the right colour. Without the entry, a custom
  colour does not reach that shade. The test does not find a missing entry. It checks only that each
  mapped property is declared in its block.
- **Shades.** The base colour is the saved colour. `rgb` gives its channels as `r, g, b`, for `rgba()`.
  The other shades mix the colour with white or black at a fixed ratio. The ratios are in
  `vance_hub_brand_recipes()`: 11 shades for teal, 1 for navy and 7 for purple.
- **A default colour prints nothing.** A colour that equals its default, ignoring letter case, prints no
  rule. With all three colours at their defaults, the page gets no brand CSS. The stylesheets keep their
  own values.
- **When the rules print.** The rules are added on `wp_enqueue_scripts` at priority 30. The hub
  stylesheets are enqueued at priority 20, and the dashboard tabs at 21. Only handles on the page get a rule.
- **Scope.** The colours change VanceHubClub pages only. These keep their own literals: the classic
  layout, `assets/css/main.css`, the admin CSS and the preview bar in `inc/hub-preview.php`.
- **Back it out.** Delete the `require_once` line for `inc/hub-brand.php` in `functions.php`. The
  stylesheets keep their own defaults. Saved values stay in the database and do no harm.
- **Tests.** Run `cd tests && php hub-brand.test.php`. It covers the channel, contrast and mix functions,
  the sanitiser, the validator, the CSS rules, the map against the seven stylesheets, the enqueue hook,
  and the Customizer totals of 157 settings, 163 controls and 12 sections.
- **Known limits.**
  - A custom colour's shades are calculated. They are not designed. A mix with white or black cannot
    reproduce every stylesheet value at the default colour. For example, the stylesheet's teal heading
    `#0A3D3D` has a red value of 10. A black mix of the teal (red value 0) cannot give that value.
  - The tests do not load a colour picker class. The colour control is tested as a text field.

### VanceHubClub community settings — `inc/hub-community-settings.php`

The Customizer sets the weekly poll switch and the wording of the Community page at `/community/`.
The settings sit in section 10, "Community", of the VanceHubClub panel. `functions.php` loads the file
after `inc/hub-brand.php`. With nothing saved, the page prints the same wording as before.

- **The poll switch.** `vance_hub_community_poll`, labelled "Show the weekly poll", default on, priority 20.
  It is a sub-switch. The Community switch (`vance_hub_community`) decides whether the page shows at all.
  - Off: the page prints no poll block. The side column looks the same as a page with no active poll.
  - Off: the vote handler refuses every vote with the message "This poll is closed." It writes nothing.
  - Votes that members already cast stay in the database.
- **The texts.** Each text has a built-in wording. An empty field, or a field with only spaces, uses that
  wording.

  | Setting | Priority | Where it shows | Built-in wording |
  |---|---|---|---|
  | `vance_hub_text_com_visitor_intro` | 30 | Under the title, for a visitor | "A private, moderated space for people living with digestive conditions to share experiences and connect. Free membership. Join at your own pace." |
  | `vance_hub_text_com_member_intro` | 40 | Under the title, for a member | "Ask people who live with a gut condition. Share what works for you." |
  | `vance_hub_text_com_note` | 50 | One extra line in an information box | None. Empty means no line. |
  | `vance_hub_text_com_rules_label` | 70 | The words of the rules link | "Read the community rules" |

- **The fixed sentence after a member intro.** The page adds "A moderator reads every post." after a saved
  member intro. A saved text cannot remove that sentence. The Customizer field shows the first two sentences
  only, because the page adds the third one.
- **The extra line.** A saved line prints as one paragraph in two places: at the end of the box
  "PRIVATE AND MODERATED" (visitors) and at the end of the box "HOW THIS SPACE WORKS" (members). It prints
  after the other lines and before the rules link. It does not print in the box "IF YOU NEED HELP NOW".
- **The rules link.** `vance_hub_link_com_rules`, priority 60, empty by default. It accepts either:
  - an address that starts with `http://` or `https://` and has a host, or
  - a site path that starts with one `/`, for example `/community-rules/`. The path goes through `home_url()`.

  Any other value saves as empty. A value with a space, a backslash or a control character also saves as
  empty. When the setting is empty, the link goes to the published page `/community-rules/`. When that page
  does not exist, no link prints. The link shows in the visitor box and in the member box.
- **Sentences that stay in the templates.** These have no setting, on purpose. They are safety and
  moderation wording. A saved text could remove them, and the site would then make a claim that it does not
  keep:
  - "Members share experience. They do not give medical advice."
  - "A moderator reads every post before it shows." (the visitor box and the member box)
  - The nickname warning in the visitor box, which says a nickname is not always anonymity.
  - "We never show your surname or your email address." (the post form)
  - "The Community is not an emergency service. For urgent medical advice, call NHS 111. In an emergency,
    call 999."
  - The report reasons and the reject reasons. They are fixed lists in the code.
- **Back it out.** Delete the `require_once` line for `inc/hub-community-settings.php` in `functions.php`.
  Then remove the `vance_hub_community_poll` row from `vance_hub_customizer_switches()` in
  `inc/hub-layout.php`. The templates print their built-in wording again, and the poll shows again.
  Saved values stay in the database and do no harm.
- **Tests.** Run `cd tests && php hub-community-settings.test.php`. It exits 1 when a check fails.

### Community rules page — `page-community-rules.php`

The rules page is `/community-rules/`. The template is `wp-content/themes/vance-health-hub/page-community-rules.php`.
WordPress picks it by the page slug, so the page needs no template assignment.

- **Made as a draft.** `vance_marketing_ensure_pages()` in `inc/marketing-pages.php` makes the page `community-rules`
  as a draft. It makes the page only when no page with that slug exists. A page in the trash counts as existing.
  It runs once, on the first wp-admin visit by an editor after deploy. To run it by hand, use
  `wp eval 'vance_marketing_ensure_pages();'`.
- **Live post ID.** On the live site the page is post 5049. The code does not hold this ID. Check it in wp-admin before you rely on it.
- **Publishing is the approval.** The page is not public until an editor publishes it. An editor who previews the draft sees
  one notice: "Editors only: this page is not published." Visitors never see the notice. The notice does not show once the page is published.
- **Page body text replaces the built-in rules.** Text written in the page body in wp-admin replaces the built-in rules.
  An empty body shows the built-in rules.
- **Source of the wording.** The built-in wording comes from the reviewer document "VANCE Health Hub Community Guidelines",
  draft of 8 December 2026. The document has eight numbered sections, from "1. Be kind and supportive" to
  "8. Questions, feedback and complaints".
- **Heading and page name.** The heading is the title of the WordPress page. When the page has no title, the heading is
  "Community rules". The owner can rename the page to "Community guidelines" in wp-admin. No code change is needed.
- **Link words are a separate setting.** The link words on the Community page come from the Customizer text
  `vance_hub_text_com_rules_label` (default "Read the community rules"). Renaming the page does not change these words.
  Changing the setting does not change the heading.
- **Urgent-help wording.** Section 7 says "call 111, or contact your GP or local out-of-hours service". It makes no claim about
  any UK nation, because a clinician has not confirmed which nations have a 111 service (Clifton chose this wording on 2026-12-08).
  A test checks that the page names no nation. It says to call 999 in a life-threatening emergency. The Community page boxes
  still say "NHS 111", and the ask form says "call 111 or 999". A clinician should confirm the wording before the page is published.
- **The built-in rules promise only what the Community does.** Every post and reply is read before it shows. A report may
  hide the post. An author sees the state of their own posts. For a post that is not published, the author sees one reason.
  Do not add a response time, a retention period or a contact rule here before the business decides it. The built-in rules
  keep the nickname warning and the urgent-help wording.
- **Report reasons.** The report form has five reasons, in `vance_community_report_reasons()` in `inc/hub-community.php`:
  "Medical advice", "Unkind or abusive", "Spam or selling", "Personal details" and "Harmful or illegal" (key `harmful`, added
  2026-12-08 so that section 6 of the rules has a matching reason). A test pins the exact list. The reject reasons are a separate
  list (`vance_community_reject_reasons()`) and did not change.
- **Known gaps: reports.** Section 7 tells a member who is worried about another member's wellbeing to use the Report link.
  The report form has no wellbeing reason.
  1. A member's wellbeing concern has no reason of its own. A member must choose "Harmful or illegal" or another reason.
  2. A report hides the post at once, for every reason. `vance_community_ajax_report()` sets the post to reported when it runs.
     Clifton chose to keep this on 2026-12-08. A person could use reports to hide other members' posts.
  3. The business has not decided what a moderator does with a reported post, or with a member who may be at risk.
- **Composer notes are fixed text.** The reply form and the ask form each show a note. Both say "Share your experience, respect
  others and do not give medical advice." The reply note adds "A moderator reads your reply before it shows." The ask form adds
  "A moderator reads every question before it shows." Neither note has a setting. Both are in `inc/hub-community-view.php`.
- **The Community page links to the rules.** `vance_community_rules_url()` in `inc/hub-community-view.php` shows the link
  only while the rules page is published. A valid Customizer link (`vance_hub_link_com_rules`) takes priority over the page.
  Publish the rules page before you rely on the link.
- **Indexing.** The robots filter `vance_marketing_wp_robots()` sets noindex only on `/waitlist/`. The rules page is not
  noindexed by that filter. `vance_marketing_ensure_pages()` no longer sets AIOSEO's noindex flag on a new rules page, but page
  5049 was made earlier. If AIOSEO is ever switched on again, check that page's AIOSEO setting.
- **Tests.** Run `cd tests; php marketing.test.php`. Section 8 checks the built-in wording, the editors-only notice and the
  robots rule. A passing run ends with `OK — 103 checks passed.` The script exits 1 when a check fails.
  `tests/hub-community-view.test.php` has 107 checks. It covers the two composer notes. It also checks that the member page does not say that visitors read replies.

### VanceHubClub article prompt settings — `inc/hub-article.php`

The "Try this now" prompt is a tool link in the text of each article. It shows only on articles that use
the VanceHubClub article layout (`vance_hub_articles`). Its settings sit in section 7, "Articles and
Self-Assessment", of the VanceHubClub panel.

- **The switch.** `vance_hub_article_prompt`, labelled "Show the Try this now prompt", default on, priority 12.
  Off: no article shows the prompt. The sidebar cards and the rest of the article layout do not change.
- **The position.** `vance_hub_article_prompt_after`, priority 14. Use a number from 1 to 10. The default is 2.
  A value that is not a number gives 2. A number outside 1 to 10 gives the nearest value in that range.
  - The prompt goes after the saved paragraph number, when the article has at least that number plus 2
    top-level paragraphs. With the default, an article with four or more paragraphs gets the prompt after
    paragraph 2.
  - An article with fewer paragraphs gets the prompt at the end of the text.
  - A top-level paragraph is a `<p>` that is a direct child of the text. A paragraph inside a list, a quote,
    a figure or a block does not count.
- **The tool for each section.** The Customizer shows one "Prompt tool" select for each top-level category
  that has at least one post in it or in one of its sub-categories. A category with no post at any level
  has no select (`vance_hub_article_keep_top_category()`). The selects
  sit at priorities 30, 32, 34 and so on, in name order. Each select
  is saved in `vance_hub_aprompt_tool_<slug>`, where `<slug>` is the category slug after `sanitize_key()`.

  | Value | Label | Tool |
  |---|---|---|
  | `auto` | Automatic (default) | The built-in rule. See below. |
  | `survey` | Self-Assessment | The Gastro Health Survey |
  | `recipes` | Meal planner | The recipe planner |
  | `nutrition` | Nutrition check | The malnutrition check |
  | `discounts` | Discounts | The discounts page |
  | `game` | Daily Calm game | The Daily Calm game at `/play/?utm_source=article`. Chosen here only. The automatic rule never picks it. |
  | `none` | No prompt | No prompt for these articles |

  - A choice applies to the articles in its section and in that section's sub-categories. A sub-category
    has no select of its own.
  - An article in two sections uses the first section, in name order, that has a choice other than
    Automatic.
  - Automatic keeps the built-in rule. Articles in `food-nutrition`, `nutrition-diet` or `gastro-recipes`,
    and their sub-categories, get the meal planner. Every other article gets Self-Assessment. The rule is
    `vance_hub_article_tool_map()`.
- **What the prompt prints.** Each prompt has a picture, a title, a text and a button. The button links to
  the tool.
  - Self-Assessment and meal planner: fixed wording in `vance_hub_article_prompt_copy()`.
  - Nutrition check and Discounts: the title and the description of the tool in `vance_hub_tools()`
    (`inc/hub-layout.php`). The button text and the picture are the tool's own.
- **The sidebar does not follow the choice.** The tools card in the article sidebar uses the built-in rule.
  It does not follow the per-section choice.
- **Where the prompt does not appear.** The filter adds the prompt to the article page only. It does not
  add it to feeds, the REST API, excerpts, the VANCE-Ai sources, the citation checker, the schema, a
  password-protected article or a Patient Downloads handout. The stored text of an article does not change.
- **Back it out.** To hide the prompt on every article, turn off the switch. To remove the whole article
  layout, delete the `require_once` line for `inc/hub-article.php` in `functions.php`.
- **Tests.** Run `cd tests && php hub-article-prompt.test.php`. It exits 2 when it cannot find the stub
  block in `tests/hub-layout.test.php`. It exits 1 when a check fails.

### Popups — `inc/hub-popups.php`

Four popups exist. Visitors who are not signed in can see three: the VANCE-Ai popup, the guide popup and the save popup. Signed-in members see the member popup. The member popup names the first step the member has not done. It shows the step name only. It never shows an answer, a score or a result. The guide popup and the save popup are described under "Guide and save popups" below.

- **The shared rule.** `assets/js/vance-popups.js` opens at most one popup per page view. It waits for the first scroll, the cookie choice and 1.4 seconds. Then it opens the armed popup with the lowest priority number that may show. The member popup has priority 10. The VANCE-Ai popup has priority 20. The guide popup has priority 30. The save popup has priority 40. No popup opens while the VANCE-Ai chat is open or another full-screen site modal is on screen. The member popup and the save popup also wait while the reader types.
- **Triggers.** `VancePopups.arm()` takes an optional `when`. The default, `scroll`, makes the popup ready after the first scroll. `depth` makes it ready when half of the element named in `depthOf` is above the bottom of the screen. `exit` makes it ready when the mouse leaves through the top of the window, 5 seconds or more after the page loads. An exit does not wait for the first scroll or the 1.4 second delay. Before the first scroll, only an `exit` popup can open. The cookie choice still comes first.
- **Turns.** The popup that showed last steps aside when another popup on the page may open. It steps aside for 7 days at most. Without this rule, a popup with a low priority number and a short frequency would open every time, and the others would never open. The 7-day limit stops one popup from waiting for another that never comes. The other popup can still wait for the reader (half of the article, the mouse), so some page views show no popup. This is on purpose. The record is kept per browser, under `vancePopupLast`. The welcome popup after sign-up never steps aside.
- **Add a popup.** Call `VancePopups.arm()` with `id`, `priority`, `allowed` (a function that applies the popup's own frequency), `show` (a function that opens it) and, if needed, `when`, `depthOf`, `ignoreRest: true` and `preview: true` (stores no showing). Do not call `show()` yourself. The `id` is stored as the last popup this browser saw, so give it a unique name. A popup that registers after the first scroll opens on the next scroll, if no popup has opened in this page view.
- **Rest time and frequency.** After one popup opens, a different popup waits for the rest time, `vance_popup_rest_hours`. The same popup does not wait for the rest time. Its own frequency decides when it returns. The member popup uses `vance_member_popup_frequency`. The VANCE-Ai popup uses `vance_askai_intro_frequency`.
- **The welcome exception.** The member popup with the welcome line skips the rest time. It shows once, to a member who joined in the last seven days, has never seen the popup, and still has the Self-Assessment as the next step.
- **Who sees the member popup.** A signed-in member, when `vance_member_popup` is on, the page passes `vance_member_popup_page_ok()`, the frequency allows it, and a next step exists whose link is not the current page. It never shows on a 404 or in a tool embed.
- **Where it shows.** `vance_member_popup_where` has two values. `articles` (default) means articles only. The VANCE-Ai popup also shows on ordinary pages, because `vance_ai_source_post_types()` includes `page`. `all` means every page except the dashboard, `login` and `ask-ai`.
- **How it opens.** The member popup is a native `<dialog>` that `vance-popups.js` opens with `showModal()`. The browser centres it, keeps the focus in it, closes it on Escape and puts it above every other layer. It does not open while the focus is in a field, a list or an embedded frame, and it records nothing then. The burst (a ring and 20 sparks) is CSS only, in `vance-popups.css`. A member who asks their device for less motion gets no burst.
- **Settings.** All popup settings are in the Customizer section "Popups", in the panel "Website Functions". The order is: the rest time, the member popup, the visitor popup, the guide popup, then the save popup. The 18 visitor popup controls (`vance_askai_intro_*`, labelled "Visitor popup: ...") are registered in `functions.php`. The other five are registered in `inc/hub-popups.php`. The 12 guide and save popup controls are registered in `inc/visitor-popups.php`. Their settings are listed under "Guide and save popups" below:

  | Setting | Default | Meaning |
  |---|---|---|
  | `vance_member_popup` | off | Show the member popup |
  | `vance_member_popup_where` | `articles` | `articles` or `all` |
  | `vance_member_popup_frequency` | `weekly` | `daily`, `weekly` or `monthly` |
  | `vance_member_popup_welcome` | empty | Welcome line. Empty uses "Welcome to the Hub. Start here." |
  | `vance_popup_rest_hours` | 24 | Rest time, 0 to 168 hours |

- **Storage.** After a showing, the browser posts the action `vance_member_popup_seen` with the nonce action `vance_member_popup`. The server writes its own time to user meta `_vance_member_popup_seen`. The request sends no time. The browser also keeps the last popup in local storage under `vancePopupLast`: the popup id, the time and, for the member popup, a short hashed member key. The key lets two members share one browser. It is not the user id. The guide popup and the save popup keep their own records under `vanceGuidePopup` and `vanceSavePopup`.
- **Page cache.** A page that holds the member popup sends no-cache headers, sets `DONOTCACHEPAGE` and tells LiteSpeed not to store it. The markup names one member's next step. `vance_member_popup_setup()` runs on `template_redirect` for this reason. Do not move it to `wp_enqueue_scripts`: the page has already started to print there.
- **Next step.** The member popup uses the same next-step logic as the member dashboard: `vance_hub_dashboard_progress()`, `vance_hub_dashboard_next_step()` and `vance_hub_dashboard_steps()`.
- **Retired settings.** The seven `vance_askai_intro_loggedin_*` settings (`enable`, `image`, `title`, `subtitle`, `lead`, `cta`, `cta2`) stay registered with no control. Nothing reads them. They stay so that a saved value is not lost.
- **Back it out.** One line is not enough. Remove the `require_once` for `inc/hub-popups.php` in `functions.php`, and change the `vance_popup_rest_hours()` call in the `wp_localize_script` for `vance-popups` (about line 1530). Without the require, that call is a fatal error. `vance-askai.js` depends on the `vance-popups` script (about line 1534). If you remove that script, the VANCE-Ai intro does not arm and never opens. The visitor popup controls also need a new `section`, because `inc/hub-popups.php` registers the Popups section.
- **Tests.** Run `cd tests && node hub-popups.test.js` for the browser rule. Run `cd tests && php hub-popups.test.php` for the PHP side. Each exits 1 when a check fails. On 2026-12-17 they gave 123 and 157 checks. The tests for the guide and save popups are listed under "Guide and save popups" below.

#### Guide and save popups — `inc/visitor-popups.php`

Two more popups for visitors who are not signed in. Both show on articles only, and both are off by default. Neither shows on a Patient Downloads article, which is one with `_vpd_pdf_file`. The markup is printed in `inc/visitor-popups.php`. The script is `assets/js/vance-visitor-popups.js`. The styles are `assets/css/vance-visitor-popups.css`. `assets/js/vance-popups.js` decides when each one opens.

- **Guide popup.** A card at the edge of the screen, not a dialog. It does not take the focus. It has priority 30. It is ready when half of the article is above the bottom of the screen. After a showing, it waits for the frequency. After a successful send, it does not show again in that browser for that guide.
- **The guide.** `vance_guide_popup_guide` holds one post id. The Customizer list shows up to 100 published posts that have `_vpd_pdf_file`, sorted by title. A post is a guide only when it is published, has no password, and its PDF exists in `assets/downloads/`. No guide means no guide popup. The save popup is not affected.
- **Save popup.** A native dialog with priority 40. It is ready when the mouse leaves through the top of the window, 5 seconds or more after the page loads. It shows on desktop only: a window at least 1024 px wide, with a hover-capable fine pointer.
- **Save popup buttons.** The sign-up button goes to `/login/?tab=signup&redirect_to=` plus the article address. "I have an account" goes to `/login/?redirect_to=` plus the article address. Both store the article id and the time in `sessionStorage`, under `vanceSaveAfterJoin`. When the reader comes back signed in, in the same tab, within one hour, `single.php` clicks the article's save button once. It removes the key when the article id matches. It leaves the key in place when the page has no save button, or when the key is for another article. "No thanks" and the close button store nothing. In the Customizer preview, the buttons store nothing.
- **Guide and save settings.**

  | Setting | Default | Meaning |
  |---|---|---|
  | `vance_guide_popup` | off | Show the guide popup |
  | `vance_guide_popup_guide` | 0 (none) | Post id of the guide |
  | `vance_guide_popup_frequency` | `monthly` | `weekly` (7 days) or `monthly` (30 days) |
  | `vance_guide_popup_title`, `_text`, `_button`, `_agree` | built-in text | Heading, text, button, and the words next to the updates box. Blank uses the built-in text. |
  | `vance_save_popup` | off | Show the save popup |
  | `vance_save_popup_frequency` | `monthly` | `weekly` (7 days) or `monthly` (30 days) |
  | `vance_save_popup_title`, `_text`, `_button` | built-in text | Heading, text, button. Blank uses the built-in text. |

- **What happens to the address.** The guide request runs in this order:
  1. The honeypot field `website` drops a filled request silently. Then the limits below apply.
  2. `wp_mail()` sends the guide as plain text. The email holds the guide title, the PDF link and the article link. Nothing from the request is in it.
  3. Only when the reader ticked the updates box: the agreement is recorded, then FluentCRM gets the address. The contact is created with status `pending`, the tag `guide-request` and the list `Guide Requests`. Then `sendDoubleOptinEmail()` sends the confirmation. FluentCRM does not send that email by itself. The reader gets no updates until they confirm.
  An existing contact that is not pending is not changed. The tag is neutral on purpose. It never names the guide, because a tag such as a condition would say something about a person's health. Without FluentCRM, the guide is sent and the agreement is recorded, but no contact is made and no confirmation email is sent. A FluentCRM error goes to the PHP error log only.
- **Limits.**
  - Per IP: 5 requests in 15 minutes, from `vance_rate_limit()` with the key `guide_popup`. Above that, the reply is an error.
  - Per address: 2 guide emails a day. Above that, the reply still says "Thank you", but no guide is sent. A reader who ticks the updates box for the first time is still recorded and asked to confirm. A failed send does not count.
  - All addresses: 300 guide emails a day. Above that, the reply is an error with status 503.
  - A day is a UTC date. `vance_guide_counter()` puts the date in the counter name. Do not count on the expiry alone: each count moves it on, so under steady traffic it never comes.
- **Agreement record.** One option for each address, `vance_guide_consent_<md5 of the lower-case address>`, with the address, the time and the exact words. A repeat with the same words keeps the first time. The address is not confirmed at that moment: FluentCRM holds the confirmation. The privacy exporter `vance-guide-popup` shows the record. The eraser `vance-guide-popup` deletes it. The eraser does not delete the FluentCRM contact, but it tells the administrator when one exists.
- **Page cache.** The popup markup holds no nonce, and it is the same for every visitor. Before a send, the script calls `vance_refresh_auth_nonces`. It uses the `guide` nonce, for the action `vance_guide_request`. If the updates box is ticked, the script also sends the wording id it saw. A different wording gives a 409 error, so an old page cannot agree to new words. The script always sends the guide id. A different guide gives a 409 error too.
- **Browser keys.** Local storage: `vanceGuidePopup` (the time, and the guide id after a send), `vanceSavePopup` (the time), and `vancePopupLast` (the last popup). Session storage: `vanceSaveAfterJoin`.
- **Before you turn the guide popup on.** Do all three:
  1. The privacy policy must cover the guide emails and the optional updates.
  2. The wording of the updates box, `vance_guide_popup_agree`, must be approved. The built-in text is in `vance_visitor_popup_texts()`. Each agreement keeps the words it was given.
  3. FluentCRM must have its double opt-in email set up. Without it, the confirmation email is not sent.
- **Back it out.** Remove the `require_once` for `inc/visitor-popups.php` in `functions.php`. The controls, the markup, the script, the AJAX handler and the privacy exporter and eraser all go with it. Saved values stay in the database. Answer any open privacy request for the `vance_guide_consent_` options before you remove the require. The `guide` nonce in `vance_refresh_auth_nonces()` and the `vanceSaveAfterJoin` block in `single.php` do nothing once the popups are gone.
- **Tests.** Run `cd tests && php visitor-popups.test.php` (209 checks) for the PHP side. Run `cd tests && node visitor-popups.test.js` (96 checks) for the browser side. Run `cd tests && node hub-popups.test.js` and `cd tests && php hub-popups.test.php` for the shared rule. On 2026-12-17 these were the counts.

## Customizer structure: one map decides where everything sits

Panels, sections and controls are still registered where they always were:
`functions.php`, `customizer-pages.php`, `inc/customizer-gi-health.php`,
`inc/dashboard-features.php`, `inc/page-hero-spotlight.php`,
`inc/hero-mobile.php`, and the `vhh-annotations` plugin. `inc/customizer-structure.php`
runs after all of that, on `customize_register` at priority 999 (after every
registration hook in the theme, which top out at 30, and after the plugin's),
and rewrites three things on every section it names: which panel it sits in,
its title, and its order. The `title` and `panel` args written at registration
are no longer what the admin sees. If you're hunting for why a panel says
something different from its `add_panel()` call, this file is why.

WordPress has no nested panels, so the seven silos read as a title prefix plus
a priority band:

| Silo | Priority band |
|---|---|
| Site | 10-19 |
| Home | 20-29 |
| Content | 30-39 |
| Section | 40-49 |
| Pages | 50-59 |
| Members | 60 |
| Website Functions | 70 |

The map names 24 theme panels. The VanceHubClub panel is not in the map, so the
Customizer has 25 theme panels in total. See "VanceHubClub panel" below.

To move, rename or reorder a section, edit the map in this file, not the
`add_section()` call at its point of registration; the map wins regardless of
what the registration call says. To add a new section, register it as usual
and then add it to the map, otherwise it appears wherever its own `panel` arg
puts it, silently outside the intended silo.

Never change a setting id as part of reorganising. Settings are `theme_mods`
keyed by setting id alone, so moving a section between panels or retitling it
is free, but renaming a setting orphans the value a user already saved.
Section ids stay fixed for the same reason plus one more: several families
build their setting keys from the same variable they use as the section id
(`vance_gi_cond_*`, `vance_kb_cat_*`, `vance_dash_feature_*`,
`vance_cat_promo_sec_*`), and `vance_page_hero_spotlight_config()` names
sections and panels by id too.

The apply step also removes any `vance_`-prefixed section left with no
controls, and any `vance_`-prefixed panel left with no sections. That's how
the old "Hero Overlays" panel disappears once its three overlay sliders move
into the hero sections they darken.

Hero section naming follows one rule everywhere: "Hero (classic) + design
switch" comes before "Hero (spotlight)", in that order. The classic section is
the one holding the design toggle, the same section named as `style_section`
in that page's spotlight config.

Backing the whole thing out is deleting the one `require` line in
`functions.php`.

**Tests:** `php tests/customizer-structure.test.php` (plain PHP, no WordPress
required). It includes a source-level guard that fails if the map names a
section id that none of the registration files actually produce, because
`apply()` silently skips an id it can't find, so a typo here fails quietly in
the admin and needs a static check to catch it instead.

**Verifying against the live tree without deploying:** the Customizer manager
can be built under WP-CLI's `eval-file`, but the theme only defines its custom
control classes when `WP_Customize_Control` exists at theme load time, so the
`eval-file` run needs a `--require` prelude that loads
`wp-includes/class-wp-customize-{setting,panel,section,control}.php` on
`plugins_loaded`, and core's `register_controls()` has to be called by hand
before firing `do_action('customize_register')`. This is a known trap, not a
recipe: the scripts that did this were session scratch files, not anything
kept in the repo.

### VanceHubClub panel (`vance_hub_panel`)

The VanceHubClub panel is not in the structure map. Its id is the constant
`VANCE_HUB_CUSTOMIZER_PANEL`. It sits at priority 1, above the seven silos.

The sections and the 13 switch labels are named in one place: `vance_hub_customizer_sections()`
and `vance_hub_customizer_switches()` in `inc/hub-layout.php`. The Vance Club Layout admin
screen (`inc/hub-admin.php`) reads the same two lists, so the screen and the Customizer use the
same words.

| Section priority | Section id | Title |
|---|---|---|
| 10 | `vance_home_layout` | 1. On or off |
| 20 | `vance_hub_sec_home` | 2. Home page: blocks and counts |
| 30 | `vance_hub_sec_home_text` | 3. Home page: text |
| 40 | `vance_hub_sec_home_tools` | 4. Home page: tool cards |
| 50 | `vance_hub_sec_home_tiles` | 5. Home page: member tiles |
| 60 | `vance_hub_sec_header` | 6. Header and member bar |
| 70 | `vance_hub_sec_pages` | 7. Articles and Self-Assessment |
| 80 | `vance_hub_sec_dashboard` | 8. Member dashboard |
| 90 | `vance_hub_sec_dashboard_text` | 9. Member dashboard: text |
| 100 | `vance_hub_sec_community` | 10. Community |
| 110 | `vance_hub_sec_checkin` | 11. Daily check-in (health data) |
| 120 | `vance_hub_sec_flare` | 12. Flare plan (health data) |

Section 6, "Header and member bar", holds these controls, in screen order:

- the header switch (priority 10, `vance_hub_header`, registered in `inc/hub-header.php`);
- the member bar switch (15, `vance_hub_member_bar`);
- "Show the member total from this number" (20, `vance_hub_member_min`);
- the Founding Member deadline (30, `vance_hub_founding_deadline`);
- the four header texts (40 to 70);
- the three header links (80 to 100);
- the five member bar texts (110 to 150);
- the three brand colours (160 to 180).

The numbers in the titles come from the position in `vance_hub_customizer_sections()`. A section
that moves gets a new number. Do not type a section number into text. Use
`vance_hub_customizer_section_number( 'vance_hub_sec_flare' )` and put the result in a `%d`
placeholder, as the go-live field and the flare plan description do.

Section 1 keeps the id `vance_home_layout`, which is also the id of the master setting. Its section
description is "The master switch for all of VanceHubClub." Its main control is "Site layout", a radio
with three choices:

- "Classic (VanceHealthHub)" (`classic`, the default): every VanceHubClub part is off.
- "VanceHubClub for members only" (`members`): logged-in members see VanceHubClub and visitors see the
  classic layout.
- "VanceHubClub" (`hub`): every part is on for everyone, unless you turn that part off in its own switch.

Section 1 also holds the go-live date field. See "Scheduled go-live" above and "Staged rollout" below.

The section counts in the panel are 157 settings, 163 controls and 12 sections. Of the 163 controls, nine
are "Reset this section" buttons. There are 13 switches. The totals come from `tests/hub-customizer.test.php`.

Rules for this panel:

- Never change a setting id. A renamed id orphans the value a user already saved.
- To move, rename or retitle a section, or to move or relabel a switch, edit
  `inc/hub-layout.php`. Do not edit the structure map for this panel. Other controls set
  their own section in the file that registers them. For example, the flare controls are
  registered in `vance_hub_flare_plan_customize()` in `inc/hub-flare-plan.php`. The home page
  block order, counts and texts (sections 2 to 4) are registered in `inc/hub-home-settings.php`.
  The member tiles (section 5) are registered in `inc/hub-layout.php`. The go-live field
  (section 1) is registered in `inc/hub-golive.php`. The hero photo (section 2), the member bar
  texts and the header controls (section 6) and the dashboard text (section 9) are registered in
  `inc/hub-look-settings.php`. The brand colours (section 6) are registered in `inc/hub-brand.php`.
- `inc/customizer-structure.php` does not manage this panel. Its clean-up step at the end
  still runs over every `vance_` section and panel, and it removes one that has no controls
  or no sections.
- One control has an `active_callback`: `vance_hub_customizer_dashboard_home_on()`, on
  "Use the VanceHubClub look on every tab" (`vance_hub_dashboard_tabs`). The control shows
  only while "Use the VanceHubClub dashboard home" (`vance_hub_show_dashboard`) is on. With no
  such setting, the control shows.

**Tests:** `php tests/hub-customizer.test.php`. It needs no WordPress. It exits 1 when any
check fails.

### Staged rollout: VanceHubClub for members only — `inc/hub-layout.php`

The Site layout value `members` shows VanceHubClub to logged-in members. It shows the classic layout to
visitors. Use it to test VanceHubClub on real members before everyone sees it. This state has not been
used on the live site yet.

- **The three saved values.** The Site layout (`vance_home_layout`) is `classic`, `members` or `hub`.
  Any other stored value reads as `classic`.
- **Two readers, two jobs.**
  - `vance_hub_saved_layout()` returns the saved value. The admin screen "Vance Club Layout"
    (`inc/hub-admin.php`) and the go-live run (`inc/hub-golive.php`) read it. The go-live run treats
    `members` as classic, so at the go-live time the site changes to `hub` for everyone.
  - `vance_hub_effective_layout()` returns `hub` or `classic` for the current viewer. The master switch
    (`vance_hub_master_on()`), each part's gate (`vance_hub_switch_on()`) and the home page test
    (`vance_hub_layout_active()`) read it.
  - Rule: a new part must go through `vance_hub_switch_on()` or `vance_hub_layout_active()`. Never read
    `vance_home_layout` directly. A direct read ignores the logged-in rule and the preview.
- **The preview address.** `?vhh_layout=` accepts `hub` and `classic` only. Only a user with
  `edit_theme_options` can use it. A visitor's value is ignored, and `members` in an address is ignored.
  To see the visitor view as an administrator, add `?vhh_layout=classic` to a page address.
- **Go-live with `members`.** Set the Site layout to "VanceHubClub for members only" and set a go-live
  time. At that time the layout becomes `hub` for everyone. See "Scheduled go-live" above.
- **What a visitor sees at `/community/`.** A visitor gets "page not found" (HTTP 404), because a visitor
  gets the classic layout. A logged-in member gets the Community page. The Community switch
  (`vance_hub_community`) must also be on.
- **Staff.** Staff accounts are logged in, so staff see VanceHubClub in this state.
- **The health-data switches.** The daily check-in and the flare plan keep their own saved values when the
  Site layout changes. They also follow the layout. A member sees either one only when the layout is on for
  that member and its own switch is on. Both switches default to off.
- **Cache.** A visitor gets the classic home page, as before. A logged-in member can get a cached copy of a
  page from before a change. The theme does not purge the cache when the Site layout changes. After each
  change, purge the LiteSpeed Cache plugin cache and the Hostinger cache by hand. The theme sets no cache
  time for this, so this document does not give one.

### Reset this section — `inc/hub-reset.php`

Nine sections have a "Reset this section" button as their last control. The button sets every setting of
its section back to the default. It changes only the Customizer state. Nothing changes on the site until
you select Publish. To drop the change, select Close.

- **Which sections have a button.** Sections 2 to 10 have one. Sections 1, 11 and 12 do not. The reasons:
  - Section 1, "On or off": a reset would set the Site layout to classic and remove the go-live time. That
    turns VanceHubClub off for every visitor and member.
  - Section 11, "Daily check-in (health data)": the settings hold the consent text and the three questions.
    A reset would change the agreement text, so each member would have to agree again.
  - Section 12, "Flare plan (health data)": the settings hold the consent text and the urgent help text. A
    reset would change the agreement text. It would also clear the urgent help text, so the flare card
    would not show. A clinician must write that text.
- **Where the defaults come from.** When the Customizer loads, the code reads the live manager. For each
  reset section, it takes every control that has a setting, and it takes each setting's default. No list of
  setting ids is kept by hand. So a new control in a section is reset with no change to the code.
- **A new section.** A new section gets a button, unless its id is in `vance_hub_reset_excluded()` in
  `inc/hub-reset.php`. A new health-data section must go in that list. A bulk reset must never reach
  health data.
- **A setting with no control is not reset.** The three retired home page switches have no control. The
  administrator cannot see them, so the button does not change them.
- **The drag list and the colour field.** Section 2 has a drag list of home page blocks. After a reset, the
  list follows the default value: the ticked blocks move to the front in the order of the value
  (`assets/js/customizer-sortable.js`). The hex field of a colour control is also written again from the
  value (`assets/js/hub-customizer-reset.js`).
- **Not verified.** The core media control of the hero photo (section 2) and the notice that shows after a
  reset need a check in the live Customizer. The tests do not load either one.
- **Tests.** The section B tests are in `tests/hub-rollout-reset.test.php`. Run
  `cd tests && php hub-rollout-reset.test.php`. It exits 1 when a check fails.

## Local-only helpers (in `LOCAL/`, gitignored)
- `vance_rebrand.py` — text rebrand transformer (round 1)
- `vance_color_swap.py` — orange → teal palette swap
- `vance_ai_rename.py` — chatbot VanceAI → AI rename (round 2)
- `check*.py`, `sanitize_php.py`, `recover.py`, `update_customizer.py` — PHP lint/sanity helpers

These are kept on disk but never committed or deployed. Re-run them on the React source trees in `temp_calc/` and `temp_malnutrition_calc/` before rebuilding the tool bundles (see constraint 7 above).
