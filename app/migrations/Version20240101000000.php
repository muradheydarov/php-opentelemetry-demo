<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial Migration - Creates products and orders tables
 *
 * This migration sets up the database schema for the OpenTelemetry demo.
 * When executed, Doctrine queries will be automatically traced by
 * OpenTelemetry PDO auto-instrumentation.
 */
final class Version20240101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create products and orders tables for OpenTelemetry demo';
    }

    public function up(Schema $schema): void
    {
        // Create products table
        $this->addSql('
            CREATE TABLE products (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(255) NOT NULL,
                price DECIMAL(10, 2) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        ');

        // Create orders table with foreign key to products
        $this->addSql('
            CREATE TABLE orders (
                id INT AUTO_INCREMENT NOT NULL,
                product_id INT NOT NULL,
                quantity INT NOT NULL,
                total DECIMAL(10, 2) NOT NULL,
                status VARCHAR(50) NOT NULL DEFAULT "pending",
                created_at DATETIME NOT NULL,
                updated_at DATETIME DEFAULT NULL,
                INDEX IDX_E52FFDEE4584665A (product_id),
                PRIMARY KEY(id),
                CONSTRAINT FK_E52FFDEE4584665A FOREIGN KEY (product_id) REFERENCES products (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        ');

        // Insert sample products for demo
        $this->addSql("
            INSERT INTO products (name, price, description, created_at) VALUES
            ('Laptop', 999.99, 'High-performance laptop for developers', NOW()),
            ('Keyboard', 149.99, 'Mechanical keyboard with RGB lighting', NOW()),
            ('Monitor', 399.99, '27-inch 4K display', NOW()),
            ('Mouse', 79.99, 'Ergonomic wireless mouse', NOW()),
            ('Headphones', 199.99, 'Noise-canceling headphones', NOW())
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE orders');
        $this->addSql('DROP TABLE products');
    }
}
