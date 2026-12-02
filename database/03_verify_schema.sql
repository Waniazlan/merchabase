WHENEVER OSERROR EXIT FAILURE ROLLBACK
WHENEVER SQLERROR EXIT SQL.SQLCODE ROLLBACK
SET SERVEROUTPUT ON
SET LINESIZE 200
SET PAGESIZE 100

DECLARE
    v_tables NUMBER;
    v_columns NUMBER;
    v_pks NUMBER;
    v_fks NUMBER;
    v_identity NUMBER;
    v_invalid NUMBER;
BEGIN
    SELECT COUNT(*) INTO v_tables FROM user_tables
    WHERE table_name IN ('STAFF','OWNER','MECHANIC','SUPPLIER','PRODUCT',
                         'PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM');
    SELECT COUNT(*), COUNT(CASE WHEN identity_column = 'YES' THEN 1 END)
    INTO v_columns, v_identity FROM user_tab_columns
    WHERE table_name IN ('STAFF','OWNER','MECHANIC','SUPPLIER','PRODUCT',
                         'PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM');
    SELECT COUNT(CASE WHEN constraint_type = 'P' THEN 1 END),
           COUNT(CASE WHEN constraint_type = 'R' THEN 1 END),
           COUNT(CASE WHEN status <> 'ENABLED' OR validated <> 'VALIDATED' THEN 1 END)
    INTO v_pks, v_fks, v_invalid FROM user_constraints
    WHERE table_name IN ('STAFF','OWNER','MECHANIC','SUPPLIER','PRODUCT',
                         'PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM');
    IF v_tables <> 8 OR v_columns <> 28 OR v_pks <> 8 OR v_fks <> 9
       OR v_identity <> 6 OR v_invalid <> 0 THEN
        RAISE_APPLICATION_ERROR(-20010, 'Schema counts or constraint status differ from expected design.');
    END IF;
    DBMS_OUTPUT.PUT_LINE('PASS: schema counts and constraint status. Inspect definitions below.');
END;
/

SELECT table_name, column_name, data_type, char_length, char_used,
       nullable, identity_column
FROM user_tab_columns
WHERE table_name IN ('STAFF','OWNER','MECHANIC','SUPPLIER','PRODUCT',
                     'PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM')
ORDER BY table_name, column_id;

SELECT c.table_name, cc.column_name, c.constraint_name,
       p.table_name AS parent_table, pc.column_name AS parent_column, c.delete_rule
FROM user_constraints c
JOIN user_cons_columns cc ON cc.constraint_name = c.constraint_name
JOIN user_constraints p ON p.constraint_name = c.r_constraint_name
JOIN user_cons_columns pc ON pc.constraint_name = p.constraint_name AND pc.position = cc.position
WHERE c.constraint_type = 'R'
  AND c.table_name IN ('STAFF','OWNER','MECHANIC','PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM')
ORDER BY c.table_name, c.constraint_name;

SELECT table_name, index_name, status FROM user_indexes
WHERE table_name IN ('STAFF','OWNER','MECHANIC','SUPPLIER','PRODUCT',
                     'PRODUCT_SUPPLIER','ORDERS','ORDER_ITEM')
ORDER BY table_name, index_name;
