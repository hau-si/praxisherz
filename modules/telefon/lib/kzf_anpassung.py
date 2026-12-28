"""Anpassungen von Kienzlefon 2.7 an das Modul telefon, ohne den Code von Thomas zu ändern (kienzlefon/HERKUNFT.md).

- Auftragsjournal der Rufgruppen im Datenordner (<daten>/kienzlefon/control) statt /var/lib/kienzlefon/control.
- Prozesskennung von Asterisk: Kienzlefon fragt systemd nach asterisk.service; das Modul betreibt eine eigene Instanz
  (praxisherz-telefon-asterisk) mit -C <daten>/asterisk/etc/asterisk.conf. Gesucht wird deshalb der Asterisk-Prozess mit genau
  dieser Konfiguration (ohne Konsolenaufrufe mit -r/-rx). Das Format bleibt „<boot-id>:<pid>:<startzeit>“ wie bei Kienzlefon.
- Ohne Whisper (Wunsch des Nutzers 10.12.2026, Marke <daten>/whisper/ohne.json): Der Worker läuft ohne Sprachmodell, legt jedes
  Anliegen mit seinen Aufnahmen ab und schreibt statt Text OHNE_TEXT; umgewandelt wird bei Bedarf über die KI-Anbindung (Knopf am Anliegen).
- Annahme unabhängig von Whisper und KI (Wunsch des Nutzers 22.12.2026): Kienzlefon nimmt nur auf, solange der Worker einen frischen
  Herzschlag hat. Ist die Aufnahme eingerichtet, nimmt der Anrufbeantworter jetzt immer auf; der Anruf wartet in der Warteschlange.
- Text getrennt vom Anliegen: Praxisherz zeigt den Anruf sofort (src/Vorgaenge.php, vomBand). Der Worker legt den Text nach vorgaenge/text/;
  Praxisherz ergänzt ihn im selben Anliegen. Fehler zu einem Anruf stehen an ihm, nicht als eigenes Anliegen „Technischer Fehler“.
- Hängen gebliebene Aufnahmen (Anlage oder Server mitten im Anruf gestoppt): Kienzlefon holt sie nur beim Start des Workers nach und erst nach
  zwei Stunden; hier sieht der laufende Worker alle zehn Minuten nach.
- Fehlerbremse des Whisper-Workers: Stürzt er beim Start ab, startet systemd ihn alle 30 Sekunden neu, und Kienzlefon legt jedes Mal
  einen Vorgang „Technischer Fehler“ an (etwa einer je Minute). Derselbe Fehler wird deshalb höchstens alle 6 Stunden gemeldet.
"""
from __future__ import annotations

import hashlib
import json
import logging
import os
import re
import time
from pathlib import Path

