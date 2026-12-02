# Implementation plan

Status: Phase 1 recommendation awaiting review. This document does not authorize later phases.

Progress update: subsequent user messages authorized and completed Phase 2
database creation and Phase 3 backend development under the user's revised phase
labels. See BACKEND_SETUP.md, API.md and BACKEND_TESTING.md for the implementation
and evidence. The original six-phase plan below is preserved for traceability.

## 1. Recommended stack

| Layer | Recommendation | Reason / limitation |
| --- | --- | --- |
| Database | User's Oracle Database 23ai Free in Docker | Required stack and academic Oracle constraint; retain FREEPDB1 |
| Backend | PHP with a small MVC structure and Composer | Straightforward server-rendered CRUD and explicit Oracle SQL; exact supported version selected after environment inspection |
| Oracle access | PHP OCI8, compatible Oracle Instant Client and bound Oracle SQL | Oracle SQL is the query language; OCI8 is the PHP connection driver |
| Frontend/UI | Server-rendered PHP templates, Bootstrap 5.3 and small vanilla JavaScript enhancements | Responsive tables/forms, reusable navigation and validation feedback without requiring a separate SPA |
| Configuration | Environment variables with a .env loader | Keep secrets outside public/ and Git; commit only placeholder .env.example |
| Version control | Git | Small reviewable commits after initialization is approved as part of implementation |
| Testing | PHP tests plus Oracle integration tests and browser workflow checks | Verify actual constraints/SQL against Oracle rather than substituting a different database |

Bootstrap is the recommended frontend UI framework; PHP supplies HTML templates. No change to the user's database/backend stack is proposed. A larger PHP framework is not needed for the specified scope; reconsider only if approved authentication or other requirements warrant it.

PHP's documentation requires Oracle client libraries for OCI8 and explains build/runtime library compatibility ([OCI8 requirements](https://www.php.net/manual/en/oci8.requirements.php), [installation](https://www.php.net/manual/en/oci8.installation.php)). Bootstrap documents its responsive mobile-first layout approach ([Bootstrap introduction](https://getbootstrap.com/docs/5.3/)). Recommendations checked on 28 November 2026; installed versions and machine architecture have not been inspected.

Phase 2 must check Mac CPU architecture, installed PHP/Composer, OCI8 and compatible client libraries. The running database container does not establish that host PHP has a working driver. For PHP on the Mac, use the supplied localhost:1521/FREEPDB1 endpoint. If PHP is later containerized, decide the appropriate Docker endpoint explicitly because localhost refers to that PHP container. Do not change the supplied host configuration silently.

## 2. Proposed architecture and UI

Browser → routes/controllers → validation and purchasing services → Oracle repositories using OCI8 → application schema in FREEPDB1. Controllers render reusable PHP templates; services own multi-table transactions and approved business checks. Database constraints provide structural integrity.

Suggested later directories: public/ for the entry point/assets, app/ for controllers/services/repositories/views, config/ for environment loading, database/ for Oracle SQL, tests/ for checks, and docs/ for documentation. Keep secrets and internal files outside the web document root.

UI proposal: main menu with the six documented modules; list/detail/form screens for management; inline field errors; dependency-aware deletion feedback; and an order editor with owner, supplier, date, eligible catalogue products, editable lines and calculated summary. The confirmation behavior, reports, permissions and Exit action remain subject to decisions in SYSTEM_ANALYSIS.md. Do not add dashboard statistics or extra modules.

## 3. Phase gates and delivery sequence

| Phase | Work | Completion evidence / gate |
| --- | --- | --- |
| 1 — Analysis | Read sources; transcribe schema; trace workflows; record gaps; recommend stack and plan | These three docs reviewed; user resolves business decisions and explicitly approves implementation |
| 2 — Stack | Inspect local runtime/client architecture and Oracle connection prerequisites; settle framework/runtime versions and application schema configuration | Agreed stack; working PHP/OCI8 prerequisites; secrets excluded from Git |
| 3 — Database | Produce approved Oracle DDL, keys, constraints, indexes and optional seeds under database/ | Scripts execute in application schema on Oracle 23ai; positive/negative integrity checks pass; no system-schema writes |
| 4 — Application | Shared layout and validation/error handling; staff/subtypes; suppliers/products; catalogue; order workflows; approved reports and conditional authentication | Each module meets its approved acceptance cases; transactions and failures preserve integrity |
| 5 — Testing | Complete integration and browser checks, fix defects and rerun affected checks | Actual outcomes recorded, including blockers and limitations; no untested completion claims |
| 6 — Documentation | README, install/database/environment guides, architecture, testing and approved academic evidence | Another developer can reproduce setup; ten approved queries have actual Oracle output; screenshots reflect working system |

