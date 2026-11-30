---
number: 50
title: "Lotline's views become AIC queries: no SQL in modules"
type: chore
status: closed
created: 2026-11-30T20:10:00Z
updated: 2026-11-30T22:22:19Z
phase: "docs"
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

## Comments

### 2026-11-30T21:30:00Z

Run `run-12d50882a505`. Lotline made twenty views, not nineteen: inventory's `vehicle_listings` was the one the
count left out. All twenty are dropped, one `Drop…` migration per module (versions `2026_11_30_000001` to
`000007`). The ten migrations that made them stay, listed in `config/module-sql.php`.

| View | Replaced by | Worked out in PHP |
|---|---|---|
| `staff_today` | `ClockDates::today()` in `AccountRepository` | nothing |
| `inventory_today` | `ClockDates::today()` in `TodayRepository` | nothing |
| `vehicle_listings` | `vehicles` where `status = in_stock` | the listing key, `substr(hash('sha256', $vin), 0, 6)`; `find()` and `compared()` keep the cars whose key matches |
| `password_link_states` | `password_links`, expired when `created_at` < `daysAgo(1)` | nothing |
| `hold_states` | `holds` joined to `vehicles`, and left joined to `customers` and `users`; expired when `created_at` <= `daysAgo(2)` | the title; `placed_on` and `expires` in UTC; a trace's expired state |
| `chat_states` | `chats` where the side's typing column > `secondsAgo(5)` | nothing |
| `chat_recent` | `chat_messages` by the visitor > `secondsAgo(60)`; `chats` by key > `secondsAgo(3600)` | nothing |
| `chat_list` | `ChatTable::withMessages()`, `RelatedValue` latest (Maximum) and unread (Count, `OwnerCondition` seq > `staff_seen`), ordered and limited through `derived()` | the member's name, empty for none |
| `report_export_states` | `report_exports`, past its days when `created_at` < `daysAgo(7)` | nothing |
| `dashboard_tiles` | a `report()` over vehicles (Counts with conditions, Average of `DaysBetween`), and the sales per month | this month's and last month's keys |
| `dashboard_months` | a `report()` over sales by `DateBucket::Month`, filled by `ReportBuckets::fill()` | the months and their names (`DashboardMonths`) |
| `dashboard_makes` | a `report()` over vehicles not sold, by make | most first |
| `dashboard_salespeople` | a `report()` over sales joined to the salesperson | most first |
| `report_aged_stock` | a `report()` over vehicles not sold, grouped by `DaysBetween` (Descending) and VIN | the title; keeping those over the threshold |
| `report_day` | `report()`s over sales on today and leads in today's instants; a count of vehicles added today | today's instants |
| `report_calendar` | `RangeDays`; the months a range touches from `ReportBuckets::fill()` | the days a range may name |
| `report_ranges` | `RangeDays` | the four presets |
| `report_sales` | `report()`s over sales in the range, by month or joined to the salesperson | month labels; most revenue first |
| `report_stock` | vehicles added by the range's last day, and their sales | the day each left, the range test, each make's count and rounded average days |
| `report_leads` | leads in the range's instants, and the sales of their cars joined to the customer | the sold flag, matched ignoring case |

What the code phase decided past the spec (Locked-In Decisions 16 to 18):

- `ExportServices::reportRepository()` builds the scheduled reports' `ReportRepository`. Wiring its clock in the
  generated `ReportsJobs` would have taken that class to 16 dependencies, over PHPMD's 15 (decision 16).
- How a factory gets a clock-reading repository, within PHPMD's coupling limit of 15 and with no clone in the
  generated wiring (gate:14) (decisions 17 and 18):
  - `ChatServices` builds `new ChatRepository(…, new ClockDates(new SystemClock()))`, and `ChatAssignees` now builds
    its own two repositories from the entity store.
  - `MemberServices` takes `AccountRepository` from `LinkServices::accountRepository()` and hands it to the
    `SettingsServices` it builds. The build wires `SettingsServices`' own for the settings handlers.
  - `ReportServices` takes `ExportRepository` and `RangeRepository` from the build.
  - `BulkAuditRepository` builds its `AccountRepository` over `SystemClock`.
  - A named constructor `onSystemClock()` was tried first; PHPMD's `StaticAccess` rule refused it, and it is gone.
- Classes split out for PHPMD's coupling and size limits, each in `Repository/` and named `…Repository` for gate:26:
  dashboard's `StockFigureRepository` and `SalesFigureRepository`; reports' `AgedStockRepository`,
  `DayFigureRepository`, `SaleFigureRepository`, `MakeFigureRepository`, `LeadFigureRepository` and
  `ExportReadRepository`. The classes the rest of Lotline calls, `DashboardRepository`, `ReportRepository`,
  `FigureRepository` and `ExportRepository`, keep their methods and hand on to these.
- A report's groupings come back as text, so aged stock is sorted by its days as numbers in PHP.
- `Schema::dropView` is now used, so `config/coverage.php` shows its row, with `/app` and `dashboard-tiles.spec.ts`.
- "Today" is now PHP's clock in its default zone (America/Chicago under DDEV), where it was the database's UTC
  `current_date`. From 18:00 to midnight Chicago time the two dates differ.

Left open from the seeker's inspection: the sold flag folds emails with `strtolower()`, ASCII only, where the view
used Postgres `lower()` (F5). `TodayRepository` and `RangeRepository` no longer read the store but keep their names,
which other modules call them by (F1). The new `Row`-parameter helpers follow the app's existing elephc pattern
without a carry ticket (F2). Rows the manifest declared under names the run later changed stay as frozen rows,
declared and untouched (F3).
