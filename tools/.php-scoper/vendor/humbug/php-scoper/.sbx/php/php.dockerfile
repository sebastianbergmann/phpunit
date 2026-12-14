# syntax=docker/dockerfile:1
FROM scratch

COPY development.ini php-scoper.ini /usr/local/share/php-scoper/