Testing accompanies database and application work, with full workflow verification in Phase 5. No need to install dependencies, initialize Git, connect to Oracle or produce implementation code during Phase 1.

## 4. Proposed acceptance tests

These are test specifications only. All execution statuses are pending. Expected business outcomes marked conditional depend on user approval.

| ID | Scenario | Expected evidence / traceability |
| --- | --- | --- |
| T01 | Valid and invalid database configuration | Successful PHP-to-FREEPDB1 connection; failures display safe errors without exposing credentials (NFR-02/03/07) |
| T02 | Staff CRUD for general, owner and mechanic | Correct STAFF/subtype rows; invalid supervisor rejected; injected subtype failure rolls back staff change (FR-02) |
| T03 | Staff dependency deletion | Linked orders/subordinates block deletion under approved rule; permitted deletion removes subtype before staff (FR-03, Q11) |
| T04 | Supplier and product CRUD | Valid changes persist; invalid approved fields fail; catalogue/order references block deletion (FR-04/05) |
| T05 | Catalogue CRUD | Existing supplier/product required; cost update persists; historical-use deletion protection works; duplicate-pair behavior follows Q08/Q09 (FR-06) |
| T06 | Multi-line order and summary | Correct owner/supplier/date/lines; catalogue eligibility enforced; totals match approved price/rounding rules (FR-07/08) |
| T07 | Invalid owner/supplier/product | Non-owner staff and nonexistent references rejected; other supplier's product rejected (FR-07/08) |
| T08 | Confirmation, correction and abandonment | Approved save semantics; correction recalculates totals; failure or cancellation leaves no unintended partial order (FR-09, Q05) |
| T09 | Order retrieval and update | ID/date search returns correct header/lines; approved updates revalidate eligibility and one-line minimum (FR-10) |
| T10 | Delete order, confirm and decline | Confirmation removes lines/header atomically; decline changes nothing (FR-11) |
| T11 | Failure halfway through multi-table change | Rollback leaves original consistent data for staff/order create, update and delete (NFR-06/07) |
| T12 | Boundary/invalid input | Approved null/length/number/date rules enforced on server; decimal totals deterministic; names/phones not overrestricted (Q07/Q10) |
| T13 | Concurrent order save/catalogue deletion | Approved catalogue membership remains valid across competing writes (FR-06/07) |
| T14 | Authentication/authorization, if required | Approved role matrix tested through direct requests; unauthenticated/unauthorized changes fail; otherwise record not applicable after decision (Q02) |
| T15 | Reports and academic queries | Agreed filters/calculations and empty results verified; ten query questions have reproducible Oracle outputs (FR-12, G, Q03) |
| T16 | Browser usability/navigation | Menu/back/approved Exit work; forms usable at mobile/desktop widths and by keyboard; errors recoverable (FR-01, NFR-04) |
| T17 | Security/error behavior | Bound inputs resist SQL injection; output escaping and CSRF checks work; DB outage/constraint failures return understandable messages without internals (technical recommendations) |

Run destructive tests only against isolated, designated test data/schema. An execution log must state environment, steps, expected and actual result, and defects. Oracle-specific behavior must be tested on Oracle rather than an in-memory substitute.

## 5. Documentation and academic evidence plan

Future README links to installation, database setup, environment configuration, architecture and testing guides. Document exact verified PHP/client versions and commands, schema setup order, connection settings, secret handling, approved seed use and troubleshooting.

For G, assemble the final data dictionary, approved ERD/3NF schema, DDL/DML evidence, forms/menu/report screenshots, and ten SQL questions with actual output after implementation. Request the course chapter list before claiming full syllabus coverage. Do not invent company background or present hypothetical screenshots/output as executed evidence.

## 6. Current status and next action

Completed: all three attachments analysed; entities, workflows, requirements, academic deliverables, uncertainties and proposed implementation/test plan recorded.

Pending: user review of these documents and Q01–Q12 in SYSTEM_ANALYSIS.md. After answers, revise the analysis and capture explicit approval before starting Phase 2 or implementation. No code, SQL, database changes, dependency installation or executed application tests are part of this delivery.