DATA = Path(os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz/telefon'))
KONSOLE = {'-r', '-R', '-rx', '-x'}
BREMSE_SEKUNDEN = 6 * 3600
OHNE = DATA / 'whisper' / 'ohne.json'
OHNE_TEXT = '(Aufnahme anhören)'


class OhneUmwandlung:
    """Ersatz für FasterWhisperTranscriber: kein Modell, jede Aufnahme bekommt OHNE_TEXT (leerer Text hieße für Kienzlefon „nichts gesagt“
    – dann gäbe es kein Anliegen)."""

    def __init__(self, config=None):
        self.config = config

    def transcribe(self, path: Path, field: str) -> str:
        return OHNE_TEXT


def ohne_whisper() -> bool:
    """Vor worker_main aufrufen: Ist „Ohne Whisper“ gewählt, nimmt der Worker OhneUmwandlung statt faster-whisper."""
    if not OHNE.is_file():
        return False
    import kienzlefon.worker as worker
    worker.FasterWhisperTranscriber = OhneUmwandlung
    return True


def aufnahme_eingerichtet() -> bool:
    """Wie Anlage::aufnahmeAn: Whisper ist eingerichtet oder „Ohne Whisper“ gewählt."""
    return OHNE.is_file() or OHNE.with_name('bereit.json').is_file()


def annahme_sichern() -> None:
    """Vor dem Ablauf am Telefon aufrufen (kzf-bin/kienzlefon-agi): Ob der Worker gerade arbeitet, spielt für die Annahme keine Rolle."""
    from kienzlefon.ivr import IVR
    original = IVR._worker_healthy

    def bereit(self) -> bool:
        return aufnahme_eingerichtet() or original(self)

    IVR._worker_healthy = bereit


def text_getrennt() -> None:
    """Vor worker_main aufrufen: Text der Anrufe nach <vorgaenge>/text, damit er ein schon angezeigtes Anliegen ergänzt statt daran zu scheitern."""
    import kienzlefon.worker as worker
    from kienzlefon.crypto import TelepraxisEncryptor

    class Getrennt(TelepraxisEncryptor):
        def write_payload(self, payload, basename):
            if payload.get('typ') == 'kienzlefon_error':
                if payload.get('ursprungstyp') == 'kienzlefon_error':
                    return super().write_payload(payload, basename)        # Fehler eines Dienstes, nicht eines Anrufs
                logging.getLogger('kienzlefon.worker').error('Anruf %s: %s (%s)', payload.get('vorgang_id'), payload.get('fehlercode'), payload.get('fehlerphase'))
                return self.output_directory / f'{basename}.json.enc'
            ziel = self.output_directory
            self.output_directory = ziel / 'text'
            try:
                return super().write_payload(payload, basename)
            finally:
                self.output_directory = ziel

    worker.TelepraxisEncryptor = Getrennt


AUFNAHME_HAENGT = 1800      # gleich Vorgaenge::AUFNAHME_HAENGT


def haengende_nachholen(pause: float = 600.0) -> None:
    """Vor worker_main aufrufen: Aufnahmen, an denen sich seit AUFNAHME_HAENGT nichts tut, auch im laufenden Betrieb in die Warteschlange holen."""
    from kienzlefon.spool import Spool
    original = Spool.claim_next
    zuletzt = [float('-inf')]

    def holen(self):
        if time.monotonic() - zuletzt[0] >= pause:
            zuletzt[0] = time.monotonic()
            try:
                self.recover_stale_recordings(AUFNAHME_HAENGT)
            except Exception:
                logging.getLogger('kienzlefon.worker').exception('Hängen gebliebene Aufnahmen ließen sich nicht nachholen')
        return original(self)

    Spool.claim_next = holen


def wahl_beobachten(ohne: bool, sekunden: float = 5.0) -> None:
    """Wechselt die Wahl (Whisper ↔ ohne Whisper), beendet sich der Worker mit Code 75; systemd startet ihn mit der neuen Wahl neu
    (Restart=on-failure), bzw. gar nicht mehr, wenn weder Whisper noch „ohne“ eingerichtet ist."""
    import threading

    def lauf() -> None:
        while True:
            time.sleep(sekunden)
            if OHNE.is_file() != ohne:
                logging.getLogger('kienzlefon.worker').warning('Aufnahme-Einstellung geändert, Worker startet neu')
                os._exit(75)
    threading.Thread(target=lauf, daemon=True, name='wahl').start()


PROC = Path('/proc')
PROZESS_SUCHEN = 60.0       # Sekunden, nach denen trotz gemerkter Nummer alle Prozesse durchsucht werden (zweite Anlage mit derselben Konfiguration)
PROZESS: dict[str, tuple[int, str, float]] = {}      # Konfiguration → (Prozessnummer, Startzeit, letzte volle Suche)


def _anlage_startzeit(pid: int, conf: str) -> str | None:
    """Startzeit des Prozesses, wenn er jetzt gerade die Anlage mit dieser Konfiguration ist (keine Konsole), sonst None."""
    try:
        args = [a.decode('utf-8', 'replace') for a in (PROC / str(pid) / 'cmdline').read_bytes().split(b'\0') if a]
        if not args or Path(args[0]).name != 'asterisk' or conf not in args or KONSOLE & set(args):
            return None
        name, _, tail = (PROC / str(pid) / 'stat').read_text().partition(') ')
    except OSError:
        return None
    return tail.split()[19] if name == f'{pid} (asterisk' and len(tail.split()) > 19 else None


def asterisk_prozess(conf: Path | None = None) -> str:
    """Kennung der laufenden Anlage. Der Steuerungsdienst fragt mehrmals je Runde: Die gemerkte Nummer gilt nur, wenn Aufruf und Startzeit bei
    diesem Zugriff noch stimmen; sonst (beendet, neu gestartet, Nummer anderweitig vergeben) wird sofort voll gesucht."""
    from kienzlefon.telephony_control import SourceError
    conf = str(conf or DATA / 'asterisk' / 'etc' / 'asterisk.conf')
    boot = (PROC / 'sys/kernel/random/boot_id').read_text().strip()
    if not re.fullmatch(r'[0-9a-f-]{36}', boot):
        raise SourceError('Asterisk-Prozess des Moduls nicht eindeutig gefunden')
    pid, start, gesucht = PROZESS.get(conf, (0, '', 0.0))
    if pid and 0 <= time.monotonic() - gesucht < PROZESS_SUCHEN and _anlage_startzeit(pid, conf) == start:
        return f'{boot}:{pid}:{start}'
    PROZESS.pop(conf, None)
    treffer = [(int(p.name), zeit) for p in PROC.iterdir() if p.name.isdigit() and (zeit := _anlage_startzeit(int(p.name), conf)) is not None]
    if len(treffer) != 1:
        raise SourceError('Asterisk-Prozess des Moduls nicht eindeutig gefunden')
    PROZESS[conf] = (*treffer[0], time.monotonic())
    return f'{boot}:{treffer[0][0]}:{treffer[0][1]}'


def anpassen() -> None:
    """Vor dem Laden von control_setup/control_api-Hauptprogramm aufrufen (kienzlefon muss im Suchpfad liegen)."""
    import kienzlefon.control_api as control_api
    import kienzlefon.telephony_ami as telephony_ami
    control_api.STATE_DIR = DATA / 'kienzlefon' / 'control'
    telephony_ami.process_key = asterisk_prozess
    telephony_ami.AsteriskPlant.inventory = inventar_mit_pause


def inventar_mit_pause(self, config):
    """Wie AsteriskPlant.inventory von Kienzlefon, aber ein pausiertes Telefon zählt mit seiner Rufstufe als Mitglied.

    Praxisherz meldet Telefone über „Warteschlange an/ab“ (Taste *40, Browser) per Pause ab und hält diese Abmeldung fest
    (lib/telefon-ereignisse). Kienzlefon sah eine Pause als falsche Mitgliedschaft: der Steuerungsdienst hob sie auf, Praxisherz
    pausierte wieder, und der Dienst bestätigte nie einen Stand („Asterisk meldet abweichende Mitgliedschaften“, Meldung des
    Nutzers 20.12.2026). Die Mitgliedschaft in der Rufgruppe und die Pause sind getrennte Dinge."""
    from kienzlefon.telephony_ami import MEMBER
    from kienzlefon.telephony_control import InventoryChanged, QueueInventory, SourceError
    from kienzlefon.telephony_policy import ROUTES
    generation = self.routing_generation
    inventories = {route: {} for route in ROUTES}
    for route, records in self.queue_data(config).items():
        for row in records:
            if row.get('event') != 'QueueMember':
                continue
            match = MEMBER.fullmatch(row.get('location', ''))
            if match is None or row.get('membership') != 'dynamic' or row.get('stateinterface') != f'PJSIP/{match[1]}':
                raise SourceError('Unbekanntes oder statisches Mitglied in verwalteter Queue')
            extension = match[1]
            penalty = row.get('penalty', '')
            if extension in inventories[route] or not penalty.isdecimal():
                raise SourceError('Unvollständiger Queue-Mitgliedsstatus')
            if row.get('paused') not in ('0', '1'):
                raise SourceError('Unbekannter Pause-Status')
            inventories[route][extension] = int(penalty)
    if generation != self.routing_generation:
        raise InventoryChanged('Queue-Mitgliedschaften haben sich während des Lesens geändert')
    return QueueInventory(inventories, generation)


def fehlerbremse() -> None:
    """Vor worker_main aufrufen: denselben Systemfehler des Workers (Code und Meldung) höchstens alle 6 Stunden als Vorgang melden."""
    import kienzlefon.worker as worker
    original = worker.record_system_error
    marke = DATA / 'kienzlefon' / 'fehlerbremse.json'

    def gebremst(config, *, code, phase, message, caller_id=None):
        schluessel = hashlib.sha256(f'{code}\n{message}'.encode()).hexdigest()
        try:
            alt = json.loads(marke.read_text(encoding='utf-8'))
        except (OSError, ValueError):
            alt = {}
        if isinstance(alt, dict) and alt.get('schluessel') == schluessel and 0 <= time.time() - float(alt.get('zeit') or 0) < BREMSE_SEKUNDEN:
            logging.getLogger('kienzlefon.worker').error('%s [%s]: %s (bereits gemeldet, kein neuer Vorgang)', code, phase, message)
            return None
        try:
            tmp = marke.with_name('.fehlerbremse.neu')
            tmp.write_text(json.dumps({'schluessel': schluessel, 'zeit': int(time.time())}) + '\n', encoding='utf-8')
            os.replace(tmp, marke)
        except OSError:
            pass
        return original(config, code=code, phase=phase, message=message, caller_id=caller_id)

    worker.record_system_error = gebremst


def ansagen_vorbereiten(argv: list[str]) -> str | None:
    """Vor prompts_main (Startskript kienzlefon-ansagen, also für jeden Aufrufer): wirksame Sprachausgabe in kienzlefon.toml
    nachziehen (Google, solange Piper gewählt, aber nicht eingerichtet ist und ein Google-Schlüssel gespeichert ist; sonst die
    Auswahl der Einstellungen). Liefert einen Text, wenn gar nicht erzeugt werden kann – dann bricht das Startskript ab, bevor
    Kienzlefon scheitert und einen Vorgang „Technischer Fehler“ anlegt."""
    import tomllib
    try:
        toml = Path(argv[argv.index('--config') + 1])
        tts = tomllib.loads(toml.read_text(encoding='utf-8')).get('tts', {})
    except (ValueError, IndexError, OSError):
        return None                                   # ohne lesbare Konfiguration meldet Kienzlefon selbst
    ist = str(tts.get('engine', ''))
    try:
        gewaehlt = str(json.loads((DATA / 'anlage.json').read_text(encoding='utf-8'))['kienzlefon']['tts'])
    except (OSError, ValueError, KeyError, TypeError):
        gewaehlt = ist
    # Marke und Umgebung (wie anlage.piper_bereit): die Marke allein kann von einer abgebrochenen Einrichtung stammen.
    piper = (DATA / 'piper' / 'bereit.json').is_file() and (DATA / 'piper' / 'venv' / 'bin' / 'python').exists()
    google = bool(tts.get('google_konfig')) and Path(str(tts['google_konfig'])).is_file()
    wirksam = 'google' if gewaehlt == 'piper' and google and not piper else gewaehlt
    if wirksam != ist and wirksam in ('piper', 'google', 'kokoro'):
        from kienzlefon.migration import set_string
        try:
            set_string(toml, 'tts', 'engine', wirksam)
        except (OSError, ValueError):
            wirksam = ist
    if wirksam == 'piper' and not piper:
        return 'Piper ist nicht eingerichtet und kein Google-Schlüssel gespeichert (Telefon → Einstellungen); keine Ansagen erzeugt.'
    if wirksam == 'piper':
        # Letzte Sicherung: Kienzlefon ruft Piper als „<dieses Python> -m piper“ auf. Kennt dieses Python das Paket nicht, gar nicht anfangen.
        import importlib.util
        if importlib.util.find_spec('piper') is None:
            return 'Piper ist unvollständig eingerichtet (Paket fehlt). Bitte unter Telefon → Einstellungen „Piper einrichten“ erneut ausführen; keine Ansagen erzeugt.'
    return None
