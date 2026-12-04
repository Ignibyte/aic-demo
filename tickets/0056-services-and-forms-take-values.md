---
number: 56
title: "Services and Forms take values: adopt AIC's #387 contract"
type: feature
status: closed
created: 2026-12-02T00:00:00Z
updated: 2026-12-04T10:23:07Z
phase: "docs"
---

AIC #387 moved delegation back into controllers: a controller reads the request once
(`RequestInputs::read()` → `InputValues`) and hands values to its Forms and Services, which return
values; gate:8's `aic.kindContract` and `aic.kindShape` hold every module's `src/Service/` and
`src/Form/`. Lotline's 77 one-line delegate controllers (AIC #367's count) break that contract once Lotline
takes the release that carries it. Reshape each pair: the controller owns the request and its response,
Forms take `GuardFields` and `InputValues`, page-building Services answer components or `Regions`.
Done when Lotline runs on that AIC release with gate:8 green and no other gate worse.

## Comments

### 2026-12-04T04:49:59Z

Operator: Lotline now takes AIC 0.1.7 (composer.lock; the compiler release aic-v0.27.10-2 through
`aic-gate tools`). 0.1.7 carries #388 as well as #387, so gate:8 green means both. Measured on 0.1.7 before
this run: gate:8 finds 573 errors in 176 files across 20 modules: `aic.kindContract` 457 (Services and Forms
taking the request or answering a response), `aic.repositoryShape` 61, `aic.entityShape` 46, `aic.kindShape`
5 and `aic.notificationPlace` 2. AIC's `make:service`, `make:form`, `make:repository` and `make:value`
(#389) write each kind to its contract, and `framework/docs/modules.md` ("Services and Forms take values",
"Plain kinds") states the rules. A plan may split the work into slices (one module or kind at a time) as
long as the ticket ends with gate:8 green and no other gate worse.

### 2026-12-04T06:16:48Z

Operator, answering the first run's question at code (gate:14's clones in `build/generated/`, and the
dealership profile read twice once `DealershipNameRepository` kept no state): both are AIC defects, not
Lotline work. AIC fixes the builder, and the kept looks stay as they are (Decision 4). Leave the tree as
it is; the operator releases 0.1.8, resets the run, moves `composer.lock` and restarts it on this ticket.

### 2026-12-04T08:14:57Z

Operator: AIC 0.1.8 is installed (74db5f2). #392 builds each exported composite service once in a
generated `<M>Exports`, so `composer run build` clears gate:14 with no Lotline change. #393 adds
`AIC\Entity\Application\RequestRow`, the one mutable holder a readonly Repository may keep:
`DealershipNameRepository` takes `private RequestRow $requestRow = new RequestRow()` as a constructor
default and reads the profile once per request. Start a new run on 56 and take it to complete.

### 2026-12-04T09:32:39Z

Run `run-5c1af3a017d2`, on AIC 0.1.8: all 30 gates pass, gate:8 among them, with no baseline,
suppression or gate setting added, and no kept look or gate:23 step edited.

- `DealershipNameRepository` holds the profile's row in a `RequestRow` (#393), so the finance
  calculator and the footer read it once per request again, and the kept looks
  `profiler-finance-calculator` and `profiler-no-script` pass as they stand.
- gate:14 passes on the rebuilt `build/generated/` (#392); Lotline's wiring is unchanged for it.
- `VehicleBulkPost`, `VehiclePhotoPost` and `VehicleFeedApi` kept private helpers that read the request,
  which #99 refuses in a controller. The bulk edit's `vins[]` and `page[]` are now read from the posted body
  through AIC's `InputParser` (`VehicleEntries::texts()`), since `InputValues` holds single values alone;
  the photo's upload and the feed's `make` are read inline in `page()` and `api()`.
- `PageOutcome`'s constructor guards that it names a path exactly when it is a 303.
- The Coverage page's `PageDocument` row is reasoned now: no Lotline class names the type once
  controllers build their own responses, and `bin/aic code:coverage` lists it unused.
- The reports and panels READMEs name `ScheduledReports` and the panels' no-argument build as they stand.

The seeker's open findings, left for review: `VehicleBulkEdits` (a Form) still runs the batch's write,
audit and photo removal; `ExportWork` runs its transaction on the `EntityStore` instead of `Transactions`;
the five new classes were written by hand rather than through `make:*`; and a 303 `PageOutcome` carries a
title no controller reads.

### 2026-12-04T10:30:00Z

Operator: delivered. The run (run-5c1af3a017d2, on AIC 0.1.8) met all eight criteria with the full
gate suite green; the dealership plugin keeps its profile in AIC's `RequestRow` (#393), and the build's
`<M>Exports` (#392) removed the generated clones. The seeker's open findings F3 to F6 and two possible
AIC follow-ups are ticket 57.
