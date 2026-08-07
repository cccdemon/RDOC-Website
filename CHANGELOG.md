# Changelog

## 2026-08-08 - Open Graph vervollstaendigt

- `datenschutz.html` und `404.html` trugen **keinen einzigen** og:- oder
  twitter:-Tag. Beide Seiten sind noindex, werden aber verlinkt (Discord,
  Mail) - geteilt sah man bisher nur die nackte URL. Beide haben jetzt einen
  vollen Block plus `description`, datenschutz zusaetzlich `canonical`.
- Die 404 bekommt bewusst **kein** `og:url`: sie wird fuer beliebige Adressen
  ausgeliefert, jeder feste Wert waere geraten.
- `index.html`: `og:image:width` / `og:image:height` / `og:image:type` und
  `twitter:image:alt` ergaenzt. Ohne die Masse laedt ein Scraper das Bild erst,
  bevor er die Karte zeichnet, und zeigt beim ersten Teilen oft nichts.


## 2026-08-07 - Hero und Einsatzfelder: KI-Bilder raus

BrandGuide 15 verlangt echte Aufnahmen, Screenshots aus dem Spiel oder
Bildschirmfotos von Dashboards und verbietet ausdruecklich "Renderings von
Dingen, die es nicht gibt" und "KI-Bilder von Raumschiffen". Sieben Assets
verstiessen dagegen. Die Kit-Referenz `digital/web/hero.svg` traegt dazu die
Zeile "No decorative artwork: the page opens on what RDOC runs."

### Hero: Signet als Flaeche statt Foto
- `shots/hero-jump.jpg` ist nicht mehr der Hero-Hintergrund. Der Hero steht
  jetzt auf reinem Space, darauf das Signet als **eine flache Graphite-Flaeche**,
  vom rechten Rand angeschnitten - `mask-image` auf `rdoc-signet-mono.svg`, also
  keine zweite Datei und keine Handzeichnung.
- **Der Ring wird nicht gedreht.** BrandGuide 11 verbietet drehen und neigen,
  das Portal bleibt auf sechs Uhr. Die Opcard sitzt in der Ringoeffnung.
- Der alte Foto-Scrim (`linear-gradient` auf `.hero-bg::after`) entfaellt mitsamt
  seinem Mobil-Gegenstueck - ohne Foto gibt es nichts abzudunkeln.
- Steel auf Graphite erreicht nur 3,36 : 1. Der Ring ist darum auf allen drei
  Breakpoints so gesetzt, dass er nie unter der Textspalte liegt; geprueft bei
  1440, 1100 und 390 px.

### Hero-Seitenkarte
- `rdoc-2026-helmet-keyvisual.png` geloescht. KI-Render, dazu Neon-HUD-Rahmen,
  Corner-Ticks, Microtext und Cyan-Glow - Verstoss gegen 15, gegen 8 "Kein
  Effekt" und gegen die Regel vom einen Akzent.
- Vorlaeufig steht dort `shots/crew-lineup.jpg`. Zielbild ist ein Bildschirmfoto
  des Fleetplanners; der Platzhalter ist im HTML als solcher kommentiert.
- `.opcard .pic` von 4/5 auf 16/10 - ein Dashboard im Hochformat ist unlesbar.

### Einsatzfelder (Sektion 03)
Alle sechs `mission-*.png` geloescht, zusammen 12 MB KI-Rendering. Vier Kacheln
tragen jetzt echte Screenshots:

| Feld | Bild |
|---|---|
| Cargo & Handel | `shots/hero-jump.jpg` |
| Erkundung | `shots/blackhole-station.jpg` |
| Sicherheit & Eskorte | `shots/docking-pair.jpg` |
| Einfach abhaengen | `shots/paladin-desert.png` |

- **Mining und Salvage haben kein echtes Material.** Sie bekommen kein
  Ersatzfoto, sondern `.ph.nomedia`: eine flache Signet-Flaeche in Graphite.
  Das sagt "noch kein Foto", ohne eines vorzutaeuschen.
- Alt-Texte beschreiben jetzt den Screenshot statt der Kategorie.


