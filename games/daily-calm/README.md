# Daily Calm

Daily Calm is the maze game at `/play/` on vancehealthhub.co.uk. Every day has one maze, the same for every player. The player clears the maze, keeps a streak, and sends a friend a challenge. The game has 30 levels. A new level opens on each new day of play.

The game does not ask a health question and does not store health data. It never reads or writes `_sla_` keys.

This folder holds the game. The server side is in the theme:

| Part | Path |
|---|---|
| Game source (React, Vite) | `games/daily-calm/src/` |
| Built game, served in the `/play/` frame | `wp-content/themes/vance-health-hub/assets/games/pacman-vance/` |
| Page template for `/play/` | `wp-content/themes/vance-health-hub/page-play.php` |
| Recipe reward, funnel counts, Tools page | `wp-content/themes/vance-health-hub/inc/daily-calm.php` |
| B-Vance waitlist, saved points, tiers | `wp-content/themes/vance-health-hub/inc/daily-calm-rewards.php` |
| Hub card in My Hub (Home tab) | `inc/daily-calm-rewards.php`, function `vance_dc_dashboard_card()`, printed by `page-dashboard.php` |
| Popup card for visitors who are not signed in | `inc/daily-calm-popup.php` and `assets/js/daily-calm-popup.js` |
| Article prompt choice "Daily Calm game" | `inc/hub-article.php` |

The game is in one place. `functions.php` loads the three PHP files. The two Daily Calm files load after `inc/waitlist.php`, and the popup file loads after them.

## Where the game appears

The game has three entry points on the site. Each one sends its own `utm_source` value, so the Tools page counts them apart.

| Where | Who sees it | Switch or setting | `utm_source` |
|---|---|---|---|
| Popup card | Visitors who are not signed in, on allowed pages | Tools > Daily Calm, popup switch (off by default) | `popup` |
| Hub card | Every signed-in member with an email address | Tools > Daily Calm, Hub card switch (off by default) | `hub` |
| Article prompt | Readers of articles with the VanceHubClub layout | Customizer, prompt tool "Daily Calm game" | `article` |

### Popup card

The popup is a small card at the bottom left of the screen. It says "Can you clear today's maze?". It has a "Play now" button and a "Not now" button.

- **Switch:** Tools > Daily Calm, "Show the popup to visitors who are not signed in (home page, articles, categories and recipes)". It saves the option `vance_dc_popup_on`. Only the stored value `'1'` turns it on. Any other value keeps it off.
- **Who never sees it:** signed-in users, and the Customizer preview.
- **Allow list:** The card shows only on these pages. The check is `vance_dc_popup_here()` in `inc/daily-calm-popup.php`.
  - the home page;
  - a single post;
  - a single recipe;
  - a category archive;
  - the page with the slug `gastro-meal-planner`.

  Every other page stays quiet. That includes other pages, attachments, tag and search pages, and other post types. A new page type needs an entry in `vance_dc_popup_here()` before the card shows there.
- **When it shows:** `assets/js/daily-calm-popup.js` registers the card with the site popup scheduler, `assets/js/vance-popups.js`. The card opens after the cookie choice, when half the page has been on screen. The scheduler opens one popup on each page view, so another site popup can take the turn. The card shows once in 7 days in each browser. The script stores the time of the last showing under the browser key `vance_dc_pop`. Without browser storage, the card never shows. It does not show inside a tool window. When you change the switch, WordPress clears the LiteSpeed page cache. Clear the Hostinger cache by hand.
- **Closing:** "Not now" or the Escape key hides the card. A closed card does not come back for 7 days.
- **Data:** The popup sends no request to the server. Its only stored value is the browser time.

### Hub card

