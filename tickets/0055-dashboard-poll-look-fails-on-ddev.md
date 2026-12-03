---
number: 55
title: "The dashboard-poll look fails on DDEV: two data-stream elements"
type: bug
status: closed
created: 2026-12-01T19:30:00Z
updated: 2026-12-03T19:31:42Z
phase: "plan"
---

`vendor/bin/aic-gate browser --base-url=https://aic-demo.ddev.site:8843 tests/browser/dashboard-poll.spec.ts`
fails at line 24: `[data-stream]` counts 2 where the look expects 1. It fails in UTC and in
America/Chicago alike, and passes on the compiled site in gate:23, so it is a difference between
DDEV's php-fpm reference and the compiled site (or the look reads a second stream DDEV's page
carries). Find which element is the second, then fix the page or the look at the source.

## Comments

### 2026-12-03T19:31:42Z

The second element is AIC's profiler toolbar, `<aside class="aic-toolbar" data-stream>`: `.ddev/config.yaml`
sets `AIC_PROFILER=1`, and gate:23 serves its kept looks with the profiler off, so only DDEV's page carries
it. The page is right; the look counted every stream on the page. Its two stream checks now read
`[data-stream]:not(.aic-toolbar)`. On DDEV the old look fails at line 24 (2 where 1 is expected) and the new
one passes three runs in a row. The app is unchanged.
