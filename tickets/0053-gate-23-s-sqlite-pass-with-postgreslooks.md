---
number: 53
title: "gate:23's SQLite pass, with postgresLooks naming the looks that stay on Postgres"
type: feature
status: open
created: 2026-12-02T00:00:00Z
updated: 2026-12-02T00:00:00Z
phase: "plan"
---

Lotline runs on SQLite (52), but gate:23 still judges it on Postgres alone. Set `"sqlite": true` in
`config/native-site.json` so gate:23 runs a second pass on a fresh SQLite file, and list in
`postgresLooks` (AIC #379) each kept browser look that needs Postgres, by spec path or folder prefix,
with the reason beside it in the ticket's notes. Done when gate:23 passes both passes and every look
that is not listed runs on SQLite.
