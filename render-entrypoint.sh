#!/bin/sh
set -eu

# Render Persistent Disk is mounted at /var/data.
# Prepare the writable data directory before Apache/PHP starts.
mkdir -p /var/data/data
chown -R www-data:www-data /var/data
chmod 0775 /var/data
chmod 0775 /var/data/data

# Keep the application files in the repository root and persist runtime data.
rm -rf /var/www/html/data
ln -sfn /var/data/data /var/www/html/data

# Keep the installer lock on the Persistent Disk as well.
if [ ! -e /var/www/html/install.lock ]; then
    ln -sfn /var/data/install.lock /var/www/html/install.lock
fi

# Confirm the PHP/Apache account can write to the mounted data directory.
if ! su -s /bin/sh www-data -c 'test -w /var/data/data'; then
    echo "ERROR: /var/data/data is not writable by www-data" >&2
    exit 1
fi

exec apache2-foreground
