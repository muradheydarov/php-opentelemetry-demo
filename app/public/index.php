<?php
/**
 * OpenTelemetry Demo Application
 *
 * This is a simple PHP application demonstrating OpenTelemetry auto-instrumentation.
 * OpenTelemetry automatically instruments:
 * - HTTP requests
 * - Database queries (PDO)
 * - HTTP client calls (curl)
 */

// Error handling
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Database configuration
$dbHost = getenv('DB_HOST') ?: 'mysql';
$dbName = getenv('DB_NAME') ?: 'symfony_demo';
$dbUser = getenv('DB_USER') ?: 'symfony';
$dbPass = getenv('DB_PASS') ?: 'symfony';

// Helper functions
function jsonResponse(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

function getRequestBody(): ?array {
    $body = file_get_contents('php://input');
    return $body ? json_decode($body, true) : null;
}

function getPDO(): ?PDO {
    global $dbHost, $dbName, $dbUser, $dbPass;

    static $pdo = null;

    if ($pdo === null) {
        try {
            $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            return null;
        }
    }

    return $pdo;
}

function initDatabase(): bool {
    $pdo = getPDO();
    if (!$pdo) return false;

    try {
        // Create products table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                price DECIMAL(10, 2) NOT NULL,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Create orders table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                quantity INT NOT NULL,
                total DECIMAL(10, 2) NOT NULL,
                status VARCHAR(50) DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES products(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Insert sample products if table is empty
        $stmt = $pdo->query("SELECT COUNT(*) FROM products");
        if ($stmt->fetchColumn() == 0) {
            $pdo->exec("
                INSERT INTO products (name, price, description) VALUES
                ('Laptop', 999.99, 'High-performance laptop for developers'),
                ('Keyboard', 149.99, 'Mechanical keyboard with RGB lighting'),
                ('Monitor', 399.99, '27-inch 4K display'),
                ('Mouse', 79.99, 'Ergonomic wireless mouse'),
                ('Headphones', 199.99, 'Noise-canceling headphones')
            ");
        }

        return true;
    } catch (PDOException $e) {
        error_log("Database initialization failed: " . $e->getMessage());
        return false;
    }
}

// Router
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Log request for debugging
error_log("OpenTelemetry Demo: {$method} {$uri}");

// Route handling
switch (true) {
    // Health check
    case $uri === '/health' && $method === 'GET':
        $pdo = getPDO();
        $dbStatus = 'disconnected';

        if ($pdo) {
            try {
                $pdo->query('SELECT 1');
                $dbStatus = 'connected';
            } catch (Exception $e) {
                $dbStatus = 'error: ' . $e->getMessage();
            }
        }

        jsonResponse([
            'status' => $dbStatus === 'connected' ? 'healthy' : 'unhealthy',
            'timestamp' => date('Y-m-d H:i:s'),
            'checks' => [
                'database' => $dbStatus,
                'opentelemetry' => extension_loaded('opentelemetry') ? 'enabled' : 'disabled',
            ],
            'service' => [
                'name' => getenv('OTEL_SERVICE_NAME') ?: 'php-otel-demo',
                'version' => '1.0.0',
            ],
        ], $dbStatus === 'connected' ? 200 : 503);
        break;

    // List products
    case $uri === '/api/products' && $method === 'GET':
        $pdo = getPDO();
        if (!$pdo) {
            jsonResponse(['success' => false, 'error' => 'Database connection failed'], 500);
        }

        // Initialize database if needed
        initDatabase();

        $stmt = $pdo->query("SELECT * FROM products ORDER BY created_at DESC");
        $products = $stmt->fetchAll();

        error_log("Fetched " . count($products) . " products");

        jsonResponse([
            'success' => true,
            'data' => $products,
            'count' => count($products),
        ]);
        break;

    // Get single product
    case preg_match('#^/api/products/(\d+)$#', $uri, $matches) && $method === 'GET':
        $pdo = getPDO();
        if (!$pdo) {
            jsonResponse(['success' => false, 'error' => 'Database connection failed'], 500);
        }

        $productId = (int) $matches[1];
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            error_log("Product not found: {$productId}");
            jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
        }

        error_log("Fetched product: {$productId}");
        jsonResponse(['success' => true, 'data' => $product]);
        break;

    // Create product
    case $uri === '/api/products' && $method === 'POST':
        $pdo = getPDO();
        if (!$pdo) {
            jsonResponse(['success' => false, 'error' => 'Database connection failed'], 500);
        }

        // Initialize database if needed
        initDatabase();

        $data = getRequestBody();

        if (empty($data['name']) || !isset($data['price'])) {
            jsonResponse(['success' => false, 'error' => 'Name and price are required'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO products (name, price, description) VALUES (?, ?, ?)");
        $stmt->execute([
            $data['name'],
            $data['price'],
            $data['description'] ?? null,
        ]);

        $productId = $pdo->lastInsertId();

        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        error_log("Created product: {$productId}");

        jsonResponse([
            'success' => true,
            'data' => $product,
            'message' => 'Product created successfully',
        ], 201);
        break;

    // List orders
    case $uri === '/api/orders' && $method === 'GET':
        $pdo = getPDO();
        if (!$pdo) {
            jsonResponse(['success' => false, 'error' => 'Database connection failed'], 500);
        }

        $stmt = $pdo->query("
            SELECT o.*, p.name as product_name, p.price as product_price
            FROM orders o
            JOIN products p ON o.product_id = p.id
            ORDER BY o.created_at DESC
        ");
        $orders = $stmt->fetchAll();

        error_log("Fetched " . count($orders) . " orders");

        jsonResponse([
            'success' => true,
            'data' => $orders,
            'count' => count($orders),
        ]);
        break;

    // Create order - demonstrates distributed tracing with internal HTTP call
    case $uri === '/api/orders' && $method === 'POST':
        $pdo = getPDO();
        if (!$pdo) {
            jsonResponse(['success' => false, 'error' => 'Database connection failed'], 500);
        }

        $data = getRequestBody();

        if (empty($data['product_id']) || empty($data['quantity'])) {
            jsonResponse(['success' => false, 'error' => 'product_id and quantity are required'], 400);
        }

        $productId = (int) $data['product_id'];
        $quantity = (int) $data['quantity'];

        // Make internal HTTP call to fetch product - demonstrates distributed tracing
        // OpenTelemetry automatically propagates trace context
        error_log("Making internal HTTP call to fetch product {$productId}");

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "http://localhost/api/products/{$productId}");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            error_log("Product fetch failed via HTTP: {$productId}");
            // Fallback to direct DB query
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();

            if (!$product) {
                jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
            }
        } else {
            $productData = json_decode($response, true);
            if (!$productData['success']) {
                jsonResponse(['success' => false, 'error' => 'Product not found'], 404);
            }
            $product = $productData['data'];
        }

        // Calculate total and create order
        $total = bcmul($product['price'], (string) $quantity, 2);

        $stmt = $pdo->prepare("INSERT INTO orders (product_id, quantity, total, status) VALUES (?, ?, ?, 'confirmed')");
        $stmt->execute([$productId, $quantity, $total]);

        $orderId = $pdo->lastInsertId();

        $stmt = $pdo->prepare("
            SELECT o.*, p.name as product_name, p.price as product_price
            FROM orders o
            JOIN products p ON o.product_id = p.id
            WHERE o.id = ?
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        error_log("Created order: {$orderId}");

        jsonResponse([
            'success' => true,
            'data' => $order,
            'message' => 'Order created successfully',
        ], 201);
        break;

    // Slow endpoint - demonstrates latency tracking
    case $uri === '/api/slow' && $method === 'GET':
        error_log("Starting slow operation");

        $startTime = microtime(true);
        sleep(3);
        $duration = microtime(true) - $startTime;

        error_log("Slow operation completed in {$duration} seconds");

        jsonResponse([
            'success' => true,
            'message' => 'Slow operation completed',
            'duration_seconds' => round($duration, 2),
        ]);
        break;

    // Error endpoint - demonstrates error tracking
    case $uri === '/api/error' && $method === 'GET':
        $errorType = $_GET['type'] ?? 'exception';

        error_log("Simulating error: {$errorType}");

        switch ($errorType) {
            case 'database':
                $pdo = getPDO();
                if ($pdo) {
                    try {
                        $pdo->query("SELECT * FROM non_existent_table");
                    } catch (PDOException $e) {
                        error_log("Database error: " . $e->getMessage());
                        jsonResponse([
                            'success' => false,
                            'error' => 'Database error: ' . $e->getMessage(),
                            'type' => 'database_error',
                        ], 500);
                    }
                }
                break;

            case 'validation':
                jsonResponse([
                    'success' => false,
                    'error' => 'Validation failed: Invalid input data',
                    'type' => 'validation_error',
                ], 400);
                break;

            case 'exception':
            default:
                throw new RuntimeException('Simulated error for testing OpenTelemetry error tracking');
        }
        break;

    // Initialize database endpoint
    case $uri === '/api/init' && $method === 'POST':
        if (initDatabase()) {
            jsonResponse(['success' => true, 'message' => 'Database initialized successfully']);
        } else {
            jsonResponse(['success' => false, 'error' => 'Database initialization failed'], 500);
        }
        break;

    // Default - 404
    default:
        jsonResponse([
            'success' => false,
            'error' => 'Not Found',
            'available_endpoints' => [
                'GET /health' => 'Health check',
                'GET /api/products' => 'List all products',
                'GET /api/products/{id}' => 'Get single product',
                'POST /api/products' => 'Create product',
                'GET /api/orders' => 'List all orders',
                'POST /api/orders' => 'Create order',
                'GET /api/slow' => 'Slow operation (3s)',
                'GET /api/error' => 'Error simulation',
                'POST /api/init' => 'Initialize database',
            ],
        ], 404);
}
