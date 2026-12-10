# Infodurchsagen (Info Announcements) für Symcon

Geplante Sprachdurchsagen – z. B. morgens, mittags, abends und beliebig viele eigene – aus Textbausteinen, Variablen,
Skripten und Modulen mit Durchsage-Schnittstelle, optional mit Glockengeläut davor. English: [README.md](README.md)

### Inhalt

1. [Aufbau](#1-aufbau)
2. [Funktionen](#2-funktionen)
3. [Voraussetzungen und Installation](#3-voraussetzungen-und-installation)
4. [Durchsage (Info Announcement)](#4-durchsage-info-announcement)
5. [Zentrale (Info Announcements Gateway)](#5-zentrale-info-announcements-gateway)
6. [Quellen: Schnittstelle, Katalog, Vorschläge](#6-quellen-schnittstelle-katalog-vorschläge)
7. [Variablen](#7-variablen)
8. [PHP-Befehle](#8-php-befehle)

### 1. Aufbau

| Instanz | Inhalt |
| --- | --- |
| **Info Announcement** (Infodurchsage), je Durchsage eine | Uhrzeit, Tage, Glocken, Gerätegruppe, automatische Quellen, Bausteine, Einleitung/Abschluss |
| **Info Announcements Gateway** (Zentrale), einmal | Ausgabegeräte, Sprachausgabe, Glocken-Datei, Bedingungen, Ruhezeit, Meldungen |

Die Zentrale wird beim Anlegen der ersten Durchsage automatisch angelegt.

### 2. Funktionen

- Uhrzeit und Tage: täglich, Mo–Fr, Wochenende, Arbeitstage/freie Tage (Variable), einzelne Wochentage
- Bausteine: Text mit Platzhaltern (`{weekday}`, `{date}`, `{time}`, `{var:12345}`), Variablen (Auffällig-Bedingung, Mindeststufe),
  Skripte (Text oder JSON) und Module mit Durchsage-Schnittstelle (z. B. Pollenflug, Venta Lokal, Xplora, Withings, Roborock Cloud, SureFlap Connect)
- **Automatische Quellen** je Durchsage (aus / nur Hinweise und Auffälliges / alles): bei jeder Durchsage werden alle gefundenen Quellen abgefragt,
  auch neu hinzugekommene – ohne Listenpflege. **„Quellen suchen“** trägt sie zusätzlich (inaktiv) in die Liste ein, um sie einzeln anzupassen.
  Bausteine **von Hand** hinzufügen geht jederzeit.
- Auffälliges: rote Meldung mit Zeile „Auffällig: …“
- Ausgabegeräte werden im System gesucht: **Sonos** (mehrere Räume gleichzeitig, vorherige Wiedergabe wird wiederhergestellt), **Echo** (Modul Echo Remote),
  **Fully Kiosk** (MP3 oder Text), **LG webOS** (Einblendung), eigenes Ausgabeskript; je Gerät Lautstärke, Gruppen 1–3, Steckdose mit Wartezeit, „nur wenn ein“
- Sprachsynthese: Google Cloud Text-to-Speech (eigener API-Key, Monatslimit), AWS Polly oder eigenes Skript
- Glocken (Medienobjekt oder URL) vor Durchsagen mit „Glocken davor“; eine Durchsage ohne Inhalt spielt nur die Glocken
- Bedingungen für den Ton (z. B. Anwesenheit), Ruhezeit; Meldungen (Variable, Push an Kachel-Visualisierung, Skript) immer
- Die MP3 liegt in einem Medienobjekt der Zentrale und wird per WebHook ausgeliefert – keine Dateien außerhalb von Symcon

### 3. Voraussetzungen und Installation

Symcon 7.0 oder neuer. Für Sonos/Fully eine Sprachsynthese; die Geräte müssen Symcon erreichen (Port 3777).
Module Store: „Infodurchsagen“ suchen, je Durchsage eine Instanz **Info Announcement** hinzufügen.

### 4. Durchsage (Info Announcement)

| Eigenschaft | Beschreibung |
| --- | --- |
| Uhrzeit, Tage | Zeitpunkt der Durchsage |
| Geräte | Alle aktiven Geräte der Zentrale oder Gruppe 1–3 |
| Glocken davor | Glocken der Zentrale vor der Sprache |
| Einleitung, Abschluss | Text mit Platzhaltern |
| Automatische Quellen | aus / nur Hinweise und Auffälliges / alles |
| Bausteine | Aktiv, Position, Objekt (keines, Variable, Skript, Instanz), Text, Auffällig wenn (>, <, =, ≠, wahr), Wert, Grund, Mindeststufe (0 immer, 1 Hinweis, 2 auffällig) |
| Arbeitstag-Variable | wahr = Arbeitstag (für „Arbeitstage“/„Freie Tage“), leer = Mo–Fr |

Variablen-Baustein: Text mit `{value}` (formatiert) oder `{raw}`, leer = Name und Wert; zusätzlich `{name}` (Instanz), `{ident:X}`, `{clock:X}`.
Skript-Baustein: bekommt `$_IPS['CONTEXT']` (morning/noon/evening), `ANNOUNCEMENT`, `TEXT`, gibt Text oder JSON der Schnittstelle zurück.
Knöpfe: „Text anzeigen“, „Jetzt ansagen“.

### 5. Zentrale (Info Announcements Gateway)

| Bereich | Beschreibung |
| --- | --- |
| Ausgabegeräte | „Geräte suchen“, aktiv, Lautstärke, Gruppen, Steckdose + Wartezeit, „nur wenn ein“; Echo als Sprachausgabe oder Ankündigung mit Gong; eigenes Ausgabeskript (`TEXT`, `MP3`, `BELL`, `TITLE`) |
| Sprache | Google (Key, Stimme z. B. `de-DE-Wavenet-F`, Monatslimit), Polly-Instanz, TTS-Skript (`$_IPS['TEXT']` → MP3-Daten roh/base64 oder URL) |
| Glocken | Medienobjekt (MP3) oder URL (Samba-Freigabe oder http) – nur Aufnahmen, die verwendet werden dürfen |
| Bedingungen | Variablen, die für den Ton wahr sein müssen; Ruhezeit |
| Meldungen | Push an Kachel-Visualisierung (optional nur Auffälliges), Meldungsskript (`TITLE`, `TEXT`, `SPOKEN`, `SEVERITY`, `REASONS`), Adresse von Symcon |

Aktion: Testtext auf allen aktiven Geräten ansagen.

### 6. Quellen: Schnittstelle, Katalog, Vorschläge

**Durchsage-Schnittstelle** – ein Modul macht mit, wenn es eine öffentliche Funktion `GetAnnouncement(string $Context): string` hat
(Aufruf `<PRÄFIX>_GetAnnouncement($id, $Context)`, `$Context` = morning, noon, evening, now). Rückgabe:

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: Wasser nachfüllen.","severity":2,"reason":"Wasser Lounge"}]}
```

`severity` 0 Info, 1 Hinweis, 2 auffällig; leere `items` = nichts zu sagen.

**Katalog** – bekannte Module ohne Schnittstelle werden über Modul und Variablen-Ident erkannt: Smartcar (Akku, Reichweite), OpenWeatherMap
(OneCall: Tiefst-/Höchstwert heute; Datenabruf: aktuell), Netatmo Außenmodul, aWATTar-Strompreis, PV-Prognose, Warn- und Alarmmeldungen (nur bei Warnung),
Astronomie (Sonnenauf-/-untergang), KEBA-Wallbox (nur bei Fehler).

**Vorschläge** – nur über „Quellen suchen“: bis zu drei Temperaturvariablen mit „Außen“/„outdoor“ im Namen.

### 7. Variablen

| Instanz | Ident | Beschreibung |
| --- | --- | --- |
| Durchsage | Active | Durchsage ein (Zeitplan) |
| Durchsage | Announce | Knopf „Jetzt ansagen“ |
| Durchsage | LastText, LastRun, LastSeverity, Next | letzte Durchsage, Zeitpunkt, Stufe 0–2, nächster Termin |
| Zentrale | Enabled | Ton ein (alle Durchsagen) |
| Zentrale | LastText, LastRun | letzte Durchsage aller Instanzen |
| Zentrale | Speech (Medienobjekt) | MP3 der letzten Durchsage |

### 8. PHP-Befehle

```php
string INFOA_Run(int $DurchsageID);       // jetzt ansagen, Rückgabe z. B. "played" oder "suppressed: …"
string INFOA_Preview(int $DurchsageID);   // nur Text
bool   INFOG_Say(int $ZentraleID, string $Text); // freier Text auf allen aktiven Geräten
```

MIT-Lizenz.
