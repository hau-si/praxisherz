# T2med einrichten: Button „Kartenzahlung“ in der Funktionsleiste

Einmalige Einrichtung in T2med. Die Bilder sind nachgezeichnet, mit Beispieldaten und Platzhalter-Adresse.
Praxisherz ist in T2med **ein** Produkt mit einem Eintrag „Praxisherz“ und dem Schema `praxisherz://`. Welches Modul sich öffnet,
sagt der Parameter `aktion`. Alle Einstiege stehen in Praxisherz unter *Einrichtung → T2med*.

## 1. Eintrag „Praxisherz“ prüfen

1. In T2med die Suche öffnen und **„Drittanbieter-Zugriffe verwalten“** eingeben, Ergebnis anklicken.
   Fehlt die Funktion, muss ein Administrator sie für den Benutzer erst freischalten.

   ![Suche](screenshots/t2med-1-suche.png)

2. In der Liste steht der Eintrag „Praxisherz“. Den Eintrag und die zusätzlichen Einstiege (Deep Links mit `aktion`) legt T2med an.
   Der Einstieg der Kasse lautet:

   ```text
   praxisherz://?aktion=kasse&kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}
   ```

   Frühere Einträge je Modul (`praxisherz-kasse://…`) entfernen. Danach die **Aktualisieren-Pfeile** anklicken.

   ![Liste](screenshots/t2med-2-drittanbieter-liste.png)

## 2. Schaltfläche in der Funktionsleiste anlegen

3. **Funktionsleisten verwalten** öffnen, eine Konfiguration anlegen oder bearbeiten.

   ![Funktionsleisten](screenshots/t2med-4-funktionsleisten.png)

4. Name, Benutzer, Benutzergruppe und Station festlegen, dann **Aktion hinzufügen**.

   ![Konfiguration](screenshots/t2med-5-konfiguration.png)

5. Den Einstieg **„Kasse“** suchen, Farbe und Kürzel (oder Icon) wählen, bestätigen.

   ![Aktion](screenshots/t2med-6-aktion.png)

Jetzt erscheint die Schaltfläche beim Patienten. Ein Klick schickt die Patientendaten per FHIR an Praxisherz.
Der Starter-Aufruf funktioniert erst, wenn auf dem Arbeitsplatz der Praxisherz-Agent installiert ist (Praxisherz: *Einrichtung → Arbeitsplätze*). Die FHIR-Adresse, die T2med mitgibt, muss in Praxisherz unter *Einrichtung → T2med* bei „Erlaubte fhirBasisUrl aus T2med“ stehen; bei einer Fehlermeldung zeigt die Seite die tatsächlichen Werte.

## 3. Drucker „vKasse“

6. In den T2med-Einstellungen unter **Privatabrechnung → Drucker und Schacht** den Drucker **„vKasse“** eintragen
   (Papier A4). Den Drucker richtet der Praxisherz-Agent auf jedem Windows-PC selbst ein (*Einrichtung → Arbeitsplätze*);
   ohne Agent steht der Weg von Hand dort und in der Kasse unter *Einstellungen*, beim Drucker „vKasse“ („Von Hand einrichten“).

   ![Privatrechnung-Drucker](screenshots/t2med-7-privatrechnung-drucker.png)

7. In **Rechnungen verwalten** die Rechnung öffnen und oben rechts auf das **Drucker-Symbol** klicken. Die Rechnung wird nicht
   gedruckt, sondern geht an den Server und erscheint im Rechnungseingang und beim Patienten zum Kassieren.

   ![Rechnung drucken](screenshots/t2med-8-rechnung-drucken.png)
