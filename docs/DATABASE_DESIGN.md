# Database design analysis

Status: Phase 1 transcription and review draft. No SQL or schema changes have been implemented.

Phase 2 update: the user has requested database scripts and table creation.
Review drafts now exist in `database/`; see `database/README.md` for proposed
physical definitions and execution status. Physical definitions are now approved.
The dedicated MERCHABASE schema was created with user authorization. All eight
tables and indexes are installed in FREEPDB1; schema verification and rolled-back
integrity smoke tests passed. Application configuration now uses MERCHABASE.
The analysis below is retained as the original source baseline.

Backend update: Phase 3 now enforces the subsequently approved validation,
catalogue membership/uniqueness, hierarchy and transaction rules through PHP
services. No new database columns, keys or constraints were introduced. Direct
SQL writes remain subject only to the installed database constraints; see API.md.

## 1. ERD transcription

Types below are exactly the broad Oracle types shown in the image. Lengths, numeric precision/scale, defaults and non-key nullability are not specified. PK implies unique and non-null. FK optionality must be read with the relationship, not assumed from the FK label alone.

| Entity | Attribute | ERD type | Key/reference |
| --- | --- | --- | --- |
| STAFF | StaffID | NUMBER | PK |
| STAFF | StaffName | VARCHAR2 | — |
| STAFF | StaffPhoneNumber | VARCHAR2 | — |
| STAFF | SupervisorID | NUMBER | FK → STAFF.StaffID |
| OWNER | StaffID | NUMBER | PK, FK → STAFF.StaffID |
| OWNER | OwnerSince | DATE | — |
| MECHANIC | StaffID | NUMBER | PK, FK → STAFF.StaffID |
| MECHANIC | Specialisation | VARCHAR2 | — |
| SUPPLIER | SupplierID | NUMBER | PK |
| SUPPLIER | SupplierName | VARCHAR2 | — |
| SUPPLIER | SupplierPhoneNumber | VARCHAR2 | — |
| SUPPLIER | SupplierAddress | VARCHAR2 | — |
| PRODUCT | ProductID | NUMBER | PK |
| PRODUCT | ProductName | VARCHAR2 | — |
| PRODUCT | ProductPrice | NUMBER | — |
| PRODUCT_SUPPLIER | ProductSupplierID | NUMBER | PK |
| PRODUCT_SUPPLIER | ProductID | NUMBER | FK → PRODUCT.ProductID |
| PRODUCT_SUPPLIER | SupplierID | NUMBER | FK → SUPPLIER.SupplierID |
| PRODUCT_SUPPLIER | SupplierCost | NUMBER | — |
| ORDERS | OrderID | NUMBER | PK |
| ORDERS | OrderDate | DATE | — |
| ORDERS | SupplierID | NUMBER | FK → SUPPLIER.SupplierID |
| ORDERS | OwnerID | NUMBER | FK → OWNER.StaffID |
| ORDER_ITEM | OrderItemID | NUMBER | PK |
| ORDER_ITEM | OrderID | NUMBER | FK → ORDERS.OrderID |
| ORDER_ITEM | ProductID | NUMBER | FK → PRODUCT.ProductID |
| ORDER_ITEM | Quantity | NUMBER | — |
| ORDER_ITEM | UnitPrice | NUMBER | — |

Eight tables, 28 attributes, eight primary keys and nine foreign keys are shown. ORDERS.OwnerID references OWNER.StaffID, not a separate OwnerID attribute and not arbitrary STAFF rows. OWNER and MECHANIC reuse StaffID; their IDs must not be generated independently.

## 2. Relationships and cardinality

The following reads the visible crow's-foot symbols. Confirm with the user if the original diagram intended different optionality.

| Relationship | Parent to children | Child to parent |
| --- | --- | --- |
| STAFF supervises STAFF | Supervisor has 0..many subordinates | Staff has 0..1 supervisor |
| STAFF specializes into OWNER | Staff has 0..1 owner subtype row | Owner has exactly 1 staff row |
| STAFF specializes into MECHANIC | Staff has 0..1 mechanic subtype row | Mechanic has exactly 1 staff row |
| OWNER places ORDERS | Owner has 0..many orders | Order has exactly 1 owner |
| SUPPLIER receives ORDERS | Supplier has 0..many orders | Order has exactly 1 supplier |
| SUPPLIER quotes PRODUCT_SUPPLIER | Supplier has 0..many catalogue entries | Entry has exactly 1 supplier |
| PRODUCT appears in PRODUCT_SUPPLIER | Product has 0..many catalogue entries | Entry has exactly 1 product |
| ORDERS contains ORDER_ITEM | Order has 1..many lines | Line has exactly 1 order |
| PRODUCT appears in ORDER_ITEM | Product has 0..many order lines | Line has exactly 1 product |

PRODUCT_SUPPLIER resolves the supplier/product many-to-many relationship. ORDER_ITEM resolves order/product participation while recording quantity and price. STAFF specialization may be partial because F includes general staff. Disjoint versus overlapping owner/mechanic membership remains unresolved.

