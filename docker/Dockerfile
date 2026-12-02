FROM php:8.4.27-fpm-alpine3.24

# Install system dependencies
# `unzip` sert à composer, qui décompresse ses paquets. Les archives de l'INSEE et de l'INPI
# sont lues par `ZipArchive` (extension `zip`), entrée par entrée, sans extraction.
RUN apk add --no-cache git curl unzip libpng libpng-dev libjpeg-turbo-dev libwebp-dev zlib-dev libxpm-dev gd-dev zip libzip-dev oniguruma-dev libxslt-dev icu-dev

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_mysql gd zip exif pcntl mbstring bcmath xsl intl

# Get Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www

# Le dépôt monté appartient à l'utilisateur de l'hôte, le conteneur tourne en root : sans cette
# ligne, git refuse le dépôt (`dubious ownership`) et `composer test` affiche l'erreur.
RUN git config --system --add safe.directory /var/www

# Expose port 9000 and start php-fpm server
EXPOSE 9000
CMD ["php-fpm"]