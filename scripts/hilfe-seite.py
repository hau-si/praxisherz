"""Hilfeseiten für die Internetseite und für KI-Agenten aus derselben Datei wie im Programm (core/hilfe/<name>.md).

Aufruf: python3 scripts/hilfe-seite.py <Zielordner> [Name …] [--bilder https://www.example.org/hilfe/bilder] [--hilfe https://www.example.org/hilfe]
Schreibt je Seite <name>.html (WordPress-Blöcke, im Editor unter „Code-Editor“ einfügen) und <name>.txt (reiner Text), dazu die Bilder nach <Zielordner>/bilder.
Gelesen wird mit Hilfe::seite() der Basis, es gibt also nur eine Auslegung der Auszeichnung. Das Skript veröffentlicht nichts.
"""
import argparse
import html
import json
import pathlib
import shutil
import subprocess

WURZEL = pathlib.Path(__file__).resolve().parent.parent
PHP = '''require $argv[1]; use Praxisherz\\Core\\Hilfe; $o = []; foreach (array_keys(Hilfe::liste()) as $n) $o[$n] = Hilfe::seite($n);
echo json_encode(['titel' => Hilfe::KASTEN_TITEL, 'seiten' => $o], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'''


def lesen():
    p = subprocess.run(['php', '-r', PHP, '--', str(WURZEL / 'core/php/bootstrap.php')], capture_output=True, text=True, check=True)
    return json.loads(p.stdout)


def kastentitel(titel):
    """Doppelpunkt nach dem Titel, nicht nach einer Frage („Klappt es nicht?“)."""
    return titel if titel.endswith('?') else titel + ':'


class Wordpress:
    """Blockbaum → HTML mit den Kommentaren des Blockeditors."""

    def __init__(self, kasten, bilder, hilfe=''):
        self.kasten, self.bilder, self.hilfe = kasten, bilder.rstrip('/'), hilfe.rstrip('/')    # hilfe: Adresse der Hilfeseiten im Internet, '' = ohne Verweise untereinander

    def inline(self, teile):
        o = ''
        for t in teile:
            h = html.escape(t[1])
            if t[0] == 'link' and t[2].startswith(('https://', '#')):
                o += f'<a href="{html.escape(t[2])}">{h}</a>'
            elif t[0] == 'link' and self.hilfe and t[2].startswith('/hilfe/') and not t[2].startswith('/hilfe/arbeitsplatz'):
                name, _, anker = t[2][7:].partition('#')
                o += f'<a href="{html.escape(self.hilfe)}/{name}/{"#" + anker if anker else ""}">{h}</a>'
            elif t[0] in ('fett', 'knopf', 'link'):    # Seiten im Programm gibt es auf der Internetseite nicht
                o += f'<strong>{h}</strong>'
            elif t[0] == 'eingabe':
                o += f'<code>{h}</code>'
            else:
                o += h
        return o

    @staticmethod
    def titel(stufe, text, kennung=''):
        i = f' id="{html.escape(kennung)}"' if kennung else ''
        return f'<!-- wp:heading {{"level":{stufe}}} -->\n<h{stufe} class="wp-block-heading"{i}>{html.escape(text)}</h{stufe}>\n<!-- /wp:heading -->\n'

    @staticmethod
    def absatz(inhalt):
        return f'<!-- wp:paragraph -->\n<p>{inhalt}</p>\n<!-- /wp:paragraph -->\n'

    def liste(self, punkte, nummern=False, vor=''):
        tag = 'ol' if nummern else 'ul'
        innen = ''.join(f'<!-- wp:list-item -->\n<li>{vor}{self.inline(p)}</li>\n<!-- /wp:list-item -->\n' for p in punkte)
        art = ' {"ordered":true}' if nummern else ''     # ohne Leerzeichen im JSON: so schreibt es WordPress beim Speichern
        return f'<!-- wp:list{art} -->\n<{tag} class="wp-block-list">{innen}</{tag}>\n<!-- /wp:list -->\n'

    def block(self, b):
        art = b['art']
        if art == 'schritt':
            return self.titel(3, f'Schritt {b["nr"]}: {b["titel"]}', b['id']) + self.bloecke(b['bloecke'])
        if art == 'weg':
            return (f'<!-- wp:details -->\n<details class="wp-block-details" id="{html.escape(b["id"])}"><summary>{html.escape(b["titel"])}</summary>'
                    + self.bloecke(b['bloecke']) + '</details>\n<!-- /wp:details -->\n')
        if art == 'ueberschrift':
            return self.titel(3, b['titel'], b['id'])
        if art in ('punkte', 'nummern', 'haken'):
            return self.liste(b['punkte'], art == 'nummern', '☐ ' if art == 'haken' else '')
        if art == 'kasten':
            return ('<!-- wp:quote -->\n<blockquote class="wp-block-quote">' + self.absatz(f'<strong>{html.escape(kastentitel(self.kasten[b["kasten"]]))}</strong> {self.inline(b["text"])}')
                    + '</blockquote>\n<!-- /wp:quote -->\n')
        if art == 'bild':
            u = f'<figcaption class="wp-element-caption">{html.escape(b["unterschrift"])}</figcaption>' if b['unterschrift'] else ''
            return f'<!-- wp:image -->\n<figure class="wp-block-image"><img src="{html.escape(self.bilder)}/{b["datei"]}" alt="{html.escape(b["alt"])}"/>{u}</figure>\n<!-- /wp:image -->\n'
        if art == 'befehl':
            return '<!-- wp:code -->\n<pre class="wp-block-code"><code>' + html.escape(''.join(t[1] for t in b['text'])) + '</code></pre>\n<!-- /wp:code -->\n'
        if art == 'tabelle':
            def zeile(r, t):
                return '<tr>' + ''.join(f'<{t}>{self.inline(f)}</{t}>' for f in r) + '</tr>'
            kopf = f'<thead>{zeile(b["kopf"], "th")}</thead>' if b['kopf'] else ''
            return f'<!-- wp:table -->\n<figure class="wp-block-table"><table>{kopf}<tbody>{"".join(zeile(r, "td") for r in b["zeilen"])}</tbody></table></figure>\n<!-- /wp:table -->\n'
        return self.absatz(self.inline(b['text']))

    def bloecke(self, liste):
        return ''.join(self.block(b) for b in liste)

    def seite(self, s):
        o = self.absatz(html.escape(s['kurz'])) if s['kurz'] else ''
        inhalt = [a for a in s['abschnitte'] if a['titel']]
        o += self.liste([[['link', a['titel'], '#' + a['id']]] for a in inhalt])
        for a in s['abschnitte']:
            o += (self.titel(2, a['titel'], a['id']) if a['titel'] else '') + self.bloecke(a['bloecke'])
        return o + (self.absatz('Stand: ' + html.escape(s['stand'])) if s['stand'] else '')


