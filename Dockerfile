# Dockerfile for Symfony OpenTelemetry Demo
# PHP 8.2 with Apache and OpenTelemetry extension

FROM php:8.2-apache

# Install system dependencies including CA certificates
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libicu-dev \
    libzip-dev \
    unzip \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libzstd-dev \
    libcurl4-openssl-dev \
    ca-certificates \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions required for the application
RUN docker-php-ext-configure intl \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        intl \
        opcache \
        zip \
        mbstring \
        bcmath \
        curl

# Install OpenTelemetry PHP extension from source
# This extension is required for auto-instrumentation to work
RUN cd /tmp \
    && git clone https://github.com/open-telemetry/opentelemetry-php-instrumentation.git \
    && cd opentelemetry-php-instrumentation/ext \
    && phpize \
    && ./configure \
    && make \
    && make install \
    && docker-php-ext-enable opentelemetry \
    && cd / && rm -rf /tmp/opentelemetry-php-instrumentation

# Configure Apache
RUN a2enmod rewrite

# Set Apache DocumentRoot to the public directory
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Allow .htaccess overrides for routing
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# PHP configuration for production
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Configure OPcache for better performance
RUN echo "opcache.enable=1" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.memory_consumption=256" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.max_accelerated_files=20000" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.validate_timestamps=0" >> "$PHP_INI_DIR/conf.d/opcache.ini"

# Enable PHP error logging
RUN echo "log_errors = On" >> "$PHP_INI_DIR/conf.d/error-logging.ini" \
    && echo "error_log = /dev/stderr" >> "$PHP_INI_DIR/conf.d/error-logging.ini"

# Set working directory
WORKDIR /var/www/html

# Copy application code
COPY app/public/ /var/www/html/public/

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Expose port 80
EXPOSE 80

# Health check
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD curl -f http://localhost/health || exit 1

# Start Apache
CMD ["apache2-foreground"]
