# Infodurchsagen (Info Announcements) für Symcon

Geplante Sprachdurchsagen – z. B. morgens, mittags, abends – zusammengestellt aus den Daten des Hauses (Wetter, Strom,
Wasser, Luftgüte, E-Auto, Termine, Geräte-Module …), optional mit Kirchenglocken, Kindergedicht und Weisheit des Tages,
ausgegeben auf Sonos, Echo, Fully-Kiosk-Tablets oder LG-Fernsehern. English: [README.md](README.md)

## Inhalt

1. [Überblick und Aufbau](#1-überblick-und-aufbau)
2. [Voraussetzungen und Installation](#2-voraussetzungen-und-installation)
3. [Schnellstart in 5 Schritten](#3-schnellstart-in-5-schritten)
4. [Zentrale – alle Einstellungen](#4-zentrale--alle-einstellungen)
5. [Durchsage – alle Einstellungen](#5-durchsage--alle-einstellungen)
6. [Reihenfolge des gesprochenen Textes](#6-reihenfolge-des-gesprochenen-textes)
7. [Stufen: Info, Hinweis, auffällig](#7-stufen-info-hinweis-auffällig)
8. [Platzhalter](#8-platzhalter)
9. [Datumsregeln](#9-datumsregeln)
10. [Skript-Bausteine](#10-skript-bausteine)
11. [Durchsage-Schnittstelle für Modulentwickler](#11-durchsage-schnittstelle-für-modulentwickler)
12. [Zusammenarbeit mit der Meldungszentrale und den anderen Modulen](#12-zusammenarbeit-mit-der-meldungszentrale-und-den-anderen-modulen)
13. [Variablen](#13-variablen)
14. [PHP-Befehle](#14-php-befehle)
15. [Fehlersuche](#15-fehlersuche)

---

## 1. Überblick und Aufbau

| Instanz | Anzahl | Inhalt |
| --- | --- | --- |
| **Info Announcements Gateway** („Zentrale“) | einmal | Lautsprecher, Sprachausgabe, Kirchenglocken-Datei, Bedingungen für den Ton, Meldungen |
| **Info Announcement** („Durchsage“) | je Durchsage eine (z. B. „Morgen“, „Mittag“, „Abend“) | Zeitplan, Inhalt, Kalender, besondere Tage |

Beim Anlegen der ersten Durchsage wird die Zentrale automatisch mit angelegt und verbunden. Jede Durchsage hat eigene
Variablen (Ein/Aus, „Jetzt ansagen“, letzter Text, nächster Termin) – ideal für die Kachel-Visualisierung.

**Ablauf einer Durchsage:** Zur eingestellten Zeit stellt die Durchsage den Text zusammen und schickt ihn an die
Zentrale. Die Zentrale schreibt die Meldungen (immer) und prüft die Bedingungen für den Ton. Sind sie erfüllt, erzeugt
sie die Sprache (MP3), schaltet bei Bedarf Steckdosen ein und spielt nacheinander **Kirchenglocken → Sprache → Musik**.

### Unterstützte Module aus dem Module Store

| Bereich | Store-Modul (Bundle) | Wofür |
| --- | --- | --- |
| Ausgabe | **Sonos** (`de.kugelberg.sonos`) | Durchsage mit Glocken und Musik, mehrere Räume gleichzeitig |
| Ausgabe | **Echo Remote 2** (`fonzo.ipsymconechoremote`) | Sprachausgabe oder Ankündigung mit Gong auf Echo-Geräten |
| Ausgabe | **Fully Kiosk Browser** (`schnittcher.info.ips.fullykioskbrowser`) | MP3 oder Sprachausgabe auf Android-Tablets |
| Ausgabe | *LG webOS* (Modul `SymconWebOS`, nicht im Store) | Text-Einblendung am Fernseher |
| Sprache | **Text to Speech (AWS Polly)** (`de.symcon.ttsawspolly`) | Sprachsynthese (alternativ Google direkt oder eigenes Skript) |
| Meldungen | **Meldungszentrale Visu** (`at.castillobeham.meldungszentrale`) | Meldungseintrag mit Kategorie und Anzeigedauer |
| Kalender | **iCal-Calendar** (`de.bumaas.ical`) | Ferien, Termine `{events}`, Feiertagskalender, Geburtstage |
| Durchsage-Schnittstelle | **Pollenflug CH/DE/AT/FR/ES/…** (`at.castillobeham.pollen`) | eigene Allergene heute/morgen |
| Durchsage-Schnittstelle | **Venta Lokal** (`at.castillobeham.venta`) | Wasser nachfüllen, Tank voll, Wartung fällig |
| Durchsage-Schnittstelle | **Xplora** (`at.castillobeham.xplora`) | Aufenthaltsort der Kinderuhr, Akku leer |
| Durchsage-Schnittstelle | **Withings Scale** (`at.castillobeham.withings`) | letzte Messung mit Änderung |
| Durchsage-Schnittstelle | **Roborock Cloud** (`at.castillobeham.roborock`) | Fehler, Verschleißteile, heutige Reinigung |
| Durchsage-Schnittstelle | **SureFlap Connect** (`at.castillobeham.sureflap`) | Katze drinnen/draußen, Batterie, fremde Tiere |
| Katalog / Grundbausteine | **OpenWeatherMap** (`demel42.openweathermap`) | Temperatur, Wetterlage, Tiefst-/Höchstwert, Glätte |
| Katalog / Grundbausteine | **NetatmoWeather** (`demel42.netatmo.weather`) | Außentemperatur |
| Katalog | **WarnHub** (`eu.dg.warnhub`) | amtliche Warnungen, Glätte |
| Katalog / Grundbausteine | **Smartcar** (`smartcar.symcon`) | E-Auto: Akku, Reichweite, lädt |
| Katalog | **Strompreis (Vorhersage)** (`de.paresy.electricityprice`) | aktueller Strompreis |
| Katalog | **NRG-Stack Prognose** (`eu.dg.prognose`) | PV-Prognose heute/morgen |
| Katalog | **KEBA KeConnect P30** (`demel42.keba.keconnect`) | Wallbox-Fehler |
| Katalog | **Astronomie** (`fonzo.ipsymconastronomy`) | Sonnenauf-/-untergang |

Alles andere (Energie- und Wasserzähler, KNX-Sensoren, Luftgüte …) wird über Grundbausteine oder Variablen-Bausteine
eingebunden – dafür ist kein bestimmtes Modul nötig.

---

## 2. Voraussetzungen und Installation

- Symcon 7.0 oder neuer.
- Für Sonos und Fully: eine Sprachsynthese (Google Cloud Text-to-Speech mit eigenem API-Key, AWS Polly oder eigenes Skript).
- Die Lautsprecher müssen Symcon über das Netz erreichen (Standard: `http://<IP>:3777`).
- Optional: Module für die Geräte (Sonos, Echo Remote, Fully Kiosk Browser, WebOS), die Meldungszentrale, OpenWeatherMap, Smartcar …

**Installation:** Module Store → „Infodurchsagen“ suchen → installieren → Objektbaum → Instanz hinzufügen → „Info Announcement“.

---

## 3. Schnellstart in 5 Schritten

1. **Durchsage anlegen** (z. B. „Morgen“). Die Zentrale entsteht automatisch.
2. **Zentrale öffnen → „Geräte suchen“** → gewünschte Lautsprecher anhaken, Lautstärke einstellen → Übernehmen.
3. **Zentrale → Sprache:** Google-API-Key eintragen (oder Polly / eigenes Skript wählen).
4. **Durchsage → Grundbausteine:** „Aus bekannten Modulen vorbelegen“ drücken, fehlende Variablen auswählen.
5. **Durchsage → „Text anzeigen“** prüfen → **„Jetzt ansagen“** testen → Uhrzeit/Tage einstellen.

---

## 4. Zentrale – alle Einstellungen

### 4.1 Ausgabegeräte

| Einstellung | Bedeutung | Werte / Standard | Hinweis |
| --- | --- | --- | --- |
| **Geräte suchen** (Knopf) | Durchsucht das System nach unterstützten Lautsprechern und trägt neue (inaktiv) in die Liste ein | – | Bestehende Zeilen bleiben unverändert; gelöschte Instanzen verschwinden automatisch |
| Liste **Geräte** → **Aktiv** | Gerät wird für Durchsagen verwendet | an/aus, neu: aus | |
| → **Gerät** | Ort und Name der Instanz (nur Anzeige) | – | |
| → **Typ** | Sonos, Echo, Fully Kiosk, LG webOS (nur Anzeige) | – | |
| → **Instanz** | Instanz-ID (nur Anzeige) | – | |
| → **Lautstärke** | Lautstärke der Durchsage | 0–100, Standard 20 | Gilt nur, wenn keine Lautstärke-Variable gewählt ist |
| → **oder Lautstärke aus Variable** | Lautstärke wird bei jeder Durchsage aus dieser Variable gelesen | Variable (0–100) | Praktisch für einen Lautstärkeregler in der Visualisierung |
| → **Gruppe 1 / 2 / 3** | Ordnet das Gerät Gruppen zu | an/aus | In der Durchsage wählt man „Alle aktiven“ oder eine Gruppe, z. B. Gruppe 1 = Erdgeschoss |
| → **Stromversorgung** | Schaltbare Variable (z. B. Steckdose), die **vor** der Durchsage eingeschaltet wird, falls sie aus ist | Variable mit Aktion | Wird nicht wieder ausgeschaltet |
| → **Wartezeit (s)** | Wartezeit nach dem Einschalten der Stromversorgung, bis der Lautsprecher bereit ist | 0–90 s | Bei mehreren Geräten gilt die längste Wartezeit |
| → **Nur wenn ein** | Gerät spielt nur, wenn diese Variable wahr ist | Variable (Boolean) | Z. B. Steckdose eines Lautsprechers: ist sie aus, wird das Gerät übersprungen statt einen Fehler zu erzeugen |
| **Echo** | Art der Ausgabe auf Echo-Geräten | „Sprachausgabe (mit Lautstärke)“ (Standard) oder „Ankündigung mit Gong“ | Echo spricht mit der Alexa-Stimme, Kirchenglocken und Musik sind dort nicht möglich |
| **Eigenes Ausgabeskript** | Wird bei jeder Durchsage zusätzlich aufgerufen | Skript | Bekommt `$_IPS['TEXT']`, `['MP3']` (URL der Sprache), `['BELL']` (URL der Glocken), `['SOUNDS']` (Musik, kommagetrennt), `['TITLE']` – für andere Player |
| **Gemeinsame Warteschlange (Sperrname)** | Mit eigenen Skripten, die denselben Sperrnamen nutzen, in einer Reihe warten (wer zuerst kommt, spricht zuerst), statt gleichzeitig zu sprechen; leer = aus | Text | Semaphore dieses Namens + Ticketdatei `announce_queue_<Name>.json` im Symcon-Verzeichnis. Wartende melden sich alle 0,3 s, ohne Lebenszeichen nach 15 s entfernt; der Sprecher hält seinen Platz höchstens 300 s |
| **Max. Wartezeit in der Warteschlange** | So lange wartet eine Durchsage auf ihren Platz, danach wird sie übersprungen | s | Standard 300 |

**Sonos:** Alle aktiven Sonos-Geräte spielen gemeinsam (das erste in der Liste ist der Koordinator, die anderen werden
dazugruppiert), die vorherige Wiedergabe wird danach wiederhergestellt. **Fully:** spielt die MP3 (bzw. ohne MP3 die
Sprachausgabe des Tablets). **LG webOS:** zeigt den Text als Einblendung (nur wenn der Fernseher an ist).

### 4.2 Sprache

| Einstellung | Bedeutung | Werte / Standard | Hinweis |
| --- | --- | --- | --- |
| **Sprachsynthese** | Woher die MP3 für Sonos und Fully kommt | Google Cloud Text-to-Speech (Standard), AWS-Polly-Instanz, Eigenes Skript | Echo und webOS brauchen keine Sprachsynthese |
| **Google-API-Key** | Schlüssel aus der Google Cloud Console (Text-to-Speech API aktiviert) | Text | Wird als Passwortfeld gespeichert |
| **Google-Stimme** | Name der Stimme | Standard `de-DE-Wavenet-F`; z. B. `de-AT-Wavenet-A`, `de-DE-Neural2-B` | Die Sprache wird aus dem Namen abgeleitet |
| **Google-Limit pro Monat** | Maximale Zeichen pro Monat, danach keine Sprachsynthese mehr | Standard 1.000.000, 0 = kein Limit | Schutz vor Kosten; darunter steht der Zähler des laufenden Monats |
| **Polly-Instanz** | Instanz des Moduls „Text to Speech (AWS Polly)“ bzw. Polly | Instanz | Verwendet `TTSAWSPOLLY_GenerateData` oder `POLLY_getMP3` |
| **TTS-Skript** | Eigenes Skript für die Sprachsynthese | Skript | Bekommt `$_IPS['TEXT']`, gibt MP3-Daten (roh oder base64) **oder** die Adresse einer MP3 zurück (`http://…` oder Samba `//server/freigabe/datei.mp3`) |

Die erzeugte MP3 wird im Medienobjekt „Letzte Durchsage (MP3)“ der Zentrale gespeichert und über den WebHook
`/hook/InfoAnnouncements<ID>/speech-<Token>.mp3` an die Lautsprecher ausgeliefert. Es werden keine Dateien außerhalb
von Symcon angelegt.

### 4.3 Glocken

| Einstellung | Bedeutung | Werte | Hinweis |
| --- | --- | --- | --- |
| **Glocken (Medienobjekt, MP3)** | Medienobjekt mit der Aufnahme (z. B. Mittagsläuten) | Medienobjekt | Wird über den WebHook ausgeliefert, funktioniert also auch für Fully |
| **oder URL der Glocken** | Adresse der Aufnahme | `//server/freigabe/glocken.mp3` (Samba, nur Sonos) oder `http://…` | Hat Vorrang vor dem Medienobjekt |

Die Glocken spielen nur bei Durchsagen mit „Kirchenglocken für Mittagsläuten einbinden“ und nur auf Geräten, die MP3
abspielen (Sonos; Fully nur ohne Sprache). Bitte nur Aufnahmen verwenden, die man verwenden darf.

### 4.4 Bedingungen

| Einstellung | Bedeutung | Werte | Hinweis |
| --- | --- | --- | --- |
| Liste **Bedingungen** → **Variable** | Ton nur, wenn **alle** diese Variablen wahr sind | Variablen (Boolean) | Z. B. „Personen im Haus“, „Durchsagen erlaubt“. Die Meldung wird trotzdem geschrieben |
| **Ruhezeit von / bis** | In diesem Zeitraum kein Ton | HH:MM, z. B. 22:00 bis 06:30 | Über Mitternacht möglich; leer = keine Ruhezeit |

Die Zentrale hat außerdem die Variable **„Ton ein (alle Durchsagen)“** – der Hauptschalter für den Ton.

### 4.5 Meldungen

| Einstellung | Bedeutung | Werte / Standard | Hinweis |
| --- | --- | --- | --- |
| **Meldungseintrag schreiben** | Schaltet den Eintrag in eine Meldungsliste ein | an/aus, Standard aus | Die folgenden Felder erscheinen erst, wenn eingeschaltet |
| **Meldungseintrag in Meldungsliste** | Instanz „Message List“ des Moduls Meldungszentrale | Instanz | Je Durchsage kann eine eigene Liste gewählt werden (siehe 5.10) |
| **Kategorie Info / Hinweis / auffällig** | Kategorie-Nummer je Stufe der Durchsage | Standard −1 (Info, grau) / 2 (Warnung, gelb) / 1 (Fehler, rot) | Die Nummern entsprechen den Kategorien der Meldungsliste |
| **Anzeigedauer (Stunden)** | Wie lange der Eintrag sichtbar bleibt | Standard 24, 0 = bis zur Bestätigung | |
| **Push an Kachel-Visualisierung** | Zusätzlich eine Push-Mitteilung | Kachel-Visualisierung | |
| **Push nur bei Auffälligem** | Push nur bei Stufe „auffällig“ | an/aus | |
| **Meldungsskript** | Eigenes Skript für Meldungen | Skript | Bekommt `$_IPS['TITLE']`, `['TEXT']` (mit Zeile „Auffällig“), `['SPOKEN']` (gesprochener Text), `['SEVERITY']` (0/1/2), `['REASONS']` |
| **Adresse von Symcon für die Wiedergabegeräte** | Basisadresse, unter der die Lautsprecher die MP3 abholen | leer = automatisch `http://<erste IP>:3777` | Nur ändern, wenn Symcon mehrere Netzwerkkarten hat oder hinter einem anderen Port erreichbar ist |

**Aktion „Auf allen aktiven Geräten ansagen“:** spricht den Testtext sofort (für einen Lautsprechertest).

---

## 5. Durchsage – alle Einstellungen

### 5.1 Zeitplan und Ausgabe

| Einstellung | Bedeutung | Werte / Standard | Hinweis |
| --- | --- | --- | --- |
| **Uhrzeit** | Zeitpunkt der Durchsage | HH:MM, Standard 07:00 | |
| **oder Uhrzeit aus Variable** | Uhrzeit aus einer eigenen Variable, z. B. in der Visualisierung einstellbar | Sekunden seit Mitternacht, Zeitstempel oder Text „HH:MM“ | Hat Vorrang vor „Uhrzeit“; eine Änderung der Variable plant die Durchsage sofort neu |
| **Tage** | An welchen Tagen | Täglich, Montag bis Freitag, Samstag und Sonntag, **Arbeitstage**, **Freie Tage**, einzelne Wochentage | „Arbeitstage“: Mo–Fr ohne Feiertage (oder Arbeitstag-Variable, siehe 5.8) |
| **Geräte** | Welche Lautsprecher der Zentrale | Alle aktiven, Gruppe 1, Gruppe 2, Gruppe 3 | |
| **Kirchenglocken für Mittagsläuten einbinden** | Spielt vor der Sprache die Glocken der Zentrale | an/aus | |
| **Einleitung** | Erster Satz | Text mit Platzhaltern, Standard „Guten Morgen. Heute ist {weekday}, der {date}. {daytype}.“ | |
| **Abschluss** | Letzter Satz | Text mit Platzhaltern | Z. B. „Ich wünsche euch einen schönen Tag.“ |
| **Automatische Quellen** | Bei jeder Durchsage zusätzlich alle gefundenen Quellen abfragen (Module mit Durchsage-Schnittstelle und Katalog, siehe 5.6) | aus, **nur Hinweise und Auffälliges** (Standard), alles | „nur Hinweise …“ = man hört z. B. nur „Wasser nachfüllen“, „Akku der Uhr leer“; „alles“ = auch Infos wie Aufenthaltsorte |

### 5.2 Grundbausteine – Wetter und Glätte

| Einstellung | Bedeutung | Beispielsatz / Hinweis |
| --- | --- | --- |
| **Aus bekannten Modulen vorbelegen** (Knopf) | Füllt leere Felder aus OpenWeatherMap (OneCall), Netatmo-Außenmodul und Smartcar | Danach „Übernehmen“ |
| **Außentemperatur** | Temperatur-Variable | „Außentemperatur 4 °C …“ |
| **Wetterlage (Text)** | Text-Variable, z. B. OWM „Wetterbedingungen“ | „…, leichter Regen.“ |
| **Tiefstwert heute / Höchstwert heute** | Vorhersage-Variablen | „Heute zwischen 1,0 °C und 6,4 °C.“ (nur wenn beide gewählt) |
| **Auffällig unter / über (°C)** | Grenzen für Kälte/Hitze | Standard −10 / 35 °C → Zeile „Auffällig: Temperatur …“ |
| **Glätte bewerten** | Schaltet die Glätte-Bewertung ein (nutzt Außentemperatur, Tiefstwert heute und Wetterlage von oben) | Amtliche Warnungen kommen automatisch aus dem Modul „Warn- und Alarmmeldungen“ |
| **Luftfeuchte außen (%)** | Für die Reif-Erkennung (Taupunkt) | |
| **Regen jetzt** | Schalter oder Menge | Archiviert: erkennt auch Regen der letzten 6 h (überfrierende Nässe) |
| **Schnee jetzt / letzte Stunde** | Schneemenge | |
| **Regen heute / Schnee heute** | Vorhersage | Für „Heute kann es stellenweise glatt werden“ |
| **Tiefstwert morgen / Niederschlagswahrscheinlichkeit morgen** | Für die Nachtwarnung in Abenddurchsagen (ab 15 Uhr) | Wahrscheinlichkeit 0–1 oder 0–100 |

**Wetter morgen** (z. B. für eine Abenddurchsage, „Aus bekannten Modulen vorbelegen“ füllt die Felder aus OpenWeatherMap):

| Einstellung | Bedeutung | Beispielsatz / Hinweis |
| --- | --- | --- |
| **Tiefstwert morgen / Höchstwert morgen** | Vorhersage-Variablen | „Die Wettervorhersage für morgen: schnee, zwischen 0,3 °C und 3,6 °C …“ (nur wenn beide gewählt) |
| **Wetterlage morgen (Text)** | Text-Variable, z. B. OWM „DailyForecastConditions_01“ | wird vor die Temperaturen gesetzt |
| **Regenwahrscheinlichkeit morgen** | 0–1 oder 0–100 | wird erst ab 40 % angesagt |
| **PV-Prognose morgen** | kWh-Variable, z. B. aus „PV-Prognose“/Solcast | „Der erwartete PV-Ertrag für morgen liegt bei etwa 7 kWh.“ |

**Glätte-Stufen:** 3 = Glatteis (gefrierender Regen, Niederschlag auf gefrorenen Boden oder bei Frost, amtliche Warnung
„schwer“) · 2 = Glättegefahr (amtliche Glatteis-/Schneewarnung, überfrierende Nässe ≤ 0,5 °C, Reif ≤ 0 °C) · 1 = möglich
(heute oder in der Nacht). Ab Stufe 2 ist die Durchsage „auffällig“. Sensorwerte, die älter als 1 Stunde sind
(Vorhersagen 6 Stunden), werden ignoriert. Der Bodenfrost wird aus dem Tiefstwert der letzten 12 Stunden abgeleitet
(Außentemperatur muss dafür archiviert sein).

### 5.3 Grundbausteine – Strom, PV, Wasser

| Einstellung | Bedeutung | Beispielsatz / Hinweis |
| --- | --- | --- |
| **Netzbezug** | Zähler- oder „gestern“-Variable (kWh) | „Strom Netzbezug gestern 37 Kilowattstunden.“ bzw. „Kein Netzbezug gestern.“ |
| **Auffällig über (kWh)** | Grenze für den Netzbezug | 0 = keine Grenze |
| **Zusatz zum Grund** | Text-Variable, die bei hohem Netzbezug an den Grund angehängt wird (nur wenn heute aktualisiert) | Z. B. Hauptverbraucher aus einer Stromanalyse: „Auffällig: Netzbezug 62 kWh (Wärmepumpe 30 kWh)“ |
| **Einspeisung** | Zähler- oder „gestern“-Variable (kWh) | „Netzeinspeisung gestern 12 Kilowattstunden.“ |
| **PV-Ertrag** | Zähler- oder „gestern“-Variable (kWh) | „Die PV-Anlage hat gestern 8 Kilowattstunden erzeugt.“ |
| **Wasserverbrauch** | Zähler- oder „gestern“-Variable | „Wasserverbrauch gestern 240 Liter.“ |
| **Einheit der Variable** | Liter oder m³ | m³ wird in Liter umgerechnet |
| **Auffällig über (Liter)** | Grenze für den Wasserverbrauch | 0 = keine Grenze |
| **Anwesenheit (Schalter, geloggt)** | Variable „jemand zu Hause“ | Muss archiviert sein |
| **Auffällig über, wenn niemand zu Hause war** | Niedrigere Grenze, wenn gestern weniger als 4 Stunden jemand zu Hause war | Leckverdacht, z. B. 50 l → „Auffällig: Wasser 80 l trotz Abwesenheit“ |

**„Gestern“:** Ist die Variable im Archiv als **Zähler** geloggt, berechnet das Modul den Verbrauch von gestern selbst.
Sonst wird der aktuelle Wert verwendet (z. B. die Variable „gestern“ eines Energierechners). Werte, die auf 0 gerundet
werden, werden als „kein …“ angesagt.

### 5.4 Grundbausteine – Luftgüte und Feinstaub

| Einstellung | Bedeutung | Hinweis |
| --- | --- | --- |
| Liste **Räume** → **Aktiv, Raum** | Raum und Name in der Ansage | |
| → **CO2 (ppm), VOC** | Messwert-Variablen des Raums | Werte älter als 3 Stunden werden ignoriert |
| → **CO2/VOC Hinweis ab, auffällig ab** | Eigene Grenzen für diesen Raum | 0 = allgemeine Grenze (unten); sinnvoll, wenn Sensoren verschiedene Skalen haben |
| **CO2 Hinweis ab / auffällig ab (ppm)** | Allgemeine Grenzen | Standard 1000 / 1400 |
| **VOC Hinweis ab / auffällig ab** | Allgemeine Grenzen | Standard 400 / 600 – an den Sensor anpassen |
| **Ansagen, wenn alles gut ist** | „Die Luftqualität im Haus ist gut.“ | Sonst wird nur bei Überschreitung etwas gesagt |
| **Feinstaub außen (Wert oder Text)** | Zahl (µg/m³) oder fertiger Text | Text wird vorgelesen und gilt als auffällig bei „bedenklich/hoch/extrem/schlecht“ |
| **Auffällig über (µg/m³)** | Grenze für den Zahlenwert | Standard 25 |

Beispiel: „Bitte lüften: Wohnzimmer (VOC 408), Kinderzimmer (CO2 1450 ppm).“

### 5.5 Grundbausteine – E-Autos

| Spalte | Bedeutung |
| --- | --- |
| **Aktiv, Name** | Name in der Ansage (leer = Name der Instanz) |
| **Akku (%)** | Ladestand-Variable |
| **Reichweite** | Reichweite-Variable (formatiert, z. B. „472 km“) |
| **Lädt** | Boolean – ergänzt „lädt gerade“ |
| **Auffällig unter (%)** | Grenze für den Akku, 0 = keine |

Beispiel: „Seal U: Akku 64 Prozent, Reichweite 310 km, lädt gerade.“

### 5.6 Kindergedicht und Weisheit des Tages

| Einstellung | Bedeutung | Standard |
| --- | --- | --- |
| **Tägliches Kindergedicht einbeziehen** | Am Schluss (vor dem Abschluss) ein Kindergedicht | an |
| **Mitgelieferte Kindergedichte zusätzlich verwenden** | 20 Kindergedichte des Moduls zur eigenen Liste dazunehmen (Deutsch, Englisch je nach Systemsprache) | aus |
| **Den ganzen Tag derselbe Text** | Pro Tag ein Gedicht/Spruch (auch bei mehreren Durchsagen); aus = bei jeder Durchsage neu | an |
| **Vor dem Gedicht** | Einleitung, z. B. „Das Gedicht für heute:“ | leer |
| **Eigene Kindergedichte** | Liste eigener Gedichte (Aktiv, Text) | leer |
| **Tägliche Weisheit einbeziehen** | Kurzer Motivationsspruch vor dem Gedicht | aus |
| **Mitgelieferte Sprüche verwenden** | 60 deutsche bzw. 30 englische Sprüche (Sprichwörter und gemeinfreie Zitate) | an |
| **Vor dem Spruch** | Einleitung | „Die Weisheit des Tages:“ |
| **Eigene Sprüche** | Eigene Liste (leer = nur die mitgelieferten) | leer |

Auswahl: zufällig, ohne Wiederholung, bis alle einmal dran waren. Ein Sondertag mit „statt Zufallstext“ ersetzt das Gedicht.

### 5.7 Inhalt (Bausteine und Quellen)

| Einstellung | Bedeutung | Hinweis |
| --- | --- | --- |
| **Quellen suchen** (Knopf) | Trägt alle gefundenen Quellen **inaktiv** in die Liste ein: Module mit Durchsage-Schnittstelle, amtliche Warnungen, bekannte Module (Katalog) und bis zu drei am Namen erkannte Außentemperaturen | Danach anhaken und übernehmen |
| Liste **Bausteine** → **Aktiv** | Baustein wird verwendet | |
| → **Position** | Reihenfolge der Bausteine untereinander | Kleinere Zahl = früher |
| → **Objekt** | Quelle des Bausteins | keines = nur der Text · Variable · Skript · Instanz (Modul mit Schnittstelle bzw. Warn- und Alarmmeldungen) |
| → **Text** | Bei Variable: Satz mit `{value}` (formatiert) oder `{raw}`, leer = „Name: Wert“; bei Instanz: wird vorangestellt; bei keinem Objekt: der Satz selbst | Zusätzlich `{name}`, `{ident:X}`, `{clock:X}` |
| → **Auffällig wenn / Wert** | Bedingung für eine Variable: nie, größer als, kleiner als, gleich, ungleich, wahr/ein | Erfüllt → Stufe „auffällig“ |
| → **Grund** | Text für die Zeile „Auffällig: …“ | Leer = Anfang des Satzes |
| → **Mindeststufe** | 0 immer, 1 nur Hinweise und Auffälliges, 2 nur Auffälliges | Z. B. eine Variable, die nur angesagt werden soll, wenn ihre Bedingung erfüllt ist |

**Katalog bekannter Module** (für „Quellen suchen“ und automatische Quellen): Smartcar (Akku, Reichweite), OpenWeatherMap
OneCall (Tiefst-/Höchstwert), OpenWeatherMap Datenabruf (aktuell), Netatmo-Außenmodul, aWATTar-Strompreis, PV-Prognose,
Astronomie (Sonnenauf-/-untergang), KEBA-Wallbox (nur bei Fehler), Warn- und Alarmmeldungen
(„Amtliche Warnung: Starkes Gewitter, bis heute 07:00.“).

### 5.8 Kalender

| Einstellung | Bedeutung | Werte / Hinweis |
| --- | --- | --- |
| **Feiertage** | Gesetzliche Feiertage für `{daytype}` und „Arbeitstage“ | keine, Österreich (Standard), Deutschland, Schweiz, Italien, Frankreich (landesweit; Ostern wird berechnet) |
| **Zusätzliche Feiertage** | Eigene oder regionale Feiertage | „TT.MM Name; TT.MM Name“, z. B. `04.05 Hl. Florian; 15.11 Hl. Leopold` |
| **Kalender (iCal Calendar Reader)** | Kalender für Ferien, `{events}`, Feiertage und Geburtstage | Instanz des Moduls „iCal Calendar Reader“ |
| **Ganztägige Termine dieses Kalenders sind Feiertage** | Für einen eigenen Feiertagskalender | Der Terminname wird angesagt: „Feiertag, Landesfeiertag“ |
| Liste **Ferien** → **Variable, Name** | Woran Ferien erkannt werden | Schaltvariable ein = Ferien · Textvariable, die den Namen enthält · Variable leer = Name wird in den heutigen Kalenderterminen gesucht |
| **Arbeitstag-Variable** | Eigene Variable „heute ist Arbeitstag“ (wahr) | Ersetzt die Berechnung für heute; leer = Mo–Fr ohne Feiertage |
| **Verzögerung (Minuten)** | An Wochenenden und Feiertagen kommt die Durchsage so viel später | 0 = keine |
| **oder Minuten aus Variable** | Verzögerung aus einer Variable (z. B. in der Visu einstellbar) | Hat Vorrang vor dem festen Wert |
| **Nur wenn dieser Schalter ein ist** | Verzögerung nur, wenn diese Variable wahr ist | leer = immer |
| **Auch in den Ferien** | Verzögerung auch an Ferientagen | an/aus |

### 5.9 Besondere Tage

| Einstellung | Bedeutung | Hinweis |
| --- | --- | --- |
| Liste **Sondertage** → **Datum / Regel** | Tag (siehe [Datumsregeln](#9-datumsregeln)) | |
| → **Text** | Satz an diesem Tag (nach der Einleitung) | Leer möglich, z. B. nur Musik |
| → **Statt Zufallstext** | Der Text ersetzt an diesem Tag das Kindergedicht (am Schluss) | Z. B. Nikolausgedicht am 06.12 |
| → **Musik** | Wird nach der Sprache gespielt | Samba-Pfad oder http, z. B. Bundeshymne am 26.10 |
| Liste **Geburtstage und Jahrestage** → **Name** | Wer | Z. B. „Emil“ |
| → **Datum** | TT.MM oder TT.MM.JJJJ | Mit Jahrgang wird das Alter genannt |
| → **Typ** | Geburtstag, Hochzeitstag, anderer Jahrestag | |
| → **Countdown (Tage)** | So viele Tage vorher täglich ansagen | „Noch 3 Tage bis zum Geburtstag von Emil.“ / „Morgen hat Emil Geburtstag.“ |
| → **Eigener Text am Tag** | Statt des Standardtexts, mit `{name}`, `{age}` | Standard: „Alles Gute zum Geburtstag, Emil! Heute wirst du 9.“ |
| → **Musik** | Lied am Tag | |
| **Stichwort** | Geburtstage aus dem Kalender erkennen, z. B. „Geburtstag“ | leer = aus. „Geburtstag Emil“ → Glückwunsch an Emil |
| **Zusätzliche Textvariable** | Weitere Quelle für das Stichwort (z. B. Variable „Termine heute“, HTML wird entfernt) | |
| **Lied** | Wird bei einem Kalender-Geburtstag gespielt | Ein Glückwunsch aus der Liste wird dabei nicht doppelt gesprochen |
| Liste **Countdowns** → **Name, Datum / Regel** | Ziel, z. B. „Christkind“, 24.12 | |
| → **Ab (Tage vorher)** | Ab wann täglich angesagt wird | Standard 24 |
| → **Text** | Mit `{name}`, `{days}` | „Kinder, noch {days} Tage bis zum Christkind.“ |
| → **Text am Vortag / am Tag** | Eigene Sätze für den Vortag und den Tag selbst | |
| → **Musik am Tag** | Z. B. Jingle Bells am 24.12 | |

### 5.10 Meldung

| Einstellung | Bedeutung | Werte |
| --- | --- | --- |
| **Meldungseintrag** | Wann diese Durchsage einen Eintrag schreibt (nur wenn in der Zentrale eingeschaltet) | immer, nur Hinweise und Auffälliges, nie |
| **Eigene Meldungsliste** | Andere Liste als die der Zentrale | leer = Liste der Zentrale |
| **Zeile „Auffällig: …“ in der Meldung** | Zusammenfassung der Gründe am Ende der Meldung (wird nie gesprochen) | immer, nur bei mehreren Auffälligkeiten (Standard), nie |

### 5.11 Aktionen

- **Text anzeigen:** zeigt getrennt, was **gesprochen** wird, was **danach gespielt** wird (Musik) und was **nur in der Meldung** steht.
- **Jetzt ansagen:** spielt die Durchsage sofort (auch wenn sie ausgeschaltet ist; die Bedingungen der Zentrale gelten).

---

## 6. Reihenfolge des gesprochenen Textes

1. Kirchenglocken (falls eingeschaltet)
2. Einleitung
3. Sondertage, Geburtstage, Countdowns
4. Grundbausteine: Wetter → Glätte → Strom → PV → Wasser → Luftgüte → Feinstaub → E-Autos
5. Bausteine der Liste (nach Position)
6. Automatische Quellen
7. Weisheit des Tages
8. Kindergedicht (bzw. Sondertag „statt Zufallstext“)
9. Abschluss
10. Musik (Sondertag, Geburtstag, Countdown)

---

## 7. Stufen: Info, Hinweis, auffällig

| Stufe | Bedeutung | Wirkung |
| --- | --- | --- |
| 0 Info | normale Information | wird gesprochen |
| 1 Hinweis | etwas zu tun, z. B. „Gerät reinigen“ | wird gesprochen; erscheint bei Mindeststufe 1 und automatischen Quellen „nur Hinweise …“ |
| 2 auffällig | Warnung, Grenzwert überschritten | Meldung in der Kategorie „auffällig“, Grund in der Zeile „Auffällig: …“, Push bei „nur Auffälliges“ |

Die höchste Stufe aller Teile bestimmt die Stufe der Durchsage (Variable „Letzte Stufe“).

---

## 8. Platzhalter

| Platzhalter | Ergebnis |
| --- | --- |
| `{weekday}` | Freitag |
| `{date}` | 11. Dezember |
| `{time}` | 12:00 |
| `{daytype}` | Arbeitstag · Wochenende · Feiertag, Mariä Empfängnis – jeweils mit „, Weihnachtsferien“ |
| `{events}` | heutige Termine des Kalenders, z. B. „Zahnarzt um 10:00, Altpapier“ |
| `{var:12345}` | formatierter Wert der Variable 12345 |
| `{value}` / `{raw}` | (Variablen-Baustein) formatierter / roher Wert |
| `{name}` | (Variablen-Baustein) Name der übergeordneten Instanz |
| `{ident:X}` / `{clock:X}` | (Variablen-Baustein) Variable mit Ident X derselben Instanz, formatiert / als Uhrzeit |
| `{name}`, `{age}`, `{days}` | (Geburtstage, Countdowns) Name, Alter, Tage bis zum Datum |

---

## 9. Datumsregeln

| Regel | Bedeutung |
| --- | --- |
| `06.12` | fester Tag |
| `Ostern`, `Ostern+1`, `Ostern-2` | Ostersonntag ± Tage (Ostermontag, Karfreitag …) |
| `Pfingsten` | Pfingstsonntag |
| `1. Advent` … `4. Advent` | Adventsonntage |
| `Muttertag` | 2. Sonntag im Mai |
| `Vatertag` | Deutschland: Christi Himmelfahrt; sonst 2. Sonntag im Juni |

Englische Schreibweisen (`Easter+1`, `Whitsun`, `Mother's Day`, `Father's Day`) funktionieren ebenfalls.

---

## 10. Skript-Bausteine

Ein Skript als Baustein bekommt `$_IPS['CONTEXT']` (morning, noon, evening), `['ANNOUNCEMENT']` (Name der Durchsage)
und `['TEXT']` (Text der Zeile) und gibt entweder einen **Text** aus (`echo`) oder **JSON der Durchsage-Schnittstelle**
(dann mit Stufe und Grund):

```php
<?php
$liter = GetValue(12345);
echo json_encode(['items' => [[
    'text' => 'Die Zisterne ist zu ' . $liter . ' Prozent gefüllt.',
    'severity' => $liter < 10 ? 2 : 0,
    'reason' => 'Zisterne fast leer'
]]]);
```

---

## 11. Durchsage-Schnittstelle für Modulentwickler

Ein Modul macht mit, wenn es eine öffentliche Funktion `GetAnnouncement(string $Context): string` hat. Infodurchsagen
ruft sie als `<PRÄFIX>_GetAnnouncement($id, $Context)` auf (`$Context` = morning, noon, evening, now):

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: Wasser nachfüllen.","severity":2,"reason":"Wasser Lounge"}]}
```

`severity` 0 Info, 1 Hinweis, 2 auffällig; `reason` erscheint in der Zeile „Auffällig: …“; leere `items` = nichts zu
sagen. Eingebaut u. a. in Pollenflug, Venta Lokal, Xplora, Withings, Roborock Cloud und SureFlap Connect.

---

## 12. Zusammenarbeit mit der Meldungszentrale und den anderen Modulen

Infodurchsagen ist auf meine anderen Module abgestimmt. Hier steht, wie man sie verbindet.

### 12.1 Meldungszentrale Visu (`at.castillobeham.meldungszentrale`)

Jede Durchsage kann ihren Text als Meldung in eine **Meldungsliste** der Meldungszentrale schreiben – unabhängig davon,
ob der Ton gespielt wird. So sieht man auch dann, was angesagt worden wäre, wenn niemand zu Hause war.

**Einrichten in 6 Schritten**

1. Module Store → **Meldungszentrale Visu** installieren.
2. Eine Instanz **Message List** anlegen, z. B. „Meldungen Durchsagen“ oder eine bestehende Liste verwenden
   (bei uns „Meldungen Anwesenheit“). In der Liste die **Kategorien** prüfen – Voreinstellung:
   −1 Info (grau), 0 Ein/Aus (grün), 1 Fehler (rot), 2 Warnung (gelb), 3 Automatik (blau), 4 Alarm (orange).
3. In der **Zentrale** von Infodurchsagen → Bereich *Meldungen* → **„Meldungseintrag schreiben“** einschalten.
4. **„Meldungseintrag in Meldungsliste“**: die Liste aus Schritt 2 wählen.
5. **Kategorien zuordnen**: *Kategorie Info* (Standard −1), *Kategorie Hinweis* (Standard 2 = gelb),
   *Kategorie auffällig* (Standard 1 = rot). Wer Auffälliges lieber gelb möchte, stellt auch hier 2 ein.
6. **Anzeigedauer (Stunden)**: Standard 24 – danach verschwindet die Meldung von selbst; 0 = bis zur Bestätigung.

**Je Durchsage** (Bereich *Besondere Tage* → unten):

| Einstellung | Wirkung |
| --- | --- |
| **Meldungseintrag** | *immer* (jede Durchsage), *nur Hinweise und Auffälliges* (nur wenn es etwas zu tun gibt) oder *nie* |
| **Eigene Meldungsliste** | diese Durchsage schreibt in eine andere Liste als die Zentrale, z. B. die Mittagsdurchsage nach „System“ |
| **Zeile „Auffällig: …“** | Zusammenfassung der Gründe am Ende der Meldung: *immer*, *nur bei mehreren Auffälligkeiten* (Standard), *nie* |

**So sieht die Meldung aus** (einheitlicher Aufbau der Meldungszentrale `Datum | Uhrzeit | Absender-ID | Titel | Beschreibung`):

| Feld | Inhalt |
| --- | --- |
| Datum, Uhrzeit | Zeitpunkt der Durchsage |
| Absender-ID | ID der Durchsage-Instanz (z. B. „Morgen“) – ein Klick in der Kachel zeigt, woher die Meldung kommt |
| Titel | Name der Durchsage, z. B. „Morgen“, „Mittag“ |
| Beschreibung | der gesprochene Text, bei Auffälligem mit „– Auffällig: Warnung Dauerregen, Netzbezug 62 kWh“ |
| Kategorie / Farbe | nach der Stufe der Durchsage (Info / Hinweis / auffällig) |
| OK-Knopf | vorhanden – die Meldung kann bestätigt und damit gelöscht werden |

**Tipps**

- **Meldungsübersicht:** Mit einer Instanz *Message Overview* lassen sich die Durchsagen zusammen mit anderen Listen in
  einer Kachel zeigen, z. B. nur Kategorie 1 und 2, um nur Auffälliges zu sehen.
- **Zwei Anzeigedauern:** Die Anzeigedauer der Zentrale (Ablaufzeit der Meldung) und die Anzeigedauer der Meldungsliste
  (1 h bis 30 Tage, „Behalten“ je Kategorie) wirken beide – es gilt die kürzere. Soll Auffälliges länger sichtbar
  bleiben, in der Meldungsliste für diese Kategorie „Behalten“ setzen und in der Zentrale 0 Stunden eintragen.
- **Eigene Formatierung:** Wer die Meldung anders aufbauen möchte (z. B. mit Statusfeld `[AUFFÄLLIG]`), lässt den
  Meldungseintrag aus und nutzt das **Meldungsskript** der Zentrale:

```php
<?php
// Meldungsskript der Infodurchsagen-Zentrale: eigene Meldung in die Meldungszentrale
$status = $_IPS['SEVERITY'] === '2' ? ' [AUFFÄLLIG]' : '';
MZ_AddMessage(12345, $_IPS['TITLE'] . $status, $_IPS['TEXT'], $_IPS['SEVERITY'] === '2' ? 1 : -1, time() + 86400, true, (int) $_IPS['INSTANCE']);
```

### 12.2 Module mit Durchsage-Schnittstelle

Diese Module melden sich selbst, sobald sie installiert sind (Mindestversion in Klammern). Sie erscheinen über
**„Quellen suchen“** in der Bausteinliste oder werden über **„Automatische Quellen“** bei jeder Durchsage mitgefragt.

| Modul | Was angesagt wird | Auffällig bei | Einrichtung |
| --- | --- | --- | --- |
| **Pollenflug** (1.24) | „Pollen heute: Gräser hoch, Birke gering.“ (abends für morgen) | Belastung hoch/sehr hoch | In der Pollen-Instanz bei **„Meine Allergene“** die eigenen Allergene anhaken (sonst alle). Ab 1.24 werden die Häkchen gespeichert – nach dem Update einmal neu setzen |
| **Venta Lokal** (1.17) | „Lounge: Wasser nachfüllen.“, „Hygienedisk wechseln, fällig in 3 Tagen.“, „… ist nicht erreichbar.“ | Wasser leer / Tank voll | nichts nötig – je Gerät und Entfeuchter eine Quelle |
| **Xplora** (1.31) | „Emil ist zu Hause.“ / „… ist unterwegs, Hauptstraße 5.“, „Uhr Emil: Akku 15 %, bitte laden.“ | Akku unter 10 % | Ort ist Info (nur bei „Automatische Quellen: alles“ oder als Baustein); Akku ab 20 % Hinweis |
| **Withings Scale** (1.3) | „Christian, Messung heute um 06:45: Gewicht 82,4 Kilogramm (0,3 weniger als zuvor), Körperfett …“ | – | Info: als Baustein anhaken oder „Automatische Quellen: alles“; nur Messungen der letzten 48 h |
| **Roborock Cloud** (1.23) | Fehler des Roboters, „Filter bei 4 %, bitte tauschen“, „… hat heute um 10:15 gereinigt: 45 min, 40 m²“ | Fehler | nichts nötig |
| **SureFlap Connect** (1.10) | „Findus ist draußen seit 09:13.“, „Katzenklappe: Batterie 15 %“, „Heute ein fremdes Tier an der Klappe.“ | Tier draußen während Ausgangssperre, Sondersperrzeit oder „nur rein“ | nichts nötig |

**Datenschutz in der Familie:** Aufenthaltsorte (Xplora) und Körperwerte (Withings) sind **Infos** und werden mit der
Voreinstellung „Automatische Quellen: nur Hinweise und Auffälliges“ **nicht** angesagt. Wer sie hören möchte, hakt sie
als Baustein an oder stellt „alles“ ein.

**Reihenfolge und Text anpassen:** Eine Quelle als Baustein in die Liste übernehmen (Quellen suchen → anhaken), dann
Position, vorangestellten Text und Mindeststufe einstellen – z. B. Venta mit Mindeststufe 1, damit nur Wartung und
Wasser angesagt werden.

### 12.3 Weitere Module

Kalender (**iCal-Calendar**), Wetter (**OpenWeatherMap**, **NetatmoWeather**), Warnungen (**WarnHub**), E-Auto
(**Smartcar**) und Ausgabegeräte (**Sonos**, **Echo Remote 2**, **Fully Kiosk Browser**) sind in den Abschnitten 4 und 5
beschrieben; die Übersicht steht in der Einleitung.

## 13. Variablen

| Instanz | Ident | Name | Beschreibung |
| --- | --- | --- | --- |
| Durchsage | Active | Aktiv | Zeitplan ein/aus |
| Durchsage | Announce | Ansagen | Knopf „Jetzt ansagen“ |
| Durchsage | LastText | Letzte Durchsage | Text der letzten Durchsage (wie in der Meldung) |
| Durchsage | LastRun | Letzte Durchsage um | Zeitpunkt |
| Durchsage | LastSeverity | Letzte Stufe | 0 Info, 1 Hinweis, 2 auffällig |
| Durchsage | Next | Nächste Durchsage | Nächster Termin (inkl. Verzögerung) |
| Durchsage | Display | Anzeige | HTML-Kachel für die Visualisierung: Name, Stand, gesprochener Text als Fließtext (16 px, ohne eigene Scrollleiste), Musik und farbige Zeile „Auffällig: …“ |
| Durchsage | DisplayMessage | Anzeige Meldung | wie „Anzeige“, Text wie in der Meldung – nur nötig, wenn er sich vom gesprochenen unterscheidet |
| Zentrale | Enabled | Ton ein (alle Durchsagen) | Hauptschalter für den Ton |
| Zentrale | LastText, LastRun | Letzte Durchsage | Letzte Durchsage aller Instanzen |
| Zentrale | Speech | Letzte Durchsage (MP3) | Medienobjekt |

---

## 14. PHP-Befehle

```php
string INFOA_Run(int $DurchsageID);            // jetzt ansagen; Rückgabe z. B. "played", "suppressed: …", "no devices"
string INFOA_Preview(int $DurchsageID);        // Text (gesprochen / nur Meldung) ohne Abspielen
bool   INFOG_Say(int $ZentraleID, string $Text); // freier Text auf allen aktiven Geräten
```

---

## 15. Fehlersuche

| Beobachtung | Ursache / Abhilfe |
| --- | --- |
| Meldung kommt, aber kein Ton | Bedingung der Zentrale nicht erfüllt, Ruhezeit oder „Ton ein“ aus – steht im Meldungslog („Audio unterdrückt (…)“) |
| „no devices“ | kein aktives Gerät in der gewählten Gruppe, oder alle „nur wenn ein“-Variablen aus |
| Sonos spielt nicht | Adresse von Symcon für die Geräte prüfen (Port 3777 erreichbar?), Google-Key/Limit (Status der Zentrale), Debug der Zentrale |
| Satz fehlt | Baustein nicht aktiv, Mindeststufe zu hoch, Variable zu alt (Luftgüte 3 h, Glätte 1 h) – „Text anzeigen“ und Debug der Durchsage |
| Gestern-Wert stimmt nicht | Variable ist kein Zähler im Archiv → aktueller Wert wird verwendet; Aggregation „Zähler“ im Archiv einstellen |
| Durchsage kommt am Wochenende später | Verzögerung an freien Tagen (Kalender) |


## Spenden

Falls dir das Modul gefällt und du dich bedanken möchtest, freue ich mich über eine kleine Spende – völlig freiwillig, ohne Anspruch auf Gegenleistung oder Support.

[☕ Spenden via PayPal](https://www.paypal.com/donate/?business=cbeham%40engineeringplatform.at&currency_code=EUR)

## Lizenz

Kostenlos für die private, nicht kommerzielle Nutzung: [CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/) (Namensnennung, nicht kommerziell, Weitergabe unter gleichen Bedingungen). Gewerbliche Nutzung nur nach Absprache. Bereits veröffentlichte ältere Versionen bleiben unter der MIT-Lizenz.
