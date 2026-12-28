#!/usr/bin/env bash
# FOGWinDeploy - Automated Installer for Debian/Ubuntu FOG 1.8+ Servers
# Run as root: sudo bash scripts/install.sh

set -euo pipefail

APP_DIR="/opt/fog-windeploy"
PLUGIN_DIR="/opt/fog/plugins/fogwindeploy"
APACHE_CONF="/etc/apache2/conf-available/fogwindeploy.conf"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [[ $EUID -ne 0 ]]; then
    echo "Please run as root: sudo bash scripts/install.sh"
    exit 1
fi

echo "=== [1/5] Installing required packages ==="
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y xorriso p7zip-full wimtools jq curl openssl php-xml

echo "=== [2/5] Installing FOGWinDeploy to $APP_DIR ==="
mkdir -p "$APP_DIR"
cp -r "$REPO_DIR/app" "$REPO_DIR/scripts" "$APP_DIR/"
chmod +x "$APP_DIR/scripts/"*.sh
mkdir -p "$APP_DIR/data/"{profiles,jobs,logs,uploads,output,provisioning}
mkdir -p /images/isos /images/winpe /images/winimages

echo "=== [3/5] Generating fallback admin password ==="
ADMIN_PASS="$(openssl rand -base64 16 | tr -d '/+=' | cut -c1-16)"
if [[ ! -f "$APP_DIR/data/auth.json" ]]; then
    HASH="$(php -r "echo password_hash('$ADMIN_PASS', PASSWORD_DEFAULT);")"
    cat <<EOF > "$APP_DIR/data/auth.json"
{
    "admin_user": "admin",
    "admin_pass_hash": "$HASH"
}
EOF
    CREATED_ADMIN=1
else
    CREATED_ADMIN=0
fi

if [[ ! -f "$APP_DIR/data/sso.secret" ]]; then
    openssl rand -hex 32 > "$APP_DIR/data/sso.secret"
    chmod 640 "$APP_DIR/data/sso.secret"
fi

chown -R www-data:www-data "$APP_DIR/data" /images/winpe /images/winimages
chmod -R 775 "$APP_DIR/data"

echo "=== [4/5] Configuring Apache Alias (/fogwindeploy) ==="
cat <<EOF > "$APACHE_CONF"
Alias /fogwindeploy/public/files /opt/fog-windeploy/data/provisioning
Alias /fogwindeploy/winpe /images/winpe
Alias /fogwindeploy /opt/fog-windeploy/app

<Directory /opt/fog-windeploy/app>
    Options -Indexes +FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
</Directory>

<Directory /opt/fog-windeploy/data/provisioning>
    Options -Indexes
    AllowOverride None
    Require all granted
</Directory>

<Directory /images/winpe>
    Options -Indexes
    AllowOverride None
    Require all granted
</Directory>
EOF
a2enconf fogwindeploy >/dev/null
systemctl reload apache2

echo "=== [5/5] Installing FOG 1.8 micro-plugin to $PLUGIN_DIR ==="
mkdir -p "$PLUGIN_DIR"
cp -r "$REPO_DIR/fog-plugin/"* "$PLUGIN_DIR/"
chown -R www-data:www-data "$PLUGIN_DIR"

HOST_FQDN="$(hostname -f 2>/dev/null || hostname)"
echo ""
echo "================================================================"
echo " [OK] FOGWinDeploy installed successfully!"
echo " Web UI        : https://${HOST_FQDN}/fogwindeploy/"
echo " Public Scripts: https://${HOST_FQDN}/fogwindeploy/public/"
echo " FOG Plugin    : $PLUGIN_DIR (activate in FOG Plugin Management)"
if [[ $CREATED_ADMIN -eq 1 ]]; then
    echo "----------------------------------------------------------------"
    echo " Fallback Admin User: admin"
    echo " Fallback Admin Pass: ${ADMIN_PASS}"
    echo " (Change it immediately under Settings!)"
fi
echo "================================================================"
