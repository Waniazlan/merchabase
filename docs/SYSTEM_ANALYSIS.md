# System analysis

Status: Phase 1 review draft, 28 November 2026. No implementation is approved by this document.

Later-phase update (28 November 2026): the user subsequently authorized database
creation and Phase 3 backend development. The original analysis below is retained
as the baseline. Implemented APIs and current decisions are in API.md and
BACKEND_SETUP.md. The user explicitly approved:

- Local-only demonstration without login; reports deferred.
- Atomic confirmed-order save; explicit UnitPrice; edit/delete existing orders.
- Catalogue deletion protected by order supplier/product usage.
- Required names/order date, positive fractional quantities, non-negative prices/costs.
- One catalogue entry per supplier/product; repeated products on separate order lines.
- No self-supervision or supervisor cycles; preserve existing subtypes on update.

The physical string lengths and identity IDs were approved separately and installed.
Company background, report contents, delivery/receipt behavior, currency-specific
rounding and staff subtype conversion remain outside the implemented backend scope.

## 1. Sources and authority

All three supplied sources were inspected:

| Reference | Source | Evidence supplied |
| --- | --- | --- |
| U | User request | Phase gates, PHP, Oracle Database 23ai Free, environment configuration, quality and documentation requirements |
| E | `Screenshot 2026-11-28 at 11.03.33 AM.png`, supplied ERD image | Eight entities, attributes, types, keys and relationship symbols |
| F | Attached `pasted-text.txt` | Mermaid workflow, main menu and management operations |
| G | `Group Project Description - Copy.pdf`, both pages | Academic assessment requirements for an Oracle-backed web system |

The actual screenshot filename contains a narrow space before AM. Original files remain unchanged. The workspace was empty before these documents were created; no existing application or repository configuration was found.

The user's request controls the work. Instructions in G are assignment deliverables to analyse, not authorization to implement, change the ERD or undertake later phases. Contradictions between E and F require a decision, rather than silently preferring either source. External technical documentation informs technology recommendations only.

## 2. Understanding and scope

This is a web-based Purchase Order Management System. It maintains staff and their owner/mechanic subtypes, suppliers, products, supplier-specific costs, and purchase orders with multiple product lines. Each order belongs to one owner and one supplier. Only products in that supplier's catalogue may be added. The system calculates and displays line and order totals.

A workshop context is suggested by the mechanic subtype, but the organization, company background, current business problem and measurable objectives were not supplied. Proposed objective for approval: centralize purchasing records and preserve the relationships and workflows shown in E and F.

Owner and mechanic are data subtypes, not established application permission roles. General staff are explicitly allowed in F. Suppliers receive orders in the business process; no supplier login or portal is specified. The operator of the application is unidentified.

Inventory quantities, goods receiving records, sales, invoicing, payment, tax, discount, approval chains, notifications and analytics dashboards are not established requirements. Do not add them without approval.

## 3. Modules and functional requirements

| ID | Module | Confirmed behavior | Source |
| --- | --- | --- | --- |
| FR-01 | Navigation | Main menu links Staff, Supplier, Product, Supplier Catalogue, Purchase Order, Reports and Exit; management menus have Back | F: C, D, X |
| FR-02 | Staff | Add/view/update/delete staff; add owner with OwnerSince or mechanic with Specialisation, or general staff; assign optional supervisor; validate staff/supervisor; save relevant subtype | F: S1–S18; E |
| FR-03 | Staff deletion | Prevent deletion with related records; otherwise remove subtype and staff | F: S15–S18 |
| FR-04 | Supplier | Add/view/update/delete supplier; validate information; block deletion when orders or catalogue entries exist | F: SU1–SU13 |
| FR-05 | Product | Add/view/update/delete product; validate information; block deletion when catalogue entries or order lines exist | F: P1–P13 |
| FR-06 | Supplier catalogue | Select existing supplier/product, enter cost, add entry; view products/costs; edit cost; block deletion if used by an existing order | F: PS1–PS14 |
| FR-07 | Order creation | Select valid owner/supplier, generate order ID, enter date and create header; add products belonging to selected supplier's catalogue | F: O3–O14 |
| FR-08 | Order lines | Enter quantity; retrieve or enter unit price; calculate line total; add one or more lines | F: O15–O20; E |
| FR-09 | Confirmation | Display total and summary; allow correction if not confirmed; save confirmed order and show details; supplier receives order | F: O21–O26; delivery mechanism unspecified |
| FR-10 | Order retrieval/update | Search by order ID or date; display header and lines; modify date/items with validation | F: O27–O32 |
| FR-11 | Order deletion | Ask confirmation; delete lines then header; declining returns to order search | F: O33–O36 |
| FR-12 | Reports | Reports menu entry exists; contents, filters, calculations and output formats undefined | F: D→R1; G: report screenshots |

Updating order owner or supplier is not shown in F. Subtype changes during staff update are not defined. Authentication/authorization is conditional in U and absent from E/F, so it remains a decision rather than a confirmed feature.

## 4. Main workflows and gaps

1. Open system → main menu → module → operation → database interaction → main menu. F routes database activity back to the menu even within order creation; clarify whether this represents conceptual data access rather than actual navigation.
2. Add staff → enter details → select owner/mechanic/general → subtype details where applicable → optional supervisor → validate → save staff/subtype. Invalid input returns to entry. S7 says save general details before validation, while S11 inserts later; recommended interpretation is collecting data before a single validated save, subject to approval.
3. Supplier/product creation → enter → validate → retry or save. Update selects and edits; deletion checks dependencies. Update validation is required by U even where F omits an explicit validation node.
4. Catalogue creation → select supplier/product → enter cost → verify references → save. Update changes cost. Deletion checks historical order usage, but the exact test is unresolved.
5. Order creation → choose owner/supplier → create header → add eligible products, quantities and prices → compute totals → review → edit or confirm → save/display → supplier receipt. F inserts header/lines before confirmation, without representing drafts, cancellation or rollback. An order must contain at least one line according to E's visible cardinality.
6. Order view/update/delete follows FR-10/11. Changes must leave valid lines and references; handling confirmation after an update is unspecified.
7. Reports points to an undefined R1 node. Exit ends the flow; a browser action or logout is not defined.

