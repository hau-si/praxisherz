# Testdateien

`mac-generic-postscript.ps.gz`: PostScript, wie es der Treiber „Generic PostScript Printer“ von macOS aus einem
einseitigen, künstlichen Terminzettel-PDF erzeugt (Patient „Testperson Alpha“, ein Termin am 17.09.2026). Keine
Patientendaten; Benutzername und Zeitstempel in den PostScript-Kopfzeilen sind durch Platzhalter ersetzt.

Damit prüft `test_einlesen.py`, dass der Druckdienst die echte Mac-Ausgabe samt eingebetteter Schriften lesen kann.
Die Datei lässt sich auf einem Mac mit `cupsfilter` und der mitgelieferten `Generic.ppd` aus einem beliebigen
Test-PDF neu erzeugen (`-m application/postscript`).
