---
number: 58
title: "The SQLite pass: steps make their own rows"
type: chore
status: closed
created: 2026-12-05T00:20:00Z
updated: 2026-12-05T15:35:15Z
phase: "docs"
---

Ticket 53 put gate:23's SQLite pass on, with 24 steps in `config/native-site.json`'s `postgres` list
because they read rows only the Postgres seed has: a seeded customer, VIN, hold or sale. Make each step
that can make its own rows do so in earlier steps (a probe customer, a probe car and its hold and sale), so
it runs on SQLite too, and take it off the `postgres` list. The first is the seeker's F4 on 53:
`vehicle create, VIN taken` posts the seeded VIN instead of the probe car's, which means moving it after
`vehicle create` on both passes.

A step that only the seed can feed stays on the list, with its reason in the ticket.

## Comments

### 2026-12-05T13:40:00Z

All 24 steps now make the rows they read, so `config/native-site.json` has no `postgres` key and the
SQLite pass sends every step. Each of the 24 keeps its name and expected status, and every other step
keeps its name, status and order. Each pass removes what it makes, so the long-lived Postgres database
ends a pass as it began it.

- **The seeded VIN and car.** `vehicle create, VIN taken` comes right after `vehicle create` and posts
  the probe car's own VIN, `0LTGATE19SR999001` (the seeker's F4 on 53). `storefront car` and
  `vehicle feed item` follow it and ask for the probe car, `2025-gate-probe-fa5196`, in stock with no
  photos. No car can be made before sign-in, so both are now signed in.
- **The seeded salesperson.** `lead salesperson add` adds `gate-seller@lotline.test` as a salesperson
  through `POST /app/settings/staff`, right after `car inquiry, unknown car`, so the gate's inquiry is
  assigned as before. The three reassign steps name that member. Adding the member mails it a link,
  and the test drive and chat may give it work by turn. Those jobs run at
  `health, once the worker has written the photo bundle`, and the step after it,
  `leads, the gate's salesperson removed`, runs `user:remove gate-seller@lotline.test`. No worker step
  runs earlier, so the photo bundle's 404 before the worker still holds.
- **The seeded customers on the sale car.** `sale buyer create` and `sale rival create` make
  `gate.buyer@example.test` and `gate.rival@example.test`. The hold and the sale go to the buyer.
  The second hold and the sale to another customer name the rival, so they are refused for the reason
  their names give. The rival is deleted right after that refusal. The buyer is deleted once the void
  and the car's delete leave it with nothing bought. `{note}` holds the sale until then, so
  `sale buyer found` finds the buyer again through the customers' results fragment searched by email
  (`"capture": "/app/customers/"`; the whole page's first such link is "Add a customer").
- **The seeded customer on the journey's car.** `journey, the customer added` makes
  `gate.journey@example.test` before the inquiry, which now posts that customer. The hold and the sale
  name it, and three steps after the car's delete find and delete it.

Five steps outside the 24 change only the email they post, so one walk names one row:
`lead reassign, no token`, `lead reassign, closed`, `hold create, no token`, `sale create, no token`
and `journey, the inquiry`.

No step stays on a `postgres` list. Some steps outside the 24 still name seeded rows and answer alike
on both passes, because their expected status holds without the row: the 404s on
`2023-volkswagen-tiguan-9f381a` slugs, the `compare` slugs, `sales, filtered` by
`leo.fontaine@ridgeway-motors.test`, and `car test drive, a customer`, which links its lead to Ada only
where she is a customer. They were not on the list and are left as they are.

### 2026-12-05T14:10:00Z

`rule:gate-suite` held the first run, `run-86d650812b56`, at code with the gate suite green: a run may
only add lines to `config/native-site.json`, and this ticket changes steps and removes the `postgres`
list. The rule has no operator waiver (AIC #409). The operator committed `config/native-site.json` on
this branch as `bc0c251` and archived that run. The second run, `run-0b157ba7c9ae`, starts on that
commit and keeps the file in its manifest. The READMEs and this ticket are its own changes.

**Operator, 2026-12-05: delivered.** Run run-0b157ba7c9ae complete (30 gates, gate:23 on both passes with every
step; no step on a postgres list). The step script is the operator's commit bc0c251: the gate-suite rule refuses a
run that changes gate:23 steps and has no operator waiver (AIC #409). Seeker F1 fixed; its note that criteria 2-6
rest on gate:23 alone stands, since the script came in by the operator's commit.
