<?php
declare(strict_types=1);
namespace Merchabase;

final class Api
{
    public function run(): void
    {
        $requestId = bin2hex(random_bytes(8));
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Request-ID: ' . $requestId);
        try {
            $this->localOnly();
            $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            if (!is_string($path) || !preg_match('#^/api/(health|staff|suppliers|products|catalogue|orders)(?:/([1-9][0-9]{0,27}))?/?$#D', $path, $match)) {
                throw new ApiError(404, 'API route not found.');
            }
            $resource = $match[1];
            $id = $match[2] ?? null;
            $allowed = $resource === 'health' ? ['GET'] : ($id === null ? ['GET', 'POST'] : ['GET', 'PATCH', 'DELETE']);
            if (!in_array($method, $allowed, true)) {
                header('Allow: ' . implode(', ', $allowed));
                throw new ApiError(405, 'Method not allowed.');
            }
            if ($resource === 'health' && $id !== null) {
                throw new ApiError(404, 'API route not found.');
            }
            $queryAllowed = $method === 'GET' && $id === null && $resource !== 'health' ? ['limit', 'offset'] : [];
            if ($method === 'GET' && $id === null && $resource === 'orders') {
                $queryAllowed = [...$queryAllowed, 'order_date', 'order_id'];
            }
            if ($method === 'GET' && $id === null && $resource === 'catalogue') {
                $queryAllowed = [...$queryAllowed, 'supplier_id', 'product_id'];
            }
            Validation::fields($_GET, $queryAllowed);
            $body = in_array($method, ['POST', 'PATCH'], true) || ($method === 'DELETE' && $resource === 'orders')
                ? $this->body() : [];
            $limit = $this->page('limit', 25, 1, 100);
            $offset = $this->page('offset', 0, 0, 1000000);
            $db = new Database();
            if ($resource === 'health') {
                $db->one('SELECT 1 FROM dual');
                $this->respond(200, ['status' => 'ok', 'database' => 'connected']);
                return;
            }
            $service = $resource === 'orders' ? new OrderService($db) : new MasterService($db);
            if ($method === 'GET') {
                if ($id !== null) {
                    $data = $resource === 'orders' ? $service->get($id) : $service->get($resource, $id);
                    $this->respond(200, $data);
                    return;
                }
                if ($resource === 'orders') {
                    $date = isset($_GET['order_date']) ? Validation::date($_GET['order_date'], 'order_date') : null;
                    $orderId = isset($_GET['order_id']) ? Validation::id($_GET['order_id'], 'order_id') : null;
                    $data = $service->listing($limit, $offset, $date, $orderId);
                } else {
                    $filters = [];
                    foreach (['supplier_id', 'product_id'] as $field) {
                        if (isset($_GET[$field])) {
                            $filters[$field] = Validation::id($_GET[$field], $field);
                        }
                    }
                    $data = $service->listing($resource, $limit, $offset, $filters);
                }
                $this->respond(200, $data, ['limit' => $limit, 'offset' => $offset, 'count' => count($data)]);
                return;
            }
            if ($method === 'POST') {
                $data = $resource === 'orders' ? $service->create($body) : $service->create($resource, $body);
                header('Location: /api/' . $resource . '/' . $data['id']);
                $this->respond(201, $data);
            } elseif ($method === 'PATCH') {
                $data = $resource === 'orders' ? $service->update($id, $body) : $service->update($resource, $id, $body);
                $this->respond(200, $data);
            } else {
                if ($resource === 'orders') {
                    $service->delete($id, $body);
                } else {
                    $service->delete($resource, $id);
                }
                http_response_code(204);
            }
        } catch (ApiError $error) {
            http_response_code($error->status);
            echo json_encode(['error' => ['message' => $error->getMessage(), 'details' => $error->details, 'request_id' => $requestId]], JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            error_log('Unhandled API failure ' . $requestId . ' type=' . get_class($error));
            http_response_code(500);
            echo json_encode(['error' => ['message' => 'Internal server error.', 'request_id' => $requestId]], JSON_THROW_ON_ERROR);
        }
    }

    private function respond(int $status, mixed $data, ?array $meta = null): void
    {
        $response = ['data' => $data];
        if ($meta !== null) {
            $response['meta'] = $meta;
        }
        $json = json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        http_response_code($status);
        echo $json;
    }

    private function body(): array
    {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new ApiError(415, 'Content-Type must be application/json.');
        }
        $stream = fopen('php://input', 'rb');
        $raw = stream_get_contents($stream, 1048577);
        fclose($stream);
        if (strlen($raw) > 1048576) {
            throw new ApiError(413, 'Request body exceeds 1 MiB.');
        }
        try {
            $object = json_decode($raw, false, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!$object instanceof \stdClass) {
                throw new ApiError(400, 'JSON body must be an object.');
            }
            return json_decode($raw, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new ApiError(400, 'Malformed JSON.');
        }
    }

    private function page(string $key, int $default, int $min, int $max): int
    {
        if (!isset($_GET[$key])) {
            return $default;
        }
        $value = $_GET[$key];
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]*)$/D', $value) || strlen($value) > 7 || (int) $value < $min || (int) $value > $max) {
            throw new ApiError(422, 'Invalid pagination value.', ['field' => $key, 'min' => $min, 'max' => $max]);
        }
        return (int) $value;
    }

    public function localOnly(): void
    {
        if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
            throw new ApiError(403, 'This demonstration API accepts local connections only.');
        }
        $authority = strtolower($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:[0-9]{1,5})?$/D', $authority)) {
            throw new ApiError(403, 'Unrecognized local host.');
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $scheme = ($_SERVER['HTTPS'] ?? '') === 'on' ? 'https' : 'http';
        if ($origin !== null && strtolower($origin) !== $scheme . '://' . $authority) {
            throw new ApiError(403, 'Cross-origin requests are not permitted.');
        }
        if (in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site'], true)) {
            throw new ApiError(403, 'Cross-site requests are not permitted.');
        }
    }
}
