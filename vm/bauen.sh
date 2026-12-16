#!/usr/bin/env bash
# Praxisherz: fertige VM bauen (läuft auf Linux, z. B. im GitHub-Workflow .github/workflows/vm.yml).
#
#   bash vm/bauen.sh [AUSGABEORDNER]       (Standard: vm-aus)
#
# Ergebnis: praxisherz-vm.ova (VMware, VirtualBox, Proxmox ab 8.2) und praxisherz-vm-hyperv.zip (Festplatte praxisherz.vhdx für Hyper-V Generation 2).
# Grundlage ist das offizielle Ubuntu-Server-Cloud-Abbild (Prüfsumme und Signatur werden geprüft). Hinein kommen das Erststart-Programm (iso/holen.py),
# die Release-Schlüssel, die Adressen des Lizenzservers, die Dateien aus vm/erststart und – mit BASIS_ORDNER (vm/basis_holen.py) – die neueste Basis
# nach /usr/share/praxisherz-iso/basis. Damit installiert der erste Start ohne Download und ohne Lizenzschlüssel; den Schlüssel trägt die Praxis
# danach im Browser ein (Einrichtung → Lizenz, 21 Tage Frist). Ohne BASIS_ORDNER lädt die VM Praxisherz beim ersten Start mit Lizenzschlüssel.
# Kein Geheimnis im Abbild. Ohne cloud-init (hing beim ersten Start, Meldung des Nutzers 16.12.2026): Platte und SSH-Schlüssel macht
# praxisherz-vorbereiten; QEMU-Gastagent für Synology VMM/Proxmox und Hyper-V-Dienste (linux-cloud-tools-virtual) für IP-Anzeige, sauberes Herunterfahren und Snapshots (Wunsch des Nutzers 17.12.2026); das Wartungspasswort setzt praxisherz-konto ohne Eingabe; Netz-Wartezeit höchstens 30 s; keine serielle Konsole.
# Braucht: qemu-img, virt-customize und virt-sparsify (libguestfs-tools), gpg, curl, python3.
set -euo pipefail
here=$(cd -- "$(dirname -- "$0")" && pwd)
wurzel=$(cd -- "$here/.." && pwd)
aus=${1:-vm-aus}
reihe=${UBUNTU_REIHE:-resolute}
basis=${UBUNTU_CLOUD:-https://cloud-images.ubuntu.com/releases/$reihe/release}
abbild=${UBUNTU_ABBILD:-ubuntu-26.04-server-cloudimg-amd64.img}
platte_gb=${PLATTE_GB:-50}
for c in qemu-img virt-customize virt-sparsify gpgv curl python3 sha256sum tar; do command -v "$c" >/dev/null || { echo "$c fehlt."; exit 1; }; done
mkdir -p "$aus"; aus=$(cd -- "$aus" && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
export LIBGUESTFS_BACKEND=${LIBGUESTFS_BACKEND:-direct}
export GNUPGHOME="$tmp/gnupg"; mkdir -m 700 "$GNUPGHOME"
version=$(cat "$wurzel/core/VERSION")

echo '== Ubuntu-Cloud-Abbild laden und prüfen'
cd "$tmp"
curl -fsSL -o SHA256SUMS "$basis/SHA256SUMS"
curl -fsSL -o SHA256SUMS.gpg "$basis/SHA256SUMS.gpg"
# Signaturschlüssel der Ubuntu-Cloud-Abbilder (Fingerabdruck fest).
fpr=D2EB44626FDDC30B513D5BB71A5D6C4C7DB87C81
if [ -n "${OHNE_SIGNATURPRUEFUNG:-}" ] && [ -z "${GITHUB_ACTIONS:-}" ]; then
  echo 'WARNUNG: Signatur von SHA256SUMS nicht geprüft (nur Probelauf ohne Schlüsselserver; auf GitHub nicht möglich).'
else
  gpg --batch --no-default-keyring --keyring ./ubuntu.kbx --keyserver hkps://keyserver.ubuntu.com --recv-keys "$fpr"
  gpgv --keyring ./ubuntu.kbx SHA256SUMS.gpg SHA256SUMS
fi
if [ -n "${CLOUD_DATEI:-}" ]; then cp "$CLOUD_DATEI" cloud.img; else curl -fL -o cloud.img "$basis/$abbild"; fi   # CLOUD_DATEI: schon geladenes Abbild (Probelauf)
grep " \*\?$abbild\$" SHA256SUMS | sed "s| \*\?$abbild\$|  cloud.img|" | sha256sum -c -

echo '== Dateien für den ersten Start'
python3 "$here/dateien.py" wurzel
if [ -n "${BASIS_ORDNER:-}" ]; then
  ls "$BASIS_ORDNER"/core-*.tar.gz >/dev/null || { echo "Keine Basis in $BASIS_ORDNER."; exit 1; }
  install -d -m 0755 wurzel/usr/share/praxisherz-iso/basis
  install -m 0644 "$BASIS_ORDNER"/core-* wurzel/usr/share/praxisherz-iso/basis/
fi
tar -C wurzel -cf praxisherz.tar .

echo '== Abbild anpassen'
qemu-img convert -O qcow2 cloud.img vm.qcow2
qemu-img resize vm.qcow2 "${platte_gb}G"
virt-customize -a vm.qcow2 --network \
  --hostname praxisherz \
  --timezone Europe/Berlin \
  --upload praxisherz.tar:/tmp/praxisherz.tar \
  --run-command 'tar -xf /tmp/praxisherz.tar -C / --no-same-owner --no-overwrite-dir && rm /tmp/praxisherz.tar' \
  --run-command 'chmod 0600 /etc/netplan/01-praxisherz.yaml && chmod 0755 /usr/local/sbin/praxisherz-holen /usr/local/sbin/praxisherz-konto /usr/local/sbin/praxisherz-vorbereiten' \
  --run-command 'rm -f /etc/ssh/sshd_config.d/60-cloudimg-settings.conf /etc/netplan/50-cloud-init.yaml' \
  --run-command 'useradd -m -s /bin/bash -G sudo,adm praxisadmin && passwd -l praxisadmin' \
  --run-command 'DEBIAN_FRONTEND=noninteractive apt-get update -q && DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends qemu-guest-agent linux-cloud-tools-virtual && apt-get clean' \
  --run-command 'sed -i "s/^XKBLAYOUT=.*/XKBLAYOUT=\"de\"/" /etc/default/keyboard' \
  --run-command 'grep -q "praxisherz" /etc/hosts || printf "127.0.1.1 praxisherz\n" >> /etc/hosts' \
  --run-command 'systemctl enable praxisherz-vorbereiten.service praxisherz-erststart.service' \
  --run-command 'for f in /etc/default/grub /etc/default/grub.d/*.cfg; do [ -f "$f" ] && sed -i -E "s/ ?console=ttyS0[^ \"]*//g" "$f"; done; update-grub && sed -i -E "s/ console=ttyS0[^ ]*//g" /boot/grub/grub.cfg && ! grep -q console=ttyS0 /boot/grub/grub.cfg && ! grep -q "terminal_output.*serial" /boot/grub/grub.cfg' \
  --run-command 'apt-mark manual cloud-guest-utils && ci=$(for p in cloud-init cloud-init-base; do dpkg -s $p >/dev/null 2>&1 && echo $p; done; true) && DEBIAN_FRONTEND=noninteractive apt-get purge -y $ci && rm -rf /etc/cloud /var/lib/cloud /var/log/cloud-init* && install -d /etc/cloud && touch /etc/cloud/cloud-init.disabled && command -v growpart >/dev/null' \
  --run-command 'rm -f /etc/ssh/ssh_host_*' \
  --truncate /etc/machine-id
virt-sparsify --in-place vm.qcow2

echo '== OVA (VMware, VirtualBox, Proxmox)'
qemu-img convert -O vmdk -o subformat=streamOptimized,adapter_type=lsilogic vm.qcow2 platte.vmdk
kapazitaet=$(qemu-img info --output=json vm.qcow2 | python3 -c 'import json,sys; print(json.load(sys.stdin)["virtual-size"])')
python3 "$here/ova.py" platte.vmdk "$kapazitaet" "$aus/praxisherz-vm.ova" --version "$version"
rm -f platte.vmdk

echo '== Hyper-V (VHDX, Generation 2)'
qemu-img convert -O vhdx -o subformat=dynamic vm.qcow2 praxisherz.vhdx
python3 - "$aus/praxisherz-vm-hyperv.zip" praxisherz.vhdx <<'PY'
import sys, zipfile
with zipfile.ZipFile(sys.argv[1], 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=6, allowZip64=True) as z:
    z.write(sys.argv[2], 'praxisherz.vhdx')
PY
rm -f praxisherz.vhdx
# Für Tests in QEMU (nicht veröffentlicht): VM_QCOW2=1 legt die Festplatte zusätzlich als qcow2 ab.
[ -z "${VM_QCOW2:-}" ] || cp vm.qcow2 "$aus/praxisherz-vm.qcow2"
ls -l "$aus"
echo "Fertig: $aus"
