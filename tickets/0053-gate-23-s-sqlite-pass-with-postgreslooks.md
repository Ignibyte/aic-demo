---
number: 53
title: "gate:23's SQLite pass, with postgresLooks naming the looks that stay on Postgres"
type: feature
status: closed
created: 2026-12-02T00:00:00Z
updated: 2026-12-05T00:20:00Z
phase: "docs"
---

Lotline runs on SQLite (52), but gate:23 still judges it on Postgres alone. Set `"sqlite": true` in
`config/native-site.json` so gate:23 runs a second pass on a fresh SQLite file, and list in
`postgresLooks` (AIC #379) each kept browser look that needs Postgres, by spec path or folder prefix,
with the reason beside it in the ticket's notes. Done when gate:23 passes both passes and every look
that is not listed runs on SQLite.

## Comments

### 2026-12-04T10:49:34Z

`config/native-site.json` says `"sqlite": true` and lists 144 looks in `postgresLooks`, one spec
path each. Each one sets up or reads its rows through `tests/browser/support/inventory.ts` `sql()`,
which runs psql against DDEV's Postgres in Postgres's dialect (`now()`, `::jsonb`, `ILIKE`,
`RETURNING`, `generate_series`, `interval`). On the SQLite pass the site writes to
`.native-site/gate.sqlite` while psql reads Postgres, so these looks would check a database the
site never touched. The list came from following each spec's imports into `support/`, helper by
helper. Grouped by the helper that reaches Postgres, with what it does there:

- **`support/inventory.ts` `sql()`, `pageVins()`, `countWhere()`**: the expected page of VINs and
  the row count come from Postgres. `inventory-filter`, `inventory-no-script`, `inventory-pages`,
  `inventory-sort`, `inventory-table-history`, `inventory-table-plain`, `inventory-table-swap`,
  `profiler-search-as-you-type`, `search-as-you-type-inventory`, `search-as-you-type-stale`,
  `storefront-no-staff`.
- **`support/vehicles.ts`**: inserts the looks' own vehicles, reads them back and removes them.
  `profiler-walk`, `vehicle-add`, `vehicle-bad-vin`, `vehicle-delete`, `vehicle-edit`,
  `vehicle-sold`.
- **`support/customers.ts`**: inserts, reads, counts and removes the looks' customers, and gives
  the expected page of names. `customer-add`, `customer-delete`, `customer-duplicate-email`,
  `customer-edit`, `customers-search`, `form-one-write`, `form-refused-in-place`,
  `form-saved-visit`, `profiler-inline-edit`, `search-as-you-type-customers`, `search-no-script`,
  `user-remove-sold`.
- **`support/forms.ts`**: reads the form looks' customers, vehicles and sales. `forms-no-script`.
- **`support/inline-edit.ts`**: reads what an inline edit wrote and removes the looks' rows.
  `inline-edit-customer`, `inline-edit-no-script`, `inline-edit-one-write`, `inline-edit-refused`,
  `inline-edit-vehicle`.
- **`support/bulk-edit.ts`**: inserts a manager and recorded sales, reads the stored vehicles and
  the queued audit jobs. `bulk-edit-delete`, `bulk-edit-move`, `bulk-edit-no-script`,
  `bulk-edit-one-write`, `bulk-edit-refused`, `bulk-edit-signal-patch`, `bulk-edit-status`.
- **`support/sales.ts`**: inserts a vehicle and buyer and sales, reads the stored sales and the
  database's date. `sale-again`, `sale-record`, `sale-void`, `sales-filter`.
- **`support/holds.ts`**: inserts members and vehicles, reads holds and notifications and the
  database's clock. `aged-stock`, `daily-digest`, `daily-digest-mail-down`, `holds-release`,
  `queue-two-workers`.
- **`support/leads.ts`**: inserts staff, picks the first car and the next seller, reads the stored
  leads and the database's days. `leads-board`, `leads-board-won`, `leads-inquiry`,
  `leads-no-script`, `leads-notices`, `leads-one-write`, `leads-staff`,
  `leads-test-drive-refused`, `page-script`, `vehicle-panels-content`.
- **`support/board.ts`**: inserts the board's members and leads and reads their moves and counts.
  `leads-board-drag`, `leads-board-live`, `leads-board-move`, `leads-board-no-script`,
  `leads-board-refused`, `leads-board-resume`, `theme-forms-guard`.
- **`support/chat.ts`**: inserts members, finds a car, reads chats and messages. `chat-end`,
  `chat-keys`, `chat-live`, `chat-no-script`, `chat-permanent`, `chat-read-mark`, `chat-refused`,
  `chat-reply-focus`, `chat-resume`, `chat-start`.
- **`support/inbox.ts`**: inserts members and notifications and reads whether they are read.
  `inbox-bell-live`, `inbox-bell-resume`, `inbox-forged`, `inbox-list`, `inbox-tabs`.
- **`support/jobs.ts`**: reads and edits `aic_jobs` and `aic_failed_jobs` (`payload::jsonb`), and
  `workWithMailFault()` runs `ddev queue-work-mail-down`, a worker inside DDEV's web container on
  DDEV's Postgres. `jobs-live`, `jobs-no-script`, `jobs-notice`, `jobs-page`, `jobs-retry`.
- **`support/reports.ts`**: inserts the report data, reads the exports and notifications.
  `reports-export`, `reports-export-other`, `reports-export-prune`, `reports-figures`,
  `reports-range`, `reports-salesperson`.
- **`support/dashboard.ts`** and **`support/live.ts`**: insert the dashboard's sales and read the
  tiles, months and makes the charts should show. `dashboard-charts`, `dashboard-poll`,
  `dashboard-poll-hidden`, `dashboard-poll-idle`, `dashboard-tiles`.
- **`support/settings.ts`**: inserts members, sets admins aside and restores them, reads and
  restores the dealership's profile. `settings-deactivate`, `settings-last-admin`,
  `settings-link-once`, `settings-link-sessions`, `settings-new-member`, `settings-profile`,
  `settings-refused`, `settings-stale`, `staff-dealership-name`.
- **`support/finance.ts`**: inserts the calculator's cars and reads the profile's APR.
  `finance-calculator-no-script`, `finance-calculator-staff`, `finance-calculator-store`,
  `profiler-finance-calculator`.
- **`support/compare.ts`**: inserts and removes the comparison's cars. `compare-drawer`,
  `compare-no-script`, `compare-refused`, `compare-tick`, `compare-track`.
- **`support/panels.ts`**: inserts the panel vehicle, its holds, leads and price changes.
  `inventory-prefetch`, `profiler-vehicle-panels`, `vehicle-gallery-permanent`,
  `vehicle-panels-lazy`, `vehicle-panels-no-script`, `vehicle-panels-poll`,
  `vehicle-panels-refused`, `vehicle-price-changes`.
- **`support/photos.ts`**: inserts the photo vehicle, its salesperson and photo rows, counts the
  photos. `photo-bundle`, `photo-bundle-no-script`, `vehicle-photo-add`, `vehicle-photo-bytes`,
  `vehicle-photo-refused`, `vehicle-photo-salesperson`.
- **`support/brochures.ts`**: inserts the brochure car. `brochure`, `brochure-no-script`.
- **`support/storefront.ts`**: works out a car's public slug in SQL, counts the stock and finds the
  busiest make. `storefront-browse`, `storefront-feed`, `storefront-no-script`,
  `storefront-photos`, `storefront-sold`, `vehicle-feed-xml`.
- **`support/journey.ts`**: inserts the journey's member and car, sets salespeople aside and reads
  the car's status. `journey`, `journey-no-script`.
- **`support/navigation.ts`**: the walk's `one()` reads each record's id and title from Postgres.
  `navigation-history`, `navigation-no-script`, `navigation-walk`.

The other 17 looks run on SQLite: `coverage`, `dashboard-live-in-grid`, `header-shows-name`,
`profiler-no-script`, `refused-password`, the eight `resilience-*`, `sign-in-comes-back`,
`sign-out-locks-app`, `tessera-anchors` and `tessera-markers`. `support/console.ts` `aic()` keeps
`coverage` among them: it runs `$AIC_PHP bin/aic` with the pass's environment, `AIC_DB` and
`AIC_DB_PATH` included, and asks `ddev describe` only for Mailpit's port. The `profiler*` looks
are listed by the same test, because the profiled pass runs on SQLite too.

The `postgres` list stays absent: no step uses similarity or JSON containment.

### 2026-12-04T14:44:26Z

On AIC 0.1.9 (#395) both runs of the SQLite pass start on the same migrated file, and the pass
showed what the long-lived Postgres database had been hiding. `composer run gate:23` on this tree
reported 18 steps where the PHP site answers another status than the step expects, and the
operator's trial named one look. With those 18 skipped, code's gate run showed a 19th, `sale page`,
which had answered 200 only while the failed `sale create` ran before it.
Each reads a row only DDEV's seeded database holds, or follows from a row such a step could not
make. The SQLite pass skips them by name; the Postgres pass still plays and judges every one.

`postgresLooks` gains one look, so it lists 145 and 16 run on SQLite, the 17 named above without
`tessera-anchors`:

- `tessera-anchors`: expects more than one sort head and page link in `#vehicles-table thead a,
  #vehicles-pages a`, which only a stocked inventory draws. On a fresh file the inventory is
  empty and has no pages.

The `postgres` list names 19 steps, grouped by the seeded row they need:

- **The seeded car `2023-volkswagen-tiguan-9f381a`.** `storefront car` and `vehicle feed item`
  answer 404 on a file that has no such car.
- **The seeded VIN `0LTAAA000SR104729`.** `vehicle create, VIN taken` posts that VIN to be
  refused as taken; on a fresh file it is free, so the vehicle is made (303).
- **The seeded salesperson `marcus.hale@ridgeway-motors.test`.** `lead reassign` moves the gate's
  inquiry to that member; with no such member it is refused (422).
- **The seeded customer `ada.abbott@example.test`, on the sale vehicle `0LTGATE2XSR999002`.**
  `hold create` and `sale create` post that customer and are refused (422). What follows from them
  then reads a hold or a sale that was never made: `sale page` reads the sale `sale create`
  captures, and with `sale create` skipped it answers 404; `storefront car, held` still finds the car in
  stock (200), `sale vehicle update, in stock refused` is let through because the car never sold
  (303), `sale void page`, `sale void, altered envelope` and `sale void` find no sale to void (404),
  and `sale page, voided`, whose `{note}` no sale create replaced, answers 200 where a voided sale
  answers 404.
- **The same customer on the journey's car `0LTGATE30SR999003`.** `journey, the hold for the
  customer` and `journey, the sale to the customer it is held for` are refused (422), so `journey,
  the car's public page, held` and `journey, the car's public page, sold` still find the car (200),
  and `journey, the sale's void page` and `journey, the sale voided` find no sale (404).

Making these rows in earlier steps would mean a customer and a salesperson that every Postgres run
leaves behind or must remove, with a sale on them. That is a change to the script's walk, not a
switch, so it stays a later ticket's.

### 2026-12-04T16:58:00Z

The first seeker round on run `run-fa8eb8f80331` found five more steps that the SQLite pass leaves
without their row. They answer as the script expects, but for the wrong reason, so `postgres` now
names them too, in script order. The list grows from 19 steps to 24.

- `hold create, vehicle on hold already`, `sale create, held for another customer` and `sale
  create, vehicle already sold` answer 422 because the seeded customers `ben.duarte` and
  `ada.abbott` are missing from the fresh file, not because of the hold or the sale their names
  describe.
- `sale void page, voided` reads the `{note}` that `sale create` would have captured. Its 404 comes
  from a stale capture, not from a voided sale.
- `journey, the sale` reads the capture from `journey, the sale to the customer it is held for`.
  On SQLite it would read an earlier step's capture and answer 200 without checking any sale.

`vehicle create, VIN taken` stays in `postgres` and keeps the seeded VIN. Moving it after
`vehicle create` to post `0LTGATE19SR999001` would change the step order on Postgres as well.
That belongs with the later ticket that makes rows in earlier steps.

### 2026-12-05T00:20:00Z

Operator: delivered. The run (run-fa8eb8f80331, on AIC 0.1.10) met all eight criteria with the full gate
suite green, gate:23 on both passes. AIC #395 and #397 fixed what the earlier runs found: both runs of the
SQLite pass start on one file, and the pass keeps its own `var/storage`. The held runs before this one
failed on browser looks timing out under another project's load, not on this change.

Where this ticket's text disagrees with itself, what shipped stands: the config has three keys (`sqlite`,
`postgresLooks` and the `postgres` step list, criterion 5 over criterion 7); `postgresLooks` holds exact
spec paths only (Locked-In Decision 2 over the body's "or folder prefix"); and the 14:44 comment replaces
the 10:49 one's "the postgres list stays absent".

Left open, for ticket 58: steps that can make their own rows should (criterion 5's second half; the
seeker's F4, `vehicle create, VIN taken` still posts the seeded VIN), which takes the 24 `postgres` steps
back down. A guard that refuses a prefix in `postgresLooks` would be AIC's, if it is wanted.
