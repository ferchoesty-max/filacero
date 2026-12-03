FROM php:8.3-cli
WORKDIR /app
COPY . .
RUN mkdir -p storage
CMD ["sh", "-c", "php scripts/init-db.php --demo && php -S 0.0.0.0:${PORT:-8000} -t public"]
