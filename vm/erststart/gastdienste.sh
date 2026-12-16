#!/bin/bash
# Praxisherz (fertige VM, nur beim Bauen in virt-customize): QEMU-Gastagent (Synology VMM, Proxmox) und Hyper-V-Dienste installieren.
# In der Hilfs-VM von virt-customize zeigt /etc/resolv.conf des Cloud-Abbilds auf systemd-resolved, das dort nicht läuft – daher kein DNS
# („Temporary failure resolving archive.ubuntu.com“, Bau vom 17.12.2026). Für die Installation eine eigene resolv.conf, danach die alte zurück.
# Klappt die Installation nicht, wird die VM trotzdem gebaut (nur ohne diese Dienste) und die Meldung steht im Bauprotokoll.
set -u
export DEBIAN_FRONTEND=noninteractive
alt=$(mktemp -u /etc/resolv.conf.praxisherz.XXXX)
mv /etc/resolv.conf "$alt" 2>/dev/null || true
printf 'nameserver 10.0.2.3\nnameserver 169.254.1.1\nnameserver 9.9.9.9\nnameserver 1.1.1.1\noptions timeout:2 attempts:2\n' > /etc/resolv.conf
ok=0
if apt-get update -q; then
  apt-get install -y -q --no-install-recommends qemu-guest-agent && ok=1
  apt-get install -y -q --no-install-recommends linux-cloud-tools-virtual || echo 'WARNUNG: Hyper-V-Dienste (linux-cloud-tools-virtual) nicht installiert.'
  apt-get clean
fi
[ "$ok" = 1 ] || echo 'WARNUNG: QEMU-Gastagent (qemu-guest-agent) nicht installiert; die VM wird ohne ihn gebaut.'
rm -f /etc/resolv.conf
if [ -e "$alt" ] || [ -L "$alt" ]; then mv "$alt" /etc/resolv.conf; else ln -s ../run/systemd/resolve/stub-resolv.conf /etc/resolv.conf; fi
exit 0
