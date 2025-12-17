<?php

namespace App\Controller;

use App\Entity\Product;
use App\Repository\ProductRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Product Controller
 *
 * REST API endpoints for product management.
 * All HTTP requests and database queries are automatically traced
 * by OpenTelemetry auto-instrumentation. No manual instrumentation needed.
 */
#[Route('/api/products')]
class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductRepository $productRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * GET /api/products - List all products
     *
     * OpenTelemetry automatically traces:
     * - HTTP request handling
     * - Database query execution
     */
    #[Route('', name: 'product_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->logger->info('Fetching all products');

        $products = $this->productRepository->findAllOrderedByDate();

        $this->logger->info('Products fetched successfully', [
            'count' => count($products),
        ]);

        return $this->json([
            'success' => true,
            'data' => array_map(fn(Product $p) => $p->toArray(), $products),
            'count' => count($products),
        ]);
    }

    /**
     * GET /api/products/{id} - Get single product
     *
     * OpenTelemetry automatically traces:
     * - HTTP request handling
     * - Database query execution
     */
    #[Route('/{id}', name: 'product_show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $this->logger->info('Fetching product', ['product_id' => $id]);

        $product = $this->productRepository->find($id);

        if (!$product) {
            $this->logger->warning('Product not found', ['product_id' => $id]);
            return $this->json([
                'success' => false,
                'error' => 'Product not found',
            ], Response::HTTP_NOT_FOUND);
        }

        $this->logger->info('Product fetched successfully', [
            'product_id' => $id,
            'product_name' => $product->getName(),
        ]);

        return $this->json([
            'success' => true,
            'data' => $product->toArray(),
        ]);
    }

    /**
     * POST /api/products - Create new product
     *
     * OpenTelemetry automatically traces:
     * - HTTP request handling
     * - Database INSERT operation
     */
    #[Route('', name: 'product_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $this->logger->info('Creating new product', [
            'product_name' => $data['name'] ?? 'unknown',
        ]);

        // Validate required fields
        if (empty($data['name']) || !isset($data['price'])) {
            $this->logger->warning('Product creation failed: missing required fields');
            return $this->json([
                'success' => false,
                'error' => 'Name and price are required',
            ], Response::HTTP_BAD_REQUEST);
        }

        $product = new Product();
        $product->setName($data['name']);
        $product->setPrice((string)$data['price']);
        $product->setDescription($data['description'] ?? null);

        $this->productRepository->save($product, true);

        $this->logger->info('Product created successfully', [
            'product_id' => $product->getId(),
            'product_name' => $product->getName(),
        ]);

        return $this->json([
            'success' => true,
            'data' => $product->toArray(),
            'message' => 'Product created successfully',
        ], Response::HTTP_CREATED);
    }
}
