# Phase 3 verification

Verified on 28 November 2026 against the actual local Oracle FREEPDB1/MERCHABASE
schema using PHP 8.4.10, OCI8 3.4.1 and Oracle Instant Client 23.26.3.

Story: an API client maintains purchasing master data, confirms an order with
eligible lines, retrieves and edits it, and deletes it while PHP preserves Oracle
relationships and transaction integrity. This phase has no browser UI.

| Boundary | Result | Evidence |
| --- | --- | --- |
| PHP syntax | Passed | All application, entry-point and test PHP files lint cleanly |
| Input validation | Passed | `php tests/unit.php`: 36 checks |
| HTTP → PHP → Oracle | Passed | `/api/health`: 200, `{"data":{"status":"ok","database":"connected"}}` |
| CRUD and workflows | Passed | `python3 tests/integration.py`: 70 HTTP checks and data assertions |
| Response arithmetic | Passed | Fractional order total 15.575, replacement total 10.5; no PHP float conversion |
| Atomicity | Passed | Invalid subtype date leaves no staff row; ineligible second item leaves no order; invalid replacement preserves original date/lines |
| Referential integrity | Passed | Non-owner rejected, linked supplier/product/staff deletion rejected |
| Catalogue rules | Passed | Duplicate pair and in-use catalogue deletion rejected |
| Hierarchy | Passed | Self-supervision and indirect cycle rejected |
| Competing writes | Passed | Separate Oracle session holds catalogue lock; API order creation and catalogue deletion return 409 |
| SQL binding | Passed | SQL-looking product name stored literally; PRODUCT remains usable |
| Local/browser boundary | Passed | Unrecognized Host and foreign Origin return 403; .env URL returns 404 |
| Request errors | Passed | Invalid JSON, wrong content type, oversized body, unknown fields/methods and invalid pagination rejected |
| Missing extension | Passed | `php tests/error_paths.php driver`: safe 503 |
| Unreachable DB | Passed | `sh bin/php tests/error_paths.php database`: safe 503 without altering .env or stopping Oracle |
| Cleanup | Passed | Only test-owned IDs deleted; post-test counts in all eight tables were zero |
| UI rendering | Not applicable | Backend-only phase; no frontend implementation |
| User authentication/roles | Not applicable | User explicitly selected local-only operation without login |

Commands and prerequisites are in README.md and BACKEND_SETUP.md. Integration
tests must run with the local server started. They use synthetic records and
remove their own IDs in a finally block; if cleanup fails, affected IDs are
printed for follow-up. Identity values are consumed even when inserts roll back.

This validates the approved local API scope. It does not certify load capacity,
remote deployment security, supplier transmission, persistent drafts, reports,
or business rules enforced against arbitrary external SQL writers. Catalogue
uniqueness and hierarchy rules currently live in services, not new constraints.
