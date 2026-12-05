---
number: 57
title: "The plain kinds after 56: the seeker's open findings"
type: chore
status: closed
created: 2026-12-04T10:30:00Z
updated: 2026-12-05T05:10:00Z
phase: "docs"
---

Ticket 56's run delivered with four advisory seeker findings left open. Resolve each at its source, or
record why it stays:

- F3 (high): `VehicleBulkEdits`, a Form, runs the bulk edit's write, its audit notice and the photo
  removal. Decision 9 of 56 puts that flow in a Service or the controller; the Form checks values only.
- F4: `ExportWork` runs its transaction on `EntityStore` directly instead of through `Transactions`.
- F5: the five classes the run added were written by hand; write each kind with its `make:*` where one
  exists, so `.aic/made.jsonl` records it.
- F6: a 303 `PageOutcome` carries a title no controller reads; drop it or read it.

Two possible AIC follow-ups the run raised, to file in AIC if they still hold: AIC has no reader for posted
lists or uploads (`InputValues` holds single values, so `VehicleEntries::texts()` reparses the body with
`InputParser`), and `StaffSeals` repeats two `TesseraProps` methods because they accept only the request.

## Comments

### 2026-12-05T01:00:00Z

Criterion 3 is amended (operator, run-569543c8436e): `ScheduledReports` stays hand-written. A make never
writes over a file, so remaking it means deleting it first, and without it `bin/aic` does not start:
the generated `ReportsJobs` builds `ScheduledReports` on every boot (`Class
App\Reports\Service\ScheduledReports not found`). Taking its factory line out of `reports.module.php`
for the make does not work either: the rebuild then fails because `ReportsJobs` no longer fits one
generated method. The other four classes F5 names, and the new `VehicleBulkWork`, come from their makes.

**Operator, 2026-12-05: delivered** via PR #79 (32f7f84), run run-a3023c556918 complete (30 gates, full
coverage, five browser looks kept). Open seeker findings left advisory: F1 (nothing static holds controllers to
`pageTitle()`; a private `$title` breaks AIC's entity-shape rule, so it would take an AIC rule), F2 and F3 (low).
The criteria check takes no `made` citation; criterion 3 cites the gate and names the made row.
