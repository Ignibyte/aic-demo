---
number: 52
title: "Lotline runs on SQLite: clone, install, migrate, seed, serve"
type: feature
status: open
created: 2026-12-01T01:50:00Z
updated: 2026-12-01T01:50:00Z
phase: "plan"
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
