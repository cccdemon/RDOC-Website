# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Static website for **Raumdock (RDOC)** — a German-language gaming community. Its core is a Star Citizen org and Star Citizen is the main game; in World of Warcraft it plays as the guild **Sturmhammer Garde**, whose landing page `wow.raumdock.org` is a separate project and not part of this repo. Public site at `raumdock.org`. Plain HTML/CSS/vanilla JS (no build step, no package manager, no framework). It calls a thin PHP API that proxies Twitch, Discord, RSI and the Fleetplanner.

The financial sub-site at `financial.raumdock.org` is a separate project (`cc-financial`) and not part of this repo.

## Three-container split

The site is *not* served as one app. `docker-compose.yml` builds three images that sit behind an nginx reverse proxy:

| Container | Image | Serves | Source |
|---|---|---|---|
| `web` | `nginxinc/nginx-unprivileged:1.27-alpine` | `index.html`, `datenschutz.html`, `404.html`, `site.webmanifest`, `robots.txt`, `sitemap.xml` | `docker/web/Dockerfile` |
| `assets` | `nginxinc/nginx-unprivileged:1.27-alpine` | `/assets/*` (CSS, JS, images, fonts) | `docker/assets/Dockerfile` |
| `api` | `php:8.3-apache-bookworm` | `/api/*.php` | `docker/api/Dockerfile` |
| `proxy` | `nginx:1.27-alpine` | routes `/`, `/assets/`, `/api/` to the above; exposes `:8080` | `docker/proxy/nginx.conf` |

Important consequences:

- The `web` nginx config (`docker/web/nginx.conf`) **deliberately returns 404** for `/assets/` and `/api/` — those paths must be routed by the proxy. Don't "fix" this by copying assets into the web container.
- `web` serves pretty URLs (`try_files $uri $uri.html`), so `/datenschutz` works as well as `/datenschutz.html`.
- Each container has its own `/healthz` endpoint used by the Docker `HEALTHCHECK` and the Helm chart's probes.
- All containers `EXPOSE 8080` and run as non-root (apache uid 33, nginx-unprivileged uid 101) — required for Kubernetes `runAsNonRoot: true`. `readOnlyRootFilesystem` is `false` for all three (apache logs/PID; `api/cache/` for the RSI member cache).
- New HTML page ⇒ add it to the `COPY` line in `docker/web/Dockerfile`, otherwise it 404s in the container even though it exists in the repo.
- `.dockerignore` excludes the whole `docker/` directory and then re-admits the two configs that are `COPY`ed, via `!docker/web/nginx.conf` and `!docker/assets/nginx.conf`. **A new file under `docker/` that a Dockerfile copies needs its own `!` line** or the build fails with "file not found" (that was commit `2b76944`). `docker/proxy/nginx.conf` needs no exception — compose bind-mounts it, it is never baked.
- The `proxy` container exists only in `docker-compose.yml`. In Kubernetes there is no proxy pod: [helm/rdoc/templates/ingress.yaml](helm/rdoc/templates/ingress.yaml) does the same path split (`/assets` → assets Service, `/api` → api Service, `/` → web Service). A routing change must be made in **both** places.

## Run locally

```powershell
# Full stack on http://localhost:8080
docker compose up --build

# Rebuild only one component
docker compose up --build web
docker compose up --build assets
docker compose up --build api
```

Credentials for Twitch/Discord — either set them in the shell before `docker compose up`:

```powershell
$env:TWITCH_CLIENT_ID = "..."
$env:TWITCH_CLIENT_SECRET = "..."
$env:DISCORD_BOT_TOKEN = "..."
$env:DISCORD_GUILD_ID  = "..."
```

…or drop a non-web-accessible `api/.env` (KEY=VALUE per line). Every PHP entrypoint defines its own copy of `env_get()`, which checks env vars first, then `./api/.env`. `.env` is gitignored *and* `.dockerignore`'d — never bake it into an image.