## 3. Relational schema and normalization review

The attribute table is the proposed relational schema transcription; preserve every entity and key. Under the assumption that each non-key attribute depends only on its table's key, the design is consistent with a 3NF structure: staff data is separated from subtype data, supplier/product data is separated from orders, and supplier-specific cost is in the bridge table.

This is provisional, not a proven 3NF certification. Candidate keys and functional dependencies need confirmation, especially whether (SupplierID, ProductID) identifies exactly one catalogue cost. UnitPrice appears capable of storing the order's historical price, but its meaning/default/override rules need approval. No uniqueness is established for names or phone numbers.

## 4. Integrity mapping

| Rule | Evidence | Enforcement approach for later implementation |
| --- | --- | --- |
| Every row has its stated PK | E | Named PK constraints |
| All nine references must exist | E | Named FK constraints |
| Every subtype shares an existing staff identity | E | Shared PK/FK; staff and subtype changes in one transaction |
| Supervisor is optional | E, F | Nullable SupervisorID; self-reference FK |
| Required parent participation | E cardinalities | Non-null relationship FKs except SupervisorID, subject to confirming diagram reading |
| Each order has at least one line | E, F | Service-level atomic validation; ordinary child FK cannot force a parent to have children |
| Product belongs to order supplier's catalogue | F: O12–O14 | Cross-table validation during creation and update; current FKs alone do not enforce this |
| Protect referenced supplier/product | F | FK rejection plus clear validation message; no blanket cascade deletion |
| Protect referenced staff | F | Check orders through OWNER and subordinates; clarify subtype treatment and deletion policy |
| Delete order lines before header | F: O35–O36 | Explicit ordered deletes in one transaction |
| Catalogue used by an order cannot be deleted | F: PS12 | Proposed supplier/product join check; no direct order-to-catalogue FK exists |

Concurrent catalogue removal and order creation could invalidate catalogue membership even if each request independently checks it. After approval, design transaction/locking behavior and concurrency tests around both operations. If writes outside the application must enforce these cross-table rules, discuss database-side enforcement explicitly; do not add triggers or schema relationships silently.

## 5. Unspecified constraints and physical design

The following are proposals or open choices, not constraints extracted from E:

- VARCHAR2 lengths and character semantics; numeric ID precision; money precision/scale; date-only versus time-bearing values.
- Required non-key fields, trimmed/empty values, phone formats, allowed dates and bounds.
- Positive integer versus fractional Quantity; whether zero or negative costs/prices are allowed; monetary currency/rounding.
- Unique (SupplierID, ProductID) catalogue pair and unique (OrderID, ProductID) line pair.
- Self-supervision and longer hierarchy cycle restrictions; subtype exclusivity and conversions.
- Identity versus sequence-based IDs. F explicitly generates OrderID; generation of other independent PKs needs agreement. Do not promise gap-free numbers.
- Foreign-key indexes and an OrderDate search index are candidates to assess against approved queries. Reuse indexes where their leading columns serve the same access path; avoid redundant PK indexes.

Oracle SQL DDL will need explicit string sizes and chosen numeric definitions before it is runnable. Do not fill those gaps with invented business limits. No default current date, automatic status, audit fields or soft-delete columns are authorized.

## 6. Calculated values and lifecycle gaps

F defines line total as a calculation from Quantity and UnitPrice and order total from its lines. Neither total exists as a stored attribute in E. Proposed implementation: derive totals when displaying/querying, with approved decimal arithmetic and rounding; no extra total columns.

E contains no draft/confirmed/received status, delivery recipient address, authentication credentials, currency, tax or cancellation data. Confirm whether confirmation is simply the final save and supplier receipt an external manual step. Persistent statuses or delivery integration require explicit requirements and design approval.

The catalogue deletion rule could be implemented without changing E by finding any ORDER_ITEM whose ProductID matches and whose ORDERS.SupplierID matches the catalogue supplier. This is a proposal to resolve F/E mismatch; it must be approved, especially if duplicate catalogue pairs are allowed.

## 7. Planned Oracle delivery after approval

Use only the designated application schema in FREEPDB1; no system schema/table modifications. Credentials belong in protected environment configuration, never scripts. Confirm the application schema and available privileges without requesting passwords in documents/chat.

Future database/ deliverables: ordered table/constraint scripts, justified indexes, approved seed DML if needed, verification queries and the academic query set. Create STAFF before OWNER/MECHANIC, SUPPLIER and PRODUCT before their dependants, then PRODUCT_SUPPLIER and ORDERS, then ORDER_ITEM. The STAFF self-reference can be declared on its table. Insert supervisors before subordinate seed rows, and all parent seed rows before children.

DDL execution, rollback/cleanup procedures, client compatibility and actual Oracle 23ai behavior will be verified in later phases. No database connectivity or SQL execution was attempted in Phase 1.
