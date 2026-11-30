---
number: 48
title: "Move to AIC 0.1.2: every staff route says what it needs"
type: chore
status: closed
created: 2026-11-30T16:00:00Z
updated: 2026-11-30T20:30:00Z
phase: "docs"
---

The operator has moved Lotline to AIC 0.1.2 (`composer update 'ignibyte/aic-*'` and
`vendor/bin/aic-gate init`, committed on this branch as d01cdba). Do not run either again.

0.1.2 refuses to build an app whose route under a protected prefix does not say what it needs
(AIC #304): `composer run build` stops at the first one, `route /app/inventory/new is under a
protected prefix, so it must say what it needs: needs: 'signed-in' or a permission.`

- Every route under `/app` (staff's `protectedPrefix('/app')`) declares `needs: 'signed-in'` in
  its module's manifest. That is what the prefix meant until now, so no page changes behavior.
  Lotline's own role checks (`Role::manages()`, `Role::Admin`, `Role::SalesManager` in the access
  services) stay as they are; moving them to AIC's permissions is a ticket of its own.
- Then make the build and every gate pass under 0.1.2, fixing whatever else the new release
  refuses in the app at its source. Report each such change in the notes.

Acceptance: `composer run build` and `composer run gate` green (gate:23 included); every
`config/native-site.json` step still answers as before.

## Comments

### 2026-11-30T16:24:27Z

The 70 routes under `/app` name `needs: 'signed-in'`. With that in, 0.1.2 refused these as well,
each fixed at its source:

- **gate:26, the folder rule.** 0.1.2 wants every enum in `src/Enum/` and every interface in
  `src/Contracts/`. Fourteen moved, their namespaces with them: the enums `ChatSide`,
  `HoldStatus`, `BulkAction`, `VehicleLocation`, `VehicleStatus`, `LeadKind`, `LeadStage`,
  `ReportKind` and `Role`, and the interfaces `CustomerPurchases`, `FinanceRates`,
  `VehiclePanel`, `VehicleSales` and `DealershipNames`. Every reference names the new namespace.
- **gate:21 and gate:23, the native compile.** 0.1.2 adds `DerivedQuery::source()` and more
  `path()` methods. Over a list whose element type only a PHPDoc gives, elephc unions every method
  of the name, so four calls stopped compiling: `CarProfiles` (`source()`), `ChatLists`,
  `VehicleActivitySource` and `CustomerPurchaseLookup` (`path()`). Each loop body now goes through
  a private helper typed with the element's class, as `native.md` asks. What each one builds is
  unchanged.
- **The coverage page (kept `coverage.spec.ts`).** 0.1.2's `code:coverage` lists 77 more surfaces
  and drops 6 (`index` and `unique` are `TableConstraints`' now, and `EntityQuery::limit` and
  `::offset` are not listed). `config/coverage.php` follows it, in its order. Each new used
  surface names a kept look, and each unused one says why.
- **Framework commands.** The build lists 14 framework commands and a job that 0.1.1 did not. The
  spec declares them under `framework`.

Two need the operator:

- **gate:0.** `composer audit` refuses `symfony/serializer` v8.1.11 (CVE-2026-133761 and
  CVE-2026-133752, reported 2026-11-25, fixed in 8.1.12). It comes in through the dev tool
  `icanhazstring/composer-unused`, not through 0.1.2, and updating it writes `vendor/`.
- **gate:23, the kept `profiler-no-script.spec.ts`.** A staff page's profile reads
  `200 · no route ·` where it read `200 · Page ·`. `AccessGates::gate()` wraps a route that has a
  need in `PermissionGate`, and `ExchangeReader::kind()` knows only `PageHandler`, `ApiHandler`
  and `StreamHandler`, so every `needs:` route profiles as no route. The defect is AIC's, and the
  look keeps its expectation.

### 2026-11-30T17:40:00Z

The operator answered both and reset the first run. This second run builds on what it left in the
tree.

- **gate:0.** The operator's bb93f16 updated `symfony/serializer` to 8.1.13 in `composer.lock`, and
  `composer audit` passes. This run does not touch `composer.json` or `composer.lock`.
- **The profiler look.** AIC 0.1.3 fixes the defect (AIC #364: a gated route profiles as its Page,
  Api or Stream), and the same commit moved Lotline to 0.1.3. `profiler-no-script.spec.ts` passes
  as it stands.
- **0.1.3 itself.** It refuses nothing new in the app. The build passes, every gate passes at code,
  and `config/coverage.php` already lists 0.1.3's 275 surfaces in its order with the right states.
- **Coverage reasons.** `ApiAccepted` and `ApiEvents` gave the MCP sentence as their reason, but
  both are general Api answers. Each now says why Lotline does not use it: every Lotline Api is a
  GET answering JSON or XML, and its live parts are Streams.
- **gate:23, the kept `chat-resume.spec.ts`.** It passed at code and then failed twice at
  complete on the native site, with no change to chat between: the fresh read gave `chatUnread` 0 where it expects 1. While the dock is open it posts
  `/chat/read` on each patch, and the read marks the visitor seen up to the chat's newest seq
  when the server handles it. The look waited only for the dock to close, so a read posted just
  before the close could land after the member's reply and mark "Two" seen. Waiting for the reads
  the browser had sent was not enough: Tessera queues a write behind another to the same targets,
  so a read can still be unsent at that point and go out after the reply. From just before the
  close until the dock opens again, the look answers each `/chat/read` itself, as the app does
  (204, no body), and it waits for any read already sent. The app is unchanged. Whether a late
  read should mark a message the dock has not shown is a question for a ticket of its own.

### 2026-11-30T20:30:00Z

The second run passed plan, code and check, then spent complete's three attempts: one on a criterion
cited without its route, two on gate:23's kept `chat-resume.spec.ts` (`chatUnread` 0 where it
expects 1). The look now answers `/chat/read` itself while the dock is closed, since its subject is
the stream; the cause, a late read marking a reply the dock never showed, is ticket 49. The
operator reset the run and delivered by hand after one full gate on the tree: `gate-summary: 30
passed, 0 deferred. Full coverage.` (482 of 482 native steps, 153 kept test files).
