#!/bin/bash
# Render Environment: SAVE = SOHAN
# ডেটা থাকবে: /var/data/$SAVE  (Render Disk এর Mount Path = /var/data)
# SAVE এ পূর্ণ পাথ (/ দিয়ে শুরু) দিলে সেটাই ব্যবহার হবে।

NAME="${SAVE:-SOHAN}"
if [[ "$NAME" == /* ]]; then BASE="$NAME"; else BASE="/var/data/$NAME"; fi
APP=/var/www/html

mkdir -p "$BASE/data" "$BASE/uploads"

# uploads এ PHP চালানো বন্ধ (নিরাপত্তা)
if [ ! -f "$BASE/uploads/.htaccess" ]; then
cat > "$BASE/uploads/.htaccess" <<'HT'
<FilesMatch "\.(php|phtml|php3|php4|php5|php7|phar)$">
Require all denied
</FilesMatch>
HT
fi

# data/, uploads/ ও install.lock কে স্থায়ী ডিস্কে লিংক করা
rm -rf "$APP/data" "$APP/uploads"
ln -sfn "$BASE/data" "$APP/data"
ln -sfn "$BASE/uploads" "$APP/uploads"
rm -f "$APP/install.lock"
ln -sfn "$BASE/install.lock" "$APP/install.lock"

chown -R www-data:www-data "$BASE" 2>/dev/null
chmod -R u+rwX "$BASE"

# Render এর PORT এ Apache চালানো
PORT="${PORT:-10000}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf && a2enconf servername >/dev/null

echo "Data folder: $BASE"
exec apache2-foreground
