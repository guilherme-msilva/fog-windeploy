# FOGWinDeploy

**FOGWinDeploy** is a lightweight, open-source companion web app and micro-plugin for **FOG Project 1.8+** servers (Debian/Ubuntu). It runs alongside FOG on the same Apache/PHP stack without modifying FOG's core files.

## Features

- **Visual `unattend.xml` / `autounattend.xml` Builder** — Modern CRUD UI (list view + dedicated create/edit form) to build reusable deployment profiles without Windows ADK/WSIM:
  - Import existing `unattend.xml` / `autounattend.xml` files (upload or paste)
  - Language, locale, keyboard layout, and timezone
  - Local administrator account & 3-mode **AutoLogon** (Disabled, Limited N times, Always/Unlimited with security notice)
  - Toggle between 100% unattended OOBE (with quick presets) or showing specific screens
  - Optional Active Directory domain join
  - Link one or more **Provisioning Packages** with per-profile delivery mode (**Dynamic HTTPS** or **Embedded Offline**)
  - Custom FirstLogonCommands scripts
- **Typed Provisioning Packages Hub** — Modern CRUD for managing independent **Entra ID (`.ppkg`)**, **Printer Driver & Ports**, and **Custom Script (`.ps1`/`.cmd`)** packages with delete warnings when linked to profiles.
- **Multilingual & Contextual Help** — Built-in **English** and **Português (BR)** translations plus detailed `?` help popovers on every option.
- **Automated Windows ISO Factory** — Upload an official Windows ISO in chunks (or pick one from `/images/isos/`), preview the selected profile summary, and rebuild a bootable BIOS+UEFI ISO in the background using `xorriso`.
- **FOG 1.8 PXE / WinPE Integration** — Extract `boot.wim`, `BCD`, `boot.sdi`, `bootx64.efi` and `install.wim`/`install.esd` from a custom ISO and publish/update a WinPE entry and Samba share (`/images/winimages`).
- **FOG Login, SSO & Fallback Admin** — Authenticates via FOG 1.8 SSO token or API credentials with an allow-list of FOG usernames, plus a local fallback admin account.
- **Upgrade-safe Micro-Plugin** — Installs into `/opt/fog/plugins/fogwindeploy/` (outside FOG's web root).

## Requirements

- Linux server running **FOG Project 1.8+** (Debian 12/13 or Ubuntu 22.04/24.04)
- Apache 2.4 + PHP 8.x (already installed by FOG)
- Packages installed automatically by `scripts/install.sh`: `xorriso`, `p7zip-full`, `wimtools`, `jq`, `curl`, `openssl`, `php-xml` (optional: `samba`)

## Quick Installation

Clone or copy the `fog-windeploy` folder to your FOG server and run the installer as `root`:

```bash
chmod +x scripts/*.sh
sudo bash scripts/install.sh
```

The installer will:
1. Install required CLI dependencies (`xorriso`, `p7zip-full`, `wimtools`, `jq`).
2. Copy the web app to `/opt/fog-windeploy/` and initialize `data/` with secure permissions for `www-data`.
3. Generate a random password for the local fallback `admin` user and print it at the end.
4. Configure the Apache Alias at `https://<your-fog-server>/fogwindeploy/`.
5. Copy the companion micro-plugin to `/opt/fog/plugins/fogwindeploy/`.

After installation, open `https://<your-fog-server>/fogwindeploy/`, sign in with the printed `admin` credentials, and configure your FOG URL and API token under **Settings**.

### Updating an Existing Installation

To upgrade **FOGWinDeploy** to a newer version **without losing** your saved settings, `unattend.xml` profiles, provisioning files, or generated ISOs:

```bash
chmod +x scripts/*.sh
sudo bash scripts/update.sh
```

`update.sh` replaces only `app/`, `scripts/`, and `/opt/fog/plugins/fogwindeploy/`, keeping `/opt/fog-windeploy/data/` completely intact, then reloads Apache.

### Enable the Micro-Plugin in FOG 1.8 (Optional)

In the FOG 1.8 Web UI:
1. Go to **Plugin Management** → **Install Plugins**.
2. Activate **FOGWinDeploy**.

## Usage Workflow

1. **Settings** — Configure the FOG 1.8 URL, API token, allowed FOG usernames, and storage paths (`/images/isos`, `/images/winimages`).
2. **Provisioning Hub** — Upload your `.ppkg` / `.zip` / driver files and edit `config.json`. Your deployed Windows machines will pull scripts from `https://<your-fog-server>/fogwindeploy/public/`.
3. **Unattend Profiles** — Create one or more XML profiles (e.g., *Lab 100% Unattended*, *Office - Prompt PC Name*).
4. **ISO Builder** — Upload an official Windows ISO (chunked upload) or select one from `/images/isos/`, pick an `unattend.xml` profile, and click **Build Custom ISO**. Download the finished ISO or publish it straight to PXE.
5. **PXE / WinPE Manager** — Extract and publish WinPE boot files + `install.wim` for network deployment.

## Directory Layout

```text
fog-windeploy/
├── app/               # PHP/Apache companion web application
│   ├── api/           # JSON API endpoints (chunked upload, job status)
│   ├── lib/           # Auth, layout, settings, unattend.xml generator
│   └── public/        # Unauthenticated scripts fetched by Windows clients
├── fog-plugin/        # Upgrade-safe FOG 1.8 micro-plugin (/opt/fog/plugins/)
├── scripts/           # install.sh, build-iso.sh, publish-winpe.sh
└── data/              # Runtime config, profiles, logs, jobs (git-ignored)
```

## License

MIT — see [LICENSE](LICENSE).