- **Switch:** Tools > Daily Calm, "Show the Daily Calm card in My Hub to every member". It saves the option `vance_dc_hubcard_on`. The default is off.
- **Where:** The Home tab of the member dashboard. `page-dashboard.php` calls `vance_dc_dashboard_card()`.
- **Switch on:** Every signed-in member with an email address sees the card. It says "A free daily maze game with 30 levels. A new maze each day." Its button, "Play today's level", goes to `/play/?utm_source=hub`.
- **Switch off:** A member sees the card only when the waitlist switch is on, and that member has joined from the game with a verified email address. The email address must also be unchanged since the member joined. That card shows points, level, tier, friends joined and the friend link. It has the same play button.
- **No email address:** A signed-in user with no email address sees no card.

### Article prompt: Daily Calm game

- **Where to set it:** Customizer, VanceHubClub panel, section 7 "Articles and Self-Assessment". Each top-level category has a "Prompt tool" select. Choose "Daily Calm game". The choice is saved as `vance_hub_aprompt_tool_<slug>`.
- **What the prompt shows:** The title "Can you clear today's maze?". The text "A free daily game with 30 levels. No account needed.". A "Play today's level" button that goes to `/play/?utm_source=article`. The prompt has no picture.
- **Never automatic:** The built-in rule in `vance_hub_article_tool_map()` never picks the game. An article gets the game only when a section has that choice. The article sidebar tools card does not list the game.
- **How the choice applies:** It works like the other choices. It covers the articles in its section and in that section's sub-categories. An article in two sections uses the first section, in name order, that has a choice other than Automatic.
- **Also needed:** The article layout switch and the "Show the Try this now prompt" switch must both be on.

### utm_source values

The three links add only `utm_source`. The page `page-play.php` passes the query string into the game frame. The game reads `utm_source` and sends it with each funnel event. The server keeps only lower-case letters, digits, `_`, `.` and `-`, up to 40 characters.

| Value | Link | Sent from |
|---|---|---|
| `popup` | `/play/?utm_source=popup` | Popup card, `inc/daily-calm-popup.php` |
| `article` | `/play/?utm_source=article` | Article prompt, `inc/hub-article.php` |
| `hub` | `/play/?utm_source=hub` | Hub card, `inc/daily-calm-rewards.php` |

Tools > Daily Calm shows counts by source for the last 7 and 30 UTC days. The three values appear as rows there. A day keeps 25 sources. A new source name after that counts as `other`.

## Levels

There are 30 levels. Level 1 is the first level a new player reaches. The level you reach does not depend on your score.

The board size, the number of chasers and the chaser speed depend on the level. These values come from `LEVEL_STEPS` in `games/daily-calm/src/state/logic.js`.

| Levels | Board (tiles, width × height) | Chasers | Chaser speed | Side paths |
|---|---|---|---|---|
| 1 to 3 | 9 × 11 | 1 | 0.70 | 6 |
| 4 to 7 | 11 × 13 | 1 | 0.85 | 6 |
| 8 to 12 | 11 × 13 | 2 | 0.85 | 6 |
| 13 to 17 | 13 × 15 | 2 | 0.95 | 6 |
| 18 to 22 | 15 × 17 | 3 | 0.95 | 6 |
| 23 to 27 | 15 × 17 | 3 | 1.05 | 5 |
| 28 to 30 | 17 × 19 | 4 | 1.05 | 2 |

- **Chaser speed** is a multiplier on the chasers' normal speed.
- **Side paths** are extra openings in the maze. Fewer side paths means more dead ends.
- **Board drawing:** on a board narrower than 15 tiles, the game draws the board larger. The zoom is 15 divided by the width, with a maximum of 1.45.

### How the level moves

- When you start a run, the game uses the level for today. If you have already played today, that is your current level. If not, it is your last level plus one, up to 30. A missed day does not set you back.
- The level goes up by at most one for each UTC day you play. Level 30 is the last level. After level 30, every new day stays on level 30.
- A challenge link with `lvl=N` plays level N. It does not change your own level.

### How the maze is made

