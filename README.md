# Info Announcements (Infodurchsagen) for Symcon

Scheduled spoken announcements – e.g. morning, noon, evening – assembled from the data of the house (weather, electricity,
water, air quality, e-car, appointments, device modules …), optionally with church bells, a children's poem and a wisdom
of the day, played on Sonos, Echo, Fully Kiosk tablets or LG TVs. Deutsch: [README.de.md](README.de.md)

## Contents

1. [Overview and structure](#1-overview-and-structure)
2. [Requirements and installation](#2-requirements-and-installation)
3. [Quick start](#3-quick-start)
4. [Gateway – all settings](#4-gateway--all-settings)
5. [Announcement – all settings](#5-announcement--all-settings)
6. [Order of the spoken text](#6-order-of-the-spoken-text)
7. [Severity: info, notice, alert](#7-severity-info-notice-alert)
8. [Placeholders](#8-placeholders)
9. [Date rules](#9-date-rules)
10. [Script blocks](#10-script-blocks)
11. [Announcement interface for module developers](#11-announcement-interface-for-module-developers)
12. [Working with the Meldungszentrale and the other modules](#12-working-with-the-meldungszentrale-and-the-other-modules)
13. [Variables](#13-variables)
14. [PHP commands](#14-php-commands)
15. [Troubleshooting](#15-troubleshooting)

---

## 1. Overview and structure

| Instance | Count | Content |
| --- | --- | --- |
| **Info Announcements Gateway** | once | Speakers, speech synthesis, bell file, conditions for audio, messages |
| **Info Announcement** | one per announcement (e.g. "Morning", "Noon", "Evening") | Schedule, content, calendar, special days |

The gateway is created and connected automatically with the first announcement. Every announcement has its own variables
(on/off, "Announce now", last text, next time) for the tile visualization.

**Flow:** at the set time the announcement assembles the text and sends it to the gateway. The gateway always writes the
messages, then checks the conditions for audio. If they are met it creates the speech (MP3), switches on smart plugs if
necessary and plays **church bells → speech → music**.

### Supported modules of the Module Store

| Area | Store module (bundle) | Used for |
| --- | --- | --- |
| Output | **Sonos** (`de.kugelberg.sonos`) | announcement with bells and music, several rooms at once |
| Output | **Echo Remote 2** (`fonzo.ipsymconechoremote`) | speech or announcement with gong on Echo devices |
| Output | **Fully Kiosk Browser** (`schnittcher.info.ips.fullykioskbrowser`) | MP3 or speech on Android tablets |
| Output | *LG webOS* (module `SymconWebOS`, not in the store) | notification on the TV |
| Speech | **Text to Speech (AWS Polly)** (`de.symcon.ttsawspolly`) | speech synthesis (or Google directly or own script) |
| Messages | **Meldungszentrale Visu** (`at.castillobeham.meldungszentrale`) | message entry with category and display duration |
| Calendar | **iCal-Calendar** (`de.bumaas.ical`) | school holidays, appointments `{events}`, holiday calendar, birthdays |
| Announcement interface | **Pollen CH/DE/AT/FR/ES/…** (`at.castillobeham.pollen`) | own allergens today/tomorrow |
| Announcement interface | **Venta Local** (`at.castillobeham.venta`) | refill water, tank full, maintenance due |
| Announcement interface | **Xplora** (`at.castillobeham.xplora`) | location of the kids watch, battery low |
| Announcement interface | **Withings Scale** (`at.castillobeham.withings`) | last measurement with change |
| Announcement interface | **Roborock Cloud** (`at.castillobeham.roborock`) | errors, consumables, cleaning today |
| Announcement interface | **SureFlap Connect** (`at.castillobeham.sureflap`) | pet inside/outside, battery, unknown animals |
| Catalog / basic blocks | **OpenWeatherMap** (`demel42.openweathermap`) | temperature, condition, min/max, ice |
| Catalog / basic blocks | **NetatmoWeather** (`demel42.netatmo.weather`) | outdoor temperature |
| Catalog | **WarnHub** (`eu.dg.warnhub`) | official warnings, ice |
| Catalog / basic blocks | **Smartcar** (`smartcar.symcon`) | e-car battery, range, charging |
| Catalog | **Strompreis (Vorhersage)** (`de.paresy.electricityprice`) | current electricity price |
| Catalog | **NRG-Stack Prognose** (`eu.dg.prognose`) | PV forecast today/tomorrow |
| Catalog | **KEBA KeConnect P30** (`demel42.keba.keconnect`) | wallbox errors |
| Catalog | **Astronomie** (`fonzo.ipsymconastronomy`) | sunrise/sunset |

Everything else (energy and water meters, KNX sensors, air quality …) is added with basic blocks or variable blocks –
no particular module is needed.

---

## 2. Requirements and installation

- Symcon 7.0 or newer.
- For Sonos and Fully: a speech synthesis (Google Cloud Text-to-Speech with own API key, AWS Polly or own script).
- The speakers must reach Symcon on the network (default `http://<IP>:3777`).

**Installation:** Module Store → "Info Announcements" → install → object tree → add instance → "Info Announcement".

---

## 3. Quick start

1. Create an announcement (e.g. "Morning"); the gateway is created automatically.
2. Gateway → **Search devices** → tick the speakers, set the volume → apply.
3. Gateway → Speech: enter the Google API key (or choose Polly / own script).
4. Announcement → Basic blocks: **Prefill from known modules**, select missing variables.
5. Announcement → **Preview text** → **Announce now** → set time and days.

---

## 4. Gateway – all settings

### 4.1 Output devices

| Setting | Meaning | Values / default | Note |
| --- | --- | --- | --- |
| **Search devices** (button) | Finds supported speakers and adds new ones (inactive) | – | Existing rows stay unchanged; deleted instances disappear |
| List **Devices** → **Active** | Device is used | on/off, new: off | |
| → **Device**, **Type**, **Instance** | Location/name, Sonos/Echo/Fully Kiosk/LG webOS, instance ID (display only) | – | |
| → **Volume** | Volume of the announcement | 0–100, default 20 | Used if no volume variable is selected |
| → **or volume from variable** | Volume read from this variable at every announcement | variable 0–100 | E.g. a volume slider of the visualization |
| → **Group 1/2/3** | Groups of the device | on/off | The announcement chooses "All active" or a group |
| → **Power** | Switchable variable (e.g. smart plug) switched on **before** the announcement if it is off | variable with action | Not switched off again |
| → **Delay (s)** | Waiting time after switching on the power | 0–90 s | The longest delay of all devices is used |
| → **Only if on** | Device plays only if this variable is true | boolean | E.g. smart plug state: device is skipped instead of failing |
| **Echo** | Output on Echo devices | "Speech (with volume)" (default) or "Announcement with gong" | Echo speaks with the Alexa voice; no bells or music |
| **Own output script** | Called additionally at every announcement | script | Gets `$_IPS['TEXT']`, `['MP3']`, `['BELL']`, `['SOUNDS']` (comma separated), `['TITLE']` |
| **Shared queue (lock name)** | Wait in line (first come, first served) with own scripts that use the same lock name instead of talking over them; empty = off | text | Semaphore of this name + ticket file `announce_queue_<name>.json` in the Symcon directory. Waiting tickets refresh every 0.3 s and are dropped after 15 s without a sign of life; the speaker keeps its place for at most 300 s |
| **Max. waiting time in queue** | How long an announcement waits for its turn, then it is skipped | s | Default 300 |

Sonos devices play together (the first is the coordinator) and the previous playback is restored afterwards. Fully plays the
MP3 (without MP3 the tablet's own speech), LG webOS shows the text as a notification.

### 4.2 Speech

| Setting | Meaning | Values / default |
| --- | --- | --- |
| **Speech synthesis** | Source of the MP3 for Sonos and Fully | Google Cloud Text-to-Speech (default), AWS Polly instance, own script |
| **Google API key** | Key of the Google Cloud console (Text-to-Speech API enabled) | password field |
| **Google voice** | Voice name | default `de-DE-Wavenet-F`, e.g. `en-GB-Wavenet-A` |
| **Google limit per month** | Maximum characters per month | default 1,000,000, 0 = none; counter of the month below |
| **Polly instance** | Instance of "Text to Speech (AWS Polly)" or Polly | uses `TTSAWSPOLLY_GenerateData` or `POLLY_getMP3` |
| **TTS script** | Own speech synthesis | gets `$_IPS['TEXT']`, returns MP3 data (raw/base64) or the URL of an MP3 (`http://…` or Samba `//server/share/file.mp3`) |

The MP3 is kept in the media object "Last announcement (MP3)" of the gateway and served by the WebHook
`/hook/InfoAnnouncements<ID>/speech-<token>.mp3` – no files outside Symcon.

### 4.3 Bell

| Setting | Meaning | Note |
| --- | --- | --- |
| **Bell (media object, MP3)** | Recording, served by the WebHook (also for Fully) | |
| **or URL of the bell** | `//server/share/bells.mp3` (Samba, Sonos only) or `http://…` | Has priority |

Played before announcements with "Include church bells for the noon ringing", only on MP3 devices. Only use recordings you may use.

### 4.4 Conditions

| Setting | Meaning | Note |
| --- | --- | --- |
| List **Conditions** → **Variable** | Audio only if **all** variables are true | E.g. "persons at home", "announcements allowed"; messages are written anyway |
| **Quiet time from / to** | No audio in this period | HH:MM, across midnight possible; empty = none |

The variable **"Audio on (all announcements)"** of the gateway is the main switch for audio.

### 4.5 Messages

| Setting | Meaning | Values / default |
| --- | --- | --- |
| **Write message entry** | Entry in a message list (module Meldungszentrale) | off; the following fields appear when switched on |
| **Message entry in message list** | Instance "Message List" | can be overridden per announcement |
| **Category info / notice / alert** | Category number per severity | −1 / 2 / 1 |
| **Display duration (hours)** | How long the entry is shown | 24, 0 = until confirmed |
| **Push to tile visualization** | Additional push notification | |
| **Push only for alerts** | Push only for severity "alert" | |
| **Message script** | Own message script | gets `$_IPS['TITLE']`, `['TEXT']` (with "Notice" line), `['SPOKEN']`, `['SEVERITY']`, `['REASONS']` |
| **Address of Symcon for the players** | Base address the speakers fetch the MP3 from | empty = `http://<first IP>:3777` |

Action **"Say on all active devices"**: speaks the test text at once.

---

## 5. Announcement – all settings

### 5.1 Schedule and output

| Setting | Meaning | Values / default |
| --- | --- | --- |
| **Time** | Time of the announcement | HH:MM, default 07:00 |
| **or time from variable** | Own variable, e.g. adjustable in the visualization (seconds of day, timestamp or "HH:MM"); has priority, a change reschedules immediately | |
| **Days** | Daily, Monday to Friday, Saturday and Sunday, **Workdays**, **Days off**, single weekdays | "Workdays" = Mon–Fri without public holidays (or workday variable) |
| **Devices** | All active devices of the gateway or group 1/2/3 | |
| **Include church bells for the noon ringing** | Bells of the gateway before the speech | |
| **Intro / Outro** | First / last sentence with placeholders | intro default "Good morning. Today is {weekday}, {date}. {daytype}." |
| **Automatic sources** | Ask all found sources at every announcement (interface modules, catalog) | off, **only notices and alerts** (default), everything |

### 5.2 Basic blocks – weather and ice

**Weather tomorrow** (e.g. evening announcement): lowest/highest temperature tomorrow, condition tomorrow, probability of rain tomorrow (said from 40 %), PV forecast tomorrow – "The weather forecast for tomorrow: snow, between 0.3 °C and 3.6 °C …".

| Setting | Meaning / example |
| --- | --- |
| **Prefill from known modules** | Fills empty fields from OpenWeatherMap OneCall, Netatmo outdoor module and Smartcar |
| **Outdoor temperature**, **Weather condition (text)** | "Outdoor temperature 4 °C, light rain." |
| **Lowest / highest temperature today** | "Today between 1.0 °C and 6.4 °C." |
| **Alert below / above (°C)** | Cold / heat limits, default −10 / 35 |
| **Rate slippery roads** | Ice rating with the temperature, lowest temperature and condition from above; official warnings from "Warn- und Alarmmeldungen" automatically |
| **Outdoor humidity** | For hoar frost (dew point) |
| **Rain now** | Switch or amount; if logged, rain within the last 6 h counts (refreezing wetness) |
| **Snow now / last hour**, **Rain today / Snow today** | Current and forecast precipitation |
| **Lowest temperature tomorrow / precipitation probability tomorrow** | Night warning in evening announcements (from 15:00) |

Ice levels: 3 black ice (freezing rain, precipitation on frozen ground or at frost, official warning "severe") · 2 risk
(official ice/snow warning, refreezing wetness ≤ 0.5 °C, hoar frost ≤ 0 °C) · 1 possible (today or at night). From level 2
the announcement is an alert. Sensor values older than 1 h (forecasts 6 h) are ignored; frozen ground is derived from the
lowest temperature of the last 12 h (outdoor temperature must be logged).

### 5.3 Basic blocks – electricity, PV, water

| Setting | Meaning / example |
| --- | --- |
| **Grid supply** | Counter or "yesterday" variable (kWh): "Electricity from the grid yesterday 37 kilowatt hours." |
| **Alert above (kWh)** | Limit, 0 = none |
| **Addition to the reason** | Text variable appended to the reason of a high grid supply (only if updated today), e.g. main consumers |
| **Feed-in**, **PV yield** | Counter or "yesterday" variables (kWh) |
| **Water consumption**, **Unit of the variable** | Liter or m³ (converted to liters) |
| **Alert above (liters)** | Limit, 0 = none |
| **Presence (switch, logged)** | Somebody at home (must be logged) |
| **Alert above if nobody was at home** | Lower limit if somebody was at home for less than 4 h yesterday (leak suspicion) |

"Yesterday": if the variable is logged as **counter** in the archive, the value of yesterday is calculated, otherwise the
current value is used. Values rounded to 0 are announced as "no …".

### 5.4 Basic blocks – air quality and fine dust

| Setting | Meaning |
| --- | --- |
| List **Rooms** → Active, Room, CO2, VOC | Measurement variables per room (values older than 3 h are ignored) |
| → CO2/VOC notice from, alert from | Own limits for this room (0 = general limit) |
| **CO2 notice / alert from (ppm)** | General limits, default 1000 / 1400 |
| **VOC notice / alert from** | General limits, default 400 / 600 – adapt to the sensor |
| **Say when all is good** | "The air quality in the house is good." |
| **Fine dust outdoors (value or text)** | Number (µg/m³) or ready text (alert if it contains bad/high/…) |
| **Alert above (µg/m³)** | Limit for the number, default 25 |

### 5.5 Basic blocks – e-cars

List with **Active, Name** (empty = instance name), **Battery (%)**, **Range**, **Charging** (adds "charging") and
**Alert below (%)**. Example: "Seal U: battery 64 percent, range 310 km, charging."

### 5.6 Children's poem and wisdom of the day

| Setting | Meaning | Default |
| --- | --- | --- |
| **Include a children's poem** | Poem at the end (before the outro) | on |
| **Also use the children's poems shipped with the module** | 20 German / 6 English poems in addition to the own list | off |
| **Same text all day** | One poem/saying per day; off = new at every announcement | on |
| **Before the poem** | Intro, e.g. "Here is today's poem:" | empty |
| **Own children's poems** | Own list | empty |
| **Include a wisdom of the day** | Short motivational saying before the poem | off |
| **Use the sayings shipped with the module** | 60 German / 30 English sayings (proverbs and public domain quotes) | on |
| **Before the saying** | Intro | "The wisdom of the day:" |
| **Own sayings** | Own list (empty = only the shipped ones) | empty |

Random, no repetition until all were used. A special day with "instead of random text" replaces the poem.

### 5.7 Content (blocks and sources)

| Setting | Meaning |
| --- | --- |
| **Search sources** (button) | Adds all found sources **inactive**: interface modules, official warnings, catalog, up to three outdoor temperatures recognized by name |
| List **Blocks** → **Active**, **Position** | Used, order (smaller = earlier) |
| → **Object** | none = text only · variable · script · instance (interface module or warnings) |
| → **Text** | Variable: sentence with `{value}`/`{raw}` (empty = "name: value"); instance: put in front; none: the sentence itself. Also `{name}`, `{ident:X}`, `{clock:X}` |
| → **Alert if / Value** | never, greater than, less than, equal to, not equal to, true/on |
| → **Reason** | Text for the "Notice" line |
| → **Minimum level** | 0 always, 1 only notices and alerts, 2 only alerts |

Catalog: Smartcar (battery, range), OpenWeatherMap OneCall (min/max today) and data (current), Netatmo outdoor module,
aWATTar price, PV forecast, astronomy (sunrise/sunset), KEBA wallbox (only errors), official warnings
("Official warning: thunderstorm, until today 07:00.").

### 5.8 Calendar

| Setting | Meaning |
| --- | --- |
| **Public holidays** | none, Austria (default), Germany, Switzerland, Italy, France (nationwide, Easter calculated) |
| **Additional public holidays** | "DD.MM Name; …" |
| **Calendar (iCal Calendar Reader)** | For school holidays, `{events}`, holidays, birthdays |
| **All-day appointments are public holidays** | For an own holiday calendar |
| List **School holidays** → Variable, Name | switch on = holidays · text variable containing the name · empty variable = name searched in today's appointments |
| **Workday variable** | Own "today is a workday" variable (replaces the calculation for today) |
| **Delay (minutes)** | Later on weekends and public holidays, 0 = none |
| **or minutes from variable** | Delay from a variable (priority) |
| **Only if this switch is on** | Delay only if this variable is true; empty = always |
| **Also during school holidays** | Delay also on school holiday days |

### 5.9 Special days

| Setting | Meaning |
| --- | --- |
| List **Special days** → Date/rule, Text, Instead of random text, Sound | Sentence on that day, optionally replacing the poem, music after the speech |
| List **Birthdays and anniversaries** → Name, Date (DD.MM or DD.MM.YYYY), Type (birthday, wedding anniversary, other), Countdown (days), Own text on the day (`{name}`, `{age}`), Sound | |
| **Keyword** | Birthdays from the calendar, e.g. "Birthday" ("Birthday Emil" → congratulation); empty = off |
| **Additional text variable** | Further source for the keyword (HTML removed) |
| **Song** | Played on a calendar birthday (a list congratulation is not repeated) |
| List **Countdowns** → Name, Date/rule, From (days before), Text (`{name}`, `{days}`), Text the day before, Text on the day, Sound on the day | E.g. "Children, only {days} days until Christmas." |

### 5.10 Message

| Setting | Values |
| --- | --- |
| **Message entry** (if switched on in the gateway) | always, only notices and alerts, never |
| **Own message list** | empty = list of the gateway |
| **Line "Notice: …" in the message** (never spoken) | always, only with several notices (default), never |

### 5.11 Actions

**Preview text** shows separately what is spoken, what is played afterwards and what is only in the message.
**Announce now** plays the announcement at once (also when switched off; the gateway conditions apply).

---

## 6. Order of the spoken text

Bells → intro → special days, birthdays, countdowns → basic blocks (weather, ice, electricity, PV, water, air quality,
fine dust, e-cars) → blocks of the list → automatic sources → wisdom of the day → children's poem → outro → music.

## 7. Severity: info, notice, alert

0 info (spoken) · 1 notice (something to do; shown with minimum level 1 and automatic sources "only notices") ·
2 alert (message category "alert", reason in the "Notice" line, push "only alerts"). The highest severity of all parts is
the severity of the announcement.

## 8. Placeholders

`{weekday}`, `{date}`, `{time}`, `{daytype}` (workday/weekend/public holiday + school holidays), `{events}` (appointments
today), `{var:12345}`; in variable blocks `{value}`, `{raw}`, `{name}`, `{ident:X}`, `{clock:X}`; in birthdays/countdowns
`{name}`, `{age}`, `{days}`.

## 9. Date rules

`06.12` · `Easter`, `Easter+1`, `Easter-2` · `Whitsun` · `1. Advent` … `4. Advent` · `Mother's Day` (2nd Sunday in May) ·
`Father's Day` (Germany: Ascension Day, otherwise 2nd Sunday in June). German spellings work as well.

## 10. Script blocks

A script block gets `$_IPS['CONTEXT']` (morning/noon/evening), `['ANNOUNCEMENT']`, `['TEXT']` and returns a text or JSON
of the announcement interface:

```php
<?php
$percent = GetValue(12345);
echo json_encode(['items' => [['text' => 'The cistern is ' . $percent . ' percent full.', 'severity' => $percent < 10 ? 2 : 0, 'reason' => 'Cistern almost empty']]]);
```

## 11. Announcement interface for module developers

A module takes part with a public function `GetAnnouncement(string $Context): string`, called as
`<PREFIX>_GetAnnouncement($id, $Context)` (`$Context` = morning, noon, evening, now):

```json
{"version":1,"source":"Name","items":[{"topic":"water","text":"Lounge: refill water.","severity":2,"reason":"Water Lounge"}]}
```

Built into Pollen, Venta Local, Xplora, Withings, Roborock Cloud and SureFlap Connect.

## 12. Working with the Meldungszentrale and the other modules

### 12.1 Meldungszentrale Visu (`at.castillobeham.meldungszentrale`)

Every announcement can write its text as a message into a **message list** of the Meldungszentrale – whether audio is
played or not.

**Setup in 6 steps**

1. Module Store → install **Meldungszentrale Visu**.
2. Create an instance **Message List** (e.g. "Messages announcements") or use an existing one; check its **categories**
   (default −1 info grey, 0 on/off green, 1 error red, 2 warning yellow, 3 automation blue, 4 alarm orange).
3. Gateway → *Messages* → switch on **"Write message entry"**.
4. **"Message entry in message list"**: select the list.
5. Map the categories: *info* (default −1), *notice* (default 2), *alert* (default 1).
6. **Display duration (hours)**: default 24; 0 = until confirmed.

**Per announcement:** *Message entry* (always / only notices and alerts / never), *Own message list* (other list than
the gateway), *Line "Notice: …"* (always / only with several notices / never).

**The message** follows the uniform structure `date | time | sender ID | title | description`: sender ID = the
announcement instance, title = name of the announcement, description = the spoken text (with "– Notice: …" for alerts),
category by severity, OK button to confirm.

**Tips:** a *Message Overview* can show the announcements together with other lists (e.g. only categories 1 and 2).
Both display durations apply (gateway expiry and message list display duration) – the shorter one wins. For an own
format use the **message script** of the gateway, e.g.:

```php
<?php
$status = $_IPS['SEVERITY'] === '2' ? ' [ALERT]' : '';
MZ_AddMessage(12345, $_IPS['TITLE'] . $status, $_IPS['TEXT'], $_IPS['SEVERITY'] === '2' ? 1 : -1, time() + 86400, true, (int) $_IPS['INSTANCE']);
```

### 12.2 Modules with the announcement interface

| Module (min. version) | Announces | Alert | Setup |
| --- | --- | --- | --- |
| **Pollen** (1.24) | own allergens today (evening: tomorrow) | high/very high | tick **"My allergens"** (tick again once after updating to 1.24) |
| **Venta Local** (1.17) | refill water, maintenance due, not reachable | water empty / tank full | nothing |
| **Xplora** (1.31) | location of the watch, battery below 20 % | battery below 10 % | location is info |
| **Withings Scale** (1.3) | last measurement (max. 48 h) with change | – | info |
| **Roborock Cloud** (1.23) | errors, consumables, cleaning today | error | nothing |
| **SureFlap Connect** (1.10) | pet inside/outside since, battery, unknown animals | pet outside during curfew/special lock | nothing |

Locations (Xplora) and body values (Withings) are **info** and are not announced with the default "Automatic sources:
only notices and alerts" – add them as block or choose "everything" to hear them. To change order or text, add a source
as block (Search sources → tick) and set position, text and minimum level.

## 13. Variables

| Instance | Ident | Description |
| --- | --- | --- |
| Announcement | Active, Announce, LastText, LastRun, LastSeverity, Next | on/off, button, last text, time, severity 0–2, next time (incl. delay) |
| Announcement | Display, DisplayMessage | HTML tiles for the visualization: name, time stamp, text (16 px, no own scroll bar), music and colored "Notice" line; DisplayMessage shows the message text |
| Gateway | Enabled, LastText, LastRun, Speech | audio main switch, last announcement of all instances, MP3 |

## 14. PHP commands

```php
string INFOA_Run(int $AnnouncementID);          // announce now: "played", "suppressed: …", "no devices"
string INFOA_Preview(int $AnnouncementID);      // text (spoken / message only) without playing
bool   INFOG_Say(int $GatewayID, string $Text); // free text on all active devices
```

## 15. Troubleshooting

| Observation | Cause / remedy |
| --- | --- |
| Message but no audio | Gateway condition not met, quiet time or "Audio on" off – see message log ("audio suppressed (…)") |
| "no devices" | No active device in the group or all "only if on" variables off |
| Sonos silent | Check the address of Symcon (port 3777 reachable), Google key/limit, debug of the gateway |
| Sentence missing | Block inactive, minimum level too high, value too old (air 3 h, ice 1 h) – preview and debug |
| Yesterday value wrong | Variable is no counter in the archive → current value is used |


## Donation

If you like the module and want to say thanks, I'd be happy about a small donation – completely voluntary, with no claim to anything in return or to support.

[☕ Donate via PayPal](https://www.paypal.com/donate/?business=cbeham%40engineeringplatform.at&currency_code=EUR)

## License

Free for private, non-commercial use: [CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/) (attribution, non-commercial, share alike). Commercial use only by arrangement with the author. Versions released before this change remain available under the MIT License.
