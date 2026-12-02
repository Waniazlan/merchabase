# Phase 2 — Database Design

Status: tables/indexes created and verified in MERCHABASE on 28 November 2026. The Docker container is
`oracle23ai`, image `container-registry.oracle.com/database/free:23.5.0.0`,
with host port 1521 exposed. SQL*Plus application-schema connection and execution
inside this container succeeded against FREEPDB1. Host PHP connectivity is not yet tested.

## Review decisions

The script preserves the ERD's eight entities, 28 columns, eight PKs and nine FKs.
Physical choices approved by the user's “ok done” response:

- Names and specialisation: VARCHAR2(150 CHAR).
- Phone numbers: VARCHAR2(30 CHAR); address: VARCHAR2(500 CHAR).
- Six independent IDs: NUMBER GENERATED ALWAYS AS IDENTITY. OWNER and MECHANIC
  share STAFF IDs. Generated values are not guaranteed to be consecutive.

Remaining NUMBER and DATE attributes retain the original broad types. Required
parent FKs use NOT NULL according to the ERD; SupervisorID remains optional.
Other non-key required-field rules remain undecided, so those attributes are
currently nullable. No seed data or extra business CHECK/UNIQUE constraints are
introduced. This is the implemented structural schema, not complete business-rule enforcement.

Minimum one line per order, catalogue eligibility, historical catalogue deletion
protection and supervisor cycles are not enforced by these ordinary PK/FK
constraints. The subsequently approved Phase 3 rules are implemented in PHP
services; see [API documentation](../docs/API.md). Direct SQL can bypass those
service rules. Subtype conversion remains outside this phase.

## Connection and execution

For a fresh setup, copy .env.example to .env and populate credentials for the designated existing
application schema. Do not use SYS, SYSTEM or another Oracle-maintained schema.
The table scripts do not create users or grant privileges. The authorized local
setup created MERCHABASE with CREATE SESSION, CREATE TABLE, CREATE SEQUENCE and
a 100 MB quota on USERS. CREATE SEQUENCE is required for identity columns.
The generated application password is stored only in the protected .env file;
the administrator credentials have been removed from application configuration.

SQL*Plus does not automatically load .env. Credentials must be supplied securely
by the connection process or entered at its password prompt, never embedded in
SQL files or command-line arguments. With SQL*Plus installed, connect using
`sqlplus application_username@//localhost:1521/FREEPDB1` and enter the password
when prompted. Replace application_username with the approved schema name.

For a fresh empty schema, from the repository root in that session run
(already executed locally; do not rerun creation scripts on this installation):

```sql
@database/01_create_tables.sql
@database/02_create_indexes.sql
@database/03_verify_schema.sql
@database/04_smoke_test.sql
```

Only run the index script in the same validated application-schema session.
The first script rejects system users, wrong PDB/current schema and preexisting
target objects. It does not drop or replace anything. Oracle DDL commits
implicitly: a later failure can leave earlier tables/indexes in place despite
WHENEVER SQLERROR rollback. Stop and inspect partial installation rather than
rerunning or dropping objects automatically.

The verification script checks object counts and enabled/validated constraints,
then lists columns, FK targets and indexes for inspection. It is not a substitute
for full application and concurrency tests. The smoke test inserts temporary
records across all eight tables, checks an update/total, rejects a non-owner FK,
rejects protected deletion and duplicate PK, deletes an order, and rolls back.
It leaves no test records but consumes identity values.

Reference: Oracle's [SQL Language Reference, CREATE TABLE](https://docs.oracle.com/en/database/oracle/oracle-database/23/sqlrf/CREATE-TABLE.html).

## Execution record

- Docker container inspection: completed.
- Application schema MERCHABASE created with user authorization; no application
  tables created in system schemas. .env permissions are 0600; example credentials blank.
- Physical definition approval: received.
- SQL*Plus availability inside oracle23ai: verified.
- Initial CREATE TABLE attempt failed with ORA-01031 before any table creation.
  Granted CREATE SEQUENCE for identity support and successfully reran installation.
- Table/index creation and Oracle verification: passed; eight tables, 28 columns,
  eight PKs, nine FKs, six identities and 16 valid indexes (eight PK plus eight explicit).
- Integrity smoke test: passed; all synthetic records rolled back.
- Actual outputs: verification-output.txt and smoke-test-output.txt.
