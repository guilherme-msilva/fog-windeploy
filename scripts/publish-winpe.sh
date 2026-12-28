#!/usr/bin/env bash
# Extracts WinPE boot files (boot.wim, BCD, boot.sdi, bootx64.efi) and install.wim/install.esd
# from a custom Windows ISO into FOG WinPE Media & Samba directories.
set -euo pipefail

ISO_PATH="$1"
WINPE_DIR="$2"
SAMBA_DIR="$3"

WORK_DIR="$(mktemp -d /var/tmp/fwd-winpe-XXXXXX)"
cleanup() { rm -rf "$WORK_DIR"; }
trap cleanup EXIT

mkdir -p "$WINPE_DIR" "$SAMBA_DIR"

echo "[1/3] Extracting boot files from $ISO_PATH..."
7z x -y "$ISO_PATH" -o"$WORK_DIR" \
    "sources/boot.wim" \
    "boot/boot.sdi" \
    "efi/microsoft/boot/bcd" \
    "efi/boot/bootx64.efi" >/dev/null

echo "[2/3] Copying WinPE files to $WINPE_DIR..."
cp -f "$WORK_DIR/sources/boot.wim" "$WINPE_DIR/boot.wim"
[[ -f "$WORK_DIR/boot/boot.sdi" ]] && cp -f "$WORK_DIR/boot/boot.sdi" "$WINPE_DIR/boot.sdi"
[[ -f "$WORK_DIR/efi/microsoft/boot/bcd" ]] && cp -f "$WORK_DIR/efi/microsoft/boot/bcd" "$WINPE_DIR/BCD"
[[ -f "$WORK_DIR/efi/boot/bootx64.efi" ]] && cp -f "$WORK_DIR/efi/boot/bootx64.efi" "$WINPE_DIR/bootx64.efi"

echo "[3/3] Extracting install.wim / install.esd to $SAMBA_DIR..."
7z x -y "$ISO_PATH" -o"$WORK_DIR" "sources/install.*" >/dev/null
cp -f "$WORK_DIR"/sources/install.* "$SAMBA_DIR/"

echo "[OK] WinPE published to $WINPE_DIR and install image copied to $SAMBA_DIR."
