---
number: 56
title: "Services and Forms take values: adopt AIC's #387 contract"
type: feature
status: open
created: 2026-12-02T00:00:00Z
updated: 2026-12-02T00:00:00Z
phase: "plan"
---

AIC #387 moved delegation back into controllers: a controller reads the request once
(`RequestInputs::read()` → `InputValues`) and hands values to its Forms and Services, which return
values; gate:8's `aic.kindContract` and `aic.kindShape` hold every module's `src/Service/` and
`src/Form/`. Lotline's 77 one-line delegate controllers (AIC #367's count) break that contract once Lotline
takes the release that carries it. Reshape each pair: the controller owns the request and its response,
Forms take `GuardFields` and `InputValues`, page-building Services answer components or `Regions`.
Done when Lotline runs on that AIC release with gate:8 green and no other gate worse.
