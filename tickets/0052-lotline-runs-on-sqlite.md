---
number: 52
title: "Lotline runs on SQLite: clone, install, migrate, seed, serve"
type: feature
status: closed
created: 2026-12-01T01:50:00Z
updated: 2026-12-01T05:33:00Z
phase: "docs"
---

AIC #293 (its #373): Lotline runs with no Postgres. The operator has moved Lotline to AIC 0.1.5
on this branch (`composer update 'ignibyte/aic-*'`); do not run it again. 0.1.5 runs on a SQLite
file with `AIC_DB=sqlite` and `AIC_DB_PATH` (framework/docs/systems.md, "Data"); Postgres stays
the production database.

- The modules that bind `PasswordHasher` to `PgcryptoPasswordHasher` bind
  `DatabasePasswordHasher` instead: pgcrypto's bcrypt on Postgres (every stored hash stays
  valid), PBKDF2 in PHP on SQLite.
- `bin/aic migrate` runs every Lotline migration in order on an empty SQLite file, and the seed
  (`ddev install`'s or the app's own) fills it. Fix at its source whatever 0.1.5 refuses on
  SQLite, naming each in the notes.
- `config/native-site.json` says `"sqlite": true`, so gate:23 runs a second pass on a fresh
  SQLite file; steps that need a form only Postgres has (similarity, JSON containment) are named
  in its `postgres` list, each with its reason in the notes. Steps and kept looks read only
  what earlier steps or the seed made.
- README: the quickest path is clone, `composer install`, `export AIC_DB=sqlite`, `bin/aic
  migrate`, seed, serve (the PHP reference with `php -S`, or the compiled site).

Acceptance: `composer run build` and `composer run gate` green on Postgres, gate:23's SQLite
pass included; the README's SQLite path works from an empty file.

## Comments

### 2026-12-01T02:11:42Z

On SQLite, 0.1.5 asked for these, each fixed at its source:

- **The database.** `config/database.php` reads `AIC_DB` and `AIC_DB_PATH` as 0.1.5's scaffold
  does: `AIC_DB=sqlite` runs on `AIC_DB_PATH`, by default `var/aic.sqlite`. With no `AIC_DB`,
  every `PG*` setting reads as before.
- **Passwords.** The staff manifest binds `PasswordHasher` to `DatabasePasswordHasher`:
  pgcrypto's bcrypt on Postgres, so the hashes DDEV holds stay valid, and PBKDF2-SHA256 in PHP
  on SQLite. No other module bound `PgcryptoPasswordHasher`.
- **`user:remove`.** SQLite reports the sale's refused foreign key as SQLSTATE `23000`, not
  Postgres's `23503`, so the command threw where it should say to deactivate the member. It
  accepts either code; a delete from `users` meets no unique key, check or guard, so on SQLite
  `23000` can only be that key. The new kept look `user-remove-sold.spec.ts` shows it.
- **The coverage page (kept `coverage.spec.ts`).** 0.1.5's `code:coverage` lists five more
  surfaces: the contracts `DecimalSql`, `SqlDialect`, `TimeSql` and `TypeNames`, and
  `TypeNames::name`. `config/coverage.php` follows it, in its order, with a reasoned row for each:
  only AIC implements them, in its Postgres and SQLite dialects.

`bin/aic migrate` applied every migration to an empty file as it stood, and the four seeds
filled it (60 vehicles, 40 customers, 44 sales, the admin and four staff). The README's new "On
SQLite, without DDEV" path, run as written on an empty file, serves `/health` 200, and the admin
signs in and opens the inventory, sales, customers and settings.

**gate:23's SQLite pass stays off in this run** (the operator's answer (B) at code). 143 of the
154 kept looks the pass would run set up and read rows through `support/inventory.ts` `sql()`,
which runs psql with Postgres's dialect (`now()`, `::jsonb`, `RETURNING`, `ILIKE`, `interval` and
more), so on SQLite they fail to connect or write to the wrong database. `config/native-site.json`
does not say `"sqlite": true`, and the `postgres` list is absent: no step needs similarity or JSON
containment. The operator files AIC #379, which lets a script keep its kept looks out of the
SQLite pass, and ticket 53, which turns Lotline's pass on once 0.1.6 has it.

### 2026-12-01T04:05:08Z

gate:21 failed in 0.1.5 itself: `EntityJoins::type()` (#374) destructures a mixed tuple, so elephc
read its return as `FieldType|string` and the probe of `App\Generated\SiteRoutes` did not compile.
The operator answered (A): AIC fixed it as #380 in 0.1.6, and moved Lotline to 0.1.6 with
`composer update 'ignibyte/aic-*'` alone. `composer.lock` and the scaffold's `bootstrap/serve.php`
changed with that update, not in this run; the spec declares both late. 0.1.6's
`bootstrap/serve.php` no longer refuses `AIC_PROFILER` on SQLite.

After `composer run build` on 0.1.6, `config/coverage.php` matches `bin/aic code:coverage` row for
row: 280 surfaces, the same groups, order and state. 0.1.6 lists nothing beyond the five rows
added above.

The README still says to leave `AIC_PROFILER` unset on SQLite. On 0.1.6 the profiler records
there (an empty file with the four seeds, `AIC_PROFILER=1`: `aic_profiles` holds each request and
`/_profiler/{id}` opens it), but `/_profiler` lists none of them: `ProfileReader::rows()` binds
the status filter's 0 as the text `'0'`, and SQLite's `'0' = 0` is false, so `(? = 0 OR status =
?)` holds for no row. `/_profiler?status=200` lists all four. That defect is AIC's and goes to the
operator; the README's line stays until a release fixes it.

On the same SQLite file (migrated empty on 0.1.6, the four seeds run), `user:remove` answers as
on Postgres. `bin/aic user:remove dana.whitlock@ridgeway-motors.test`, a seller eleven sales
name, exits 1 with "records name them; deactivate them in the settings instead." and the row
stays. A newcomer from `user:add` is removed with exit 0, and a second remove finds no such
member and exits 1. This is criterion 7's SQLite half, run by hand per the answer (B).
