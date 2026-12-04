---
number: 57
title: "The plain kinds after 56: the seeker's open findings"
type: chore
status: open
created: 2026-12-04T10:30:00Z
updated: 2026-12-04T10:30:00Z
phase: "plan"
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
