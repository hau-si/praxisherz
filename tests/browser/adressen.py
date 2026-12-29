"""Adressen aus dem Browser ohne das, was zufällig ist: Port der Vorschau und Uhrzeit an Bildern (…?t=1798547111162). Darin kann „4711“ von selbst vorkommen."""
import re


def ohne_zufall(adresse):
    return re.sub(r'([?&]t=)\d{13}(?=&|$)', r'\1', re.sub(r'^https?://[^/]+', '', adresse))


assert ohne_zufall('http://127.0.0.1:34711/a.png?t=1798547111162') == '/a.png?t='
assert ohne_zufall('http://127.0.0.1:1/a?nr=4711&t=4711') == '/a?nr=4711&t=4711'       # echte Angaben bleiben stehen
