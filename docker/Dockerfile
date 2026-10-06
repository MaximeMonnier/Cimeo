FROM php:8.4-fpm-alpine

# Install system dependencies
# ⚠️ `unzip` est une dépendance RUNTIME, pas un confort de développement :
# `inpi:import-formalites`, `sirene:import-etablissements` et `sirene:import-unites-legales`
# streament leurs archives via `unzip -p` (les fichiers font de 1 à 15 Go, on ne les extrait
# jamais sur disque). Il était jusqu'ici présent par dépendance transitive uniquement —
# donc susceptible de disparaître à une mise à jour d'image, en cassant ces imports.
RUN apk add --no-cache git curl unzip libpng libpng-dev libjpeg-turbo-dev libwebp-dev zlib-dev libxpm-dev gd-dev zip libzip-dev oniguruma-dev libxslt-dev icu-dev

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_mysql gd zip exif pcntl mbstring bcmath xsl intl

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www

# Le dépôt monté appartient à l'utilisateur de l'hôte, le conteneur tourne en root : sans cette
# ligne, git refuse le dépôt (`dubious ownership`) et `composer test` affiche l'erreur.
RUN git config --system --add safe.directory /var/www

# Copy existing application directory contents
COPY --chown=www-data:www-data . /var/www

# Expose port 9000 and start php-fpm server
EXPOSE 9000
CMD ["php-fpm"]