## 2026-08-07 - Brand Kit v2.1 pass (Michroma)

Brand Kit v2.1 replaced v2.0 on the same day. The mark is unchanged; the
typography is not. Applied to `assets/rdoc4.css`, `index.html`, `404.html`
and `datenschutz.html`.

### Headline typeface: Space Grotesk -> Michroma
- `assets/brand/fonts/Michroma-Regular.woff2` added (subset to the 218
  codepoints Michroma and IBM Plex Sans share, 16.8 kB).
  `SpaceGrotesk-Medium.woff2` and `SpaceGrotesk-Bold.woff2` deleted - the site
  ships four real cuts now, not five.
- The `<link rel="preload">` in `index.html` follows the swap.
- Michroma has **one** weight. Every `font-weight:500` / `700` on a heading is
  gone; `h1,h2,h3` pin `font-weight:400; letter-spacing:0` once at the top of
  the type block. A headline is emphasised by dropping its second sentence to
  Steel (`h1 em` / `h2 em`), which the design already did.

### Display scale
- 56/40/32/24 -> 48/34/28/21 px, per the v2.1 token table. Michroma runs about
  1.35x wider per em, so the old ladder would have produced headings both
  bigger and a third longer.
- All negative display tracking removed (`-.02em` / `-.015em` -> `0`). Those
  values were a correction for Space Grotesk's narrow fit.
- `.sechead h2` / `.imp h2` cap at `18ch` instead of `22ch`: Michroma's `0`
  advance is exactly 1 em, so a `ch` there is a full font-size wide.
- The quote band drops from display to h1 scale, so the hero keeps the only
  48 px line on the page.

### Where Michroma is not used
- `.crew .op .id .nm`, `.opcard .meta .nm` and `.proj .pj b` move to IBM Plex
  Sans 600. They are names inside dense grids - emphasis in running text, not
  headings - and Michroma at that width overflows a five-column crew card.

### Assets re-copied from the kit
- `assets/brand/og-rdoc.png` regenerated: its tagline was still set in Space
  Grotesk. The three `og:image` / `twitter:image` / JSON-LD URLs carry a
  `?v=` tag now so scrapers refetch it.
- `rdoc-lockup.svg` and `rdoc-lockup-mono.svg` re-copied (formatting only, the
  geometry is identical - the signet did not change in v2.1).
- Cache tag `?v=20260807-projects` -> `?v=20260807-michroma`.


## 2026-08-07 - Projects: every hosted service linked

- **Section 08 `#suite`**: the four cards are links now (Fleetplanner ->
  suite.raumdock.org/fleetplanner, SquadLink -> squadlink.raumdock.org,
  RDOC-LRC -> github.com/cccdemon/RDOC-LRC, Financial ->
  financial.raumdock.org) and each carries its address in mono under the text.
  They were plain, unlinked cards before.
- **New section 09 `#projekte` "Was wir sonst betreiben"**: subraum
  (subraum.cc), CC-Giveaway (team.raumdock.org), Minecraft
  (minecraft.raumdock.org) and Arma Reforger (arma.raumdock.org), as a hairline
  list. Every URL was checked for a 200 before it shipped.
- FAQ renumbered 09 -> 10, `.sec` / `.sec alt` re-alternated after the insert,
  "Projekte" added to both nav menus.
- Nav: ten items no longer fit under ~1180 px, so the burger breakpoint moved
  1080 -> 1180 and the item spacing tightened.
- Not listed, by decision: DCCC (commander.raumdock.org) and CamHub
  (app.camhub.raumdock.org). Infrastructure hosts stay off the site.
- Cache tag `?v=20260807-brand` -> `?v=20260807-projects`.


## 2026-08-07 - Brand Kit v2.0 pass (visual rebuild)

