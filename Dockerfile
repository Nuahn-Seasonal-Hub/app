FROM php:8.2-apache

# Install MariaDB server/client and image-processing libraries required by GD (JPEG/PNG/WebP) + EXIF
RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-server mariadb-client libpng-dev libjpeg62-turbo-dev libwebp-dev curl \
    && rm -rf /var/lib/apt/lists/*

# Install PDO MySQL, OPcache, GD (with JPEG + WebP), and EXIF extensions
RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_mysql opcache gd exif

# Enable Apache mod_rewrite, plus compression and caching headers (ensure single prefork MPM)
RUN rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf \
    && a2enmod mpm_prefork rewrite deflate expires headers

# Production PHP settings (output buffering, no on-page errors, OPcache)
COPY docker/php-prod.ini /usr/local/etc/php/conf.d/zz-nuahn.ini

# Compression + browser caching for static assets
COPY docker/apache-performance.conf /etc/apache2/conf-available/nuahn-performance.conf
RUN a2enconf nuahn-performance

# Allow .htaccess overrides
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Copy all app files
COPY . .

# Remove any local secret files — configured strictly via runtime env vars
RUN rm -f config/db.php config/*.local.php config/azure_face.php .mcp.json

# Keep application source read-only for www-data; only uploads/ is writable
RUN mkdir -p uploads/jobs \
    && chown -R root:root /var/www/html \
    && chown -R www-data:www-data /var/www/html/uploads

# Copy entrypoint (strip any CRLF line endings so Linux exec always succeeds)
COPY docker-entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=45s --retries=3 \
  CMD curl -fsS http://127.0.0.1/public/health.php || exit 1

# The entrypoint traps SIGTERM/SIGINT to stop Apache and shut MariaDB down cleanly
# (the php:apache base image defaults to SIGWINCH, which would skip that).
STOPSIGNAL SIGTERM

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
