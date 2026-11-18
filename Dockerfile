FROM php:8.3-apache

# Activer les modules Apache utilisés par .htaccess
RUN a2enmod rewrite headers expires deflate

# Masquer la version de PHP et d'Apache en production
RUN { \
    echo 'expose_php = Off'; \
    echo 'display_errors = Off'; \
    echo 'log_errors = On'; \
    echo 'post_max_size = 1M'; \
    echo 'upload_max_filesize = 1M'; \
  } > /usr/local/etc/php/conf.d/security.ini \
  && { \
    echo 'ServerTokens Prod'; \
    echo 'ServerSignature Off'; \
    echo '<Directory /var/www/html>'; \
    echo '    Options -Indexes +FollowSymLinks'; \
    echo '    AllowOverride All'; \
    echo '    Require all granted'; \
    echo '    DirectoryIndex index.html index.php'; \
    echo '</Directory>'; \
  } > /etc/apache2/conf-available/breathe-security.conf \
  && a2enconf breathe-security

WORKDIR /var/www/html
COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

