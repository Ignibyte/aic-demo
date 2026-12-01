---
number: 55
title: "The dashboard-poll look fails on DDEV: two data-stream elements"
type: bug
status: open
created: 2026-12-01T19:30:00Z
updated: 2026-12-01T19:30:00Z
phase: "plan"
---

`vendor/bin/aic-gate browser --base-url=https://aic-demo.ddev.site:8843 tests/browser/dashboard-poll.spec.ts`
fails at line 24: `[data-stream]` counts 2 where the look expects 1. It fails in UTC and in
America/Chicago alike, and passes on the compiled site in gate:23, so it is a difference between
DDEV's php-fpm reference and the compiled site (or the look reads a second stream DDEV's page
carries). Find which element is the second, then fix the page or the look at the source.
