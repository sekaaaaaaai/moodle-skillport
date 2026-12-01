ARG PHP_IMAGE=moodlehq/moodle-php-apache:8.4
FROM ${PHP_IMAGE} AS packages
WORKDIR /build
COPY composer.json composer.lock ./
COPY skillport-deploy/composer-install.sh /tmp/composer-install.sh
# The production autoloader references this optional development namespace.
RUN mkdir -p lib/behat/extension && sh /tmp/composer-install.sh

FROM ${PHP_IMAGE}
WORKDIR /var/www/html
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
COPY . ./
COPY --from=packages /build/vendor ./vendor
COPY skillport-deploy/config-loader.php ./config.php
COPY skillport-deploy/php.ini /usr/local/etc/php/conf.d/zz-skillport.ini
