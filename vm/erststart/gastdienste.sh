#!/bin/bash
# Praxisherz (fertige VM): QEMU-Gastagent (Synology VMM, Proxmox) bzw. Hyper-V-Dienste installieren – beim Start der VM, nicht beim Bauen
# (in der Hilfs-VM von virt-customize gab es kein DNS bzw. apt hing, Bau vom 17.12.2026). Läuft nach der Installation von Praxisherz
# (praxisherz-gastdienste.service, After=praxisherz-erststart), damit sich die beiden apt-Aufrufe nicht in die Quere kommen; bei jedem Start,
# bis es geklappt hat. Höchstens 15 Minuten, hält den Start nicht auf. Ohne Netz passiert nichts, die VM läuft auch ohne diese Dienste.
set -u
export DEBIAN_FRONTEND=noninteractive
log() { echo "praxisherz-gastdienste: $*"; }
art=$(systemd-detect-virt 2>/dev/null || true)
case "$art" in
  kvm|qemu) paket=qemu-guest-agent ;;
  microsoft) paket=linux-cloud-tools-virtual ;;
  *) log "Virtualisierung „$art“: nichts zu tun."; exit 0 ;;
esac
if dpkg -s "$paket" >/dev/null 2>&1; then exit 0; fi
if timeout 600 apt-get update -q && timeout 600 apt-get install -y -q --no-install-recommends "$paket"; then
  apt-get clean
  [ "$paket" = qemu-guest-agent ] && systemctl start qemu-guest-agent.service 2>/dev/null
  log "$paket installiert."
else
  log "$paket nicht installiert (kein Netz?); nächster Versuch beim nächsten Start."
fi
exit 0
