<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Health Controller
 *
 * Provides health check, slow operation, and error simulation endpoints.
 * Used for demonstrating OpenTelemetry auto-instrumentation capabilities.
 */
class HealthController extends AbstractController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * GET /health - Health check endpoint
     *
     * Returns application health status including database connectivity.
     * Useful for Kubernetes liveness/readiness probes.
     */
    #[Route('/health', name: 'health_check', methods: ['GET'])]
    public function health(): JsonResponse
    {
        $status = 'healthy';
        $checks = [];

        // Check database connection
        try {
            $this->connection->executeQuery('SELECT 1');
            $checks['database'] = 'connected';
        } catch (\Exception $e) {
            $status = 'unhealthy';
            $checks['database'] = 'disconnected';
            $this->logger->error('Database health check failed', [
                'error' => $e->getMessage(),
            ]);
        }

        // Check OpenTelemetry extension
        $checks['opentelemetry'] = extension_loaded('opentelemetry') ? 'enabled' : 'disabled';

        return $this->json([
            'status' => $status,
            'timestamp' => (new \DateTime())->format('Y-m-d H:i:s'),
            'checks' => $checks,
            'service' => [
                'name' => getenv('OTEL_SERVICE_NAME') ?: 'symfony-demo-app',
                'version' => '1.0.0',
            ],
        ], $status === 'healthy' ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }

    /**
     * GET /api/slow - Simulates slow operation
     *
     * Demonstrates how OpenTelemetry automatically captures
     * long-running operations in traces. The span duration
     * will show the full 3-second delay.
     */
    #[Route('/api/slow', name: 'slow_operation', methods: ['GET'])]
    public function slow(): JsonResponse
    {
        $this->logger->info('Starting slow operation');

        // Simulate slow database query or external API call
        $startTime = microtime(true);
        sleep(3);
        $duration = microtime(true) - $startTime;

        $this->logger->info('Slow operation completed', [
            'duration_seconds' => round($duration, 2),
        ]);

        return $this->json([
            'success' => true,
            'message' => 'Slow operation completed',
            'duration_seconds' => round($duration, 2),
        ]);
    }

    /**
     * GET /api/error - Simulates error for testing
     *
     * Demonstrates how OpenTelemetry automatically captures
     * exceptions and errors in traces. The span will show
     * error status and exception details.
     */
    #[Route('/api/error', name: 'error_simulation', methods: ['GET'])]
    public function error(): JsonResponse
    {
        $this->logger->warning('About to simulate an error');

        // Simulate different types of errors based on query param
        $errorType = $_GET['type'] ?? 'exception';

        switch ($errorType) {
            case 'database':
                $this->logger->error('Simulating database error');
                // Execute invalid query to generate real database error
                try {
                    $this->connection->executeQuery('SELECT * FROM non_existent_table');
                } catch (\Exception $e) {
                    $this->logger->error('Database error occurred', [
                        'error' => $e->getMessage(),
                    ]);
                    return $this->json([
                        'success' => false,
                        'error' => 'Database error: ' . $e->getMessage(),
                        'type' => 'database_error',
                    ], Response::HTTP_INTERNAL_SERVER_ERROR);
                }
                break;

            case 'validation':
                $this->logger->warning('Simulating validation error');
                return $this->json([
                    'success' => false,
                    'error' => 'Validation failed: Invalid input data',
                    'type' => 'validation_error',
                ], Response::HTTP_BAD_REQUEST);

            case 'exception':
            default:
                $this->logger->error('Simulating unhandled exception');
                // Throw exception - OpenTelemetry will capture this automatically
                throw new \RuntimeException('Simulated error for testing OpenTelemetry error tracking');
        }

        return $this->json([
            'success' => false,
            'error' => 'Unknown error type',
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
}
