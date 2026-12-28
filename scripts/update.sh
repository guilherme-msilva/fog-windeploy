#!/usr/bin/env bash
# FOGWinDeploy - Safe Updater (preserves /opt/fog-windeploy/data/)
# Run as root from the new version folder: sudo bash scripts/update.sh

set -euo pipefail

APP_DIR="/opt/fog-windeploy"
PLUGIN_DIR="/opt/fog/plugins/fogwindeploy"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [[ $EUID -ne 0 ]]; then
    echo "Please run as root: sudo bash scripts/update.sh"
    exit 1
fi

if [[ ! -d "$APP_DIR" ]]; then
    echo "FOGWinDeploy is not installed at $APP_DIR. Run scripts/install.sh instead."
    exit 1
fi

echo "=== [1/4] Updating web app ($APP_DIR/app) ==="
apt-get install -y -qq php-xml >/dev/null 2>&1 || true
rm -rf "$APP_DIR/app"
cp -r "$REPO_DIR/app" "$APP_DIR/app"

echo "=== [2/4] Updating scripts ($APP_DIR/scripts) ==="
cp -r "$REPO_DIR/scripts/"* "$APP_DIR/scripts/"
chmod +x "$APP_DIR/scripts/"*.sh

echo "=== [3/4] Updating FOG 1.8 micro-plugin ($PLUGIN_DIR) ==="
mkdir -p "$PLUGIN_DIR"
cp -r "$REPO_DIR/fog-plugin/"* "$PLUGIN_DIR/"
chown -R www-data:www-data "$PLUGIN_DIR"

echo "=== [4/4] Ensuring SSO secret & permissions ==="
if [[ ! -f "$APP_DIR/data/sso.secret" ]]; then
    openssl rand -hex 32 > "$APP_DIR/data/sso.secret"
    chmod 640 "$APP_DIR/data/sso.secret"
fi
chown -R www-data:www-data "$APP_DIR/data"
APACHE_CONF="/etc/apache2/conf-available/fogwindeploy.conf"
if [[ -f "$APACHE_CONF" ]] && ! grep -q "/fogwindeploy/winpe" "$APACHE_CONF"; then
    sed -i 's|Alias /fogwindeploy /opt/fog-windeploy/app|Alias /fogwindeploy/winpe /images/winpe\nAlias /fogwindeploy /opt/fog-windeploy/app|' "$APACHE_CONF"
    cat <<EOF >> "$APACHE_CONF"

<Directory /images/winpe>
    Options -Indexes
    AllowOverride None
    Require all granted
</Directory>
EOF
fi
systemctl reload apache2

echo ""
echo "[OK] FOGWinDeploy updated successfully! All data, profiles, and ISOs in $APP_DIR/data/ were preserved."
