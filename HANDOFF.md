# Handoff — taiwan-temple-map-widget

Updated: 2026-12-15

**Canonical project handoff:** https://github.com/yuuhalca/taiwan-temple-core/blob/main/HANDOFF.md  
Read that first for site status, deploy, and next steps.

## This repo

- Version **1.5.0** (`main` latest): Elementor Google Maps widget + REST markers consumer.
- Production auto-deploys on push to `main` (same webhook as core).
- Workflow: edit → commit → push `main` → verify https://taiwan-temple.com map.

## Do not

- Commit API keys, deploy secrets, or large marker JSON dumps.
- Reintroduce heavy inline marker payloads; keep REST / hybrid overview.
