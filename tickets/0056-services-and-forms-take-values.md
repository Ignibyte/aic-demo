---
number: 56
title: "Services and Forms take values: adopt AIC's #387 contract"
type: feature
status: open
created: 2026-12-02T00:00:00Z
updated: 2026-12-04T04:49:59Z
phase: "plan"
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
