---
number: 58
title: "The SQLite pass: steps make their own rows"
type: chore
status: open
created: 2026-12-05T00:20:00Z
updated: 2026-12-05T00:20:00Z
phase: "plan"
---

Ticket 53 put gate:23's SQLite pass on, with 24 steps in `config/native-site.json`'s `postgres` list
because they read rows only the Postgres seed has: a seeded customer, VIN, hold or sale. Make each step
that can make its own rows do so in earlier steps (a probe customer, a probe car and its hold and sale), so
it runs on SQLite too, and take it off the `postgres` list. The first is the seeker's F4 on 53:
`vehicle create, VIN taken` posts the seeded VIN instead of the probe car's, which means moving it after
`vehicle create` on both passes.

A step that only the seed can feed stays on the list, with its reason in the ticket.
