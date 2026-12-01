---
number: 51
title: "The settings-link-once look waits for the second link's own notice"
type: bug
status: closed
created: 2026-11-30T23:30:00Z
updated: 2026-12-01T00:14:06Z
phase: "docs"
---

Ticket 50's run saw gate:23's kept `settings-link-once.spec.ts` fail once at complete and pass on the
retry, with no change to how links are issued. After the second "send link" click the look waits for a
notice the first click already showed, so the queue worker can run before the second link is queued,
and the look reads the wrong state.

- The look waits for what only the second click produces (its own notice, or the second queued job),
  then lets the worker run.
- It passes ten runs in a row on the compiled site.

Acceptance: `composer run gate` green (gate:23 included).