class Text:
    """Blockbaum → reiner Text, auch für KI-Agenten: jede Überschrift mit Nummer, Knöpfe in „…“, Links ausgeschrieben."""

    def __init__(self, kasten):
        self.kasten = kasten

    @staticmethod
    def inline(teile):
        o = ''
        for t in teile:
            if t[0] == 'knopf':
                o += f'„{t[1]}“'
            elif t[0] == 'link' and t[2].startswith('https://') and t[1] not in t[2]:
                o += f'{t[1]} ({t[2]})'
            elif t[0] == 'link' and t[1] in t[2] and t[2].startswith('https://'):
                o += t[2]
            else:
                o += t[1]
        return o

    def block(self, b):
        art = b['art']
        if art == 'schritt':
            return f'\nSchritt {b["nr"]}: {b["titel"]}\n' + self.bloecke(b['bloecke'])
        if art in ('weg', 'ueberschrift'):
            return f'\n### {b["titel"]}\n' + self.bloecke(b.get('bloecke', []))
        if art in ('punkte', 'haken', 'nummern'):
            return ''.join((f'{n}. ' if art == 'nummern' else '- ') + self.inline(p) + '\n' for n, p in enumerate(b['punkte'], 1))
        if art == 'kasten':
            return f'{kastentitel(self.kasten[b["kasten"]])} {self.inline(b["text"])}\n'
        if art == 'befehl':
            return '```\n' + ''.join(t[1] for t in b['text']) + '\n```\n'
        if art == 'bild':
            return f'[Bild: {b["alt"]}]\n'
        if art == 'tabelle':
            o = ''
            for r in b['zeilen']:
                felder = [(self.inline(b['kopf'][i]) if i < len(b['kopf']) else '', self.inline(f)) for i, f in enumerate(r)]
                o += '- ' + ' | '.join(f'{k}: {v}' if k else v for k, v in felder if v) + '\n'
            return o
        return self.inline(b['text']) + '\n'

    def bloecke(self, liste):
        return ''.join(self.block(b) for b in liste)

    def seite(self, s):
        o = f'# {s["titel"]}\n\n{s["kurz"]}\n' + (f'Stand: {s["stand"]}\n' if s['stand'] else '')
        for a in s['abschnitte']:
            o += (f'\n## {a["titel"]}\n' if a['titel'] else '\n') + self.bloecke(a['bloecke'])
        return o


def bilder(bloecke):
    for b in bloecke:
        if b['art'] == 'bild':
            yield b['datei']
        yield from bilder(b.get('bloecke', []))


def main():
    p = argparse.ArgumentParser(description='Hilfeseiten als WordPress-Blöcke und als Text')
    p.add_argument('ziel', type=pathlib.Path)
    p.add_argument('namen', nargs='*')
    p.add_argument('--bilder', default='bilder', help='Adresse, unter der die Bilder auf der Internetseite liegen')
    p.add_argument('--hilfe', default='', help='Adresse der Hilfeseiten auf der Internetseite, für Verweise untereinander')
    a = p.parse_args()
    daten = lesen()
    fehlt = [n for n in a.namen if n not in daten['seiten']]
    if fehlt:
        p.error('Unbekannte Hilfeseite: ' + ', '.join(fehlt))
    (a.ziel / 'bilder').mkdir(parents=True, exist_ok=True)
    for name in a.namen or daten['seiten']:
        s = daten['seiten'][name]
        (a.ziel / f'{name}.html').write_text(Wordpress(daten['titel'], a.bilder, a.hilfe).seite(s), encoding='utf-8')
        (a.ziel / f'{name}.txt').write_text(Text(daten['titel']).seite(s), encoding='utf-8')
        for datei in bilder(b for x in s['abschnitte'] for b in x['bloecke']):
            shutil.copyfile(WURZEL / 'core/public/assets/hilfe' / datei, a.ziel / 'bilder' / datei)
        print(f'{name}: {s["titel"]}')


if __name__ == '__main__':
    main()
