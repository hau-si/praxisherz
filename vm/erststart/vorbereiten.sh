#!/bin/bash
# Praxisherz (fertige VM): bei jedem Start vor SSH und Erststart (praxisherz-vorbereiten.service). Ersetzt cloud-init, das nicht mehr im Abbild ist:
# Partition und Dateisystem auf die Plattengröße bringen (auch nach späterem Vergrößern der Platte) und fehlende SSH-Hostschlüssel erzeugen.
# Zusätzlich verschwindet das erste Passwort vom Anmeldebildschirm, sobald es geändert ist. Kein Schritt darf den Start aufhalten.
set -u
log() { echo "praxisherz-vorbereiten: $*"; }

# 1. Platte: Wurzelpartition vergrößern (growpart meldet „NOCHANGE“ mit Rückgabe 1, wenn nichts zu tun ist).
quelle=$(findmnt -no SOURCE / 2>/dev/null || true)
teil=$(basename "$(readlink -f "$quelle" 2>/dev/null || echo)")
if [ -n "$teil" ] && [ -r "/sys/class/block/$teil/partition" ]; then
  nr=$(cat "/sys/class/block/$teil/partition")
  platte=$(lsblk -no PKNAME "/dev/$teil" 2>/dev/null | head -n1)
  if [ -n "$platte" ] && command -v growpart >/dev/null; then
    if timeout 60 growpart "/dev/$platte" "$nr"; then log "Partition /dev/$teil vergrößert."; fi
    case $(findmnt -no FSTYPE /) in
      ext4|ext3|ext2) timeout 300 resize2fs "/dev/$teil" || log 'resize2fs fehlgeschlagen.' ;;
      xfs) timeout 300 xfs_growfs / || log 'xfs_growfs fehlgeschlagen.' ;;
    esac
  fi
else
  log "Wurzelpartition nicht gefunden ($quelle), Platte bleibt wie sie ist."
fi

# 2. SSH-Hostschlüssel (beim Bauen gelöscht, damit jede VM eigene bekommt).
ssh-keygen -A || log 'ssh-keygen fehlgeschlagen.'

# 3. Wartungspasswort von Hand geändert? Dann Hinweis und Ablage fürs Schlüsselblatt entfernen (siehe konto.py).
/usr/bin/python3 /usr/local/sbin/praxisherz-konto --pruefen || log 'Prüfung des Wartungspassworts fehlgeschlagen.'
exit 0
