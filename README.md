# Info Announcements (Infodurchsagen) for Symcon

Scheduled spoken announcements – e.g. morning, noon, evening and any number of own ones – from text blocks, variables,
scripts and modules with the announcement interface, optionally with a bell before. Deutsch: [README.de.md](README.de.md)

### Contents

1. [Structure](#1-structure)
2. [Features](#2-features)
3. [Requirements and installation](#3-requirements-and-installation)
4. [Announcement (Info Announcement)](#4-announcement-info-announcement)
5. [Gateway (Info Announcements Gateway)](#5-gateway-info-announcements-gateway)
6. [Sources: interface, catalog, suggestions](#6-sources-interface-catalog-suggestions)
7. [Variables](#7-variables)
8. [PHP commands](#8-php-commands)

### 1. Structure

| Instance | Content |
| --- | --- |
| **Info Announcement**, one per announcement | Time, days, bell, device group, automatic sources, blocks, intro/outro |
| **Info Announcements Gateway**, once | Output devices, speech synthesis, bell file, conditions, quiet time, messages |

The gateway is created automatically with the first announcement.

### 2. Features

- Time and days: daily, Monday–Friday, weekend, workdays/days off (variable), single weekdays
- Blocks: text with placeholders (`{weekday}`, `{date}`, `{time}`, `{var:12345}`), variables (alert condition, minimum level),
  scripts (text or JSON) and modules with the announcement interface (e.g. Pollen, Venta Local, Xplora, Withings, Roborock Cloud, SureFlap Connect)
- **Automatic sources** per announcement (off / only notices and alerts / everything): at every announcement all found sources are asked,
  also newly added ones – no list maintenance. **"Search sources"** additionally adds them (inactive) to the list to adapt them one by one.
  Blocks can be added **manually** at any time.
- Alerts: red message with line "Notice: …"
- Output devices are searched in the system: **Sonos** (several rooms at once, previous playback restored), **Echo** (module Echo Remote),
  **Fully Kiosk** (MP3 or text), **LG webOS** (notification), own output script; per device volume, groups 1–3, smart plug with delay, "only if on"
- Speech synthesis: Google Cloud Text-to-Speech (own API key, monthly limit), AWS Polly or own script
- Bell (media object or URL) before announcements with "Bell before"; an announcement without content plays only the bell
- Conditions for audio (e.g. presence), quiet time; messages (variable, tile visualization push, script) always
- The MP3 is kept in a media object of the gateway and served by a WebHook – no files outside Symcon

### 3. Requirements and installation

Symcon 7.0 or newer. For Sonos/Fully a speech synthesis; the players must reach Symcon (port 3777).
Module Store: search for "Info Announcements", add one instance **Info Announcement** per announcement.

### 4. Announcement (Info Announcement)

| Property | Description |
| --- | --- |
| Time, days | When the announcement is made |
| Devices | All active devices of the gateway or group 1–3 |
| Bell before | Bell of the gateway before the speech |
| Intro, outro | Text with placeholders |
| Automatic sources | off / only notices and alerts / everything |
| Blocks | Active, position, object (none, variable, script, instance), text, alert if (>, <, =, ≠, true), value, reason, minimum level (0 always, 1 notice, 2 alert) |
| Workday variable | true = workday (for "Workdays"/"Days off"), empty = Monday–Friday |

Variable block: text with `{value}` (formatted) or `{raw}`, empty = name and value; also `{name}` (instance), `{ident:X}`, `{clock:X}`.
Script block: gets `$_IPS['CONTEXT']` (morning/noon/evening), `ANNOUNCEMENT`, `TEXT`, returns text or JSON of the interface.
Buttons: "Preview text", "Announce now".

### 5. Gateway (Info Announcements Gateway)

| Area | Description |
| --- | --- |
| Output devices | "Search devices", active, volume, groups, smart plug + delay, "only if on"; Echo as speech or announcement with gong; own output script (`TEXT`, `MP3`, `BELL`, `TITLE`) |
| Speech | Google (key, voice e.g. `de-DE-Wavenet-F`, monthly limit), Polly instance, TTS script (`$_IPS['TEXT']` → MP3 data raw/base64 or URL) |
| Bell | Media object (MP3) or URL (Samba share or http) – only recordings you may use |
| Conditions | Variables that must be true for audio; quiet time |
| Messages | Push to a tile visualization (optionally only alerts), message script (`TITLE`, `TEXT`, `SPOKEN`, `SEVERITY`, `REASONS`), address of Symcon |

Action: say a test text on all active devices.

### 6. Sources: interface, catalog, suggestions

**Announcement interface** – a module takes part if it has a public function `GetAnnouncement(string $Context): string`
(called as `<PREFIX>_GetAnnouncement($id, $Context)`, `$Context` = morning, noon, evening, now). Return:

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: refill water.","severity":2,"reason":"Water Lounge"}]}
```

`severity` 0 info, 1 notice, 2 alert; empty `items` = nothing to say.

**Catalog** – known modules without the interface are recognized by module and variable ident: Smartcar (battery, range), OpenWeatherMap
(OneCall: min/max today; data: current), Netatmo outdoor module, aWATTar price, PV forecast, warnings (only with a warning),
astronomy (sunrise/sunset), KEBA wallbox (only on error).

**Suggestions** – only with "Search sources": up to three temperature variables with "outdoor"/"Außen" in the name.

### 7. Variables

| Instance | Ident | Description |
| --- | --- | --- |
| Announcement | Active | Announcement on (schedule) |
| Announcement | Announce | Button "Announce now" |
| Announcement | LastText, LastRun, LastSeverity, Next | last announcement, time, severity 0–2, next time |
| Gateway | Enabled | Audio on (all announcements) |
| Gateway | LastText, LastRun | last announcement of all instances |
| Gateway | Speech (media) | MP3 of the last announcement |

### 8. PHP commands

```php
string INFOA_Run(int $AnnouncementID);      // announce now, returns e.g. "played" or "suppressed: …"
string INFOA_Preview(int $AnnouncementID);  // text only
bool   INFOG_Say(int $GatewayID, string $Text); // free text on all active devices
```

MIT license.
