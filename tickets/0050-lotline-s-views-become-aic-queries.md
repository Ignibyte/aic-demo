---
number: 50
title: "Lotline's views become AIC queries: no SQL in modules"
type: chore
status: open
created: 2026-11-30T20:10:00Z
updated: 2026-11-30T20:10:00Z
phase: "plan"
---

AIC's epic #294 (child 5): module code holds no database SQL. The operator has moved Lotline to
AIC 0.1.4 on this branch (`composer update 'ignibyte/aic-*'`). Do not run it again.

Lotline creates 19 SQL views in its migrations (`Schema::view()` with a SELECT string), in
`inventory`, `holds`, `settings`, `reports`, `dashboard`, `staff` and `chat`, and reads them as
entity types. AIC 0.1.4 has the forms that replace them:

- `ClockDates::today()`, `daysAgo()` and `secondsAgo()` with `Comparison::LessThan`,
  `GreaterOrEqual` and `GreaterThan`, for every cut-off against now or today (holds, password
  links, report exports, chat typing and recency, today's stock and staff).
- `EntityTotals::report(groupings, aggregates)` with conditions per aggregate, `DateBucket`,
  `DaysBetween`, a `Grouping`'s `Direction`, a limit, and `ReportBuckets::fill()`, for the
  dashboard tiles, months, makes and salespeople and the report pages.
- `withColumns([RelatedValue(...)])` with `OwnerCondition`, for a related count, sum, minimum or
  maximum over rows meeting conditions, one of which compares the related row with the owner row
  (chat_list's newest message and its unread count above `staff_seen`).
- `withExisting()`/`withMissing()` take `OwnerCondition` too (report_leads' sold flag, where the
  relation reaches it).
- What none of these says (a title joined from several fields, a calendar or range of days, a
  date that falls back to today) is computed in PHP in the module's service, from the rows the
  query reads.

Work:

- Each view's readers move to the AIC form, and each page shows what it showed before.
- A new migration per module drops its views with `Schema::dropView()`. The migrations that
  created them stay, as history, so a fresh database still replays them.
- Keep `config/module-sql.php`, listing exactly those history migrations: gate:8's
  `aic.moduleSql` then refuses any other SQL under `modules/`. Nothing under `modules/` calls
  `Database::fetchOne()`, `fetchAll()` or `execute()`.
- Report in the notes each view, the form that replaced it, and anything computed in PHP.

Acceptance: `composer run build` and `composer run gate` green (gate:8 and gate:23 included); every
`config/native-site.json` step still answers as before; `bin/aic migrate` on an empty database
runs every migration in order.
