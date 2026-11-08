ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && sed -ri 's!/var/www/html!/var/www/site/httpd.www/blackbox5!g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/site/httpd.www/blackbox5>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/site.conf \
 && a2enconf site \
 && mkdir -p /var/www/site/httpd.www /var/www/site/httpd.private \
 && echo 'expose_php = Off' > /usr/local/etc/php/conf.d/zz-blackbox.ini