The maze seed is `daily-calm-<YYYY-MM-DD>-L<level>`, using the UTC date. The same seed gives the same maze for every player. The maze generator is in `games/daily-calm/src/game/maze.js`.

## Points and tiers

The game gives points for these events. The values come from `games/daily-calm/src/game/engine.js`.

| Event | Points |
|---|---|
| Dot | 10 |
| Gold capsule (also starts 20 seconds when chasers can be caught) | 50 |
| Chaser caught | 200 |
| Maze cleared | 500 |
| First run of a UTC day (daily bonus) | 500 + 100 × the streak, up to 10 days. The maximum is 1,500. |

The daily bonus comes from `dailyBonus()` in `logic.js`. It applies only when you have not played yet that UTC day.

### Streak

The streak counts consecutive UTC days with at least one run. A missed day resets it to 1 when you play again.

### Tiers

Tiers show only when the waitlist is on. The thresholds are the same in `TIERS` in `logic.js` and in `vance_dc_tier()` in `inc/daily-calm-rewards.php`.

| Tier | Points from |
|---|---|
| Bronze | 2,000 |
| Silver | 10,000 |
| Gold | 25,000 |

A tier gives early access and a launch reward. The code promises no discount and no price. The waitlist text says joining is not an order.

### Server limits on points

The browser sends the score. The server limits what it adds, in `vance_dc_add_run()` in `inc/daily-calm-rewards.php`:

- At most 5,000 points count from one run. The daily bonus is added on top on the first run.
- At most 10,000 points count on one UTC day, bonus included.
- Only the first 20 runs of a UTC day add points. Later runs are saved but add nothing.

### Recipe reward (waitlist off)

When the waitlist is off, a player with 500 points sees "Get recipes by email". The number is `UNLOCK_POINTS` in `logic.js`. When the waitlist is on, this button does not show.

### Points you earned before joining

When you join the waitlist, the server keeps the points you earned before you joined. The browser sends them, so the server caps them at 9,999, below Silver. It also limits the level to the days since 22 December 2026. Runs you play before you press the confirm button are added to the waiting request.

## Challenge and friend links

### Challenge link

The end screen builds a share link with `challengeUrl()` in `logic.js`:

```
https://vancehealthhub.co.uk/play/?utm_source=share&utm_medium=game&seed=2026-12-22&lvl=5&friend=ABCD1234&beat=4200
```

| Parameter | Meaning | Rule |
|---|---|---|
| `seed` | The day of the maze | A date on or before today. A later date or a bad value uses today. |
| `lvl` | The level to play | 1 to 30. Any other value is ignored. |
| `beat` | The score to beat | A whole number from 1 to 99,999. The end screen then says "You beat ..." or how many points are still needed. |
| `friend` | The friend code | Up to 8 characters. Only A to Z and 0 to 9 are kept. |
| `utm_source` or `partner` | The traffic source | Only a to z, 0 to 9, `_`, `.` and `-` are kept. Up to 40 characters. The default in the share link is `share`. |

The share text uses `shareText()`. It shows the level, the score, the streak, a progress grid and the link. On a phone with the Web Share API, the button opens the share sheet. Otherwise the text is copied to the clipboard. The "Download card" button saves a PNG.

### Friend link

A player who joins the waitlist gets a friend code. The code is 8 characters, A to Z and 0 to 9. The friend link is `/play/?friend=<CODE>`. The Hub card (see "Hub card" above) shows this link to a verified member who has joined. It needs the waitlist switch on. The card is in `vance_dc_dashboard_card()`.

When a new person joins from a friend link:

- The friend gets 1,000 points and one more friend on the count. Each new person counts once.
- The friend gets no credit when the new person has the same inbox as the friend. The check removes dots and `+` tags from Gmail addresses first.
- The friend gets no credit after 30 friends.
- The friend gets no credit for a code the server does not know.
- An address that joins again gets no second credit.

### Links to the Hub

