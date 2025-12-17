# Symfony OpenTelemetry Demo

A complete Proof of Concept demonstrating OpenTelemetry auto-instrumentation with a Symfony PHP application. This demo shows how to add full observability (traces, metrics, and logs) to PHP applications with **zero code changes** - only configuration.

## Architecture

```
┌─────────────────┐     OTLP/gRPC      ┌──────────────────┐
│   Symfony App   │ ─────────────────► │  OTel Collector  │
│   (PHP 8.2)     │                    │                  │
│                 │  traces, metrics,  │   Receives &     │
│  Auto-instrumented:                  │   Routes Data    │
│  - HTTP requests│       logs         │                  │
│  - DB queries   │                    └────────┬─────────┘
│  - HTTP client  │                             │
└────────┬────────┘                    ┌────────┴─────────┐
         │                             │                  │
         │                    ┌────────▼────────┐         │
         │                    │     Tempo       │         │
    ┌────▼────┐               │    (Traces)     │         │
    │  MySQL  │               └─────────────────┘         │
    │   8.0   │                                           │
    └─────────┘               ┌─────────────────┐         │
                              │      Loki       │◄────────┤
                              │     (Logs)      │         │
                              └─────────────────┘         │
                                                          │
                              ┌─────────────────┐         │
                              │   Prometheus    │◄────────┘
                              │   (Metrics)     │
                              └─────────────────┘
                                       │
                              ┌────────▼────────┐
                              │    Grafana      │
                              │  (Dashboards)   │
                              └─────────────────┘
```

## Quick Start

### 1. Start the Stack

```bash
# Start all services
docker-compose up -d

# Wait for services to be healthy (about 30-60 seconds)
docker-compose ps

# Run database migrations
docker-compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

### 2. Access Points

| Service      | URL                          | Credentials    |
|--------------|------------------------------|----------------|
| Application  | http://localhost:8080        | -              |
| Grafana      | http://localhost:3000        | admin / admin  |
| Prometheus   | http://localhost:9090        | -              |
| Tempo        | http://localhost:3200        | -              |
| Loki         | http://localhost:3100        | -              |

### 3. Generate Test Data

```bash
# Health check
curl http://localhost:8080/health

# List products (pre-seeded)
curl http://localhost:8080/api/products

# Get single product
curl http://localhost:8080/api/products/1

# Create a product
curl -X POST http://localhost:8080/api/products \
  -H "Content-Type: application/json" \
  -d '{"name": "Test Product", "price": 29.99, "description": "A test product"}'

# Create an order (demonstrates distributed tracing)
curl -X POST http://localhost:8080/api/orders \
  -H "Content-Type: application/json" \
  -d '{"product_id": 1, "quantity": 2}'

# List orders
curl http://localhost:8080/api/orders

# Slow operation (3 second delay - observe in traces)
curl http://localhost:8080/api/slow

# Error simulation (observe error capture in traces)
curl http://localhost:8080/api/error?type=validation
curl http://localhost:8080/api/error?type=database
```

## Demo Scenarios

### Scenario 1: Happy Path - Full Request Trace

1. Create a product and then an order:
   ```bash
   curl -X POST http://localhost:8080/api/products \
     -H "Content-Type: application/json" \
     -d '{"name": "OpenTelemetry Book", "price": 49.99}'

   curl -X POST http://localhost:8080/api/orders \
     -H "Content-Type: application/json" \
     -d '{"product_id": 1, "quantity": 3}'
   ```

2. Open Grafana: http://localhost:3000
3. Go to **Explore** → Select **Tempo**
4. Search for traces with service name `symfony-demo-app`
5. Click on a trace to see:
   - HTTP request span
   - Database query spans (auto-generated)
   - HTTP client call span (for order creation)

### Scenario 2: Distributed Tracing

The order creation endpoint makes an internal HTTP call to fetch product details. OpenTelemetry automatically propagates trace context.

1. Create an order:
   ```bash
   curl -X POST http://localhost:8080/api/orders \
     -H "Content-Type: application/json" \
     -d '{"product_id": 1, "quantity": 1}'
   ```

2. In Grafana Tempo, find the trace
3. You'll see child spans for:
   - The main order creation request
   - The internal HTTP call to `/api/products/{id}`
   - All database queries

### Scenario 3: Error Tracking

1. Trigger different error types:
   ```bash
   # Validation error (400)
   curl http://localhost:8080/api/error?type=validation

   # Database error (500)
   curl http://localhost:8080/api/error?type=database

   # Exception (500)
   curl http://localhost:8080/api/error?type=exception
   ```

2. In Grafana Tempo, find traces with errors
3. Error spans show:
   - Error status
   - Exception message and stack trace
   - All captured automatically!

### Scenario 4: Performance Analysis

1. Call the slow endpoint:
   ```bash
   curl http://localhost:8080/api/slow
   ```

2. In Grafana Tempo, find the trace
3. The span shows the full 3-second duration
4. In Grafana Prometheus, see latency metrics

### Scenario 5: Logs Correlation

1. In Grafana, go to **Explore** → Select **Loki**
2. Query: `{service_name="symfony-demo-app"}`
3. Click on a log line to see trace ID
4. Click the trace ID link to jump directly to the trace in Tempo

### Scenario 6: Metrics Dashboard

1. In Grafana, go to **Dashboards**
2. Open "Symfony OpenTelemetry Demo" dashboard
3. See:
   - Request rate
   - Error rate
   - P50/P95/P99 latency
   - Request breakdown by endpoint

## How Auto-Instrumentation Works

### No Code Changes Required!

This demo uses **only auto-instrumentation**. There is no manual span creation, no custom metrics, and no instrumentation code in the application.

### What Gets Instrumented Automatically

| Component | Auto-Instrumentation Package | What's Traced |
|-----------|------------------------------|---------------|
| Symfony HTTP | `open-telemetry/opentelemetry-auto-symfony` | HTTP requests, routes, controllers |
| Database (PDO) | `open-telemetry/opentelemetry-auto-pdo` | SQL queries, connection info |
| HTTP Client (curl) | `open-telemetry/opentelemetry-auto-curl` | Outgoing HTTP calls, trace context propagation |

### Configuration

All OpenTelemetry behavior is controlled via environment variables:

```yaml
# docker-compose.yml
environment:
  OTEL_SERVICE_NAME: symfony-demo-app
  OTEL_TRACES_EXPORTER: otlp
  OTEL_METRICS_EXPORTER: otlp
  OTEL_LOGS_EXPORTER: otlp
  OTEL_EXPORTER_OTLP_ENDPOINT: http://otel-collector:4317
  OTEL_EXPORTER_OTLP_PROTOCOL: grpc
  OTEL_PHP_AUTOLOAD_ENABLED: "true"
  OTEL_TRACES_SAMPLER: always_on
