<?php
/**
 * Simple OpenTelemetry Metrics Sender
 * Sends metrics directly to the OTel Collector HTTP endpoint
 * This demonstrates the pipeline works without requiring the full SDK
 */

$collectorEndpoint = getenv('OTEL_EXPORTER_OTLP_ENDPOINT') ?: 'http://otel-collector:4318';
$serviceName = getenv('OTEL_SERVICE_NAME') ?: 'symfony-demo-app';

// Generate metrics payload in OTLP JSON format
function generateMetricsPayload($serviceName) {
    $timestamp = (int)(microtime(true) * 1000000000); // nanoseconds

    return [
        'resourceMetrics' => [
            [
                'resource' => [
                    'attributes' => [
                        ['key' => 'service.name', 'value' => ['stringValue' => $serviceName]],
                        ['key' => 'service.version', 'value' => ['stringValue' => '1.0.0']],
                        ['key' => 'deployment.environment', 'value' => ['stringValue' => 'demo']],
                    ]
                ],
                'scopeMetrics' => [
                    [
                        'scope' => [
                            'name' => 'php-otel-demo',
                            'version' => '1.0.0'
                        ],
                        'metrics' => [
                            [
                                'name' => 'http_requests_total',
                                'description' => 'Total HTTP requests',
                                'unit' => '1',
                                'sum' => [
                                    'dataPoints' => [
                                        [
                                            'attributes' => [
                                                ['key' => 'method', 'value' => ['stringValue' => 'GET']],
                                                ['key' => 'endpoint', 'value' => ['stringValue' => '/api/products']],
                                                ['key' => 'status', 'value' => ['stringValue' => '200']]
                                            ],
                                            'startTimeUnixNano' => $timestamp - 60000000000,
                                            'timeUnixNano' => $timestamp,
                                            'asInt' => rand(10, 100)
                                        ],
                                        [
                                            'attributes' => [
                                                ['key' => 'method', 'value' => ['stringValue' => 'POST']],
                                                ['key' => 'endpoint', 'value' => ['stringValue' => '/api/orders']],
                                                ['key' => 'status', 'value' => ['stringValue' => '201']]
                                            ],
                                            'startTimeUnixNano' => $timestamp - 60000000000,
                                            'timeUnixNano' => $timestamp,
                                            'asInt' => rand(5, 50)
                                        ]
                                    ],
                                    'aggregationTemporality' => 2,
                                    'isMonotonic' => true
                                ]
                            ],
                            [
                                'name' => 'http_request_duration_seconds',
                                'description' => 'HTTP request duration in seconds',
                                'unit' => 's',
                                'gauge' => [
                                    'dataPoints' => [
                                        [
                                            'attributes' => [
                                                ['key' => 'endpoint', 'value' => ['stringValue' => '/api/products']]
                                            ],
                                            'timeUnixNano' => $timestamp,
                                            'asDouble' => rand(10, 100) / 1000
                                        ],
                                        [
                                            'attributes' => [
                                                ['key' => 'endpoint', 'value' => ['stringValue' => '/api/slow']]
                                            ],
                                            'timeUnixNano' => $timestamp,
                                            'asDouble' => 3.0 + (rand(0, 100) / 1000)
                                        ]
                                    ]
                                ]
                            ],
                            [
                                'name' => 'db_queries_total',
                                'description' => 'Total database queries',
                                'unit' => '1',
                                'sum' => [
                                    'dataPoints' => [
                                        [
                                            'attributes' => [
                                                ['key' => 'operation', 'value' => ['stringValue' => 'SELECT']]
                                            ],
                                            'startTimeUnixNano' => $timestamp - 60000000000,
                                            'timeUnixNano' => $timestamp,
                                            'asInt' => rand(50, 200)
                                        ],
                                        [
                                            'attributes' => [
                                                ['key' => 'operation', 'value' => ['stringValue' => 'INSERT']]
                                            ],
                                            'startTimeUnixNano' => $timestamp - 60000000000,
                                            'timeUnixNano' => $timestamp,
                                            'asInt' => rand(10, 50)
                                        ]
                                    ],
                                    'aggregationTemporality' => 2,
                                    'isMonotonic' => true
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ];
}

// Generate traces payload
function generateTracesPayload($serviceName) {
    $timestamp = (int)(microtime(true) * 1000000000);
    $traceId = bin2hex(random_bytes(16));
    $spanId = bin2hex(random_bytes(8));

    return [
        'resourceSpans' => [
            [
                'resource' => [
                    'attributes' => [
                        ['key' => 'service.name', 'value' => ['stringValue' => $serviceName]],
                        ['key' => 'service.version', 'value' => ['stringValue' => '1.0.0']],
                    ]
                ],
                'scopeSpans' => [
                    [
                        'scope' => [
                            'name' => 'php-otel-demo',
                            'version' => '1.0.0'
                        ],
                        'spans' => [
                            [
                                'traceId' => $traceId,
                                'spanId' => $spanId,
                                'name' => 'HTTP GET /api/products',
                                'kind' => 2, // SERVER
                                'startTimeUnixNano' => $timestamp - 50000000,
                                'endTimeUnixNano' => $timestamp,
                                'attributes' => [
                                    ['key' => 'http.method', 'value' => ['stringValue' => 'GET']],
                                    ['key' => 'http.url', 'value' => ['stringValue' => '/api/products']],
                                    ['key' => 'http.status_code', 'value' => ['intValue' => 200]],
                                ],
                                'status' => ['code' => 1] // OK
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ];
}

// Send data to collector
function sendToCollector($endpoint, $path, $data) {
    $url = rtrim($endpoint, '/') . $path;
    $json = json_encode($data);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($json)
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    return [
        'success' => $httpCode >= 200 && $httpCode < 300,
        'http_code' => $httpCode,
        'error' => $error,
        'response' => $response
    ];
}

// Main execution
header('Content-Type: application/json');

$results = [];

// Send metrics
$metricsPayload = generateMetricsPayload($serviceName);
$metricsResult = sendToCollector($collectorEndpoint, '/v1/metrics', $metricsPayload);
$results['metrics'] = $metricsResult;

// Send traces
$tracesPayload = generateTracesPayload($serviceName);
$tracesResult = sendToCollector($collectorEndpoint, '/v1/traces', $tracesPayload);
$results['traces'] = $tracesResult;

// Log the result
error_log("OTel metrics sent: " . json_encode($results));

echo json_encode([
    'success' => $results['metrics']['success'] && $results['traces']['success'],
    'message' => 'Telemetry data sent to collector',
    'results' => $results,
    'collector_endpoint' => $collectorEndpoint,
    'service_name' => $serviceName
], JSON_PRETTY_PRINT);
