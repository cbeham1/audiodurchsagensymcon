# Infodurchsagen (Info Announcements)

Geplante Sprachdurchsagen (z. B. morgens, mittags, abends und beliebig viele eigene) aus Textbausteinen, Variablen,
Skripten und Modulen mit Durchsage-Schnittstelle – optional mit Glockengeläut davor. English: [README.md](README.md)

### Inhalt

1. [Funktionen](#1-funktionen)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Konfiguration](#4-konfiguration)
5. [Variablen](#5-variablen)
6. [Durchsage-Schnittstelle für Modulentwickler](#6-durchsage-schnittstelle-für-modulentwickler)
7. [PHP-Befehle](#7-php-befehle)

### 1. Funktionen

- Beliebig viele Durchsagen mit Uhrzeit und Tagen (täglich, Mo–Fr, Wochenende, Arbeitstage/freie Tage über eine Variable, einzelne Wochentage)
- Inhalt aus Bausteinen: Text mit Platzhaltern (`{weekday}`, `{date}`, `{time}`, `{var:12345}`), Variablen (mit Auffällig-Bedingung),
  Skripte (Text oder JSON) und Module mit Durchsage-Schnittstelle (z. B. Pollenflug, Venta, Xplora, Withings, Roborock, SureFlap)
- „Module mit Durchsage-Schnittstelle suchen“ trägt alle solchen Instanzen ein (inaktiv) – jede Quelle einzeln schaltbar
- Auffälliges: rote Meldung mit Zeile „Auffällig: …“, Bausteine nur bei Auffälligkeit
- Ausgabegeräte werden im System gesucht: **Sonos** (MP3, mehrere Räume gleichzeitig, vorherige Wiedergabe wird wiederhergestellt),
  **Echo** (Modul Echo Remote, Sprachausgabe mit Lautstärke oder Ankündigung mit Gong), **Fully Kiosk** (MP3 oder Text),
  **LG webOS** (Einblendung), eigenes Ausgabeskript
- Je Gerät: Lautstärke, Gruppen 1–3, Stromversorgung (z. B. Steckdose, wird vorher eingeschaltet, mit Wartezeit), „nur wenn ein“-Variable
- Sprachsynthese: Google Cloud Text-to-Speech (eigener API-Key, Monatslimit), AWS-Polly-Instanz oder eigenes Skript
- Optional Glocken vor der Durchsage (Medienobjekt oder URL); eine Durchsage ohne Inhalt spielt nur die Glocken
- Bedingungen für den Ton (z. B. Anwesenheit), Ruhezeit; Meldungen (Variable, Push an Kachel-Visualisierung, Skript) immer
- Die MP3 liegt in einem Medienobjekt der Instanz und wird per WebHook ausgeliefert – keine Dateien außerhalb von Symcon

### 2. Voraussetzungen

- Symcon 7.0 oder neuer
- Für Sonos/Fully: Sprachsynthese (Google-API-Key, Polly-Instanz oder eigenes Skript); die Geräte müssen Symcon erreichen (Port 3777)

### 3. Installation

Module Store: nach „Infodurchsagen“ oder „Info Announcements“ suchen, Instanz „Info Announcements“ hinzufügen.

### 4. Konfiguration

| Bereich | Beschreibung |
| --- | --- |
| Durchsagen | Aktiv, Name, Uhrzeit, Tage, Glocken, Geräte (alle aktiven oder Gruppe 1–3), Einleitung und Abschluss |
| Inhalt | Bausteine je Durchsage: Objekt (keines, Variable, Skript, Instanz), Text, Auffällig wenn (>, <, =, ≠, wahr), Wert, Grund, Mindeststufe |
| Ausgabegeräte | „Geräte suchen“ listet alle unterstützten Geräte; aktiv, Lautstärke, Gruppen, Stromversorgung mit Wartezeit, „nur wenn ein“ |
| Sprache | Anbieter (Google, Polly, Skript), Google-Key, Stimme (z. B. `de-DE-Wavenet-F`), Monatslimit |
| Glocken | Medienobjekt (MP3) oder URL (Samba-Freigabe oder http) |
| Bedingungen | Variablen, die für den Ton wahr sein müssen, Ruhezeit, Arbeitstag-Variable |
| Meldungen | Push an eine Kachel-Visualisierung (optional nur Auffälliges), Meldungsskript, Adresse von Symcon für die Geräte |

Knöpfe: „Text anzeigen“ zeigt den Text einer Durchsage, „Jetzt ansagen“ spielt sie ab.

Meldungsskript: `$_IPS['TITLE']`, `TEXT` (mit Zeile „Auffällig: …“), `SPOKEN`, `SEVERITY` (0/1/2), `REASONS`.
Ausgabeskript: `$_IPS['TEXT']`, `MP3` (URL der Sprache), `BELL`, `TITLE`.
TTS-Skript: bekommt `$_IPS['TEXT']`, gibt MP3-Daten (roh oder base64) oder die URL einer MP3 zurück.

### 5. Variablen

| Ident | Typ | Beschreibung |
| --- | --- | --- |
| Enabled | Boolean (~Switch) | Durchsagen ein (Ton) |
| LastText | String | Text der letzten Durchsage (mit Zeile „Auffällig“) |
| LastRun | Integer (~UnixTimestamp) | Zeitpunkt der letzten Durchsage |
| LastSeverity | Integer | 0 Info, 1 Hinweis, 2 auffällig |
| Next | String | Nächste Durchsage |
| Speech | Medienobjekt | MP3 der letzten Durchsage |

### 6. Durchsage-Schnittstelle für Modulentwickler

Ein Modul macht mit, wenn es eine öffentliche Funktion `GetAnnouncement(string $Context): string` hat (Aufruf
`<PRÄFIX>_GetAnnouncement($id, $Context)`). `$Context` ist `morning`, `noon`, `evening` oder `now`. Rückgabe als JSON:

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: Wasser nachfüllen.","severity":2,"reason":"Wasser Lounge"}]}
```

`severity`: 0 Info, 1 Hinweis, 2 auffällig; `reason` steht in der Zeile „Auffällig: …“. Leere `items` = nichts zu sagen.
Skripte als Baustein dürfen dasselbe JSON zurückgeben.

### 7. PHP-Befehle

```php
bool   INFOA_Run(int $InstanzID, string $Name);     // Durchsage sofort
string INFOA_Preview(int $InstanzID, string $Name); // nur Text
bool   INFOA_Say(int $InstanzID, string $Text);     // freier Text auf allen aktiven Geräten
```
