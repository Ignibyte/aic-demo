---
number: 48
title: "Move to AIC 0.1.2: every staff route says what it needs"
type: chore
status: open
created: 2026-11-30T16:00:00Z
updated: 2026-11-30T16:00:00Z
phase: "plan"
---

The operator has moved Lotline to AIC 0.1.2 (`composer update 'ignibyte/aic-*'` and
`vendor/bin/aic-gate init`, committed on this branch as d01cdba). Do not run either again.

0.1.2 refuses to build an app whose route under a protected prefix does not say what it needs
(AIC #304): `composer run build` stops at the first one, `route /app/inventory/new is under a
protected prefix, so it must say what it needs: needs: 'signed-in' or a permission.`

- Every route under `/app` (staff's `protectedPrefix('/app')`) declares `needs: 'signed-in'` in
  its module's manifest. That is what the prefix meant until now, so no page changes behavior.
  Lotline's own role checks (`Role::manages()`, `Role::Admin`, `Role::SalesManager` in the access
  services) stay as they are; moving them to AIC's permissions is a ticket of its own.
- Then make the build and every gate pass under 0.1.2, fixing whatever else the new release
  refuses in the app at its source. Report each such change in the notes.

Acceptance: `composer run build` and `composer run gate` green (gate:23 included); every
`config/native-site.json` step still answers as before.