There is **no build step, no test suite, no linter**. "Running" means `docker compose up`, or opening `index.html` directly in a browser when only touching HTML/CSS (API-backed sections then show their empty state).

## Deploy

**Production is an Uberspace webspace, not Kubernetes.** `raumdock.org` is served from a single
document root there and the files get there with `scp`. One server serves `/`, `/assets/` and
`/api/` together — the three-container split above exists only for local `docker compose`, and the
Helm chart is not what runs in production. When the user asks to publish, Claude deploys
through the WinSCP session saved on the workstation (details are in Claude's project memory, not
here, because this file is public) and verifies the live site afterwards. Without that request,
only prepare the files in the repo.

Files that must be copied after a change: the touched `*.html`, anything under `assets/`, anything
under `api/`. `api/.env` already lives on the space and carries the Twitch credentials — never
overwrite it from here.

**The whole repo is copied into the document root**, not just the files the site serves. `CLAUDE.md`,
`docker-compose.yml`, `helm/`, `.gitignore`, `plan.md`, `index.html-old` and the other historical
files are all reachable over HTTP (verified 2026-08-10). `api/.env` is the one exception — the
`<FilesMatch "^\.env">` rule below denies it, and it returns 403. **Write nothing sensitive into any
tracked file, this one included: it is a public URL.**

**The CSP header lives in `~/html/.htaccess` on the space and is not in this repo.** Same file also
sets `Referrer-Policy`, `X-Content-Type-Options`, `X-Frame-Options`, `Permissions-Policy`, the
`.env` deny rule, `ErrorDocument 404` and the `mod_expires` caching. It is strict, and it decides
whether third-party content on the page works at all. As of 2026-08-10 it must allow:

| Directive | must contain | why |
|---|---|---|
| `img-src` | `https://static-cdn.jtvnw.net` | Twitch profile pictures in the `#twitch` list |
| `frame-src` | `https://player.twitch.tv`, `https://clips.twitch.tv`, `https://discord.com` | the live player, the clip embeds, the Discord widget |
| `connect-src` | `'self'` | every `fetch()` on the page is same-origin against `/api/` |

If something external renders empty or Chrome says *"Dieser Inhalt ist blockiert"*, check the
response headers of `https://raumdock.org/` **first** — that message is Chrome's CSP block, not an
error from the embedded service. Adding a new external host to the page means the header has to be
extended on the space, otherwise the browser drops the content silently. That was the whole cause of
the 2026-08-10 "profile pictures do not show" report: the code was correct and deployed, `img-src`
simply had no `static-cdn.jtvnw.net` and `frame-src` no `clips.twitch.tv`. The previous version of
the file is kept on the space as `.htaccess.bak-2026-08-10`.

### Kubernetes artefacts (not in use)

Helm chart in [helm/rdoc/](helm/rdoc/) — `Chart.yaml`, [helm/rdoc/values.yaml](helm/rdoc/values.yaml), templates for the three Deployments/Services, ConfigMap (`ALLOWED_ORIGIN` only), Secret (Twitch/Discord creds) and Ingress. Any *other* API env var (e.g. `RDOC_SUITE_URL`, `RDOC_RSI_MEMBERS_CACHE_TTL`) is **not** surfaced by the chart yet — add it to [helm/rdoc/templates/configmap.yaml](helm/rdoc/templates/configmap.yaml) if it is needed in-cluster.

Images are expected at `ghcr.io/<org>/rdoc-{web,assets,api}:<tag>`. Kept for a possible move to a cluster; nothing here reaches `raumdock.org` today.

## One page, plus a large dead layer

`index.html` is the whole public site. It loads exactly two files from `assets/`:

| | `index.html` |
|---|---|
| CSS | `assets/rdoc4.css` (Brand-Kit-v2.1-Stylesheet) |
| JS | `assets/suite-events.js`, `assets/twitch-channels.js` + an inline `<script>` (year, mobile drawer, scrollspy) |
| Nav | `.nav-links` + `#drawer .pnl` |
| Cache tag | `?v=20261208-footer` |

