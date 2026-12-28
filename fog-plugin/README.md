# FOGWinDeploy Micro-Plugin for FOG 1.8+

This directory is installed automatically by `scripts/install.sh` to:

```text
/opt/fog/plugins/fogwindeploy/
```

Because it resides in `/opt/fog/plugins/` (FOG's external plugin root, outside the web root), it persists across FOG upgrades without modifying FOG core files.

To activate it in FOG 1.8:
1. Open the FOG Web UI → **Plugin Management**.
2. Find **FOGWinDeploy** and click **Install / Activate**.
3. Open **FOGWinDeploy** at `https://<your-fog-server>/fogwindeploy/`.
4. Manage which FOG usernames can log in under **FOGWinDeploy → Settings → Allowed FOG Usernames**.
