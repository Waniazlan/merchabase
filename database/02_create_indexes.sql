WHENEVER OSERROR EXIT FAILURE ROLLBACK
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK

-- PK indexes already cover the OWNER/MECHANIC shared foreign keys.
-- Other FK indexes support joins and dependency checks.
CREATE INDEX ix_staff_supervisor ON STAFF (SupervisorID);
CREATE INDEX ix_ps_product ON PRODUCT_SUPPLIER (ProductID);
CREATE INDEX ix_ps_supplier_product ON PRODUCT_SUPPLIER (SupplierID, ProductID);
CREATE INDEX ix_orders_supplier ON ORDERS (SupplierID);
CREATE INDEX ix_orders_owner ON ORDERS (OwnerID);
CREATE INDEX ix_oi_order ON ORDER_ITEM (OrderID);
CREATE INDEX ix_oi_product ON ORDER_ITEM (ProductID);
-- The flowchart explicitly requires searching by order date.
CREATE INDEX ix_orders_date ON ORDERS (OrderDate);
