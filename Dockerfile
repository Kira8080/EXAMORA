# ---- 1) build the React frontend ----
FROM node:20-alpine AS web
WORKDIR /app/frontend
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build            # vite outDir is ../dist  ->  /app/dist

# ---- 2) PHP + Apache runtime ----
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pdo_pgsql \
 && rm -rf /var/lib/apt/lists/*
RUN a2enmod headers rewrite
COPY . /var/www/html/
COPY --from=web /app/dist/ /var/www/html/
# Honour .htaccess; never serve internal folders over HTTP
RUN printf '<Directory /var/www/html>\n  AllowOverride All\n</Directory>\n<DirectoryMatch "^/var/www/html/(api/(handlers|lib)|bin|config|database|supabase|docker|frontend)">\n  Require all denied\n</DirectoryMatch>\n' > /etc/apache2/conf-available/examora.conf \
 && a2enconf examora \
 && mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads \
 && chmod +x /var/www/html/docker/start.sh
ENV TRUST_PROXY=1
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s CMD curl -fsS http://localhost:${PORT:-80}/api/v1/health || exit 1
CMD ["/var/www/html/docker/start.sh"]
