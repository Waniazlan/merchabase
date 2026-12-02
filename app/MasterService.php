<?php
declare(strict_types=1);
namespace Merchabase;

final class MasterService
{
    public function __construct(private Database $db) {}

    private function projection(string $resource): string
    {
        [$table, $pk, $fields] = Resources::MAP[$resource];
        $columns = ["t.{$pk} AS \"id\""];
        foreach ($fields as $field => [$column]) {
            $columns[] = "t.{$column} AS \"{$field}\"";
        }
        $sql = implode(', ', $columns);
        if ($resource === 'staff') {
            $sql .= ", TO_CHAR(o.OwnerSince, 'YYYY-MM-DD') AS \"owner_since\", m.Specialisation AS \"specialisation\",
                CASE WHEN o.StaffID IS NOT NULL AND m.StaffID IS NOT NULL THEN 'owner_mechanic'
                     WHEN o.StaffID IS NOT NULL THEN 'owner' WHEN m.StaffID IS NOT NULL THEN 'mechanic'
                     ELSE 'general' END AS \"staff_type\"";
        }
        $sql = "SELECT {$sql} FROM {$table} t";
        if ($resource === 'staff') {
            $sql .= ' LEFT JOIN OWNER o ON o.StaffID = t.StaffID LEFT JOIN MECHANIC m ON m.StaffID = t.StaffID';
        }
        return $sql;
    }

    public function listing(string $resource, int $limit, int $offset, array $filters = []): array
    {
        [, $pk] = Resources::MAP[$resource];
        $where = [];
        $params = ['page_limit' => $limit, 'page_offset' => $offset];
        foreach ($filters as $field => $value) {
            $column = Resources::MAP[$resource][2][$field][0];
            $where[] = "t.{$column} = :{$field}";
            $params[$field] = $value;
        }
        $sql = $this->projection($resource) . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        return $this->db->rows($sql . " ORDER BY t.{$pk} OFFSET :page_offset ROWS FETCH NEXT :page_limit ROWS ONLY", $params);
    }

    public function get(string $resource, string $id): array
    {
        [, $pk] = Resources::MAP[$resource];
        return $this->db->one($this->projection($resource) . " WHERE t.{$pk} = :id", ['id' => $id])
            ?? throw new ApiError(404, 'Record not found.');
    }