Everything else in `assets/` is a leftover from earlier generations and is referenced by **no** live page:

- `assets/main.js` (OPS-STATUS bar, `Ctrl/⌘-K` command palette, accent toggle, scroll-progress/reveal/parallax) and `assets/rdoc2.css` died with `ops-log.html`. The `data-accent` / `data-hero` attributes they read are gone from `index.html` since the brand pass.
- `assets/rdoc3.css` (the cyan bridge-console look) was **deleted** on 2026-08-07 and replaced by `assets/rdoc4.css`. `assets/BebasNeue-Regular.ttf`, `assets/wolf.png` and `assets/astronaut-wolf.png` are only referenced by the dead stylesheets now.
- `assets/streamer-*.png`, `assets/rdoc-pulse-overlay.png`, `assets/helm.png`, `assets/og-raumdock.jpg` and the root-level `assets/favicon-*.png` / `assets/apple-touch-icon.png` are referenced by nothing live either. The live icons and OG image come from `assets/brand/`.
- `assets/styles.css`, `assets/members.js`, `assets/twitch-live.js`, `assets/events.js` are pre-redesign leftovers, as are the endpoints `api/twitch-live.php`, `api/rsi-members.php` and `api/discord-events.php` — nothing on the live page calls them.

Don't wire any of these back in without asking. `main.js` also still contains a command-palette entry pointing at the deleted `ops-log.html`.

## Frontend conventions

