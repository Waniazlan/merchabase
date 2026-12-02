<?php
declare(strict_types=1);
namespace Merchabase;

final class OrderService
{
    public function __construct(private Database $db) {}

    private function select(): string
    {
        return 'SELECT o.OrderID AS "id", TO_CHAR(o.OrderDate, \'YYYY-MM-DD\') AS "order_date", '
            . 'o.OwnerID AS "owner_id", o.SupplierID AS "supplier_id", '
            . '(SELECT NVL(SUM(i.Quantity * i.UnitPrice), 0) FROM ORDER_ITEM i WHERE i.OrderID = o.OrderID) AS "total_amount" FROM ORDERS o';
    }

    public function listing(int $limit, int $offset, ?string $date = null, ?string $id = null): array
    {
        $where = [];
        $params = ['page_limit' => $limit, 'page_offset' => $offset];
        if ($date !== null) {
            $where[] = "o.OrderDate >= TO_DATE(:order_date, 'FXYYYY-MM-DD') AND o.OrderDate < TO_DATE(:order_date, 'FXYYYY-MM-DD') + 1";
            $params['order_date'] = $date;
        }
        if ($id !== null) {
            $where[] = 'o.OrderID = :order_id';
            $params['order_id'] = $id;
        }
        return $this->db->rows($this->select() . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY o.OrderID OFFSET :page_offset ROWS FETCH NEXT :page_limit ROWS ONLY', $params);
    }

    public function get(string $id): array
    {
        // One statement gives header, lines and totals the same Oracle read snapshot.
        $rows = $this->db->rows('SELECT o.OrderID AS "id", TO_CHAR(o.OrderDate, \'YYYY-MM-DD\') AS "order_date", '
            . 'o.OwnerID AS "owner_id", o.SupplierID AS "supplier_id", i.OrderItemID AS "line_id", '
            . 'i.ProductID AS "product_id", p.ProductName AS "product_name", i.Quantity AS "quantity", i.UnitPrice AS "unit_price", '
            . 'i.Quantity * i.UnitPrice AS "line_total", NVL(SUM(i.Quantity * i.UnitPrice) OVER (), 0) AS "total_amount" '
            . 'FROM ORDERS o LEFT JOIN ORDER_ITEM i ON i.OrderID = o.OrderID LEFT JOIN PRODUCT p ON p.ProductID = i.ProductID '
            . 'WHERE o.OrderID = :id ORDER BY i.OrderItemID', ['id' => $id]);
        if (!$rows) {
            throw new ApiError(404, 'Order not found.');
        }
        $order = array_intersect_key($rows[0], array_flip(['id', 'order_date', 'owner_id', 'supplier_id', 'total_amount']));
        $order['items'] = [];
        foreach ($rows as $row) {
            if ($row['line_id'] !== null) {
                $order['items'][] = ['id' => $row['line_id'], ...array_intersect_key($row, array_flip(['product_id', 'product_name', 'quantity', 'unit_price', 'line_total']))];
            }
        }
        return $order;
    }

    private function items(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) < 1) {
            throw new ApiError(422, 'An order requires at least one item.');
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_array($item) || array_is_list($item)) {
                throw new ApiError(422, 'Each item must be an object.');
            }
            Validation::fields($item, ['product_id', 'quantity', 'unit_price'], ['product_id', 'quantity', 'unit_price']);
            $result[] = [
                'product_id' => Validation::id($item['product_id'], 'product_id'),
                'quantity' => Validation::decimal($item['quantity'], 'quantity', true),
                'unit_price' => Validation::decimal($item['unit_price'], 'unit_price'),
            ];
        }
        return $result;
    }

    private function lockCatalogue(): void
    {
        // Local-demo serialization: shared by catalogue mutations and order writes.
        // Prevents membership/deletion races without adding relationships to the ERD.
        $this->db->execute('LOCK TABLE PRODUCT_SUPPLIER IN EXCLUSIVE MODE NOWAIT');
    }

    private function insertItems(string $orderId, string $supplierId, array $items): void
    {
        foreach ($items as $item) {
            if (!$this->db->one('SELECT ProductSupplierID FROM PRODUCT_SUPPLIER WHERE SupplierID = :supplier_id AND ProductID = :product_id',
                ['supplier_id' => $supplierId, 'product_id' => $item['product_id']])) {
                throw new ApiError(422, 'Product is not in the selected supplier catalogue.', ['product_id' => $item['product_id']]);
            }
            $this->db->execute('INSERT INTO ORDER_ITEM (OrderID, ProductID, Quantity, UnitPrice) VALUES (:order_id, :product_id, :quantity, :unit_price)',
                ['order_id' => $orderId, ...$item]);
        }
    }

    public function create(array $input): array
    {
        Validation::fields($input, ['owner_id', 'supplier_id', 'order_date', 'items'], ['owner_id', 'supplier_id', 'order_date', 'items']);
        $owner = Validation::id($input['owner_id'], 'owner_id');
        $supplier = Validation::id($input['supplier_id'], 'supplier_id');
        $date = Validation::date($input['order_date'], 'order_date');
        $items = $this->items($input['items']);
        return $this->db->transaction(function () use ($owner, $supplier, $date, $items): array {
            $this->lockCatalogue();
            $id = $this->db->insert("INSERT INTO ORDERS (OwnerID, SupplierID, OrderDate) VALUES (:owner_id, :supplier_id, TO_DATE(:order_date, 'FXYYYY-MM-DD')) RETURNING OrderID INTO :generated_id",
                ['owner_id' => $owner, 'supplier_id' => $supplier, 'order_date' => $date]);
            $this->insertItems($id, $supplier, $items);
            return $this->get($id);
        });
    }

    public function update(string $id, array $input): array
    {
        Validation::fields($input, ['order_date', 'items']);
        if (!$input) {
            throw new ApiError(422, 'Supply order_date or items.');
        }
        $date = array_key_exists('order_date', $input) ? Validation::date($input['order_date'], 'order_date') : null;
        $items = array_key_exists('items', $input) ? $this->items($input['items']) : null;
        return $this->db->transaction(function () use ($id, $date, $items): array {
            $this->lockCatalogue();
            if (!$this->db->one('SELECT OrderID FROM ORDERS WHERE OrderID = :id FOR UPDATE NOWAIT', ['id' => $id])) {
                throw new ApiError(404, 'Order not found.');
            }
            $current = $this->get($id);
            if ($date !== null) {
                $this->db->execute("UPDATE ORDERS SET OrderDate = TO_DATE(:order_date, 'FXYYYY-MM-DD') WHERE OrderID = :id", ['id' => $id, 'order_date' => $date]);
            }
            if ($items !== null) {
                $this->db->execute('DELETE FROM ORDER_ITEM WHERE OrderID = :id', ['id' => $id]);
                $this->insertItems($id, $current['supplier_id'], $items);
            } elseif (!$current['items']) {
                throw new ApiError(422, 'An order requires at least one item.');
            }
            return $this->get($id);
        });
    }

    public function delete(string $id, array $input): void
    {
        Validation::fields($input, ['confirm'], ['confirm']);
        if ($input['confirm'] !== true) {
            throw new ApiError(422, 'Order deletion requires confirm: true.');
        }
        $this->db->transaction(function () use ($id): void {
            $this->lockCatalogue();
            if (!$this->db->one('SELECT OrderID FROM ORDERS WHERE OrderID = :id FOR UPDATE NOWAIT', ['id' => $id])) {
                throw new ApiError(404, 'Order not found.');
            }
            $this->db->execute('DELETE FROM ORDER_ITEM WHERE OrderID = :id', ['id' => $id]);
            $this->db->execute('DELETE FROM ORDERS WHERE OrderID = :id', ['id' => $id]);
        });
    }
}
