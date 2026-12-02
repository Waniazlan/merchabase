-- Transient synthetic records; always rolled back. Identity numbers are consumed.
WHENEVER SQLERROR EXIT FAILURE ROLLBACK
SET SERVEROUTPUT ON
DECLARE
    s NUMBER; m NUMBER; supplier_id NUMBER; product_id NUMBER;
    order_id NUMBER; line_id NUMBER; n NUMBER;
BEGIN
    SAVEPOINT smoke_start;
    INSERT INTO STAFF (StaffName) VALUES ('TEST owner') RETURNING StaffID INTO s;
    INSERT INTO OWNER (StaffID, OwnerSince) VALUES (s, DATE '2026-01-01');
    INSERT INTO STAFF (StaffName, SupervisorID) VALUES ('TEST mechanic', s) RETURNING StaffID INTO m;
    INSERT INTO MECHANIC (StaffID, Specialisation) VALUES (m, 'TEST');
    INSERT INTO SUPPLIER (SupplierName) VALUES ('TEST supplier') RETURNING SupplierID INTO supplier_id;
    INSERT INTO PRODUCT (ProductName, ProductPrice) VALUES ('TEST product', 12.5) RETURNING ProductID INTO product_id;
    INSERT INTO PRODUCT_SUPPLIER (SupplierID, ProductID, SupplierCost) VALUES (supplier_id, product_id, 10);
    INSERT INTO ORDERS (OwnerID, SupplierID, OrderDate) VALUES (s, supplier_id, DATE '2026-11-28') RETURNING OrderID INTO order_id;
    INSERT INTO ORDER_ITEM (OrderID, ProductID, Quantity, UnitPrice) VALUES (order_id, product_id, 2, 10) RETURNING OrderItemID INTO line_id;
    UPDATE ORDER_ITEM SET Quantity = 3 WHERE OrderItemID = line_id;
    SELECT SUM(Quantity * UnitPrice) INTO n FROM ORDER_ITEM WHERE OrderID = order_id;
    IF n <> 30 THEN RAISE_APPLICATION_ERROR(-20020, 'Incorrect line total'); END IF;
    BEGIN
        INSERT INTO ORDERS (OwnerID, SupplierID) VALUES (m, supplier_id);
        RAISE_APPLICATION_ERROR(-20021, 'Non-owner unexpectedly accepted');
    EXCEPTION WHEN OTHERS THEN IF SQLCODE <> -2291 THEN RAISE; END IF;
    END;
    BEGIN
        DELETE FROM SUPPLIER WHERE SupplierID = supplier_id;
        RAISE_APPLICATION_ERROR(-20022, 'Referenced supplier unexpectedly deleted');
    EXCEPTION WHEN OTHERS THEN IF SQLCODE <> -2292 THEN RAISE; END IF;
    END;
    BEGIN
        INSERT INTO OWNER (StaffID) VALUES (s);
        RAISE_APPLICATION_ERROR(-20023, 'Duplicate primary key accepted');
    EXCEPTION WHEN OTHERS THEN IF SQLCODE <> -1 THEN RAISE; END IF;
    END;
    DELETE FROM ORDER_ITEM WHERE OrderItemID = line_id;
    DELETE FROM ORDERS WHERE OrderID = order_id;
    SELECT COUNT(*) INTO n FROM ORDERS WHERE OrderID = order_id;
    IF n <> 0 THEN RAISE_APPLICATION_ERROR(-20024, 'Order deletion failed'); END IF;
    ROLLBACK TO smoke_start;
    SELECT COUNT(*) INTO n FROM STAFF WHERE StaffID IN (s,m);
    IF n <> 0 THEN RAISE_APPLICATION_ERROR(-20025, 'Rollback failed'); END IF;
    DBMS_OUTPUT.PUT_LINE('PASS: eight-table inserts, line update/total, owner FK, protected deletion, PK uniqueness, order deletion and rollback.');
EXCEPTION WHEN OTHERS THEN
    ROLLBACK TO smoke_start;
    RAISE;
END;
/
