FROM dunglas/frankenphp:1-php8.6

RUN install-php-extensions mbstring pdo_sqlite

# Production settings: errors go to the log, never to the visitor.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app
COPY . /app

RUN mkdir -p /app/data && chown -R www-data:www-data /app/data

EXPOSE 80