    private function values(string $resource, array $input, bool $create): array
    {
        $fields = Resources::MAP[$resource][2];
        $allowed = array_keys($fields);
        if ($resource === 'staff') {
            $allowed = [...$allowed, 'owner_since', 'specialisation', ...($create ? ['staff_type'] : [])];
        }
        if (!$create && $resource === 'catalogue') {
            $allowed = ['supplier_cost'];
        }
        $required = [];
        if ($create) {
            foreach ($fields as $field => [, $type]) {
                if ($type === 'name' || $resource === 'catalogue') {
                    $required[] = $field;
                }
            }
            if ($resource === 'staff') {
                $required[] = 'staff_type';
            }
        }
        Validation::fields($input, $allowed, $required);
        if (!$input) {
            throw new ApiError(422, 'Supply at least one field.');
        }
        $result = [];
        foreach ($fields as $field => [, $type, $max]) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            if ($value === null && $type !== 'name' && $resource !== 'catalogue') {
                $result[$field] = null;
                continue;
            }
            $result[$field] = match ($type) {
                'id' => Validation::id($value, $field),
                'decimal' => Validation::decimal($value, $field),
                default => Validation::text($value, $field, $max, $type === 'name'),
            };
        }
        return $result;
    }

    private function supervisor(?string $supervisor, ?string $staffId = null): void
    {
        $seen = $staffId === null ? [] : [$staffId => true];
        while ($supervisor !== null) {
            if (isset($seen[$supervisor])) {
                throw new ApiError(422, 'Supervisor assignment would create a cycle.');
            }
            $seen[$supervisor] = true;
            $row = $this->db->one('SELECT SupervisorID AS "supervisor_id" FROM STAFF WHERE StaffID = :id', ['id' => $supervisor]);
            if ($row === null) {
                throw new ApiError(422, 'Supervisor does not exist.');
            }
            $supervisor = $row['supervisor_id'];
        }
    }

    private function lock(string $resource): void
    {
        if ($resource === 'staff') {
            $this->db->execute('LOCK TABLE STAFF IN EXCLUSIVE MODE NOWAIT');
        }
        if ($resource === 'catalogue') {
            $this->db->execute('LOCK TABLE PRODUCT_SUPPLIER IN EXCLUSIVE MODE NOWAIT');
        }
    }

    public function create(string $resource, array $input): array
    {
        $values = $this->values($resource, $input, true);
        return $this->db->transaction(function () use ($resource, $input, $values): array {
            $this->lock($resource);
            if ($resource === 'staff') {
                $this->supervisor($values['supervisor_id'] ?? null);
                if (!in_array($input['staff_type'], ['general', 'owner', 'mechanic'], true)) {
                    throw new ApiError(422, 'staff_type must be general, owner or mechanic.');
                }
                if (($input['staff_type'] !== 'owner' && array_key_exists('owner_since', $input))
                    || ($input['staff_type'] !== 'mechanic' && array_key_exists('specialisation', $input))) {
                    throw new ApiError(422, 'Subtype fields do not match staff_type.');
                }
            }
            if ($resource === 'catalogue' && $this->db->one(
                'SELECT ProductSupplierID FROM PRODUCT_SUPPLIER WHERE ProductID = :product_id AND SupplierID = :supplier_id',
                ['product_id' => $values['product_id'], 'supplier_id' => $values['supplier_id']])) {
                throw new ApiError(409, 'This supplier/product catalogue entry already exists.');
            }
            [$table, $pk, $fields] = Resources::MAP[$resource];
            $columns = array_map(static fn ($field) => $fields[$field][0], array_keys($values));
            $placeholders = array_map(static fn ($field) => ':' . $field, array_keys($values));
            $id = $this->db->insert("INSERT INTO {$table} (" . implode(', ', $columns) . ') VALUES ('
                . implode(', ', $placeholders) . ") RETURNING {$pk} INTO :generated_id", $values);
            if ($resource === 'staff' && $input['staff_type'] === 'owner') {
                $date = Validation::date($input['owner_since'] ?? null, 'owner_since');
                $this->db->execute("INSERT INTO OWNER (StaffID, OwnerSince) VALUES (:id, TO_DATE(:date_value, 'FXYYYY-MM-DD'))", ['id' => $id, 'date_value' => $date]);
            }
            if ($resource === 'staff' && $input['staff_type'] === 'mechanic') {
                $specialisation = Validation::text($input['specialisation'] ?? null, 'specialisation', 150, true);
                $this->db->execute('INSERT INTO MECHANIC (StaffID, Specialisation) VALUES (:id, :specialisation)', ['id' => $id, 'specialisation' => $specialisation]);
            }
            return $this->get($resource, $id);
        });
    }

    public function update(string $resource, string $id, array $input): array
    {
        $values = $this->values($resource, $input, false);
        return $this->db->transaction(function () use ($resource, $id, $input, $values): array {
            $this->lock($resource);
            [$table, $pk, $fields] = Resources::MAP[$resource];
            if (!$this->db->one("SELECT {$pk} FROM {$table} WHERE {$pk} = :id FOR UPDATE NOWAIT", ['id' => $id])) {
                throw new ApiError(404, 'Record not found.');
            }
            $current = $this->get($resource, $id);
            if ($resource === 'staff' && array_key_exists('supervisor_id', $values)) {
                $this->supervisor($values['supervisor_id'], $id);
            }
            if ($values) {
                $assignments = [];
                foreach ($values as $field => $value) {
                    $assignments[] = $fields[$field][0] . ' = :' . $field;
                }
                $this->db->execute("UPDATE {$table} SET " . implode(', ', $assignments) . " WHERE {$pk} = :id", [...$values, 'id' => $id]);
            }
            if ($resource === 'staff') {
                if (array_key_exists('owner_since', $input)) {
                    if (!in_array($current['staff_type'], ['owner', 'owner_mechanic'], true)) {
                        throw new ApiError(422, 'This staff member is not an owner; subtype conversion is not supported.');
                    }
                    $this->db->execute("UPDATE OWNER SET OwnerSince = TO_DATE(:date_value, 'FXYYYY-MM-DD') WHERE StaffID = :id", ['id' => $id, 'date_value' => Validation::date($input['owner_since'], 'owner_since')]);
                }
                if (array_key_exists('specialisation', $input)) {
                    if (!in_array($current['staff_type'], ['mechanic', 'owner_mechanic'], true)) {
                        throw new ApiError(422, 'This staff member is not a mechanic; subtype conversion is not supported.');
                    }
                    $this->db->execute('UPDATE MECHANIC SET Specialisation = :specialisation WHERE StaffID = :id', ['id' => $id, 'specialisation' => Validation::text($input['specialisation'], 'specialisation', 150, true)]);
                }
            }
            return $this->get($resource, $id);
        });
    }

    public function delete(string $resource, string $id): void
    {
        $this->db->transaction(function () use ($resource, $id): void {
            $this->lock($resource);
            $current = $this->get($resource, $id);
            if ($resource === 'catalogue' && $this->db->one(
                'SELECT oi.OrderItemID FROM ORDER_ITEM oi JOIN ORDERS o ON o.OrderID = oi.OrderID WHERE o.SupplierID = :supplier_id AND oi.ProductID = :product_id FETCH FIRST 1 ROW ONLY',
                ['supplier_id' => $current['supplier_id'], 'product_id' => $current['product_id']])) {
                throw new ApiError(409, 'Existing purchase orders use this catalogue entry.');
            }
            if ($resource === 'staff') {
                // Dependencies (orders and subordinates) are protected by the existing FKs.
                // A failure rolls back subtype deletes as well.
                $this->db->execute('DELETE FROM OWNER WHERE StaffID = :id', ['id' => $id]);
                $this->db->execute('DELETE FROM MECHANIC WHERE StaffID = :id', ['id' => $id]);
            }
            [$table, $pk] = Resources::MAP[$resource];
            if ($this->db->execute("DELETE FROM {$table} WHERE {$pk} = :id", ['id' => $id]) === 0) {
                throw new ApiError(404, 'Record not found.');
            }
        });
    }
}
