# Almira HRIS R1 application image.
# Thin wrapper around the approved local base image (PHP 8.4 CLI + Composer).
# Base: serversideup/php:8.4-cli (PHP 8.4.28, Composer 2.11.x).
FROM serversideup/php:8.4-cli

WORKDIR /var/www/html

# The base image already provides PHP, Composer, PDO MySQL and unzip.
# Application code is bind-mounted in development (see compose.yaml), so no
# source is baked into this image.