- **Cache-busting is manual.** The assets container sets `Cache-Control: public, max-age=31536000, immutable`. When changing a file in `assets/`, bump the `?v=...` string in `index.html` (current tag `?v=20261208-footer`), otherwise the change never reaches users. The crew portraits carry their own independent counters (`assets/crew/*.jpg?v=6`, `deimos.jpg?v=7`) — bump only the one photo that changed. Everything else in `index.html` (mission tiles, hero shot, lockups) is referenced **without** a tag, so replacing one of those files in place will not propagate; give it a `?v=` when you do.
- **HTML is never long-cached** (`Cache-Control: no-cache, must-revalidate`) — small files, must propagate immediately.
- The Twitch embed in [index.html](index.html) passes both `parent=raumdock.org` and `parent=localhost`, so the player also works under local `docker compose`. The clip iframes get the same pair from `twitchParents()` in [assets/twitch-channels.js](assets/twitch-channels.js), plus the current hostname.
- The Twitch list in section 07 has two groups: `Befreundete Kanäle` (RDOC-nahe Streamer, viele im Twitch-Team VERSE) and `Andere Themen` (gute Creator ausserhalb von Star Citizen). Each channel is a `<details>` row; the clip iframe is created on first open, so `clips.twitch.tv` sees no request until a visitor clicks.
- **One footer on all three pages** (`.ftr`): mono lockup, one sentence on what Raumdock is with the Discord link, the legal nav (`wow.raumdock.org`, Impressum, Datenschutz) and the trademark line for CIG and Blizzard. It mirrors the footer of `wow.raumdock.org`. `index.html` styles it in `assets/rdoc4.css`; `datenschutz.html` and `404.html` carry their own inline copy of the rules. A text change must be made in all three files.
- Navigation lives in two places: desktop `.nav-links` and the mobile drawer `#drawer .pnl`. Keep them in sync.
- Section indices (`<span class="idx">01</span>`, 01–10) are decorative and manual. Inserting or removing a section means renumbering the ones after it. Sections alternate `.sec` / `.sec alt` — inserting one means re-alternating everything after it. Current order: `wir` 01, `auswahl` 02, `einsatz` 03, `crew` 04, `einstieg` 05, `tradition` 06, `twitch` 07, `suite` 08, `projekte` 09, `faq` 10, then `#impressum` which carries **no** index.
- `index.html` carries hand-written JSON-LD (`Organization` + member list) and SEO meta — adding/removing crew means updating that graph too.
- All JS is vanilla, plain `<script defer>`. No bundler, no transpilation. Each file defines its own HTML-escape helper — keep escaping every API-derived string before `innerHTML`.
- **Style discipline:** the look follows the RDOC Brand Kit (see the section below). It must **not** read like a generic AI poster. Avoid fake microtext, neon-HUD frames, marketing orbs / gradient deco, perfect symmetry. Cards are for real content only.
- **Every self-hosted project is linked and described.** Section 08 (`#suite`) holds the four org tools as linked cards; section 09 (`#projekte`) lists everything else we run (the WoW guild Sturmhammer Garde at `wow.raumdock.org`, subraum, CC-Giveaway, the Minecraft and Arma Reforger servers). Adding a service means adding a row there with its real address - check the URL resolves first. Infrastructure hostnames (`proxmox`, `api`, `relay`, `srtla`, `voice`, `stream`/`restream`/`vod`/`obs`, `cam1`) stay off the site.
- **No AI imagery, ever.** BrandGuide 15 allows real photos, in-game screenshots and dashboard screenshots, and forbids "Renderings von Dingen, die es nicht gibt" / "KI-Bilder von Raumschiffen". The kit's own hero reference (`digital/web/hero.svg`) carries the line *"No decorative artwork: the page opens on what RDOC runs."* On 2026-08-07 seven AI assets were deleted for this (`mission-*.png`, `rdoc-2026-helmet-keyvisual.png`). The twelve remaining `assets/rdoc-2026-*.png` were deleted on 2026-12-08 for the same reason. Do not add new ones.
- **A field with no honest photo gets no photo.** `.field .ph.nomedia` (and the hero) paint the signet as a flat Graphite surface via `mask-image` on `assets/brand/logo/rdoc-signet-mono.svg`. That is the stand-in - never a substitute screenshot from a different activity. Mining and Salvage currently use it.
- **The hero background has no photograph.** It is Space plus one cropped Graphite signet (`.hero-bg::after`). The one image in the hero is the `.opcard` side panel: `assets/shots/crew-lineup.jpg`, a placeholder until a Fleetplanner screenshot exists (see the HTML comment above it). Do not rotate that ring to make it "point" somewhere - BrandGuide 11 forbids turning the mark, the portal stays at six o'clock. Keep the ring clear of the copy column at every breakpoint: Steel on Graphite is only 3.36:1, below the 4.5:1 body-text floor.
- **No invented facts.** No placeholder crew quotes, fabricated reports or fake numbers. Live data comes from the PHP API; show an honest empty state when a feed is empty. The "Ops-Log / After-Action Reports" page was removed on 2026-08-07 because the org does not write reports — debriefs happen verbally in the Discord. Do not reintroduce that concept.
- **Copy style (2026-08-07 pass).** German text follows ASD-STE100 discipline, aimed at the tone of a flight crew manual: short declarative sentences (max ~20 words), active voice, condition before action, no marketing adjectives. Three patterns are banned because they read as AI-generated: the em dash used as a pointe, the antithesis ("nicht X, sondern Y" / "X statt Y"), and the empty rule-of-three. Em dashes survive only in labels, quotes and the imprint. Say "Crew" for the people, consistently.
- **Raumdock is a community, not only a Star Citizen org (since 2026-12-08).** Identity statements (title, meta, JSON-LD, hero, `#wir`, footer, manifest) say "deutschsprachige Gaming-Community". "Orga" names the Star Citizen part only, "Gilde" / "Garde" the WoW part. The wording mirrors the section "Die Garde und das Raumdock" on `wow.raumdock.org`: community, core is a Star Citizen org, Star Citizen is the main game. Keep both pages saying the same thing. The WoW guild is linked from `#wir`, as first row in `#projekte`, in the FAQ and as `subOrganization` in the JSON-LD.

## Brand Kit (source of truth for the look)

