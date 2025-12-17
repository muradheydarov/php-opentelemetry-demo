<?php

namespace App\Controller;

use App\Entity\Order;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Order Controller
 *
 * REST API endpoints for order management.
 * Demonstrates distributed tracing through internal HTTP calls.
 *
 * OpenTelemetry auto-instrumentation automatically:
 * - Traces HTTP request handling
 * - Traces database queries
 * - Propagates trace context in HTTP client calls
 * - Captures exceptions and errors
 */
#[Route('/api/orders')]
class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * GET /api/orders - List all orders
     *
     * OpenTelemetry automatically traces:
     * - HTTP request handling
     * - Database query with JOIN
     */
    #[Route('', name: 'order_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->logger->info('Fetching all orders');

        $orders = $this->orderRepository->findAllOrderedByDate();

        $this->logger->info('Orders fetched successfully', [
            'count' => count($orders),
        ]);

        return $this->json([
            'success' => true,
            'data' => array_map(fn(Order $o) => $o->toArray(), $orders),
            'count' => count($orders),
        ]);
    }

    /**
     * POST /api/orders - Create new order
     *
     * This endpoint demonstrates distributed tracing:
     * 1. Makes an internal HTTP call to fetch product details
     * 2. OpenTelemetry automatically propagates trace context
     * 3. The trace shows both the order creation and product fetch as child spans
     *
     * OpenTelemetry automatically traces:
     * - HTTP request handling
     * - HTTP client call (with trace context propagation)
     * - Database INSERT operation
     */
    #[Route('', name: 'order_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $this->logger->info('Creating new order', [
            'product_id' => $data['product_id'] ?? 'unknown',
            'quantity' => $data['quantity'] ?? 'unknown',
        ]);

        // Validate required fields
        if (empty($data['product_id']) || empty($data['quantity'])) {
            $this->logger->warning('Order creation failed: missing required fields');
            return $this->json([
                'success' => false,
                'error' => 'product_id and quantity are required',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Demonstrate distributed tracing: Make HTTP call to fetch product
        // OpenTelemetry auto-instrumentation automatically propagates trace context
        $this->logger->info('Fetching product via internal HTTP call', [
            'product_id' => $data['product_id'],
        ]);

        try {
            // This HTTP call will create a child span with propagated trace context
            // The curl auto-instrumentation handles this automatically
            $response = $this->httpClient->request(
                'GET',
                'http://localhost/api/products/' . $data['product_id']
            );

            $productData = $response->toArray();

            if (!$productData['success']) {
                $this->logger->warning('Product not found via HTTP', [
                    'product_id' => $data['product_id'],
                ]);
                return $this->json([
                    'success' => false,
                    'error' => 'Product not found',
                ], Response::HTTP_NOT_FOUND);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to fetch product via HTTP', [
                'product_id' => $data['product_id'],
                'error' => $e->getMessage(),
            ]);

            // Fallback to direct database query
            $product = $this->productRepository->find($data['product_id']);
            if (!$product) {
                return $this->json([
                    'success' => false,
                    'error' => 'Product not found',
                ], Response::HTTP_NOT_FOUND);
            }
        }

        // Fetch product from database for order creation
        $product = $this->productRepository->find($data['product_id']);

        $order = new Order();
        $order->setProduct($product);
        $order->setQuantity((int)$data['quantity']);
        $order->calculateTotal();
        $order->setStatus('confirmed');

        $this->orderRepository->save($order, true);

        $this->logger->info('Order created successfully', [
            'order_id' => $order->getId(),
            'product_id' => $product->getId(),
            'quantity' => $order->getQuantity(),
            'total' => $order->getTotal(),
        ]);

        return $this->json([
            'success' => true,
            'data' => $order->toArray(),
            'message' => 'Order created successfully',
        ], Response::HTTP_CREATED);
    }
}