The end screen links to three Hub pages. Each link adds `utm_source=daily-calm`, `utm_medium=game` and a `utm_content` value. The pages are:

| Path | `utm_content` |
|---|---|
| `/gastro-health-survey/` | `survey` |
| `/gastro-meal-planner/` | `recipes` |
| `/gastro-health-explained/` | `explained` |

The two sign-up forms also link to `/privacy-policy/` with `utm_content=privacy`.

## REST routes

All routes are under `/wp-json/vance-health/v1/game/`. They are public, because players are not signed in. All routes except `GET /game/config` check the request origin. A request with an `Origin` header from another host is refused. A request with no `Origin` header is allowed.

Send JSON with `Content-Type: application/json`. The game does this in `games/daily-calm/src/state/api.js`.

### `POST /game/event`

Counts one funnel event.

- Body: `event` (one of the events below), `source` (optional traffic source).
- Returns `200` with `{"ok": true}`, even when the event is not counted.
- Counted events: `load`, `game_start`, `game_over`, `share_click`, `hub_click`, `reward_view`, `email_submit`.
- `email_confirm` is not accepted here. Only the confirm link counts it.
- Limit: 200 events for each IP address each hour.

### `GET /game/config`

Tells the game whether the waitlist is on.

- Returns `200` with `{"waitlist": true|false, "consent": "<text>"}`. `consent` is empty when the waitlist is off.

### `POST /game/subscribe`

Starts the recipe reward. It sends a confirm email. Nothing is stored for the address until the person presses the button in that email.

- Body: `email` (string), `consent` (JSON `true`), `source` (optional), `website` (honeypot, must be empty).
- Returns `200` with `{"message": "..."}`. The message is the same for a new and a known address.
- Also `200` with the same message and no email when the address was sent a confirm email in the last 10 minutes, or when the inbox has reached its daily limit. A filled-in `website` field also gets `200`, and nothing is done.
- `403` when the email reward is off, or the origin is another host.
- `422` when the email is not valid, or `consent` is not JSON `true`. The string `"true"` fails.
- `429` after 5 requests for each IP address in 15 minutes.
- `503` when the site has sent 300 confirm emails today.
- `500` when the mail server does not accept the email.

### `POST /game/join`

Starts the waitlist. It sends a confirm email.

- Body: `email`, `consent` (JSON `true`), `key` (32 lowercase hex characters, made in the browser), `level` (0 to 30), `points` (whole number), `friend` (optional friend code), `source` (optional), `website` (honeypot).
- Returns `200` with `{"message": "..."}`. As with `subscribe`, a limited address gets the same message and no email.
- `403` when the waitlist is off, or the origin is another host.
- `422` when the email, consent or key is not valid.
- `429`, `503` and `500` as for `subscribe`.

### `POST /game/save`

Saves a run for a joined player, or only reads the player's record.

- Body: `key` (the 32 hex characters from the browser). Optional `score` (a whole number) and `level` (0 to 30). Send `score` to save a run. Leave it out to read the record only.
- Returns `200` with `{"confirmed": false}` when the waitlist is off, the key is unknown, or the request is refused.
- Returns `200` with `{"confirmed": true, "points": 0, "level": 0, "friends": 0, "code": "ABCD1234"}` for a joined player. The response never includes the email address.
- Limit: 120 requests for each IP address each hour.

## Tools > Daily Calm

Open **Tools > Daily Calm** in the WordPress admin. The page needs the `manage_options` capability. The page shows:

- Counts for the last 7 and the last 30 UTC days. The counts are by traffic source and by event. No player is identified.
- The links to use for each channel: `tiktok`, `instagram`, `youtube`, `facebook`, `linkedin`, `qr-clinic` and `partner-name`. Each link is `/play/?utm_source=<name>`.
- The four switches below. Switches 1 and 2 are the email reward and the waitlist. Switches 3 and 4 are the popup and the Hub card.
- The number of players who joined, and the number of confirmed addresses on record.

