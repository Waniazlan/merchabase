-- Physical lengths and identity generation approved; use an application schema.
-- Run in SQL*Plus/SQLcl as the designated application user in FREEPDB1.
-- DDL commits implicitly. This is a fresh installation, not a migration.
WHENEVER OSERROR EXIT FAILURE ROLLBACK
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK
SET ECHO OFF
SET VERIFY OFF
SET SERVEROUTPUT ON

-- Refuse system-maintained schemas, altered current schemas, wrong PDBs,
-- and existing objects before executing any CREATE TABLE statement.
DECLARE
    v_maintained VARCHAR2(1);
    v_count NUMBER;
BEGIN
    SELECT oracle_maintained INTO v_maintained FROM user_users;
    IF v_maintained = 'Y'
       OR SYS_CONTEXT('USERENV', 'ISDBA') = 'TRUE'
       OR SYS_CONTEXT('USERENV', 'SESSION_USER') <>
          SYS_CONTEXT('USERENV', 'CURRENT_SCHEMA') THEN
        RAISE_APPLICATION_ERROR(-20001, 'Connect directly as a non-system application user.');
    END IF;
    IF SYS_CONTEXT('USERENV', 'CON_NAME') <> 'FREEPDB1' THEN
        RAISE_APPLICATION_ERROR(-20002, 'Expected FREEPDB1.');
    END IF;
    SELECT COUNT(*) INTO v_count FROM user_objects
    WHERE object_name IN ('STAFF', 'OWNER', 'MECHANIC', 'SUPPLIER',
                         'PRODUCT', 'PRODUCT_SUPPLIER', 'ORDERS', 'ORDER_ITEM');
    IF v_count > 0 THEN
        RAISE_APPLICATION_ERROR(-20003, 'Target objects already exist. Review before proceeding.');
    END IF;
END;
/

CREATE TABLE STAFF (
    StaffID NUMBER GENERATED ALWAYS AS IDENTITY,
    StaffName VARCHAR2(150 CHAR),
    StaffPhoneNumber VARCHAR2(30 CHAR),
    SupervisorID NUMBER,
    CONSTRAINT pk_staff PRIMARY KEY (StaffID),
    CONSTRAINT fk_staff_supervisor FOREIGN KEY (SupervisorID) REFERENCES STAFF (StaffID)
);

CREATE TABLE OWNER (
    StaffID NUMBER,
    OwnerSince DATE,
    CONSTRAINT pk_owner PRIMARY KEY (StaffID),
    CONSTRAINT fk_owner_staff FOREIGN KEY (StaffID) REFERENCES STAFF (StaffID)
);

CREATE TABLE MECHANIC (
    StaffID NUMBER,
    Specialisation VARCHAR2(150 CHAR),
    CONSTRAINT pk_mechanic PRIMARY KEY (StaffID),
    CONSTRAINT fk_mechanic_staff FOREIGN KEY (StaffID) REFERENCES STAFF (StaffID)
);

CREATE TABLE SUPPLIER (
    SupplierID NUMBER GENERATED ALWAYS AS IDENTITY,
    SupplierName VARCHAR2(150 CHAR),
    SupplierPhoneNumber VARCHAR2(30 CHAR),
    SupplierAddress VARCHAR2(500 CHAR),
    CONSTRAINT pk_supplier PRIMARY KEY (SupplierID)
);

CREATE TABLE PRODUCT (
    ProductID NUMBER GENERATED ALWAYS AS IDENTITY,
    ProductName VARCHAR2(150 CHAR),
    ProductPrice NUMBER,
    CONSTRAINT pk_product PRIMARY KEY (ProductID)
);

CREATE TABLE PRODUCT_SUPPLIER (
    ProductSupplierID NUMBER GENERATED ALWAYS AS IDENTITY,
    ProductID NUMBER CONSTRAINT nn_ps_product NOT NULL,
    SupplierID NUMBER CONSTRAINT nn_ps_supplier NOT NULL,
    SupplierCost NUMBER,
    CONSTRAINT pk_product_supplier PRIMARY KEY (ProductSupplierID),
    CONSTRAINT fk_ps_product FOREIGN KEY (ProductID) REFERENCES PRODUCT (ProductID),
    CONSTRAINT fk_ps_supplier FOREIGN KEY (SupplierID) REFERENCES SUPPLIER (SupplierID)
);

CREATE TABLE ORDERS (
    OrderID NUMBER GENERATED ALWAYS AS IDENTITY,
    OrderDate DATE,
    SupplierID NUMBER CONSTRAINT nn_orders_supplier NOT NULL,
    OwnerID NUMBER CONSTRAINT nn_orders_owner NOT NULL,
    CONSTRAINT pk_orders PRIMARY KEY (OrderID),
    CONSTRAINT fk_orders_supplier FOREIGN KEY (SupplierID) REFERENCES SUPPLIER (SupplierID),
    CONSTRAINT fk_orders_owner FOREIGN KEY (OwnerID) REFERENCES OWNER (StaffID)
);

CREATE TABLE ORDER_ITEM (
    OrderItemID NUMBER GENERATED ALWAYS AS IDENTITY,
    OrderID NUMBER CONSTRAINT nn_oi_order NOT NULL,
    ProductID NUMBER CONSTRAINT nn_oi_product NOT NULL,
    Quantity NUMBER,
    UnitPrice NUMBER,
    CONSTRAINT pk_order_item PRIMARY KEY (OrderItemID),
    CONSTRAINT fk_oi_order FOREIGN KEY (OrderID) REFERENCES ORDERS (OrderID),
    CONSTRAINT fk_oi_product FOREIGN KEY (ProductID) REFERENCES PRODUCT (ProductID)
);

PROMPT Eight tables created. Continue with 02_create_indexes.sql.
