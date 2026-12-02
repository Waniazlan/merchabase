<?php
declare(strict_types=1);
namespace Merchabase;

final class Database
{
    private mixed $connection;
    private bool $inTransaction = false;

    public function __construct()
    {
        if (!extension_loaded('oci8')) {
            throw new ApiError(503, 'Oracle driver is unavailable. See backend setup instructions.');
        }
        $host = Config::get('DB_HOST', 'localhost');
        $port = Config::get('DB_PORT', '1521');
        $service = Config::get('DB_SERVICE_NAME', 'FREEPDB1');
        if (!preg_match('/^[a-zA-Z0-9.\-]+$/', $host) || !ctype_digit($port)
            || !preg_match('/^[a-zA-Z0-9_.\-]+$/', $service)) {
            throw new ApiError(503, 'Invalid database endpoint configuration.');
        }
        $this->connection = @oci_new_connect(Config::get('DB_USERNAME'), Config::get('DB_PASSWORD'),
            "//{$host}:{$port}/{$service}", 'AL32UTF8');
        if (!$this->connection) {
            throw new ApiError(503, 'Database connection unavailable.');
        }
        oci_set_call_timeout($this->connection, 10000);
        $this->execute("ALTER SESSION SET NLS_NUMERIC_CHARACTERS = '.,'");
        $identity = $this->one("SELECT SYS_CONTEXT('USERENV','SESSION_USER') AS \"username\", oracle_maintained AS \"maintained\" FROM user_users");
        if ($identity['maintained'] === 'Y' || in_array($identity['username'], ['SYS', 'SYSTEM', 'PDBADMIN'], true)) {
            throw new ApiError(503, 'Use a non-system application schema.');
        }
    }

    private function fail(array|false $error): never
    {
        $code = (int) ($error['code'] ?? 0);
        // Never log SQL text, bound data, credentials or Oracle's full message.
        error_log('Oracle operation failed; code=' . $code);
        throw match ($code) {
            1 => new ApiError(409, 'A record with this key already exists.'),
            2291 => new ApiError(422, 'A referenced record does not exist.'),
            2292 => new ApiError(409, 'Related records prevent deletion.'),
            54, 60, 8177 => new ApiError(409, 'Another change is in progress. Retry the request.'),
            1400, 1438, 12899, 2290 => new ApiError(422, 'A value violates a database constraint.'),
            1013, 3113, 3114, 3135 => new ApiError(503, 'Database operation unavailable. Retry later.'),
            default => new ApiError(500, 'Database operation failed.'),
        };
    }

    private function statement(string $sql, array $params = [], ?string &$output = null, bool $returnId = false): mixed
    {
        $statement = @oci_parse($this->connection, $sql);
        if (!$statement) {
            $this->fail(oci_error($this->connection));
        }
        try {
            foreach ($params as $key => &$value) {
                if (!oci_bind_by_name($statement, ':' . $key, $value, -1, SQLT_CHR)) {
                    $this->fail(oci_error($statement));
                }
            }
            unset($value);
            if ($returnId) {
                oci_bind_by_name($statement, ':generated_id', $output, 100, SQLT_CHR);
            }
            if (!@oci_execute($statement, OCI_NO_AUTO_COMMIT)) {
                $this->fail(oci_error($statement));
            }
            return $statement;
        } catch (\Throwable $error) {
            oci_free_statement($statement);
            throw $error;
        }
    }

    public function rows(string $sql, array $params = []): array
    {
        $statement = $this->statement($sql, $params);
        try {
            $rows = [];
            $numeric = [];
            for ($column = 1; $column <= oci_num_fields($statement); $column++) {
                if (oci_field_type($statement, $column) === 'NUMBER') {
                    $numeric[] = oci_field_name($statement, $column);
                }
            }
            while (($row = oci_fetch_array($statement, OCI_ASSOC | OCI_RETURN_NULLS)) !== false) {
                foreach ($numeric as $field) {
                    if (is_string($row[$field])) {
                        // Oracle can return .5; emit 0.5 so decimal values round-trip.
                        $row[$field] = preg_replace('/^(-?)\./', '${1}0.', $row[$field]);
                    }
                }
                $rows[] = $row;
            }
            if (oci_error($statement)) {
                $this->fail(oci_error($statement));
            }
            return $rows;
        } finally {
            oci_free_statement($statement);
        }
    }

    public function one(string $sql, array $params = []): ?array
    {
        return $this->rows($sql, $params)[0] ?? null;
    }

    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->statement($sql, $params);
        try {
            return oci_num_rows($statement);
        } finally {
            oci_free_statement($statement);
        }
    }

    public function insert(string $sql, array $params): string
    {
        $id = null;
        $statement = $this->statement($sql, $params, $id, true);
        oci_free_statement($statement);
        return (string) $id;
    }

    public function transaction(callable $work): mixed
    {
        if ($this->inTransaction) {
            throw new \LogicException('Nested transactions are not supported.');
        }
        $this->inTransaction = true;
        try {
            $result = $work();
            if (!@oci_commit($this->connection)) {
                $this->fail(oci_error($this->connection));
            }
            return $result;
        } catch (\Throwable $error) {
            @oci_rollback($this->connection);
            throw $error;
        } finally {
            $this->inTransaction = false;
        }
    }

    public function __destruct()
    {
        if ($this->connection ?? false) {
            @oci_rollback($this->connection);
            oci_close($this->connection);
        }
    }
}