Press **Save** to store the switches. The form uses the nonce `vance_dc_admin`.

### Switch 1: Accept email addresses for the recipe reward

- Option: `vance_dc_email_on`.
- Label: "Accept email addresses for the recipe reward".
- Default: on (the stored value is `'1'` when nothing is saved).
- Off: `/game/subscribe` returns `403` with "The email reward is closed for now." Nothing is sent.

### Switch 2: Show the waitlist, saved points and tiers

- Option: `vance_dc_waitlist_on`.
- Label: "Show the waitlist, saved points and tiers in the game and the Hub".
- Default: **off**. The admin page says: "Leave this off until the wording is cleared by legal and regulatory review."
- Off: `/game/config` returns `"waitlist": false`. `/game/join` returns `403`. `/game/save` returns `confirmed: false`. The game shows no waitlist, tier or friend text. The Hub card has no points part. It still shows when switch 4 is on.
- On: the game shows the waitlist button, the tiers, the friend link and the points saved on the server.

Do not turn on switch 2 until legal and regulatory review of the wording is complete.

### Switch 3: Popup for visitors who are not signed in

- Option: `vance_dc_popup_on`.
- Label: "Show the popup to visitors who are not signed in (home page, articles, categories and recipes)".
- Default: off. Only the stored value `'1'` turns it on.
- Behaviour: see "Popup card" under "Where the game appears".

### Switch 4: Hub card for every member

- Option: `vance_dc_hubcard_on`.
- Label: "Show the Daily Calm card in My Hub to every member".
- Default: off.
- Behaviour: see "Hub card" under "Where the game appears". This switch does not depend on the waitlist.

### Where the wording lives

The wording is in four places. Change them together, and raise the version when the wording changes.

| Wording | Where it lives | Version |
|---|---|---|
| Waitlist consent (the first sentence) | `vance_waitlist_consent_text()` in `wp-content/themes/vance-health-hub/inc/waitlist.php`. The game gets it from `/game/config`, so a change needs no rebuild. | `vance_waitlist_consent_version()` in the same file |
| Waitlist consent (the points sentence "Also save my Daily Calm points and level with my email address.") | `vance_dc_join_consent()` in `inc/daily-calm-rewards.php` | `vance_dc_join_version()`, currently `dc-join-draft-1` |
| Recipe reward consent | `vance_dc_consent_text()` in `inc/daily-calm.php`, marked DRAFT. Its version is `vance_dc_consent_version()`, currently `dc-draft-1`. | As stated |
| Recipe reward consent (shown to the player) | `CONSENT_TEXT` in `games/daily-calm/src/modals/RecipesModal.jsx`. This copy is built into the game, so a change needs `npm run build` and a commit of the output. | Keep equal to the PHP text |

The PHP copy of the recipe reward wording is marked DRAFT until legal review. Keep the PHP and the JSX copies equal.

## Stored data

### Browser (`localStorage`)

The key `vance_daily_calm_v2` holds: `totalPoints`, `best`, `lastPlayed`, `streak`, `level` and `key`. The `key` is a random 32-character value. It links the browser to its waitlist record. It is not the email address. The game also removes the old key `epavance_game_v1`, which once held a name and an email. The popup adds one more key, `vance_dc_pop`. It holds the time, in milliseconds, when the popup last showed. It holds no address and no player ID.

### WordPress options

