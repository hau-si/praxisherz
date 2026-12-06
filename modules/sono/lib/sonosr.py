"""Messwerte aus einem DICOM-Messbericht (Structured Report) lesen.

Das Sonogerät schickt Messungen (z. B. beim Echo) als Baum aus Behältern und Zahlen. Jede Zahl wird zu einem Eintrag mit
Kennung (Schema und Code), Bezeichnung, Wert, Einheit und „Pfad“ (Überschriften darüber und nähere Angaben wie Seite oder
Herzphase). Welcher Eintrag welcher Standardwert des Befunds ist, legt das Geräteprofil in den Einstellungen fest."""
from __future__ import annotations

MAX_WERTE = 2000
MAX_TIEFE = 12


def _code(folge) -> tuple[str, str, str]:
    try:
        c = folge[0]
    except (TypeError, IndexError, KeyError):
        return '', '', ''
    return (_s(c.get('CodeValue', '') or c.get('LongCodeValue', '')), _s(c.get('CodingSchemeDesignator', '')), _s(c.get('CodeMeaning', '')))


def _s(wert, laenge: int = 120) -> str:
    return ' '.join(str(wert if wert is not None else '').split())[:laenge]


def _angaben(item) -> list[str]:
    """Nähere Angaben einer Zahl oder eines Behälters (HAS CONCEPT MOD u. Ä.), z. B. „Laterality=Right“."""
    aus = []
    for kind in item.get('ContentSequence', None) or []:
        art = _s(kind.get('ValueType', ''))
        if art not in ('CODE', 'TEXT') or _s(kind.get('RelationshipType', '')) not in ('HAS CONCEPT MOD', 'HAS PROPERTIES', 'HAS ACQ CONTEXT'):
            continue
        name = _code(kind.get('ConceptNameCodeSequence', None))[2]
        wert = _code(kind.get('ConceptCodeSequence', None))[2] if art == 'CODE' else _s(kind.get('TextValue', ''), 60)
        if name and wert:
            aus.append(f'{name}={wert}')
    return sorted(aus)


def messwerte(ds) -> list[dict]:
    """Alle Zahlenwerte des Berichts: [{'code', 'schema', 'bedeutung', 'wert', 'einheit', 'pfad'}], in der Reihenfolge des Berichts."""
    aus: list[dict] = []

    def gehen(item, pfad: list[str], tiefe: int) -> None:
        if tiefe > MAX_TIEFE or len(aus) >= MAX_WERTE:
            return
        for kind in item.get('ContentSequence', None) or []:
            art = _s(kind.get('ValueType', ''))
            code, schema, bedeutung = _code(kind.get('ConceptNameCodeSequence', None))
            if art == 'CONTAINER':
                gehen(kind, pfad + ([bedeutung] if bedeutung else []) + _angaben(kind), tiefe + 1)
            elif art == 'NUM':
                try:
                    m = kind.MeasuredValueSequence[0]
                    wert = float(m.NumericValue)
                except (AttributeError, IndexError, TypeError, ValueError):
                    continue
                if wert != wert or abs(wert) > 1e9:
                    continue
                einheit = _code(m.get('MeasurementUnitsCodeSequence', None))
                aus.append({'code': code, 'schema': schema, 'bedeutung': bedeutung, 'wert': wert, 'einheit': einheit[0] or einheit[2],
                            'pfad': ' > '.join(pfad + _angaben(kind))[:300]})
                if len(aus) >= MAX_WERTE:
                    return
    gehen(ds, [], 0)
    return aus


def ist_bericht(ds) -> bool:
    return _s(ds.get('Modality', '')) == 'SR' or ('ContentSequence' in ds and 'PixelData' not in ds)
