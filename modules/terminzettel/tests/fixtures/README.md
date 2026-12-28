# Testdateien

`postscript-eingebettete-schrift.ps.gz`: ein erfundener Terminzettel (Patient „Testperson Alpha“, ein Termin am 17.09.2026) als PostScript mit
eingebetteter Teilschrift und eigenen Zeichennummern, so wie Druckertreiber es schicken. **Herkunft:** selbst erzeugt mit `postscript_schrift.py` in
diesem Ordner, auch die Schrift; kein Teil stammt aus einem Druckertreiber. Neu erzeugen: `python3 postscript_schrift.py`.

Damit prüft `test_einlesen.py`, dass der Druckdienst den Text allein aus der eingebetteten Schrift liest (die Zeichen sind nur Rechtecke, eine
Texterkennung fände nichts). Die echte Ausgabe eines Mac-Druckertreibers ist das nicht; sie muss an einem Mac geprüft werden.