The site now follows the RDOC Brand Kit v2.0 instead of the cyan
bridge-console look. The brandkit explicitly rules out what the old design was
built from ("keine Cyberpunk-, Neon-, generische KI-Tech-Aesthetik", "kein
Verlauf, kein Schatten, kein Gluehen"), so this is a replacement, not a tweak.

### Stylesheet
- **New `assets/rdoc4.css`, `assets/rdoc3.css` deleted.** Palette is now Space
  `#121416` / Graphite `#2B3135` / Steel `#76828D` / Off White `#F2F2F0` /
  Copper `#C48A4A`. Gone: cyan + gold double accent, scanline overlay, hero
  grid, glow text-shadows, corner ticks, backdrop blur.
- Copper now marks exactly one thing per view: the primary action (Discord).
  Section index numbers keep a single small copper label; everything else is
  Off White / Steel on hairline Graphite rules.
- Headlines are sentence case in Space Grotesk (500/700). Uppercase survives
  only in short mono labels at `0.07em` tracking. The old design set whole
  sentences in caps, which the brandkit forbids.
- Yes/no lists use the functional Success/Error colours and keep their
  check/cross glyph, so colour is never the only signal.

### Typography
- **Self-hosted fonts** in `assets/brand/fonts/`: Space Grotesk 500/700,
  IBM Plex Sans 400/600, IBM Plex Mono 400, subset to Latin and converted to
  woff2 (67 KB total). Google Fonts and `BebasNeue-Regular.ttf` are no longer
  loaded - `datenschutz.html` claims no external fonts, and now that is true.

### Logo and icons
- Nav, 404 and Datenschutz use the real horizontal lockup
  (`assets/brand/logo/rdoc-lockup.svg`) at 26 px height (129 px wide, above the
  96 px minimum). Footer uses the Off White signet at 32 px.
- The `<h1>RAUMDOCK</h1>` wordmark-set-in-a-typeface is gone; the hero headline
  is now a sentence ("Raumdock fliegt zusammen.") and the lockup carries the
  name. `assets/wolf.png` is no longer used as a logo.
- Favicons, apple-touch-icon, maskable icon and OG image come from the kit
  (`assets/brand/icon/`, `assets/brand/og-rdoc.png`). `site.webmanifest`
  repointed, `theme_color`/`background_color` now Space.

### Markup
- Removed `data-hero` / `data-accent` from `<html>` (only dead `main.js` read
  them). Removed inline `style="color:var(--accent)"` links.
- Section indices render as `01`, not `[ 01 ]`; `//` label prefixes dropped.
- Suite and FAQ card grids moved from `.faq` to `.grid2`.
- `assets/suite-events.js` empty/error states use `.empty` instead of
  `.crew-note`.
- Cache tag `?v=20260807-text` -> `?v=20260807-brand`.

### Open point
- The hero keyvisual (`rdoc-2026-helmet-keyvisual.png`) and the six
  `mission-*.png` field images are AI renders. The brandkit asks for real
  screenshots instead ("keine KI-Bilder", "ein Screenshot, der zeigt, was
  tatsaechlich laeuft"). Left in place - replacing them needs real captures.


## 2026-06-09 — Content pass: quotes, pets, Flotte removal

- **Auswahl (`#auswahl`)**: "RMT" → "Echtgeldhandel"; new "Nichts für dich"
  point on Unverbindlichkeit; new "Für dich"-Punkt "Zusagen einhalten".
- **Removed Flotte section** (old section 08, `#flotte`): section markup,
  desktop + mobile + ops-log nav links, OPS-bar live fleet-count item
  (`#ops-flotte`) and its `flotteCount()` JS in `main.js`, command-palette
  placeholder example.
- **Removed both Husky/Wolf-Guardian images**: hero `flagship` bg repointed
  `husky-guardian.png` → `paladin-guardian-v3.png` (the active default hero was
  the dog due to swapped `[data-hero]` labels); Brand-Kit wallpaper card
  re-imaged to `paladin-guardian-v3.png`.
- **New section 08 `#haustiere`** — "Orgabegleiter (unsere Haustiere)".
- **New section 09 `#zitate`** — real crew Funksprüche (Moe, Headwig,
  JerichoRamirez, HolderdiePolder, Jazzz, Gleet) + "mehr folgen" note;
  added "Zitate" nav link in all three nav menus.
- Renumbered `sec-num` 09→15 to stay sequential after the two inserts.
- Cache-bust `?v=20260609-overhaul` → `?v=20260609-quotes` (index + ops-log).

## 2026-06-09 — Complete overhaul pass

Visual + content + feature overhaul of the public site. No build step changed;
still plain HTML/CSS/vanilla JS + PHP API. Visual language stays inside the
RDOC `streamer-card` system (thin cyan borders, gold corner ticks, mono labels)
per `RDOC-Assets/STYLE.md` — explicitly **not** the generic-AI-poster look.

### Content / honesty (no invented facts)
- **New `#kodex` section** (`index.html` section 03): the real 13-rule community
  codex, with **Regel 12 — Unzuverlässigkeit & Verbindlichkeit** highlighted as
  the featured rule. Source: RDOC Discord Regelwerk.
- Removed **fabricated crew "Haltung" quotes** — crew cards now show only photo,
  role and name (real data).
- Removed the **fabricated example AARs** from `ops-log.html` and the index
  teaser (invented dates / crews / lessons). Ops-Log now renders only real
  concluded operations from the Fleetmanager via `/api/ops-log.php`
  (`?past=1`, completed/cancelled), with an honest empty state when none exist.
- Hero: dropped member-count as the lead vanity stat (contradicts Regel 11
  "Aktivität statt Zahlen") — added an "Aktivität, nicht Mitgliederzahlen" note
  and demoted the live RSI count to a small stat.
- Swapped generic `/assets/shots/*.jpg` imagery for real RDOC-Assets keyvisuals
  and mission images (band divider, tradition cards, fleet ships, brand-kit
  previews).
- **Ship imagery corrected.** The `rdoc-2026-flagships-*` / `hero-paladin-v3`
  renders do **not** actually depict the Anvil Paladin or RSI Perseus (generic
  AI capital ships) — so they are no longer shown or labelled as those ships.
  Replaced everywhere (hero, band, fleet cards, brand-kit wallpaper, OG/Twitter/
  schema image) with real RDOC **identity** motives: helm (amber visor), wolf/
  husky guardian, dock/space-ops keyvisuals. Fleet section keeps the real ship
  names + specs as text; the card visuals are identity art, not ship photos.
  Fixed the `wir-sind` figure alt/caption that wrongly claimed "Anvil Paladin".
  (Legacy `assets/styles.css` still references the old render but is unused —
  active pages load `rdoc2.css`.)

### Features (vanilla JS, in `assets/main.js`)
- **OPS-STATUS bar** in the header: live Twitch state, next-op countdown (from
  `/api/discord-events.php` ISO start times) and live RSI fleet count — real
  data only.
- **Command palette** (`Ctrl/⌘-K` or `/`): jump to any section / external link.
- **Accent toggle** (cyan ↔ gold) via existing `[data-accent]`, persisted to
  `localStorage`.
- Scroll-progress hairline, scroll-reveal on sections/cards, subtle hero
  parallax — all gated behind `prefers-reduced-motion`.

### Pages
- `index.html`: nav (desktop + drawer) extended with Kodex; sections renumbered
  03–14.
- `ops-log.html`: live AAR engine, real empty state, nav synced.
- `404.html`: rebuilt as a "SIGNAL LOST" console screen (gold corner chrome,
  shows the requested path).
- `datenschutz.html`: minor restyle to match (mono eyebrow + back button).

### Ops / deploy notes
- Cache-bust bumped to `?v=20260609-overhaul` on `rdoc2.css` and the JS bundle
  across `index.html` and `ops-log.html`.
- Brand-kit downloads point at real existing `/assets/*.png` assets (wallpaper,
  banner, overlay, helm avatar) — they download now, nothing 404s. Swap to
  dedicated kit files later.
- Onboarding section (05) rewritten to the truth: there is no onboarding funnel —
  "Ask one to be one". Removed the fabricated T+1/T+3/W+1/M+1 timeline; FAQ updated.
- Ops-Log source is overridable via `RDOC_OPSLOG_URL` (defaults to
  `<RDOC_SUITE_EVENTS_URL>/?past=1`).