| Option | Holds |
|---|---|
| `vance_dc_email_on` | Switch 1 (`'1'` or `'0'`) |
| `vance_dc_waitlist_on` | Switch 2 (`'1'` or `'0'`) |
| `vance_dc_popup_on` | Switch 3, the popup (`'1'` or `'0'`) |
| `vance_dc_hubcard_on` | Switch 4, the Hub card (`'1'` or `'0'`) |
| `vance_dc_stats` | Counts by UTC day, traffic source and event. No email and no player. |
| `vance_dc_consents` | Recipe reward records: `email`, `at`, `confirmed_at`, `version`, `source`, `stopped_at`. The newest 5,000 rows are kept. |
| `vance_waitlist_consents` | Waitlist records (shared with the waitlist code in `inc/waitlist.php`): `email`, `at`, `version`, `source`, `confirmed`. |
| `vance_dc_pl_<md5 of lower-case email>` | The player record: `email`, `code`, `points`, `level`, `friends`, `keys`, `streak`, `day`, `runs`, `today`, `joined`. |
| `vance_dc_key_<sha256 of key>` | The player ID for a browser key. |
| `vance_dc_code_<FRIEND CODE>` | The player ID for a friend code. |

The `keys` list in a player record holds the hashes of up to 5 browser keys. The oldest key drops off when a sixth is added.

### Transients

| Transient | Lifetime | Purpose |
|---|---|---|
| `vance_dc_p_<sha256 of token>` | 2 days | A pending recipe reward, waiting for the confirm button |
| `vance_dc_w_<sha256 of token>` | 2 days | A pending waitlist join, waiting for the confirm button |
| `vance_dc_q_<md5 of address>` | 10 minutes | Quiet period for the recipe reward. A repeat request in this time sends no email. |
| `vance_dc_mi_<day><md5 of inbox>` | 1 day | Confirm emails sent to one inbox today |
| `vance_dc_ms_<day>` | 1 day | Confirm emails sent by the site today |

### Confirm and stop links

- The confirm link is `/?vance_dc_confirm=<token>` for the recipe reward and `/?vance_dc_join=<token>` for the waitlist. Both need a button press. A mail scanner that opens the link does not confirm the address.
- The stop link in each recipe email is `/?vance_dc_stop=<email>&sig=<signature>`. The signature is an HMAC of the address with the WordPress `auth` salt. Pressing the button in the stop page sets `stopped_at` on the consent record. It also removes the FluentCRM list and tag, when FluentCRM is active.

### CRM (FluentCRM)

When FluentCRM is active, a confirmed recipe reward adds the contact to the list **Daily Calm** with the tag `game-daily-calm`. A confirmed waitlist join adds the contact to the list **B-Vance Waitlist** with the tags `waitlist-b-vance` and `game-daily-calm`. An existing contact keeps its status, so an earlier unsubscribe stands. If FluentCRM is not active, the code skips this step.

## Privacy export and erase

Both exporters and erasers are registered with WordPress privacy tools.

| Name | Exports | Erases |
|---|---|---|
| `vance-daily-calm` (Daily Calm recipe emails) | The consent record: agreed at, confirmed at, wording version, source, stopped at | The consent record for the address. Also clears the 10-minute quiet period. |
| `vance-daily-calm-rewards` (Daily Calm points) | The player record: joined, points, level, friends, friend code, last played | The player record, its browser keys and its friend code |

Known limits of the erase:

- Neither eraser changes the FluentCRM contact. Remove the contact in FluentCRM if the person asks for it.
- The waitlist consent rows in `vance_waitlist_consents` are read and cleared by `inc/waitlist.php`. This README does not describe that code.

## Limits

These values are in the code. Change them only in the code, with a test.

