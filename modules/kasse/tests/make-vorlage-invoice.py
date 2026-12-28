#!/usr/bin/env python3
"""Erzeugt eine fiktive „Privatrechnung“ in einem anderen Format als die T2med-Liquidation (andere Beschriftungen, Name und Geburtsdatum
getrennt) auf stdout. Nur für Tests der Rechnungsvorlagen; alle Angaben erfunden. Argument: Rechnungsnummer (Standard PR-2026-0815)."""
import io, sys
from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas

nummer = sys.argv[1] if len(sys.argv) > 1 else "PR-2026-0815"
buffer = io.BytesIO()
c = canvas.Canvas(buffer, pagesize=A4)
c.setFont("Helvetica-Bold", 12)
c.drawString(60, 790, "Praxis Dr. med. Erika Beispiel")
c.drawString(330, 740, "Privatrechnung")
c.setFont("Helvetica", 11)
c.drawString(60, 772, "Musterweg 1 · 12345 Musterstadt")
c.drawString(60, 740, "Herrn Max Mustermann")
c.drawString(330, 720, "Beleg-Nr.")
c.drawString(420, 720, nummer)
c.drawString(330, 704, "vom")
c.drawString(420, 704, "29.11.2026")
c.drawString(60, 660, "Behandelte Person:")
c.drawString(180, 660, "Max Mustermann")
c.drawString(60, 644, "Geburtstag:")
c.drawString(180, 644, "01.04.1970")
c.drawString(60, 600, "28.11.   1   Beratung          10,72")
c.drawString(60, 584, "28.11.   5   Untersuchung      10,72")
c.drawString(330, 540, "Zu zahlen:")
c.drawString(420, 540, "21,44 €")
c.save()
sys.stdout.buffer.write(buffer.getvalue())