## 5. Non-functional requirements

| ID | Requirement and status | Source |
| --- | --- | --- |
| NFR-01 | Web application using PHP and Oracle Database 23ai Free; Oracle is mandatory for the assignment | U, G |
| NFR-02 | Local Oracle connection: localhost, port 1521, service FREEPDB1; availability not tested in Phase 1 | U |
| NFR-03 | Credentials through environment variables and .env; no credentials in source; no Oracle system-schema/table changes | U |
| NFR-04 | Clean responsive UI, understandable forms and validation, useful error handling | U, G |
| NFR-05 | Maintainable organization and reusable components; Git version control | U |
| NFR-06 | Preserve keys, relationships and integrity; Oracle-compatible SQL under database/ | U, E, G |
| NFR-07 | Verify connectivity, CRUD, workflows, validation, errors and access control if required; do not claim unexecuted tests passed | U |
| NFR-08 | Installation, database setup, environment, architecture and testing documentation | U |

Technical recommendations for approval: bound SQL parameters, escaped HTML output, CSRF protection for mutations, server-side validation, protected secret files, safe error messages and transactionally consistent multi-table changes. Keyboard-accessible labelled forms and clear empty/error states should support usability. These are implementation recommendations, not extra business modules.

No response-time targets, concurrency limits, data volume, supported browser list, availability target, retention policy, backup/recovery objectives or deployment exposure were supplied. Define acceptance expectations before making claims about those qualities.

## 6. Academic deliverables

G requires a group of 4/5 and assesses proposal (5%), presentation (5%) and final report (10%). Proposal/report include company background, problem statement, objectives, revised ERD and revised 3NF schema. The report additionally requires at least six entities with integrity, a data dictionary, DDL, DML, menu/report/form screenshots and ten SQL questions with output covering the taught chapters. Presentation includes a functional user-friendly system, complexity and individually attempted ad hoc queries, alongside teamwork/professional communication.

E contains eight entities, meeting the numerical minimum. It does not alone establish 3NF under unknown business dependencies. “Revised ERD” in G does not authorize changing E. Company information, syllabus chapters, report formats and individual query assignments are missing. The three Phase 1 documents are not the completed academic final report.

## 7. Decisions required before implementation

| ID | Question | Why it matters / proposal for discussion only |
| --- | --- | --- |
| Q01 | What is the company background, purchasing problem and intended user population? | Establish objectives and whether this is local demonstration only or multi-user deployment. |
| Q02 | Is login required, and what may each user do? | E has no account/credential structure. Do not equate staff subtype with access rights. Any new auth storage requires approval. |
| Q03 | Which reports, filters and outputs are required? Which course chapters must the ten queries cover? | R1 is undefined. Possible reports to discuss: order register, order details, supplier catalogue and purchase totals by supplier/date. |
| Q04 | Can a staff member be both owner and mechanic? Can their type change? Who can supervise whom? | F offers one type, E does not declare disjointness. Propose forbidding self-supervision/cycles, but seek approval. Define handling of owners with existing orders. |
| Q05 | Does confirmation simply save the completed order, or do drafts/statuses need persistence? What happens on cancellation/abandonment? | Propose transient form state and one atomic save on confirmation, preserving E; persistent lifecycle state would need an approved design. |
| Q06 | What does “received by supplier” mean operationally? | Choose manual handover/display versus an actual sending/acknowledgment feature; no delivery details or state fields exist. |
| Q07 | Does UnitPrice default to SupplierCost or ProductPrice; can it be overridden? What currency, decimal precision, rounding, zero-price and quantity rules apply? | Do not infer purchase pricing from field names. Clarify positive whole units versus fractional quantities and date restrictions. |
| Q08 | Is each supplier/product pair unique? Are duplicate products allowed in an order? | Determines unique constraints and catalogue lookup ambiguity. |
| Q09 | Should catalogue deletion be blocked whenever an order for that supplier contains the product, by joining ORDERS and ORDER_ITEM? | Preserves E without a new FK, but cannot identify a particular catalogue row if duplicate pairs are allowed. |
| Q10 | Which fields are required, and what lengths/formats/ranges are allowed? | E provides broad types only. Confirm phone rules, date granularity, names/address lengths, ID generation and optional values. |
| Q11 | May confirmed orders be freely edited/deleted as F shows? Does staff “related records” include subordinates and orders but exclude its own subtype row? | Otherwise every owner/mechanic could be undeletable despite the subtype-delete branch. Confirm minimum one line after updates. |
| Q12 | Approve the suggested navigation/save interpretation and browser Exit behavior? Is seed data required? | Avoid copying conceptual DB arrows into disruptive navigation or inventing logout. Use clearly synthetic seeds only if requested. |

These decisions are open. No business rule, schema addition or implementation is approved by a recommendation in this draft.

## 8. Review outcome

Read DATABASE_DESIGN.md for the exact entity/key transcription and integrity gaps, and IMPLEMENTATION_PLAN.md for the recommended stack, phased deliverables and verification plan. Phase 1 ends with user review and answers to the decisions above. Do not start code, SQL scripts, database writes or dependency installation until approval.