| Limit | Value | Where |
|---|---|---|
| Points counted from one run | 5,000 | `vance_dc_add_run()` |
| Points counted in one UTC day | 10,000, bonus included | `vance_dc_add_run()` |
| Runs that add points in one UTC day | 20 | `vance_dc_add_run()` |
| Friends credited to one player | 30 | `vance_dc_join_confirm()` |
| Browser keys for one player | 5 | `vance_dc_join_confirm()` |
| Confirm emails to one inbox | 3 each UTC day | `vance_dc_mail_blocked()` |
| Confirm emails from the site | 300 each UTC day | `vance_dc_mail_blocked()` |
| Confirm email to one address (recipe reward only) | 1 each 10 minutes | `vance_dc_rest_subscribe()` |
| Subscribe and join requests | 5 each 15 minutes for each IP address | `vance_rate_limit()` in `functions.php` |
| Confirm emails, both forms together | 10 a day for each IP address | `vance_rate_limit()` |
| Event requests | 200 each hour for each IP address | `vance_rate_limit()` |
| Save requests | 120 each hour for each IP address | `vance_rate_limit()` |
| Confirm link lifetime | 2 days | `set_transient()` calls |
| Recipe consent records kept | Newest 5,000 | `vance_dc_put_record()` |
| Funnel days kept | 120 | `vance_dc_add()` |
| Sources kept for one day | 25. Later new sources count as `other`. | `vance_dc_add()` |
| Recipes in the reward email | Up to 7 random published recipes | `vance_dc_recipes_email()` |
| Level | 1 to 30, one new level for each day | `levelFor()` and `vance_dc_add_run()` |

The rate limits use `vance_rate_limit()` from `functions.php`. If that function is missing, the code skips the rate limit.

The game uses UTC days for the maze, the streak, the daily cap and the funnel counts.

## Build and test

### Install and run

The game source is in `games/daily-calm`. It uses React 18.3.1, Vite 6.0.7 and `@vitejs/plugin-react` 4.3.4. The repo does not pin a Node version. Install the packages from that folder:

```
npm install
```

Start the Vite dev server:

```
npm run dev
```

The dev server has no WordPress behind it. Calls to `/game/` fail quietly there.

### Build

```
npm run build
```

This build writes to `wp-content/themes/vance-health-hub/assets/games/pacman-vance/` at the repo root. The path in `vite.config.js` is `../../wp-content/...`, relative to `games/daily-calm`. Vite sets `emptyOutDir: true`, so the build deletes the existing files in that folder first. Source maps are off. The base path is `./`.

The built files are in git. After you change `src/`, run the build and commit the output with your source change. A source change that is not built does not reach the live game.

### Test

JavaScript tests (run in `games/daily-calm`):

```
npm test
```

This runs `node --test`. The tests are in `games/daily-calm/tests/`.

PHP tests (run from the repo root, with PHP on the PATH):

```
php tests/daily-calm.test.php
php tests/daily-calm-rewards.test.php
php tests/daily-calm-popup.test.php
```

The three files are plain PHP. They load no WordPress. They exit with 1 when a check fails. The first two print a list of `KNOWN BUG` checks after their results. Those checks are not counted as failures. The file `tests/daily-calm.test.php` also checks that `page-play.php` passes the query string in the browser.

## Deploy

Merging to `main` deploys the theme to the live site, but only when the merge changes one of these paths:

- `wp-content/themes/vance-health-hub/**`
- `wp-content/plugins/vhh-annotations/**`
- `.github/workflows/deploy.yml`

The deploy workflow is `.github/workflows/deploy.yml`. It sends the committed files of the theme (`git archive HEAD`). It writes a backup on the server, then purges the object cache and the LiteSpeed cache when LiteSpeed is active. It also runs when you start it by hand.

Two cases follow from this:

- A merge that carries the built game in `assets/games/pacman-vance/` deploys the game.
- A merge that changes only `games/daily-calm/src/` does not deploy. The live game keeps the last built output until you run `npm run build`, commit the output and merge it.

The PHP files in `inc/` and `page-play.php` are in the theme path, so a merge that changes them deploys.

## Protection added on 22 December 2026

- Each confirm email is counted before it is sent, inside a database lock.
- Each form has its own limit of 300 emails a day. One IPv6 /64 network can cause 10 a day.
- The confirm page links a game only when the same browser asked, or when the person ticks the box.
- A confirmed consent record is never replaced.
- Each friend inbox counts once.
- Confirm links stop when the switch is off. An erase also removes waiting requests.

Known limits: the browser sends the score, so a player can fake it. A person with their own mail
domain can add many friend addresses. Do not give a tier anything of real value without a check.
