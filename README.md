# Merchabase Purchase Order Management

Phase 3 provides a local PHP JSON API backed by the existing Oracle 23ai schema.
Staff/subtypes, suppliers, products, supplier catalogue and purchase orders have
CRUD endpoints. Orders are saved atomically with their lines and calculated totals.

## Run locally

Oracle must be running in Docker with `localhost:1521/FREEPDB1` available.
The current workspace already has a protected `.env` and project-local OCI8 runtime.

```sh
sh bin/serve
```

Open <http://127.0.0.1:8000/api/health>. Success returns:

```json
{"data":{"status":"ok","database":"connected"}}
```

The server binds to loopback and has no login, as approved for the local demonstration.
It rejects non-local clients, unrecognized Host values and cross-origin requests.
Use `public/` as the document root; `.env`, application internals and SQL files
must not be served. This is a backend phase; there is no frontend page at `/`.

## Documentation

- [Backend setup and architecture](docs/BACKEND_SETUP.md)
- [API endpoints, payloads and errors](docs/API.md)
- [Verification results](docs/BACKEND_TESTING.md)
- [Database setup and schema](database/README.md)
- [Original system analysis](docs/SYSTEM_ANALYSIS.md)

## Tests

```sh
php tests/unit.php
# Run while the API is listening on 127.0.0.1:8000:
python3 tests/integration.py
# Dependency failure checks:
php tests/error_paths.php driver
sh bin/php tests/error_paths.php database
```

The driver failure check requires a PHP invocation without OCI8 loaded; skip it
if OCI8 is installed globally. The integration suite inserts synthetic records,
tests real Oracle behavior and deletes only its own records. Identity sequences
advance. Use designated demonstration/test data, not a production database.

## Scope

This phase implements the approved business rules at the API/service layer without
changing the ERD or database tables. Direct SQL can bypass rules not covered by
the existing constraints. Reports, supplier delivery/acknowledgment, persistent
drafts, staff subtype conversion and authentication are not implemented.
