# Info Announcements

Scheduled spoken announcements (e.g. morning, noon, evening and any number of own ones) assembled from text blocks,
variables, scripts and modules with the announcement interface – optionally with a bell sound before.
German: [README.de.md](README.de.md)

### Contents

1. [Features](#1-features)
2. [Requirements](#2-requirements)
3. [Installation](#3-installation)
4. [Configuration](#4-configuration)
5. [Variables](#5-variables)
6. [Announcement interface for module developers](#6-announcement-interface-for-module-developers)
7. [PHP commands](#7-php-commands)

### 1. Features

- Any number of announcements with time and days (daily, Monday–Friday, weekend, workdays/days off via a variable, single weekdays)
- Content from blocks: text with placeholders (`{weekday}`, `{date}`, `{time}`, `{var:12345}`), variables (with alert condition),
  scripts (text or JSON) and modules with the announcement interface (e.g. Pollen, Venta, Xplora, Withings, Roborock, SureFlap)
- "Search modules with announcement interface" adds all such instances (inactive) – every source can be switched on separately
- Alerts: red message with line "Notice: …" (like a severity), only-if-alert blocks
- Output devices are searched in the system: **Sonos** (MP3, several rooms at once, previous playback restored),
  **Echo** (module Echo Remote, text with volume or announcement with gong), **Fully Kiosk** (MP3 or text),
  **LG webOS** (notification), own output script
- Per device: volume, groups 1–3, power variable (e.g. smart plug, switched on before with delay), enable variable
- Speech synthesis: Google Cloud Text-to-Speech (own API key, monthly limit), AWS Polly instance or own script
- Optional bell before an announcement (media object or URL); an announcement without content plays only the bell
- Conditions for audio (e.g. presence), quiet time; messages (variable, tile visualization push, script) are always written
- The MP3 is kept in a media object of the instance and served by a WebHook – no files outside Symcon

### 2. Requirements

- Symcon 7.0 or newer
- For Sonos/Fully: speech synthesis (Google API key, Polly instance or own script); the players must reach Symcon (port 3777)

### 3. Installation

Module Store: search for "Info Announcements" or "Infodurchsagen", add an instance "Info Announcements".

### 4. Configuration

| Area | Description |
| --- | --- |
| Announcements | Active, name, time, days, bell, devices (all active or group 1–3), intro and outro text |
| Content | Blocks per announcement: object (none, variable, script, instance), text, alert if (>, <, =, ≠, true), value, reason, minimum level |
| Output devices | "Search devices" lists all supported players; active, volume, groups, power variable with delay, "only if on" variable |
| Speech | Provider (Google, Polly, script), Google key, voice (e.g. `de-DE-Wavenet-F`), monthly limit |
| Bell | Media object (MP3) or URL (Samba share or http) |
| Conditions | Variables that must be true for audio, quiet time, workday variable |
| Messages | Push to a tile visualization (optionally only alerts), message script, address of Symcon for the players |

Buttons: "Preview text" shows the text of an announcement, "Announce now" plays it.

Message script: `$_IPS['TITLE']`, `TEXT` (with line "Notice: …"), `SPOKEN`, `SEVERITY` (0/1/2), `REASONS`.
Output script: `$_IPS['TEXT']`, `MP3` (URL of the speech), `BELL`, `TITLE`.
TTS script: gets `$_IPS['TEXT']`, returns MP3 data (raw or base64) or the URL of an MP3.

### 5. Variables

| Ident | Type | Description |
| --- | --- | --- |
| Enabled | Boolean (~Switch) | Announcements on (audio) |
| LastText | String | Text of the last announcement (with "Notice" line) |
| LastRun | Integer (~UnixTimestamp) | Time of the last announcement |
| LastSeverity | Integer | 0 info, 1 notice, 2 alert |
| Next | String | Next announcement |
| Speech | Media | MP3 of the last announcement |

### 6. Announcement interface for module developers

A module takes part if it has a public function `GetAnnouncement(string $Context): string` (called as
`<PREFIX>_GetAnnouncement($id, $Context)`). `$Context` is `morning`, `noon`, `evening` or `now`. Return JSON:

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: refill water.","severity":2,"reason":"Water Lounge"}]}
```

`severity`: 0 info, 1 notice, 2 alert; `reason` is shown in the line "Notice: …". Empty `items` = nothing to say.
Scripts used as block may return the same JSON.

### 7. PHP commands

```php
bool   INFOA_Run(int $InstanceID, string $Name);     // announcement now
string INFOA_Preview(int $InstanceID, string $Name); // text only
bool   INFOA_Say(int $InstanceID, string $Text);     // free text on all active devices
```
