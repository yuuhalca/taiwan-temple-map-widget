# Handoff — taiwan-temple-map-widget

Updated: 2026-12-16 (fullscreen exit fix: overlay icon button on map)

**Canonical project handoff:** https://github.com/yuuhalca/taiwan-temple-core/blob/main/HANDOFF.md  
Read that first for site status, deploy, and next steps.

## This repo

- Version **1.5.0** (`main` latest): Elementor Google Maps widget + REST markers consumer.
- Production auto-deploys on push to `main` (same webhook as core).
- Workflow: edit → commit → push `main` → verify https://taiwan-temple.com map.

## Do not

- Commit API keys, deploy secrets, or large marker JSON dumps.
- Reintroduce heavy inline marker payloads; keep REST / hybrid overview.

## 2026-12-16 — Fullscreen exit fix (owner approved 「直してください」)

- Problem: in fullscreen (`.tt-map-frame.is-fs`), the toolbar text button `#tt-map-fs`
  (「地図を全画面」/「全画面を閉じる」) was covered by the map, so on phones (no Esc key)
  fullscreen could not be closed. Phones also auto-enter fullscreen after 「現在地付近」.
- Fix in `widget-taiwan-temple-map.php`:
  - Removed the toolbar text button.
  - Added an icon button `#tt-map-fs.tt-map-fs-btn` (44x44, white, Google Maps control style)
    inside `.tt-map-frame`, top-right (top/right 10px). Top-right is free: Google controls
    (camera control, Pegman) are bottom-right; `fullscreenControl: false`.
  - Icon switches to the exit-fullscreen icon while `.is-fs`; `aria-label`/`title` toggle
    between 「地図を全画面」 and 「全画面を閉じる」; `aria-pressed` updated.
  - Theme (Hello Elementor) `button:hover/focus` turns buttons pink with white text, which
    made the icon invisible after tap; overridden with `.tt-map-frame .tt-map-fs-btn...` rules.
  - Lazy-load click hook also matches clicks on the SVG inside the button (`closest`).
  - Esc to exit, nearby auto-fullscreen, and all other behavior unchanged.
- Local check (production HTML served through a local proxy with the patch applied,
  headless Chrome, real tap/click): mobile 390x844 and desktop 1280x900 — button inside
  frame, tap enters fullscreen, tap again exits, Esc exits; mobile 「現在地付近」 enters
  fullscreen and tapping the overlay button exits. PHP lint OK.
- Shared progress: taiwan-temple-core `HANDOFF.md` (private repo).
