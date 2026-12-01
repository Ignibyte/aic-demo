---
number: 54
title: "Lotline runs in UTC everywhere"
type: chore
status: closed
created: 2026-12-01T16:00:00Z
updated: 2026-12-01T16:00:00Z
phase: "docs"
---

Chad, 2026-12-01: UTC everywhere. DDEV's PHP took the host's zone (America/Chicago) while the
compiled site, gate:23 and host PHP run in UTC, so a date near midnight read differently on the
two sites. `.ddev/config.yaml` sets `timezone: UTC`; a page shows local time only where the UI
formats a date.

Acceptance: after `ddev restart`, DDEV's PHP reports UTC and the gates pass.

## Comments

### 2026-12-01T19:30:00Z

After `ddev restart` DDEV's PHP reports UTC. The kept looks against DDEV: 193 passed, 2 failed.
`forms-no-script` passed on a rerun (a flake). `dashboard-poll` fails the same way with DDEV back on
America/Chicago (two `[data-stream]` elements where it expects one), so it predates this change;
it passes on the compiled site in gate:23. Filed as ticket 55.