The visual language comes from **`C:\Users\streamer\Documents\Projekte\RDOC-Brandkit\brandkit`** (Brand Kit v2.1, 2026-08-07). Read `BrandGuide.md` there before changing anything visual; `digital/web/brand.css` holds the canonical tokens and `digital/web/header.svg` / `hero.svg` are the layout references this site was rebuilt against.

Copies live under `assets/brand/` and are **generated artefacts** - never hand-edit them, re-copy from the kit instead:

| Path | From |
|---|---|
| `assets/brand/fonts/*.woff2` | `brandkit/fonts/*.ttf`, subset to Latin and converted (`python -m fontTools.subset <ttf> --unicodes-file=<list> --layout-features='*' --flavor=woff2`). The Latin set is the 218 codepoints Michroma and IBM Plex Sans have in common. |
| `assets/brand/logo/rdoc-lockup.svg` | `digital/logo/rdoc_logo_horizontal_dark.svg` (copper signet + Off White letters) |
| `assets/brand/logo/rdoc-lockup-mono.svg` | `digital/logo/rdoc_logo_horizontal_mono-offwhite.svg` |
| `assets/brand/logo/rdoc-signet.svg`, `rdoc-signet-mono.svg` | `digital/icon/rdoc_signet_copper.svg`, `rdoc_signet_offwhite.svg` |
| `assets/brand/icon/*` | `digital/web/favicon.svg`, `favicon.ico`, `icons/` |
| `assets/brand/og-rdoc.png` | `digital/social/opengraph_1200x630.png` |

Rules the CSS already encodes and that a change must not break:

- **Palette:** Space `#121416`, Graphite `#2B3135`, Steel `#76828D`, Off White `#F2F2F0`, Copper `#C48A4A`. Nothing else. Success/Warning/Error/Focus are product states only and always carry a word or icon, never colour alone.
- **Copper marks one thing per view, the primary action.** Body text is never copper; copper is never a background except on a surface that *is* the primary action (the Discord button).
- **No effects.** No gradient (except the photo scrims), no glow, no shadow, no bevel, no second accent, no HUD corner ticks.
- **Type:** Michroma 400 for headings, IBM Plex Sans 400/600 for body, IBM Plex Mono 400 for labels at `0.07em` tracking. Only these **four** cuts exist as files - asking for another weight makes the browser synthesise it. (v2.0 used Space Grotesk 500/700; those two files were deleted on 2026-08-07.)
- **Michroma has exactly one weight and no tracking.** A heading is emphasised with size or colour - the site does that by dropping the second sentence to Steel via `h1 em` / `h2 em`. Never `font-weight` on a heading. `h1,h2,h3` in [assets/rdoc4.css](assets/rdoc4.css) pin `font-weight:400; letter-spacing:0` once, so no later rule can ask for a fake cut.
- **Display scale (v2.1):** display 48 / h1 34 / h2 28 / h3 21 px, all at weight 400. Lower than v2.0's 56/40/32/24 on purpose: Michroma runs ~1.35x wider per em, so the old ladder produced headings that were both bigger and a third longer. Its advance for `0` is exactly 1 em, so `Nch` on a Michroma heading is `N x font-size` px - that is why `.sechead h2` caps at `18ch` and not the old `22ch`.
- **Michroma sets headings only.** Names inside dense grids (`.crew .op .id .nm`, `.opcard .meta .nm`, `.proj .pj b`) are IBM Plex Sans 600 - they are emphasis inside running text, and Michroma at that width overflows a five-column card.
- **Uppercase is for short technical labels only.** Never set a sentence in caps, and never set the RDOC wordmark in a typeface - use the lockup SVG.
- **Minimum sizes:** lockup 96 px wide (26 px height in the nav = 129 px), signet 32 px.
- **Fonts are self-hosted** under `/assets/brand/fonts/`. No Google Fonts - `datenschutz.html` states that no external fonts are loaded, so keep that true.


## PHP API endpoints

Under [api/](api/) — 6 endpoints plus one shared include:

| File | Purpose |
|---|---|
| `fleet-ops.php` | **Include, not an endpoint.** `rdoc_fetch_operations($includePast)` + `rdoc_map_operation($op)`. Calls the Fleetplanner JSON API `{RDOC_SUITE_URL}/api/v1/operations[?past=1]` and keeps only `visibility === 'public'` ops. Requires the including file to define `env_get()` first. Only `suite-events.php` includes it now, and only with `$includePast = false`. |
| `suite-events.php` | Upcoming public ops (drops `completed`/`cancelled`) → homepage `#suite-events`. The only endpoint the live page calls. |
| `twitch-channels.php` | `?logins[]=foo&logins[]=bar` — Profilbild, Top-Clip und Live-Status je Kanal → Twitch-Liste in `#twitch`. Profil und Clip liegen 6 h in `api/cache/twitch-channels.json`, der Live-Status 60 s in `api/cache/twitch-live.json`, der App-Token bis kurz vor Ablauf in `api/cache/twitch-token.json`. Ohne Twitch-Credentials liefert der Endpoint aus, was der Cache hergibt, sonst leer. |
| `twitch-live.php` | `?logins[]=foo&logins[]=bar` — server-side Twitch Helix check, returns `{live: [...]}`. |
| `discord-events.php` / `discord-events.ics.php` | Scheduled events from the Discord guild (JSON / iCal). |
| `rsi-members.php` | Scrapes the public RSI org page; caches to `api/cache/rsi-members.json`, TTL via `RDOC_RSI_MEMBERS_CACHE_TTL`. Dead, see above. |

- `twitch-channels.php` and `suite-events.php` are the only endpoints the live page calls. `helix/clips` takes one `broadcaster_id` per request, so the clip lookup fans out over `curl_multi` and is cached hard — do not turn it into one request per channel per pageview.
- The Fleetplanner is a React SPA — its HTML is an empty shell, so always use its JSON API, never scrape it.
- Every endpoint re-declares the same `env_get($key, $default)` (env var → `api/.env`) and emits `Access-Control-Allow-Origin: $ALLOWED_ORIGIN` (default `https://raumdock.org`).
- Env vars in use: `TWITCH_CLIENT_ID`, `TWITCH_CLIENT_SECRET`, `DISCORD_BOT_TOKEN`, `DISCORD_GUILD_ID`, `ALLOWED_ORIGIN`, `RDOC_SUITE_URL` (default `https://suite.raumdock.org/fleetplanner`), `RDOC_RSI_MEMBERS_CACHE_TTL`, `RDOC_TWITCH_CHANNELS_CACHE_TTL` (default 21600), `RDOC_TWITCH_LIVE_CACHE_TTL` (default 60).

## Things that look wrong but aren't

- [public/](public/), [index.html-old](index.html-old) and `pictures/` are **legacy / not used by any build** — all `.dockerignore`'d (together with every `*.md`). Treat them as historical; don't touch them during normal work.
- `.gitignore` only covers `.env`, `.env.*` (except `.env.example`) and `api/cache/`. The broad ignores for `*.md` / `pictures/` / `public/` live in `.dockerignore`.
- [CHANGELOG.md](CHANGELOG.md) records the 2026-06 overhaul passes and is the best account of *why* sections were added or removed — read it before re-adding something that was deliberately deleted.
- Both [datenschutz.html](datenschutz.html) and [404.html](404.html) ship in the web container alongside `index.html`, but they **do not load `rdoc4.css`** — each carries a small self-contained inline `<style>` block (brand tokens copied by hand). Restyling `index.html` therefore does not reach them; port the change into both inline blocks too. `index.html` in turn has *no* inline `<style>` at all — every rule lives in `assets/rdoc4.css`.
- [plan.md](plan.md) and [make-it-better.md](make-it-better.md) are stale planning notes from May 2026 and describe a site layout that no longer exists. Like `index.html-old`, treat them as history.
