# Simple PHP + Apache image for Laravel with PostgreSQL
FROM php:8.2-apache

# Install required extensions and enable Apache modules
RUN apt-get update && apt-get install -y --no-install-recommends \
      git unzip libpq-dev libicu-dev libzip-dev \
  && docker-php-ext-install pdo_pgsql intl zip bcmath \
  && a2enmod rewrite headers \
  && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configure Apache to serve from /var/www/public and allow .htaccess
ENV APACHE_DOCUMENT_ROOT=/var/www/public
RUN sed -ri "s#DocumentRoot /var/www/html#DocumentRoot ${APACHE_DOCUMENT_ROOT}#g" /etc/apache2/sites-available/000-default.conf \
 && sed -ri "s#<Directory /var/www/html>#<Directory ${APACHE_DOCUMENT_ROOT}>#g" /etc/apache2/apache2.conf \
 && sed -ri "s#<Directory /var/www/>#<Directory /var/www/>\\n    AllowOverride All\\n    Require all granted#g" /etc/apache2/apache2.conf

# Set workdir (code is mounted at runtime by docker-compose)
WORKDIR /var/www