```

## Verifying OpenTelemetry is Working

### Check the Collector Logs

```bash
# View collector logs to see incoming telemetry
docker-compose logs -f otel-collector
```

You should see output like:
```
Trace   {"#spans": 5, "resource": {"service.name": "symfony-demo-app"}}
Metric  {"#points": 12, "resource": {"service.name": "symfony-demo-app"}}
Log     {"#logs": 3, "resource": {"service.name": "symfony-demo-app"}}
```

### Check Extension is Loaded

```bash
docker-compose exec app php -m | grep opentelemetry
```

Should output: `opentelemetry`

### Check Health Endpoint

```bash
curl http://localhost:8080/health
```

Should show `"opentelemetry": "enabled"` in the response.

## Troubleshooting

### Traces Not Appearing in Tempo

1. Check collector is receiving data:
   ```bash
   docker-compose logs otel-collector | grep -i trace
   ```

2. Verify Tempo is running:
   ```bash
   docker-compose logs tempo
   ```

3. Check network connectivity:
   ```bash
   docker-compose exec app curl -v otel-collector:4317
   ```

### Application Errors

1. Check application logs:
   ```bash
   docker-compose logs app
   ```

2. Verify database is ready:
   ```bash
   docker-compose exec mysql mysqladmin ping -h localhost
   ```

3. Re-run migrations:
   ```bash
   docker-compose exec app php bin/console doctrine:migrations:migrate --no-interaction
   ```

### Logs Not in Loki

1. Verify logs are being sent via OTLP:
   ```bash
   docker-compose logs otel-collector | grep -i log
   ```

2. Check Loki is receiving:
   ```bash
   curl http://localhost:3100/ready
   ```

## Project Structure

```
symfony-otel-poc/
├── docker-compose.yml          # All services definition
├── Dockerfile                  # PHP app with OTel extension
├── otel-collector-config.yml   # Collector pipelines
├── tempo.yml                   # Tempo configuration
├── prometheus.yml              # Prometheus scrape config
├── grafana/
│   ├── datasources.yml         # Pre-configured datasources
│   └── dashboards/
│       └── symfony-otel-dashboard.json
├── app/
│   ├── composer.json           # PHP dependencies
│   ├── config/
│   │   └── packages/
│   │       ├── doctrine.yaml   # Database config
│   │       └── monolog.yaml    # Logging config
│   ├── src/
│   │   ├── Controller/         # REST API endpoints
│   │   ├── Entity/             # Doctrine entities
│   │   └── Repository/         # Data access
│   └── migrations/             # Database schema
└── README.md
```

## Key Takeaways

1. **Zero Code Instrumentation**: All observability is added through configuration and auto-instrumentation packages
2. **Full Stack Visibility**: Traces, metrics, and logs are all correlated
3. **Distributed Tracing**: HTTP calls automatically propagate trace context
4. **Error Tracking**: Exceptions are automatically captured in traces
5. **Production Ready**: This same setup can be deployed to EKS with minimal changes

## Stopping the Demo

```bash
# Stop all services
docker-compose down

# Remove volumes (to reset data)
docker-compose down -v
```

## Next Steps for Production

1. **Sampling**: Change `OTEL_TRACES_SAMPLER` from `always_on` to a probabilistic sampler
2. **Security**: Add authentication to Grafana and other services
3. **Persistence**: Configure proper storage backends for Tempo, Loki, and Prometheus
4. **Alerting**: Set up alerts in Grafana based on metrics thresholds
5. **Service Mesh**: Consider using a service mesh for automatic sidecar injection
