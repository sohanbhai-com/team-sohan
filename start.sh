#!/bin/bash
# Render Environment: SAVE = SOHAN
# ডেটা থাকবে: /var/data/$SAVE (Render Disk এর Mount Path = /var/data)
# SAVE এ পূর্ণ পাথ (/ দিয়ে শুরু) দিলে সেটাই ব্যবহার হবে।

NAME="${SAVE:-SOHAN}"
if [[ "$NAME" == /* ]]; then BASE="$NAME"; else BASE="/var/data/$NAME"; fi
APP=/var/www/html

can_write() {  # www-data ইউজার দিয়ে লেখা যায় কিনা পরীক্ষা
  su -s /bin/bash www-data -c "touch '$1/.w_test' && rm -f '$1/.w_test'" 2>/dev/null
}

prepare() {
  mkdir -p "$BASE/data" "$BASE/uploads" 2>/dev/null
  chown -R www-data:www-data "$BASE" 2>/dev/null
  chmod -R 777 "$BASE" 2>/dev/null
}

prepare
if ! can_write "$BASE/data"; then
  echo "WARNING: $BASE লেখার উপযোগী নয়। লোকাল ফোল্ডার ব্যবহার হচ্ছে (ডিপ্লয়ে ডেটা মুছে যাবে — Disk যোগ করুন)।"
  BASE=/opt/appdata
  prepare
fi
if ! mountpoint -q /var/data 2>/dev/null; then
  echo "WARNING: /var/data এ কোনো Persistent Disk মাউন্ট করা নেই — ডেটা ডিপ্লয়ে মুছে যাবে।"
fi

# uploads এ PHP চালানো বন্ধ (নিরাপত্তা)
if [ ! -f "$BASE/uploads/.htaccess" ]; then
cat > "$BASE/uploads/.htaccess" <<'HT'
<FilesMatch "\.(php|phtml|php3|php4|php5|php7|phar)$">
Require all denied
</FilesMatch>
HT
chmod 666 "$BASE/uploads/.htaccess"
fi

# data/, uploads/, install.lock কে স্থায়ী জায়গায় লিংক করা
rm -rf "$APP/data" "$APP/uploads" "$APP/install.lock"
ln -sfn "$BASE/data" "$APP/data"
ln -sfn "$BASE/uploads" "$APP/uploads"
ln -sfn "$BASE/install.lock" "$APP/install.lock"
chown -h www-data:www-data "$APP/data" "$APP/uploads" "$APP/install.lock" 2>/dev/null
chown www-data:www-data "$APP" 2>/dev/null

# Render এর PORT এ Apache চালানো
PORT="${PORT:-10000}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf && a2enconf servername >/dev/null

echo "Data folder: $BASE"
ls -ld "$BASE" "$BASE/data"
exec apache2-foreground
