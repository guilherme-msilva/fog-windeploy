#!/usr/bin/env bash
# Remasters a Windows ISO on Linux using 7z + xorriso (BIOS + UEFI bootable)
set -euo pipefail

SOURCE_ISO="$1"
OUTPUT_ISO="$2"
UNATTEND_XML="$3"
BOOTSTRAP_PS1="$4"
PUBLIC_BASE_URL="$5"
JOB_FILE="$6"

WORK_DIR="$(mktemp -d /var/tmp/fwd-iso-XXXXXX)"
on_error() {
    update_job "failed" 0 "Failed — check build log"
}
cleanup() { rm -rf "$WORK_DIR"; }
trap on_error ERR
trap cleanup EXIT

update_job() {
    local status="$1"
    local progress="${2:-0}"
    local step="${3:-}"
    if command -v jq >/dev/null 2>&1 && [[ -f "$JOB_FILE" ]]; then
        local tmp="${JOB_FILE}.tmp"
        jq --arg s "$status" --argjson p "$progress" --arg st "$step" --arg t "$(date -Iseconds)" \
            '.status = $s | .progress = $p | .step = $st | .updated_at = $t' "$JOB_FILE" > "$tmp" && mv "$tmp" "$JOB_FILE"
    fi
}

echo "[1/4] Extracting $SOURCE_ISO..."
update_job "running" 15 "Extracting source ISO..."
7z x -y "$SOURCE_ISO" -o"$WORK_DIR" >/dev/null

echo "[2/4] Injecting autounattend.xml and bootstrap scripts..."
update_job "running" 45 "Injecting unattend.xml and scripts..."
cp -f "$UNATTEND_XML" "$WORK_DIR/autounattend.xml"
mkdir -p "$WORK_DIR/sources/\$OEM\$/\$1/scripts" "$WORK_DIR/sources/\$OEM\$/\$1/Windows/Panther"
cp -f "$UNATTEND_XML" "$WORK_DIR/sources/\$OEM\$/\$1/scripts/unattend.xml"
cp -f "$UNATTEND_XML" "$WORK_DIR/sources/\$OEM\$/\$1/Windows/Panther/unattend.xml"
cp -f "$BOOTSTRAP_PS1" "$WORK_DIR/sources/\$OEM\$/\$1/scripts/bootstrap.ps1"

if [[ -n "$PUBLIC_BASE_URL" ]]; then
    sed -i "s|__PUBLIC_BASE_URL__|${PUBLIC_BASE_URL}|g" "$WORK_DIR/sources/\$OEM\$/\$1/scripts/bootstrap.ps1"
fi

echo "[3/4] Rebuilding bootable ISO (BIOS + UEFI) with xorriso..."
update_job "running" 65 "Rebuilding bootable ISO (xorriso)..."
xorriso -as mkisofs \
    -iso-level 4 \
    -full-iso9660-filenames \
    -J -joliet-long -r \
    -volid "WIN_CUSTOM_FOG" \
    -eltorito-boot boot/etfsboot.com \
    -no-emul-boot \
    -boot-load-size 8 \
    -eltorito-alt-boot \
    -e efi/microsoft/boot/efisys.bin \
    -no-emul-boot \
    -o "$OUTPUT_ISO" \
    "$WORK_DIR"

echo "[4/4] Done: $OUTPUT_ISO"
update_job "completed" 100 "Completed"
