FROM php:8.1-apache

# Zona horaria oficial de la aplicación (Colombia, UTC-5).
ENV TZ=America/Bogota

# Dependencias del sistema y utilidades de PostgreSQL (incluye pg_dump)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    postgresql-client \
    webp \
    && docker-php-ext-install pdo_pgsql pgsql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Habilitar AllowOverride para soporte de .htaccess
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# HSTS: obliga a los navegadores a mantener la conexión del sitio en HTTPS.
# Render termina TLS delante del contenedor, por eso se envía siempre desde Apache.
RUN printf '%s\n' \
    '<IfModule mod_headers.c>' \
    '    Header always set Strict-Transport-Security "max-age=63072000; includeSubDomains"' \
    '    Header always set Content-Security-Policy "default-src '\''self'\''; base-uri '\''self'\''; object-src '\''none'\''; frame-ancestors '\''self'\''; form-action '\''self'\''; script-src '\''self'\'' '\''unsafe-inline'\'' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://accounts.google.com; style-src '\''self'\'' '\''unsafe-inline'\'' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; style-src-attr '\''unsafe-inline'\''; font-src '\''self'\'' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:; img-src '\''self'\'' data: blob: https:; connect-src '\''self'\'' https://accounts.google.com https://oauth2.googleapis.com; frame-src '\''self'\'' https://accounts.google.com"' \
    '    Header always set X-Content-Type-Options "nosniff"' \
    '    Header always set X-Frame-Options "SAMEORIGIN"' \
    '    Header always set Referrer-Policy "strict-origin-when-cross-origin"' \
    '    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"' \
    '</IfModule>' \
    '<DirectoryMatch "^/var/www/html/(?:.*/)?(database|config|includes|backups)(/|$)">' \
    '    Require all denied' \
    '</DirectoryMatch>' \
    '<FilesMatch "(^\\.env|\\.(sql|sql\\.gz|log|patch|bak|dump|sqlite|sqlite3|db)$)">' \
    '    Require all denied' \
    '</FilesMatch>' \
    'Options -Indexes' \
    > /etc/apache2/conf-available/fressandlove-security.conf \
    && a2enconf fressandlove-security

WORKDIR /var/www/html

# Copiar archivos del proyecto
COPY . /var/www/html/

# Generar una versión WebP para las imágenes estáticas sin reemplazar las
# originales: permite fallback y reduce el peso de las imágenes del catálogo.
RUN find /var/www/html/assets/img -maxdepth 1 -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' \) -print0 \
    | xargs -0 -r -n1 sh -c 'archivo="$1"; salida="${archivo%.*}.webp"; [ -f "$salida" ] || cwebp -quiet -q 82 "$archivo" -o "$salida"' sh

# Carpetas de datos y permisos para www-data
RUN mkdir -p /var/www/html/assets/img /var/www/html/storage/uploads /var/www/html/backups \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 /var/www/html/assets/img /var/www/html/storage/uploads /var/www/html/backups

EXPOSE 80

# Enlazar dinámicamente al puerto asignado por Render ($PORT) o usar el puerto 80 por defecto
CMD ["/bin/sh", "-c", "PORT=${PORT:-80}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf; sed -i \"s/<VirtualHost \\*:80>/<VirtualHost \\*:${PORT}>/g\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
