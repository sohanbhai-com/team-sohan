#!/bin/sh
set -eu

# Render persistent disk is mounted at /var/data.
mkdir -p /var/data/data /var/data/uploads
chown -R www-data:www-data /var/data

# Keep application files at the web root while persisting runtime data.
rm -rf /var/www/html/data /var/www/html/uploads
ln -sfn /var/data/data /var/www/html/data
ln -sfn /var/data/uploads /var/www/html/uploads

if [ ! -e /var/www/html/install.lock ] && [ -f /var/data/install.lock ]; then
    ln -sfn /var/data/install.lock /var/www/html/install.lock
elif [ ! -e /var/www/html/install.lock ]; then
    touch /var/data/install.lock.tmp
    ln -sfn /var/data/install.lock /var/www/html/install.lock
fi

chown -R www-data:www-data /var/data
exec apache2-foreground
