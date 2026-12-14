FROM php:8.2-apache

# Install the PHP cURL extension used by the Supabase Auth and REST clients.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
 && docker-php-ext-install curl \
 && rm -rf /var/lib/apt/lists/*

# Point Apache DocumentRoot to public/ so app/, config/, and database/ are not web-accessible
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Enable Apache modules and forward HTTPS header from Render/Railway reverse proxy
RUN printf 'SetEnvIf X-Forwarded-Proto "https" HTTPS=on\n' > /etc/apache2/conf-available/reverse-proxy-https.conf \
 && a2enconf reverse-proxy-https \
 && a2enmod rewrite setenvif

# Provide an explicit, writable session store for Apache's www-data worker.
RUN install -d -o www-data -g www-data -m 0700 /var/lib/php/sessions

# Production PHP logging (send errors to container logs, hide from visitors)
RUN { \
    echo 'display_errors=Off'; \
    echo 'log_errors=On'; \
    echo 'error_log=/dev/stderr'; \
    echo 'session.save_path=/var/lib/php/sessions'; \
    echo 'session.use_cookies=1'; \
    echo 'session.use_only_cookies=1'; \
    echo 'session.use_strict_mode=1'; \
} > /usr/local/etc/php/conf.d/krahila-production.ini

WORKDIR /var/www/html
COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

# Bind Apache to platform-assigned $PORT (Render/Railway) or 80 by default
CMD ["sh", "-c", "PORT=\"${PORT:-80}\"; sed -ri \"s/^Listen [0-9]+/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
