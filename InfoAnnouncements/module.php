<?php

declare(strict_types=1);

/**
 * Info Announcement – one scheduled announcement (e.g. morning) assembled from text blocks, variables, scripts and modules
 * with the announcement interface (<PREFIX>_GetAnnouncement), optionally with automatic sources and a bell before.
 * The text is sent to the parent "Info Announcements Gateway", which holds the output devices and the speech synthesis.
 */
class InfoAnnouncement extends IPSModule
{
    private const GATEWAY = '{50DEABB2-DEC7-4478-AEC3-226C5C6C8138}';
    private const DATA_TO_PARENT = '{65909626-05D0-46FB-80BE-CEEBAD772869}';
    // "Warn- und Alarmmeldungen" (WarnHub): official warnings via WHUB_GetActiveWarnings
    private const WARNHUB = '{97621F9C-C61B-4A7F-9B03-C34BC58B04A6}';
    // known modules for prefilling the basic blocks: 1 OpenWeatherMap OneCall, 2 Netatmo device, 3 Smartcar vehicle
    private const MODULE_IDS = [1 => '{99C682F3-C735-9EBD-5F74-B1F19518228B}', 2 => '{1023DB4A-D491-A0D5-17CD-380D3578D0FA}', 3 => '{1E1B7C9A-2D4F-4E8A-9C3B-7F6D5A4E2B10}'];
    private const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    private const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    /**
     * Catalog of known modules without announcement interface: module ID, main variable (ident), ident that must exist
     * (distinguishes e.g. the outdoor module of Netatmo), sentence ({name} = instance, {value} = main variable,
     * {ident:X} = other variable of the instance, {clock:X} = time of a timestamp variable), alert condition, value, reason, minimum level.
     */
    private const CATALOG = [
        ['{1E1B7C9A-2D4F-4E8A-9C3B-7F6D5A4E2B10}', 'BatteryLevel', 'BatteryRange', '{name}: battery {value}, range {ident:BatteryRange}.', 2, '20', 'Battery {name}', 0],
        ['{99C682F3-C735-9EBD-5F74-B1F19518228B}', 'DailyForecastTemperatureMin_00', 'DailyForecastTemperatureMax_00', 'Today between {value} and {ident:DailyForecastTemperatureMax_00}.', 2, '0', 'Frost', 0],
        ['{8072158E-53BF-482A-B925-F4FBE522CEF2}', 'Temperature', 'Conditions', 'Currently {value} outside, {ident:Conditions}.', 2, '-10', 'Cold', 0],
        ['{1023DB4A-D491-A0D5-17CD-380D3578D0FA}', 'Temperature', 'Windchill', 'Outdoor temperature {value}.', 2, '-10', 'Cold', 0],
        ['{9354E28B-4E62-AEE5-8F88-BECA9F3F4F8F}', 'CurrentPrice', '', 'Current electricity price {value}.', 0, '', '', 0],
        ['{257DD4E8-9705-462E-89FC-56D0A1038353}', 'PVF_kWhToday', 'PVF_kWhTomorrow', 'PV forecast today {value}, tomorrow {ident:PVF_kWhTomorrow}.', 0, '', '', 0],
        ['{AE370BEA-2B51-4C64-A147-0CCE3494FE08}', 'sunrise', 'sunset', 'Sunrise {clock:sunrise}, sunset {clock:sunset}.', 0, '', '', 0],
        ['{A84E350B-55B7-2841-A6F1-C0B17FA0C4CD}', 'ErrorCode', 'ErrorText', '{name}: {ident:ErrorText}', 4, '0', 'Wallbox', 2]
    ];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Time', '07:00');
        $this->RegisterPropertyInteger('TimeVariable', 0);
        // basic block: weather tomorrow
        $this->RegisterPropertyInteger('TomorrowMin', 0);
        $this->RegisterPropertyInteger('TomorrowMax', 0);
        $this->RegisterPropertyInteger('TomorrowCondition', 0);
        $this->RegisterPropertyInteger('TomorrowRainProb', 0);
        $this->RegisterPropertyInteger('TomorrowPV', 0);
        $this->RegisterPropertyInteger('Days', 0);
        $this->RegisterPropertyBoolean('Bell', false);
        $this->RegisterPropertyInteger('Group', 0);
        $this->RegisterPropertyInteger('AutoSources', 1);
        $this->RegisterPropertyString('Intro', $this->Translate('Good morning. Today is {weekday}, {date}. {daytype}.'));
        $this->RegisterPropertyString('Outro', '');
        $this->RegisterPropertyString('Blocks', '[]');
        $this->RegisterPropertyInteger('WorkdayVariable', 0);
        $this->RegisterPropertyInteger('MessageList', 0);
        $this->RegisterPropertyInteger('MessageWhen', 0);
        $this->RegisterPropertyInteger('HolidayCountry', 1);
        $this->RegisterPropertyString('ExtraHolidays', '');
        $this->RegisterPropertyString('Vacations', '[]');
        $this->RegisterPropertyInteger('CalendarInstance', 0);
        $this->RegisterPropertyBoolean('CalendarHolidays', false);
        $this->RegisterPropertyString('SpecialDays', '[]');
        $this->RegisterPropertyString('Birthdays', '[]');
        $this->RegisterPropertyString('Countdowns', '[]');
        $this->RegisterPropertyString('RandomTexts', '[]');
        $this->RegisterPropertyString('RandomIntro', '');
        $this->RegisterPropertyBoolean('RandomEnabled', true);
        $this->RegisterPropertyBoolean('RandomBuiltin', false);
        $this->RegisterPropertyBoolean('RandomPerDay', true);
        $this->RegisterPropertyBoolean('WisdomEnabled', false);
        $this->RegisterPropertyBoolean('WisdomBuiltin', true);
        $this->RegisterPropertyString('WisdomIntro', $this->Translate('The wisdom of the day:'));
        $this->RegisterPropertyString('WisdomTexts', '[]');
        $this->RegisterPropertyInteger('NoticeLine', 1);
        // basic blocks: weather, electricity, PV, water, e-cars (variables of the own installation)
        $this->RegisterPropertyInteger('BaseTemperature', 0);
        $this->RegisterPropertyInteger('BaseCondition', 0);
        $this->RegisterPropertyInteger('BaseTempMin', 0);
        $this->RegisterPropertyInteger('BaseTempMax', 0);
        $this->RegisterPropertyFloat('BaseColdBelow', -10);
        $this->RegisterPropertyFloat('BaseHotAbove', 35);
        $this->RegisterPropertyInteger('BaseGrid', 0);
        $this->RegisterPropertyFloat('BaseGridLimit', 0);
        $this->RegisterPropertyInteger('BaseGridDetail', 0);
        $this->RegisterPropertyInteger('BaseFeedIn', 0);
        $this->RegisterPropertyInteger('BasePV', 0);
        $this->RegisterPropertyInteger('BaseWater', 0);
        $this->RegisterPropertyInteger('BaseWaterUnit', 0);
        $this->RegisterPropertyFloat('BaseWaterLimit', 0);
        $this->RegisterPropertyInteger('BasePresence', 0);
        $this->RegisterPropertyFloat('BaseWaterLimitAbsent', 0);
        $this->RegisterPropertyString('BaseCars', '[]');
        // air quality indoors (rooms with CO2/VOC) and fine dust outdoors
        $this->RegisterPropertyString('AirRooms', '[]');
        $this->RegisterPropertyInteger('AirCO2Notice', 1000);
        $this->RegisterPropertyInteger('AirCO2Alert', 1400);
        $this->RegisterPropertyInteger('AirVOCNotice', 400);
        $this->RegisterPropertyInteger('AirVOCAlert', 600);
        $this->RegisterPropertyBoolean('AirSayGood', true);
        $this->RegisterPropertyInteger('DustVariable', 0);
        $this->RegisterPropertyFloat('DustAlert', 25);
        // ice warning (uses outdoor temperature, lowest temperature today and condition of the basic blocks)
        $this->RegisterPropertyBoolean('IceEnabled', false);
        $this->RegisterPropertyInteger('IceHumidity', 0);
        $this->RegisterPropertyInteger('IceRain', 0);
        $this->RegisterPropertyInteger('IceSnow', 0);
        $this->RegisterPropertyInteger('IceRainToday', 0);
        $this->RegisterPropertyInteger('IceSnowToday', 0);
        $this->RegisterPropertyInteger('IceTempMinTomorrow', 0);
        $this->RegisterPropertyInteger('IceRainProbTomorrow', 0);
        // delay on days off
        $this->RegisterPropertyInteger('DelayOffDays', 0);
        $this->RegisterPropertyBoolean('DelayVacation', false);
        $this->RegisterPropertyInteger('DelaySwitch', 0);
        $this->RegisterPropertyInteger('DelayMinutesVariable', 0);
        $this->RegisterAttributeInteger('DelayedUntil', 0);
        // birthdays from the calendar
        $this->RegisterPropertyString('BirthdayKeyword', '');
        $this->RegisterPropertyInteger('BirthdayTextVariable', 0);
        $this->RegisterPropertyString('BirthdaySound', '');
        $this->RegisterAttributeString('RandomState', '{}');

        $this->RegisterAttributeInteger('Fired', 0);
        $this->RegisterTimer('Schedule', 0, 'INFOA_Schedule($_IPS[\'TARGET\']);');

        $this->ConnectParent(self::GATEWAY);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        if (!IPS_VariableProfileExists('INFOA.Announce')) {
            IPS_CreateVariableProfile('INFOA.Announce', VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileIcon('INFOA.Announce', 'Speaker');
            IPS_SetVariableProfileAssociation('INFOA.Announce', 1, $this->Translate('Announce now'), '', -1);
        }
        $this->RegisterVariableBoolean('Active', $this->Translate('Active'), '~Switch', 1);
        $this->EnableAction('Active');
        $this->RegisterVariableInteger('Announce', $this->Translate('Announce'), 'INFOA.Announce', 2);
        $this->EnableAction('Announce');
        $this->RegisterVariableString('LastText', $this->Translate('Last announcement'), '', 3);
        $this->RegisterVariableInteger('LastRun', $this->Translate('Last announcement at'), '~UnixTimestamp', 4);
        $this->RegisterVariableInteger('LastSeverity', $this->Translate('Last severity (0 info, 1 notice, 2 alert)'), '', 5);
        $this->RegisterVariableString('Next', $this->Translate('Next announcement'), '', 6);
        $this->RegisterVariableString('Display', $this->Translate('Display spoken text'), '~HTMLBox', 7);
        $this->RegisterVariableString('DisplayMessage', $this->Translate('Display message'), '~HTMLBox', 8);

        foreach ($this->GetMessageList() as $sender => $messages) {
            foreach ($messages as $message) {
                if ($message === VM_UPDATE) {
                    $this->UnregisterMessage($sender, VM_UPDATE);
                }
            }
        }
        $timeVariable = $this->ReadPropertyInteger('TimeVariable');
        if ($timeVariable > 0 && IPS_VariableExists($timeVariable)) {
            $this->RegisterMessage($timeVariable, VM_UPDATE);
        }
        foreach ($this->GetReferenceList() as $reference) {
            $this->UnregisterReference($reference);
        }
        $ids = array_merge(
            [$timeVariable, $this->ReadPropertyInteger('DelayMinutesVariable'), $this->ReadPropertyInteger('DelaySwitch')],
            [$this->ReadPropertyInteger('WorkdayVariable'), $this->ReadPropertyInteger('MessageList'), $this->ReadPropertyInteger('CalendarInstance')],
            $this->BaseVariables()
        );
        foreach (json_decode($this->ReadPropertyString('Vacations'), true) ?: [] as $row) {
            $ids[] = (int) ($row['VariableID'] ?? 0);
        }
        foreach ($this->BlockRows() as $row) {
            $ids[] = (int) ($row['ObjectID'] ?? 0);
        }
        foreach (array_unique(array_filter($ids, fn ($id) => $id > 0 && IPS_ObjectExists($id))) as $id) {
            $this->RegisterReference($id);
        }
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        if (IPS_GetInstance($this->InstanceID)['ConnectionID'] === 0) {
            $this->ConnectParent(self::GATEWAY);
            // instances created by script: connect to an existing gateway
            $gateways = IPS_GetInstanceListByModuleID(self::GATEWAY);
            if (IPS_GetInstance($this->InstanceID)['ConnectionID'] === 0 && $gateways !== []) {
                IPS_ConnectInstance($this->InstanceID, $gateways[0]);
            }
        }
        if (IPS_GetVariable($this->GetIDForIdent('Active'))['VariableUpdated'] === 0) {
            $this->SetValue('Active', true);
        }
        $this->Schedule();
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data): void
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->UnregisterMessage(0, IPS_KERNELSTARTED);
            $this->ApplyChanges();
        } elseif ($Message === VM_UPDATE && $SenderID === $this->ReadPropertyInteger('TimeVariable')) {
            $this->Schedule();
        }
    }

    public function RequestAction($Ident, $Value): void
    {
        switch ($Ident) {
            case 'Active':
                $this->SetValue('Active', (bool) $Value);
                $this->Schedule();
                break;
            case 'Announce':
                $this->Run();
                break;
            case 'PrefillBase':
                $this->PrefillBase();
                break;
            case 'SearchSources':
                $this->UpdateFormField('Blocks', 'values', json_encode($this->SourceRows()));
                break;
            case 'Preview':
                $this->UpdateFormField('PreviewText', 'caption', $this->PreviewCaption());
                $this->UpdateFormField('PreviewText', 'visible', true);
                break;
            default:
                throw new Exception('Invalid ident');
        }
    }

    public function ReceiveData($JSONString): string
    {
        return '';
    }

    /** Timer: runs the announcement when it is due and sets the timer to the next time. */
    public function Schedule(): void
    {
        $now = time();
        // delayed announcement (weekend, public holiday, school holidays) is due
        $delayed = $this->ReadAttributeInteger('DelayedUntil');
        if ($delayed > 0 && $delayed <= $now) {
            $this->WriteAttributeInteger('DelayedUntil', 0);
            $this->Run();
            $delayed = 0;
        }
        $due = $this->DueTime($now - 90);
        if ($due !== null && $due <= $now && $this->ReadAttributeInteger('Fired') < $due) {
            $this->WriteAttributeInteger('Fired', $due);
            $delay = $this->OffDayDelay();
            if ($delay > 0) {
                $delayed = $due + $delay * 60;
                $this->WriteAttributeInteger('DelayedUntil', $delayed);
            } else {
                $this->Run();
            }
        }
        $next = $this->DueTime(time() + 1);
        if ($delayed > time() && ($next === null || $delayed < $next)) {
            $next = $delayed;
        }
        $this->SetTimerInterval('Schedule', $next === null ? 0 : max(1000, ($next - time()) * 1000 + 500));
        $shown = $next;
        if ($next !== null && $next !== $delayed && ($minutes = $this->OffDayMinutesFor($next)) > 0) {
            $shown = $next + $minutes * 60;
        }
        $text = $shown === null ? '-' : $this->Translate(self::WEEKDAYS[(int) date('w', $shown)]) . ' ' . date('d.m. H:i', $shown);
        if (@$this->GetIDForIdent('Next') && $this->GetValue('Next') !== $text) {
            $this->SetValue('Next', $text);
        }
    }

    /** Announcement now (also when switched off). Returns the result of the gateway, e.g. "played" or "suppressed: …". */
    public function Run(): string
    {
        $result = $this->Compose();
        $this->SetValue('LastText', $result['message']);
        $this->SetValue('LastRun', time());
        $this->SetValue('LastSeverity', $result['severity']);
        $this->SetValue('Display', $this->DisplayHTML($result, true));
        $this->SetValue('DisplayMessage', $this->DisplayHTML($result, true));
        if (!$this->HasActiveParent()) {
            $this->LogMessage($this->Translate('No active gateway connected'), KL_WARNING);
            return 'no gateway';
        }
        $payload = ['name' => IPS_GetName($this->InstanceID), 'speech' => $result['speech'], 'parts' => $result['parts'], 'message' => $result['message'],
            'severity'     => $result['severity'], 'reasons' => $result['reasons'], 'bell' => $this->ReadPropertyBoolean('Bell'),
            'group'        => $this->ReadPropertyInteger('Group'), 'sender' => $this->InstanceID,
            'messageList'  => $this->ReadPropertyInteger('MessageList'), 'messageWhen' => $this->ReadPropertyInteger('MessageWhen'),
            'sounds'       => $result['sounds']];
        $answer = (string) $this->SendDataToParent(json_encode(['DataID' => self::DATA_TO_PARENT, 'Action' => 'Deliver', 'Payload' => $payload]));
        $this->SendDebug('Run', $answer . ' | ' . $result['message'], 0);
        return $answer;
    }

    /** Text of the announcement without playing it (for tests): what is spoken and what is only in the message. */
    public function Preview(): string
    {
        return $this->PreviewCaption();
    }

    /** Expected delay in minutes for the day of $time (school holidays only known for today). */
    private function OffDayMinutesFor(int $time): int
    {
        $minutes = $this->ReadPropertyInteger('DelayOffDays');
        $minutesVariable = $this->ReadPropertyInteger('DelayMinutesVariable');
        if ($minutesVariable > 0 && IPS_VariableExists($minutesVariable)) {
            $minutes = (int) GetValue($minutesVariable);
        }
        $switch = $this->ReadPropertyInteger('DelaySwitch');
        if ($minutes <= 0 || ($switch > 0 && IPS_VariableExists($switch) && !GetValue($switch))) {
            return 0;
        }
        $vacation = $this->ReadPropertyBoolean('DelayVacation') && date('Y-m-d', $time) === date('Y-m-d') && $this->SchoolHolidays() !== '';
        return !$this->IsWorkday($time) || $vacation ? $minutes : 0;
    }

    /**
     * Readable HTML for a tile: name, time stamp, text in paragraphs; the message variant with the "Notice" line in color
     * (orange for alerts) – fixed, large font sizes for tiles, colors follow the visualization.
     */
    private function DisplayHTML(array $result, bool $message): string
    {
        $e = fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $colors = ['#8a96a3', '#f1c40f', '#f39c12'];
        $color = $colors[max(0, min(2, (int) $result['severity']))];
        $parts = ['<p style="margin:0 0 6px 0">' . implode(' ', array_map($e, $result['parts'])) . '</p>'];
        if ($result['sounds'] !== []) {
            $parts[] = '<p style="margin:0 0 6px 0;opacity:.7">♪ ' . $e(implode(', ', array_map('basename', $result['sounds']))) . '</p>';
        }
        $notice = '';
        if ($message && $result['reasons'] !== []) {
            $notice = '<div style="margin-top:.5em;padding:.35em .6em;border-left:4px solid ' . $color . ';background:rgba(243,156,18,.12);font-weight:600">'
                . $e($this->Translate('Notice') . ': ' . implode(', ', $result['reasons'])) . '</div>';
        }
        return '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.45;padding:2px 4px;overflow:hidden">'
            . '<div style="display:flex;align-items:center;gap:.5em;margin-bottom:4px">'
            . '<span style="width:12px;height:12px;flex:none;border-radius:50%;background:' . $color . ';display:inline-block"></span>'
            . '<b style="font-size:20px">' . $e(IPS_GetName($this->InstanceID)) . '</b>'
            . '<span style="opacity:.7;font-size:14px;margin-left:auto">' . $e($this->Translate('As of') . ' ' . date('d.m.Y H:i')) . '</span></div>'
            . implode('', $parts) . $notice . '</div>';
    }

    /**
     * Delay in minutes for today: on weekends and public holidays (optionally also during school holidays) if a delay is set
     * and the optional switch variable is on. 0 = no delay.
     */
    private function OffDayDelay(): int
    {
        $minutes = $this->ReadPropertyInteger('DelayOffDays');
        $minutesVariable = $this->ReadPropertyInteger('DelayMinutesVariable');
        if ($minutesVariable > 0 && IPS_VariableExists($minutesVariable)) {
            $minutes = (int) GetValue($minutesVariable);
        }
        $switch = $this->ReadPropertyInteger('DelaySwitch');
        if ($minutes <= 0 || ($switch > 0 && IPS_VariableExists($switch) && !GetValue($switch))) {
            return 0;
        }
        $off = !$this->IsWorkday(time()) || ($this->ReadPropertyBoolean('DelayVacation') && $this->SchoolHolidays() !== '');
        return $off ? $minutes : 0;
    }

    private function PreviewCaption(): string
    {
        $result = $this->Compose();
        if ($result['speech'] === '' && $result['sounds'] === []) {
            return $this->Translate('(empty)');
        }
        $caption = $this->Translate('Spoken') . ': ' . $result['speech'];
        if ($result['sounds'] !== []) {
            $caption .= "\n" . $this->Translate('Then played') . ': ' . implode(', ', array_map('basename', $result['sounds']));
        }
        $extra = trim(mb_substr($result['message'], mb_strlen($result['speech'])));
        if ($extra !== '') {
            $caption .= "\n" . $this->Translate('Only in the message') . ': ' . $extra;
        }
        return $caption;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Composition
    // ---------------------------------------------------------------------------------------------------------------

    /** Texts of intro, active blocks, automatic sources and outro: speech, parts, message (with "Notice:" line), severity, reasons. */
    private function Compose(): array
    {
        $context = $this->Context($this->TimeOfDay());
        $blocks = array_values(array_filter($this->BlockRows(), fn ($b) => !empty($b['Active'])));
        usort($blocks, fn ($a, $b) => (int) ($a['Position'] ?? 0) <=> (int) ($b['Position'] ?? 0));
        // basic blocks (weather, electricity, PV, water, e-car) come first
        array_unshift($blocks, ['ObjectID' => -1, 'MinSeverity' => 0]);
        $auto = $this->ReadPropertyInteger('AutoSources');
        if ($auto > 0) {
            $used = array_merge(array_map(fn ($b) => (int) ($b['ObjectID'] ?? 0), $this->BlockRows()), $this->BaseVariables());
            foreach ($this->DiscoveredSources(false) as $source) {
                if (!in_array($source['ObjectID'], $used, true)) {
                    $source['MinSeverity'] = max((int) $source['MinSeverity'], $auto === 1 ? 1 : 0);
                    $blocks[] = $source;
                }
            }
        }
        $texts = [];
        $severity = 0;
        $reasons = [];
        $intro = $this->Clean($this->Fill($this->ReadPropertyString('Intro')));
        if ($intro !== '') {
            $texts[] = $intro;
        }
        $days = $this->DayItems(time());
        foreach ($days['texts'] as $text) {
            $texts[] = $this->Clean($text);
        }
        foreach ($blocks as $block) {
            foreach ($this->BlockItems($block, $context) as $item) {
                $text = $this->Clean((string) ($item['text'] ?? ''));
                $level = max(0, min(2, (int) ($item['severity'] ?? 0)));
                if ($text === '' || $level < (int) ($block['MinSeverity'] ?? 0)) {
                    continue;
                }
                $texts[] = $text;
                $severity = max($severity, $level);
                if ($level === 2) {
                    $reason = trim((string) ($item['reason'] ?? ''));
                    $reasons[] = $reason !== '' ? $reason : mb_substr($text, 0, 40);
                }
            }
        }
        // Text of a special day instead of the random text, otherwise the random text of today (e.g. a poem)
        $wisdom = $this->WisdomText();
        if ($wisdom !== '') {
            $texts[] = $this->Clean($wisdom);
        }
        $closing = $days['closing'] !== '' ? $days['closing'] : $this->RandomText();
        if ($closing !== '') {
            $texts[] = $this->Clean($closing);
        }
        $outro = $this->Clean($this->Fill($this->ReadPropertyString('Outro')));
        if ($outro !== '') {
            $texts[] = $outro;
        }
        $reasons = array_values(array_unique($reasons));
        $message = implode(' ', $texts);
        $line = $this->ReadPropertyInteger('NoticeLine');
        if ($reasons !== [] && ($line === 0 || ($line === 1 && count($reasons) > 1))) {
            $message .= "\n" . $this->Translate('Notice') . ': ' . implode(', ', $reasons);
        }
        return ['speech' => implode(' ', $texts), 'parts' => $texts, 'message' => $message, 'severity' => $severity, 'reasons' => $reasons,
            'sounds'     => $days['sounds']];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Basic blocks: weather, electricity, PV, water, e-cars
    // ---------------------------------------------------------------------------------------------------------------

    /** Sentences of the basic blocks in the order weather, electricity, PV, water, e-cars (only configured ones). */
    private function BaseItems(): array
    {
        $items = [];
        $num = fn (float $value, int $digits = 0): string => number_format($value, $digits, $this->Translate('.'), '');
        $var = fn (string $property): int => ($id = $this->ReadPropertyInteger($property)) > 0 && IPS_VariableExists($id) ? $id : 0;

        // weather
        if ($id = $var('BaseTemperature')) {
            $value = (float) GetValue($id);
            $text = sprintf($this->Translate('Outdoor temperature %s'), trim(GetValueFormatted($id)));
            if ($condition = $var('BaseCondition')) {
                $text .= ', ' . mb_strtolower(mb_substr(trim(GetValueFormatted($condition)), 0, 1)) . mb_substr(trim(GetValueFormatted($condition)), 1);
            }
            $cold = $this->ReadPropertyFloat('BaseColdBelow');
            $hot = $this->ReadPropertyFloat('BaseHotAbove');
            $alert = $value < $cold || $value > $hot;
            $items[] = ['text' => $text . '.', 'severity' => $alert ? 2 : 0, 'reason' => sprintf($this->Translate('Temperature %s'), trim(GetValueFormatted($id)))];
        }
        if (($min = $var('BaseTempMin')) && ($max = $var('BaseTempMax'))) {
            $items[] = ['text' => sprintf($this->Translate('Today between %s and %s.'), trim(GetValueFormatted($min)), trim(GetValueFormatted($max))), 'severity' => 0];
        }

        if ($this->ReadPropertyBoolean('IceEnabled')) {
            $ice = $this->IceRating();
            if ($ice['level'] > 0) {
                $items[] = ['text' => $ice['text'], 'severity' => $ice['level'] >= 2 ? 2 : 1, 'reason' => $this->Translate('Slippery roads')];
            }
            $this->SendDebug('Ice', $ice['level'] . ' | ' . $ice['why'], 0);
        }

        // weather tomorrow
        if (($min = $var('TomorrowMin')) && ($max = $var('TomorrowMax'))) {
            $text = $this->Translate('The forecast for tomorrow');
            if ($condition = $var('TomorrowCondition')) {
                $text .= ': ' . mb_strtolower(mb_substr(trim(GetValueFormatted($condition)), 0, 1)) . mb_substr(trim(GetValueFormatted($condition)), 1);
            }
            $text .= ', ' . sprintf($this->Translate('between %s and %s'), trim(GetValueFormatted($min)), trim(GetValueFormatted($max)));
            if (($rain = $var('TomorrowRainProb')) && ($p = (float) GetValue($rain)) >= ($p <= 1 ? 0.4 : 40)) {
                $text .= ', ' . sprintf($this->Translate('probability of rain %d percent'), (int) round($p <= 1 ? $p * 100 : $p));
            }
            $items[] = ['text' => $text . '.', 'severity' => 0];
        }
        if ($id = $var('TomorrowPV')) {
            $items[] = ['text' => sprintf($this->Translate('The expected PV yield for tomorrow is about %s.'), trim(GetValueFormatted($id))), 'severity' => 0];
        }

        // electricity: grid supply (alert above the limit), feed-in
        if ($id = $var('BaseGrid')) {
            $kwh = round($this->YesterdayValue($id));
            $limit = $this->ReadPropertyFloat('BaseGridLimit');
            $items[] = $kwh > 0
                ? ['text'    => sprintf($this->Translate('Electricity from the grid yesterday %s kilowatt hours.'), $num($kwh)), 'severity' => $limit > 0 && $kwh > $limit ? 2 : 0,
                    'reason' => sprintf($this->Translate('Grid supply %s kWh'), $num($kwh)) . $this->GridDetail()]
                : ['text' => $this->Translate('No electricity from the grid yesterday.'), 'severity' => 0];
        }
        if ($id = $var('BaseFeedIn')) {
            $kwh = round($this->YesterdayValue($id));
            $items[] = ['text' => $kwh > 0 ? sprintf($this->Translate('Fed into the grid yesterday %s kilowatt hours.'), $num($kwh)) : $this->Translate('Nothing fed into the grid yesterday.'), 'severity' => 0];
        }
        if ($id = $var('BasePV')) {
            $kwh = round($this->YesterdayValue($id));
            $items[] = ['text' => $kwh > 0 ? sprintf($this->Translate('The PV system produced %s kilowatt hours yesterday.'), $num($kwh)) : $this->Translate('The PV system produced no electricity yesterday.'), 'severity' => 0];
        }

        // water: limit, lower limit if nobody was at home (presence < 4 h yesterday, e.g. leak)
        if ($id = $var('BaseWater')) {
            $liter = $this->YesterdayValue($id) * ($this->ReadPropertyInteger('BaseWaterUnit') === 1 ? 1000 : 1);
            $limit = $this->ReadPropertyFloat('BaseWaterLimit');
            $absent = false;
            if (($presence = $var('BasePresence')) && $this->ReadPropertyFloat('BaseWaterLimitAbsent') > 0) {
                $hours = $this->HoursOnYesterday($presence);
                if ($hours !== null && $hours < 4) {
                    $absent = true;
                    $limit = $this->ReadPropertyFloat('BaseWaterLimitAbsent');
                }
            }
            $items[] = ['text' => sprintf($this->Translate('Water consumption yesterday %s liters.'), $num($liter)), 'severity' => $limit > 0 && $liter > $limit ? 2 : 0,
                'reason'       => sprintf($this->Translate($absent ? 'Water %s l although nobody was at home' : 'Water %s l'), $num($liter))];
        }

        // air quality indoors and fine dust outdoors
        foreach ($this->AirItems() as $item) {
            $items[] = $item;
        }

        // e-cars
        foreach (json_decode($this->ReadPropertyString('BaseCars'), true) ?: [] as $car) {
            $soc = (int) ($car['SocVariable'] ?? 0);
            if (empty($car['Active']) || $soc <= 0 || !IPS_VariableExists($soc)) {
                continue;
            }
            $name = trim((string) ($car['Name'] ?? '')) ?: IPS_GetName(IPS_GetParent($soc));
            $percent = (float) GetValue($soc);
            $text = sprintf($this->Translate('%s: battery %s percent'), $name, $num($percent));
            $range = (int) ($car['RangeVariable'] ?? 0);
            if ($range > 0 && IPS_VariableExists($range)) {
                $text .= ', ' . sprintf($this->Translate('range %s'), trim(GetValueFormatted($range)));
            }
            $charging = (int) ($car['ChargingVariable'] ?? 0);
            if ($charging > 0 && IPS_VariableExists($charging) && GetValue($charging)) {
                $text .= ', ' . $this->Translate('charging');
            }
            $below = (float) ($car['AlertBelow'] ?? 0);
            $items[] = ['text' => $text . '.', 'severity' => $below > 0 && $percent < $below ? 2 : 0, 'reason' => sprintf($this->Translate('Battery %s'), $name)];
        }
        return $items;
    }

    /**
     * Air quality: rooms above the CO2/VOC limits ("Please air: children's room (CO2 1450 ppm)"), otherwise "good";
     * fine dust outdoors (numeric value with limit, or text of a variable).
     */
    private function AirItems(): array
    {
        $items = [];
        $bad = [];
        $level = 0;
        $rooms = 0;
        foreach (json_decode($this->ReadPropertyString('AirRooms'), true) ?: [] as $room) {
            if (empty($room['Active'])) {
                continue;
            }
            $rooms++;
            $name = trim((string) ($room['Name'] ?? ''));
            foreach ([['CO2Variable', 'AirCO2Notice', 'AirCO2Alert', 'CO2 %d ppm', 'CO2Notice', 'CO2Alert'], ['VOCVariable', 'AirVOCNotice', 'AirVOCAlert', 'VOC %d', 'VOCNotice', 'VOCAlert']] as [$field, $notice, $alert, $format, $ownNotice, $ownAlert]) {
                $id = (int) ($room[$field] ?? 0);
                if ($id <= 0 || !IPS_VariableExists($id) || time() - IPS_GetVariable($id)['VariableUpdated'] > 3 * 3600) {
                    continue;
                }
                $value = (float) GetValue($id);
                $alertLimit = (int) ($room[$ownAlert] ?? 0) > 0 ? (int) $room[$ownAlert] : $this->ReadPropertyInteger($alert);
                $noticeLimit = (int) ($room[$ownNotice] ?? 0) > 0 ? (int) $room[$ownNotice] : $this->ReadPropertyInteger($notice);
                if ($value > $alertLimit) {
                    $level = 2;
                } elseif ($value > $noticeLimit) {
                    $level = max($level, 1);
                } else {
                    continue;
                }
                $bad[] = $name . ' (' . sprintf($this->Translate($format), (int) round($value)) . ')';
            }
        }
        if ($bad !== []) {
            $items[] = ['text' => sprintf($this->Translate('Please air the rooms: %s.'), implode(', ', $bad)), 'severity' => $level, 'reason' => $this->Translate('Air quality indoors')];
        } elseif ($rooms > 0 && $this->ReadPropertyBoolean('AirSayGood')) {
            $items[] = ['text' => $this->Translate('The air quality in the house is good.'), 'severity' => 0];
        }
        $dust = $this->ReadPropertyInteger('DustVariable');
        if ($dust > 0 && IPS_VariableExists($dust)) {
            $value = GetValue($dust);
            if (is_string($value)) {
                if (trim($value) !== '') {
                    $alert = preg_match('/bedenklich|hoch|extrem|schlecht|unhealthy|high|bad/iu', $value) === 1;
                    $items[] = ['text' => $value, 'severity' => $alert ? 2 : 0, 'reason' => $this->Translate('Fine dust outdoors')];
                }
            } else {
                $limit = $this->ReadPropertyFloat('DustAlert');
                $items[] = ['text' => sprintf($this->Translate('Fine dust outdoors %s.'), trim(GetValueFormatted($dust))), 'severity' => $limit > 0 && (float) $value > $limit ? 2 : 0,
                    'reason'       => $this->Translate('Fine dust outdoors')];
            }
        }
        return $items;
    }

    /**
     * Ice rating 0–3 with text (improved version of the former script logic):
     * 3 precipitation on frozen ground or at frost, freezing rain, official ice warning "Severe";
     * 2 official ice/snow warning, refreezing wetness (rain within 6 h, ≤ 0.5 °C), hoar frost (≤ 0 °C, dew point spread ≤ 1.5 K);
     * 1 possible today (≤ 3 °C, lowest temperature ≤ 1 °C, precipitation expected or humidity ≥ 90 %) or – for evening
     *   announcements – possible in the night (lowest temperature tomorrow ≤ 0 °C and precipitation probability ≥ 50 %).
     * Sensor values older than one hour (forecasts six hours) are ignored.
     */
    private function IceRating(): array
    {
        $fresh = function (string $property, int $maxAge = 3600): ?float
        {
            $id = $this->ReadPropertyInteger($property);
            if ($id <= 0 || !IPS_VariableExists($id) || time() - IPS_GetVariable($id)['VariableUpdated'] > $maxAge) {
                return null;
            }
            return (float) GetValue($id);
        };
        $t = $fresh('BaseTemperature');
        if ($t === null) {
            return ['level' => 0, 'text' => '', 'why' => 'no current outdoor temperature'];
        }
        $temperature = $this->ReadPropertyInteger('BaseTemperature');
        $minLast12 = $t;
        foreach ($this->Logged($temperature, 12 * 3600) as $value) {
            $minLast12 = min($minLast12, (float) $value['Value']);
        }
        $rainId = $this->ReadPropertyInteger('IceRain');
        $rainNow = $rainId > 0 && IPS_VariableExists($rainId) && (float) GetValue($rainId) > 0;
        $rainAgo = $rainNow ? 0.0 : null;
        foreach ($this->Logged($rainId, 6 * 3600) as $value) {
            if ((float) $value['Value'] > 0) {
                $hours = (time() - (int) $value['TimeStamp']) / 3600;
                $rainAgo = $rainAgo === null ? $hours : min($rainAgo, $hours);
            }
        }
        $snowNow = ($fresh('IceSnow', 3 * 3600) ?? 0.0) > 0;
        $humidity = $fresh('IceHumidity', 2 * 3600);
        $spread = null;
        if ($humidity !== null && $humidity > 0 && $humidity <= 100) {
            $g = log($humidity / 100) + (17.62 * $t) / (243.12 + $t);
            $spread = $t - 243.12 * $g / (17.62 - $g);
        }
        $minToday = $fresh('BaseTempMin', 6 * 3600);
        $rainToday = $fresh('IceRainToday', 6 * 3600) ?? 0.0;
        $snowToday = $fresh('IceSnowToday', 6 * 3600) ?? 0.0;
        $conditionId = $this->ReadPropertyInteger('BaseCondition');
        $condition = $conditionId > 0 && IPS_VariableExists($conditionId) ? (string) GetValueFormatted($conditionId) : '';
        $warnIce = '';
        $warnSnow = false;
        foreach (IPS_GetInstanceListByModuleID(self::WARNHUB) as $hub) {
            if (!function_exists('WHUB_GetActiveWarnings')) {
                break;
            }
            foreach ((json_decode((string) @WHUB_GetActiveWarnings($hub), true)['warnings'] ?? []) as $warning) {
                $event = (string) ($warning['event'] ?? '');
                if (preg_match('/glatt|glätte|eisregen|ice|freezing/iu', $event)) {
                    $warnIce = ($warnIce === 'Severe' || in_array((string) ($warning['severity'] ?? ''), ['Severe', 'Extreme'], true)) ? 'Severe' : 'Moderate';
                } elseif (preg_match('/schnee|snow/iu', $event)) {
                    $warnSnow = true;
                }
            }
        }
        $why = sprintf(
            'T=%.1f Tmin12h=%.1f rain=%s rainAgo=%s snow=%s RH=%s spread=%s TminToday=%s rainToday=%.1f snowToday=%.1f cond=%s warn=%s%s',
            $t,
            $minLast12,
            $rainNow ? 'yes' : 'no',
            $rainAgo === null ? '-' : number_format($rainAgo, 1),
            $snowNow ? 'yes' : 'no',
            $humidity === null ? '-' : (string) round($humidity),
            $spread === null ? '-' : number_format($spread, 1),
            $minToday === null ? '-' : number_format($minToday, 1),
            $rainToday,
            $snowToday,
            $condition,
            $warnIce ?: '-',
            $warnSnow ? '+snow' : ''
        );
        $frozen = $minLast12 <= 0.0;
        $precipitation = $rainNow || $snowNow;
        $rate = fn (int $level, string $text): array => ['level' => $level, 'text' => $this->Translate($text), 'why' => $why];
        if ($warnIce === 'Severe') {
            return $rate(3, 'Attention, official ice warning! Please only drive if necessary.');
        }
        if ($t <= 1.5 && preg_match('/eisregen|gefrierend|freezing/iu', $condition)) {
            return $rate(3, 'Attention, black ice due to freezing rain.');
        }
        if ($precipitation && $t <= 1.0 && ($frozen || $t <= 0.0)) {
            return $snowNow || $t <= -1.0 ? $rate(3, 'Attention, it is snowing with frost, roads and paths are slippery.') : $rate(3, 'Attention, black ice! Rain is falling on frozen ground.');
        }
        if ($warnIce !== '') {
            return $rate(2, 'Attention, official ice warning for our region.');
        }
        if ($warnSnow && $t <= 1.0) {
            return $rate(2, 'Attention, official snow warning, it may become slippery.');
        }
        if ($rainAgo !== null && $t <= 0.5) {
            return $rate(2, 'Attention, risk of slippery roads due to refreezing wetness.');
        }
        if ($t <= 0.0 && $spread !== null && $spread <= 1.5) {
            return $rate(2, 'Attention, risk of slippery roads due to hoar frost.');
        }
        $coldToday = $minToday !== null ? $minToday <= 1.0 : $t <= 1.0;
        if ($t <= 3.0 && $coldToday && ($rainToday >= 0.5 || $snowToday > 0.0 || ($humidity !== null && $humidity >= 90))) {
            return $rate(1, 'It may become slippery in places today.');
        }
        $minTomorrow = $fresh('IceTempMinTomorrow', 6 * 3600);
        $probability = $fresh('IceRainProbTomorrow', 6 * 3600);
        if ($this->Context($this->TimeOfDay()) === 'evening' && $minTomorrow !== null && $minTomorrow <= 0.0
            && $probability !== null && $probability >= ($probability <= 1 ? 0.5 : 50)) {
            return $rate(1, 'It may become slippery during the night.');
        }
        return ['level' => 0, 'text' => '', 'why' => $why];
    }

    /** Logged values of a variable during the last $seconds (empty if not logged). */
    private function Logged(int $id, int $seconds): array
    {
        $archive = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}')[0] ?? 0;
        if ($id <= 0 || $archive <= 0 || !IPS_VariableExists($id) || !function_exists('AC_GetLoggedValues') || !@AC_GetLoggingStatus($archive, $id)) {
            return [];
        }
        $values = @AC_GetLoggedValues($archive, $id, time() - $seconds, time(), 0);
        return is_array($values) ? $values : [];
    }

    /** Addition to the reason of a high grid supply, e.g. the main consumers from an analysis variable (only if updated today). */
    private function GridDetail(): string
    {
        $id = $this->ReadPropertyInteger('BaseGridDetail');
        if ($id <= 0 || !IPS_VariableExists($id) || IPS_GetVariable($id)['VariableUpdated'] < strtotime('today')) {
            return '';
        }
        $text = trim((string) GetValueFormatted($id));
        return $text === '' ? '' : ' (' . $text . ')';
    }

    /** Variables of the basic blocks (not asked again as automatic source). */
    private function BaseVariables(): array
    {
        $ids = [];
        foreach (['BaseTemperature', 'BaseCondition', 'BaseTempMin', 'BaseTempMax', 'BaseGrid', 'BaseGridDetail', 'BaseFeedIn', 'BasePV', 'BaseWater', 'BasePresence',
            'TomorrowMin', 'TomorrowMax', 'TomorrowCondition', 'TomorrowRainProb', 'TomorrowPV'] as $property) {
            $ids[] = $this->ReadPropertyInteger($property);
        }
        foreach (json_decode($this->ReadPropertyString('BaseCars'), true) ?: [] as $car) {
            $ids[] = (int) ($car['SocVariable'] ?? 0);
            $ids[] = (int) ($car['RangeVariable'] ?? 0);
        }
        foreach (json_decode($this->ReadPropertyString('AirRooms'), true) ?: [] as $room) {
            $ids[] = (int) ($room['CO2Variable'] ?? 0);
            $ids[] = (int) ($room['VOCVariable'] ?? 0);
        }
        foreach (['DustVariable', 'IceHumidity', 'IceRain', 'IceSnow', 'IceRainToday', 'IceSnowToday', 'IceTempMinTomorrow', 'IceRainProbTomorrow',
            'DelaySwitch', 'DelayMinutesVariable', 'BirthdayTextVariable'] as $property) {
            $ids[] = $this->ReadPropertyInteger($property);
        }
        return array_values(array_filter($ids, fn ($id) => $id > 0));
    }

    /** Value of yesterday: from the archive if the variable is logged as counter, otherwise the current value (e.g. a "yesterday" variable). */
    private function YesterdayValue(int $id): float
    {
        $archive = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}')[0] ?? 0;
        if ($archive > 0 && function_exists('AC_GetLoggingStatus') && @AC_GetLoggingStatus($archive, $id) && @AC_GetAggregationType($archive, $id) === 1) {
            $values = @AC_GetAggregatedValues($archive, $id, 1, strtotime('yesterday'), strtotime('today') - 1, 1);
            if (is_array($values) && $values !== []) {
                return (float) $values[0]['Avg'];
            }
        }
        return (float) GetValue($id);
    }

    /** Hours yesterday during which a switch variable was true (from the archive), null if not logged. */
    private function HoursOnYesterday(int $id): ?float
    {
        $archive = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}')[0] ?? 0;
        if ($archive <= 0 || !function_exists('AC_GetLoggedValues') || !@AC_GetLoggingStatus($archive, $id)) {
            return null;
        }
        $from = strtotime('yesterday');
        $to = strtotime('today');
        $before = @AC_GetLoggedValues($archive, $id, 0, $from, 1);
        $values = @AC_GetLoggedValues($archive, $id, $from, $to - 1, 0);
        if (!is_array($before) || !is_array($values)) {
            return null;
        }
        $state = $before !== [] ? (bool) $before[0]['Value'] : false;
        $time = $from;
        $hours = 0.0;
        foreach (array_reverse($values) as $value) {
            if ($state) {
                $hours += ((int) $value['TimeStamp'] - $time) / 3600;
            }
            $time = (int) $value['TimeStamp'];
            $state = (bool) $value['Value'];
        }
        if ($state) {
            $hours += ($to - $time) / 3600;
        }
        return $hours;
    }

    /** Prefills the basic blocks with variables of known modules (OpenWeatherMap, Netatmo outdoor, Smartcar) – only empty fields. */
    private function PrefillBase(): void
    {
        $done = [];
        $set = function (string $field, int $module, string $ident, string $required = '') use (&$done): void
        {
            if ($this->ReadPropertyInteger($field) > 0 || isset($done[$field])) {
                return;
            }
            foreach (IPS_GetInstanceListByModuleID(self::MODULE_IDS[$module]) as $instance) {
                $id = @IPS_GetObjectIDByIdent($ident, $instance);
                if ($id && ($required === '' || @IPS_GetObjectIDByIdent($required, $instance))) {
                    $this->UpdateFormField($field, 'value', $id);
                    $done[$field] = true;
                    return;
                }
            }
        };
        $set('BaseTemperature', 2, 'Temperature', 'Windchill');
        $set('BaseTemperature', 1, 'Temperature');
        $set('BaseCondition', 1, 'Conditions');
        $set('BaseTempMin', 1, 'DailyForecastTemperatureMin_00');
        $set('BaseTempMax', 1, 'DailyForecastTemperatureMax_00');
        $set('TomorrowMin', 1, 'DailyForecastTemperatureMin_01');
        $set('TomorrowMax', 1, 'DailyForecastTemperatureMax_01');
        $set('TomorrowCondition', 1, 'DailyForecastConditions_01');
        $set('TomorrowRainProb', 1, 'DailyForecastRainProbability_01');
        $cars = json_decode($this->ReadPropertyString('BaseCars'), true) ?: [];
        if ($cars === []) {
            foreach (IPS_GetInstanceListByModuleID(self::MODULE_IDS[3]) as $instance) {
                $soc = @IPS_GetObjectIDByIdent('BatteryLevel', $instance);
                if ($soc) {
                    $cars[] = ['Active'    => true, 'Name' => IPS_GetName($instance), 'SocVariable' => $soc, 'RangeVariable' => (int) @IPS_GetObjectIDByIdent('BatteryRange', $instance),
                        'ChargingVariable' => (int) @IPS_GetObjectIDByIdent('IsCharging', $instance), 'AlertBelow' => 20];
                }
            }
            $this->UpdateFormField('BaseCars', 'values', json_encode($cars));
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Special days, birthdays and anniversaries, countdowns, random texts
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Texts of today from the lists special days, birthdays/anniversaries and countdowns.
     * Returns texts (after the intro), closing (text of a special day that replaces the random text) and sounds (played after the speech).
     */
    private function DayItems(int $time): array
    {
        $today = strtotime('today', $time);
        $texts = [];
        $sounds = [];
        $closing = '';
        $birthdayToday = false;
        foreach ($this->ListRows('SpecialDays') as $row) {
            $date = $this->RuleDate((string) ($row['Date'] ?? ''), (int) date('Y', $today));
            if ($date !== $today) {
                continue;
            }
            $text = $this->Fill((string) ($row['Text'] ?? ''));
            if (!empty($row['ReplaceRandom'])) {
                $closing = $text;
            } elseif (trim($text) !== '') {
                $texts[] = $text;
            }
            if (trim((string) ($row['Sound'] ?? '')) !== '') {
                $sounds[] = trim((string) $row['Sound']);
            }
        }
        foreach ($this->ListRows('Birthdays') as $row) {
            if (!preg_match('/^\s*(\d{1,2})\.(\d{1,2})\.?(\d{4})?\s*$/', (string) ($row['Date'] ?? ''), $m)) {
                continue;
            }
            $next = mktime(0, 0, 0, (int) $m[2], (int) $m[1], (int) date('Y', $today));
            if ($next < $today) {
                $next = mktime(0, 0, 0, (int) $m[2], (int) $m[1], (int) date('Y', $today) + 1);
            }
            $days = (int) round(($next - $today) / 86400);
            $countdown = max(0, (int) ($row['CountdownDays'] ?? 0));
            if ($days > $countdown) {
                continue;
            }
            $type = (int) ($row['Type'] ?? 0);
            $age = isset($m[3]) && $m[3] !== '' ? (int) date('Y', $next) - (int) $m[3] : 0;
            $own = trim((string) ($row['Text'] ?? ''));
            if ($days === 0) {
                $text = $own !== '' ? $own : $this->Translate([
                    0 => $age > 0 ? 'Happy birthday, {name}! Today you turn {age}.' : 'Happy birthday, {name}!',
                    1 => $age > 0 ? 'Today is the {age}th wedding anniversary of {name}.' : 'Today is the wedding anniversary of {name}.',
                    2 => $age > 0 ? 'Today is the {age}th anniversary: {name}.' : 'Today is the anniversary: {name}.'][$type] ?? 'Happy birthday, {name}!');
                if (trim((string) ($row['Sound'] ?? '')) !== '') {
                    $sounds[] = trim((string) $row['Sound']);
                }
                if ($type === 0) {
                    $birthdayToday = true;
                }
            } else {
                $sentences = $days === 1
                    ? [0 => 'Tomorrow is the birthday of {name}.', 1 => 'Tomorrow is the wedding anniversary of {name}.', 2 => 'Tomorrow is the anniversary: {name}.']
                    : [0 => 'Only {days} days until the birthday of {name}.', 1 => 'Only {days} days until the wedding anniversary of {name}.', 2 => 'Only {days} days until the anniversary: {name}.'];
                $text = $this->Translate($sentences[$type] ?? $sentences[0]);
            }
            $texts[] = $this->Fill(str_replace(['{name}', '{age}', '{days}'], [trim((string) ($row['Name'] ?? '')), (string) $age, (string) $days], $text));
        }
        // birthdays from the calendar: appointment (or text variable) containing the keyword, e.g. "Birthday Emil"
        $keyword = trim($this->ReadPropertyString('BirthdayKeyword'));
        if ($keyword !== '') {
            $titles = array_column($this->CalendarToday($today), 'name');
            $textVariable = $this->ReadPropertyInteger('BirthdayTextVariable');
            if ($textVariable > 0 && IPS_VariableExists($textVariable)) {
                $plain = strip_tags((string) preg_replace('/<br\s*\/?>|<\/(div|p|tr|li)>/i', "\n", (string) GetValue($textVariable)));
                $titles = array_merge($titles, preg_split('/[\r\n;,]+/u', html_entity_decode($plain, ENT_QUOTES, 'UTF-8')) ?: []);
            }
            foreach ($titles as $title) {
                if (mb_stripos($title, $keyword) === false) {
                    continue;
                }
                $name = preg_match('/' . preg_quote($keyword, '/') . '\s*(?:von|of)?\s*[:\-–]?\s*(.+)$/iu', trim($title), $m) ? trim($m[1], " \t.!") : '';
                if (!$birthdayToday && $name !== '') {
                    $texts[] = str_replace('{name}', $name, $this->Translate('Happy birthday, {name}!'));
                }
                if (trim($this->ReadPropertyString('BirthdaySound')) !== '') {
                    $sounds[] = trim($this->ReadPropertyString('BirthdaySound'));
                }
                $birthdayToday = true;
            }
        }
        foreach ($this->ListRows('Countdowns') as $row) {
            $year = (int) date('Y', $today);
            $date = $this->RuleDate((string) ($row['Date'] ?? ''), $year);
            if ($date !== null && $date < $today) {
                $date = $this->RuleDate((string) ($row['Date'] ?? ''), $year + 1);
            }
            if ($date === null) {
                continue;
            }
            $days = (int) round(($date - $today) / 86400);
            if ($days > max(0, (int) ($row['FromDays'] ?? 0))) {
                continue;
            }
            $name = trim((string) ($row['Name'] ?? ''));
            if ($days === 0) {
                $text = trim((string) ($row['DayText'] ?? ''));
                if (trim((string) ($row['Sound'] ?? '')) !== '') {
                    $sounds[] = trim((string) $row['Sound']);
                }
            } else {
                $text = trim((string) ($row['Text'] ?? ''));
                if ($text === '' || ($days === 1 && trim((string) ($row['TomorrowText'] ?? '')) !== '')) {
                    $text = $days === 1 && trim((string) ($row['TomorrowText'] ?? '')) !== '' ? (string) $row['TomorrowText'] : $this->Translate($days === 1 ? 'Tomorrow is {name}.' : 'Only {days} days until {name}.');
                }
            }
            if ($text !== '') {
                $texts[] = $this->Fill(str_replace(['{name}', '{days}'], [$name, (string) $days], $text));
            }
        }
        return ['texts' => $texts, 'closing' => $closing, 'sounds' => array_values(array_unique($sounds))];
    }

    /** Children's poem: own list plus (optional) the poems shipped with the module, random without repetition. */
    private function RandomText(): string
    {
        if (!$this->ReadPropertyBoolean('RandomEnabled')) {
            return '';
        }
        $texts = array_map(fn ($r) => trim((string) ($r['Text'] ?? '')), $this->ListRows('RandomTexts'));
        if ($this->ReadPropertyBoolean('RandomBuiltin')) {
            $texts = array_merge($texts, $this->BuiltinTexts('poems'));
        }
        return $this->DailyPick('poem', $texts, trim($this->ReadPropertyString('RandomIntro')));
    }

    /** Wisdom of the day (short motivational saying): own list or the sayings shipped with the module. */
    private function WisdomText(): string
    {
        if (!$this->ReadPropertyBoolean('WisdomEnabled')) {
            return '';
        }
        $texts = array_map(fn ($r) => trim((string) ($r['Text'] ?? '')), $this->ListRows('WisdomTexts'));
        if ($texts === [] || $this->ReadPropertyBoolean('WisdomBuiltin')) {
            $texts = array_merge($texts, $this->BuiltinTexts('wisdom'));
        }
        return $this->DailyPick('wisdom', $texts, trim($this->ReadPropertyString('WisdomIntro')));
    }

    /** Texts shipped with the module in the language of the system (poems_de.json, wisdom_en.json …). */
    private function BuiltinTexts(string $kind): array
    {
        foreach ([$this->Translate('en'), 'en'] as $language) {
            $file = __DIR__ . '/' . $kind . '_' . preg_replace('/[^a-z]/', '', $language) . '.json';
            if (is_file($file)) {
                return array_values(array_filter((array) json_decode((string) file_get_contents($file), true), 'is_string'));
            }
        }
        return [];
    }

    /**
     * One text out of the list, random without repetition until all were used. Per day the same text (option RandomPerDay),
     * otherwise a new one at every announcement.
     */
    private function DailyPick(string $key, array $texts, string $intro): string
    {
        $texts = array_values(array_unique(array_filter($texts, fn ($t) => $t !== '')));
        if ($texts === []) {
            return '';
        }
        $all = json_decode($this->ReadAttributeString('RandomState'), true) ?: [];
        $state = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : (isset($all['hash']) && $key === 'poem' ? $all : []);
        $hashes = array_map('md5', $texts);
        if ($this->ReadPropertyBoolean('RandomPerDay') && ($state['date'] ?? '') === date('Y-m-d') && in_array($state['hash'] ?? '', $hashes, true)) {
            $text = $texts[array_search($state['hash'], $hashes, true)];
        } else {
            $used = array_values(array_intersect((array) ($state['used'] ?? []), $hashes));
            $free = array_values(array_diff($hashes, $used));
            if ($free === []) {
                $used = [];
                $free = array_values(array_diff($hashes, [(string) ($state['hash'] ?? '')])) ?: $hashes;
            }
            $hash = $free[random_int(0, count($free) - 1)];
            $used[] = $hash;
            unset($all['date'], $all['hash'], $all['used']);
            $all[$key] = ['date' => date('Y-m-d'), 'hash' => $hash, 'used' => $used];
            $this->WriteAttributeString('RandomState', json_encode($all));
            $text = $texts[array_search($hash, $hashes, true)];
        }
        return $this->Fill(($intro !== '' ? $intro . ' ' : '') . $text);
    }

    /** Active rows of a list property. */
    private function ListRows(string $property): array
    {
        return array_values(array_filter(json_decode($this->ReadPropertyString($property), true) ?: [], fn ($r) => is_array($r) && !empty($r['Active'])));
    }

    /**
     * Date (0:00) of a rule in a year: "DD.MM", "Easter", "Easter+1"/"Ostern-2", "Whitsun"/"Pfingsten", "1. Advent" … "4. Advent",
     * "Mother's Day"/"Muttertag" (2nd Sunday in May), "Father's Day"/"Vatertag" (Germany: Ascension Day, otherwise 2nd Sunday in June). null = invalid.
     */
    private function RuleDate(string $rule, int $year): ?int
    {
        $rule = mb_strtolower(trim($rule));
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.?$/', $rule, $m)) {
            return checkdate((int) $m[2], (int) $m[1], $year) ? mktime(0, 0, 0, (int) $m[2], (int) $m[1], $year) : null;
        }
        $easter = $this->EasterSunday($year);
        if (preg_match('/^(ostern|easter)\s*([+-]\s*\d+)?$/u', $rule, $m)) {
            return strtotime(((int) str_replace(' ', '', $m[2] ?? '0')) . ' day', $easter);
        }
        if (preg_match('/^(pfingsten|pfingstsonntag|whitsun|pentecost)$/u', $rule)) {
            return strtotime('+49 day', $easter);
        }
        if (preg_match('/^([1-4])\.?\s*advent$/u', $rule, $m)) {
            $christmasEve = mktime(0, 0, 0, 12, 24, $year);
            $fourth = strtotime('-' . ((int) date('w', $christmasEve)) . ' day', $christmasEve);
            return strtotime('-' . ((4 - (int) $m[1]) * 7) . ' day', $fourth);
        }
        if (preg_match('/^(muttertag|mother\'?s ?day)$/u', $rule)) {
            return strtotime('second sunday of may ' . $year);
        }
        if (preg_match('/^(vatertag|father\'?s ?day)$/u', $rule)) {
            return $this->ReadPropertyInteger('HolidayCountry') === 2 ? strtotime('+39 day', $easter) : strtotime('second sunday of june ' . $year);
        }
        return null;
    }

    /** One blank between words, sentence ends with a full stop. */
    private function Clean(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $text = mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        if ($text !== '' && !preg_match('/[.!?…:]$/u', $text)) {
            $text .= '.';
        }
        return $text;
    }

    /** Items of one block: plain text, variable, script or module with GetAnnouncement. */
    private function BlockItems(array $block, string $context): array
    {
        $id = (int) ($block['ObjectID'] ?? 0);
        $template = (string) ($block['Text'] ?? '');
        if ($id === -1) {
            return $this->BaseItems();
        }
        if ($id <= 0) {
            return [['text' => $this->Fill($template), 'severity' => 0]];
        }
        if (!IPS_ObjectExists($id)) {
            $this->LogMessage(sprintf($this->Translate('Block object #%d does not exist'), $id), KL_WARNING);
            return [];
        }
        try {
            switch (IPS_GetObject($id)['ObjectType']) {
                case OBJECTTYPE_VARIABLE:
                    $value = GetValue($id);
                    $formatted = trim(GetValueFormatted($id));
                    $text = $template === '' ? IPS_GetName($id) . ': ' . $formatted : str_replace(['{value}', '{raw}'], [$formatted, (string) $value], $template);
                    $alert = $this->ConditionMet((int) ($block['Condition'] ?? 0), $value, (string) ($block['Value'] ?? ''));
                    $parent = IPS_GetParent($id);
                    return [['text' => $this->Fill($text, $parent), 'severity' => $alert ? 2 : 0, 'reason' => $this->Fill((string) ($block['Reason'] ?? ''), $parent)]];
                case OBJECTTYPE_SCRIPT:
                    $result = (string) IPS_RunScriptWaitEx($id, ['CONTEXT' => $context, 'ANNOUNCEMENT' => IPS_GetName($this->InstanceID), 'TEXT' => $template]);
                    return $this->ParseItems($result);
                case OBJECTTYPE_INSTANCE:
                    $module = IPS_GetInstance($id)['ModuleInfo']['ModuleID'];
                    if ($module === self::WARNHUB) {
                        return $this->WarningItems($id);
                    }
                    $prefix = (string) (IPS_GetModule($module)['Prefix'] ?? '');
                    $function = $prefix . '_GetAnnouncement';
                    if ($prefix === '' || !function_exists($function)) {
                        $this->LogMessage(sprintf($this->Translate('Instance #%d has no announcement interface'), $id), KL_WARNING);
                        return [];
                    }
                    $items = $this->ParseItems((string) $function($id, $context));
                    if (trim($template) !== '') {
                        foreach ($items as &$item) {
                            $item['text'] = trim($this->Fill($template) . ' ' . $item['text']);
                        }
                        unset($item);
                    }
                    return $items;
            }
        } catch (Throwable $e) {
            $this->LogMessage(sprintf($this->Translate('Block object #%d failed: %s'), $id, $e->getMessage()), KL_WARNING);
        }
        return [];
    }

    /**
     * Official warnings of a WarnHub instance as sentences, e.g. "Official warning of heavy rain until tomorrow 08:00."
     * One item per event; severity Minor = notice, Moderate/Severe/Extreme = alert.
     */
    private function WarningItems(int $id): array
    {
        if (!function_exists('WHUB_GetActiveWarnings')) {
            return [];
        }
        $data = json_decode((string) WHUB_GetActiveWarnings($id), true);
        $items = [];
        $seen = [];
        foreach (($data['warnings'] ?? []) as $warning) {
            $event = trim((string) ($warning['event'] ?? ''));
            if ($event === '' || isset($seen[mb_strtolower($event)])) {
                continue;
            }
            $seen[mb_strtolower($event)] = true;
            $event = mb_convert_case(mb_strtolower($event), MB_CASE_TITLE);
            $expires = (int) ($warning['expiresTs'] ?? 0);
            $until = '';
            if ($expires > time()) {
                $day = date('Y-m-d', $expires) === date('Y-m-d') ? $this->Translate('today')
                    : (date('Y-m-d', $expires) === date('Y-m-d', strtotime('+1 day')) ? $this->Translate('tomorrow') : date('j.n.', $expires));
                $until = ' ' . sprintf($this->Translate('until %s %s'), $day, date('H:i', $expires));
            }
            $severity = in_array((string) ($warning['severity'] ?? ''), ['Moderate', 'Severe', 'Extreme'], true) ? 2 : 1;
            $items[] = ['text' => sprintf($this->Translate('Official warning: %s%s.'), $event, $until === '' ? '' : ',' . $until), 'severity' => $severity,
                'reason'       => sprintf($this->Translate('Warning %s'), $event)];
        }
        return $items;
    }

    /** JSON of the announcement interface ({"items":[…]}) or plain text. */
    private function ParseItems(string $result): array
    {
        $json = json_decode($result, true);
        if (is_array($json) && isset($json['items']) && is_array($json['items'])) {
            return array_values(array_filter($json['items'], 'is_array'));
        }
        return trim($result) === '' ? [] : [['text' => $result, 'severity' => 0]];
    }

    private function ConditionMet(int $condition, $value, string $compare): bool
    {
        if ($condition === 5) {
            return (bool) $value;
        }
        if ($condition === 0 || $compare === '') {
            return false;
        }
        $number = (float) str_replace(',', '.', $compare);
        $isNumber = is_numeric(str_replace(',', '.', $compare)) && !is_string($value);
        switch ($condition) {
            case 1:
                return (float) $value > $number;
            case 2:
                return (float) $value < $number;
            case 3:
                return $isNumber ? (float) $value == $number : (string) $value === $compare;
            case 4:
                return $isNumber ? (float) $value != $number : (string) $value !== $compare;
        }
        return false;
    }

    /**
     * Placeholders {date}, {time}, {weekday}, {var:12345}; with $parent also {name} (its name), {ident:X} (formatted variable X)
     * and {clock:X} (time of the timestamp variable X).
     */
    private function Fill(string $text, int $parent = 0): string
    {
        if ($parent > 0 && IPS_ObjectExists($parent)) {
            $text = str_replace('{name}', IPS_GetName($parent), $text);
            $text = (string) preg_replace_callback('/\{(ident|clock):([A-Za-z0-9_]+)\}/', function ($m) use ($parent)
            {
                $id = @IPS_GetObjectIDByIdent($m[2], $parent);
                if (!$id || !IPS_VariableExists($id)) {
                    return '';
                }
                return $m[1] === 'clock' ? date('H:i', (int) GetValue($id)) : trim(GetValueFormatted($id));
            }, $text);
        }
        $text = str_replace(
            ['{date}', '{time}', '{weekday}'],
            [date('j.') . ' ' . $this->Translate(self::MONTHS[(int) date('n') - 1]), date('H:i'), $this->Translate(self::WEEKDAYS[(int) date('w')])],
            $text
        );
        if (str_contains($text, '{daytype}')) {
            $text = str_replace('{daytype}', $this->DayTypeText(time()), $text);
        }
        if (str_contains($text, '{events}')) {
            $text = str_replace('{events}', $this->EventsText(), $text);
        }
        return (string) preg_replace_callback('/\{var:(\d+)\}/', function ($m)
        {
            $id = (int) $m[1];
            return IPS_VariableExists($id) ? trim(GetValueFormatted($id)) : '';
        }, $text);
    }

    /** morning (before 11), noon (before 15) or evening. */
    private function Context(string $time): string
    {
        $hour = (int) substr($time, 0, 2);
        return $hour < 11 ? 'morning' : ($hour < 15 ? 'noon' : 'evening');
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Schedule
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Time of the announcement "HH:MM": from the time variable (seconds of the day, timestamp or text "HH:MM"), otherwise the property.
     */
    private function TimeOfDay(): string
    {
        $id = $this->ReadPropertyInteger('TimeVariable');
        if ($id > 0 && IPS_VariableExists($id)) {
            $value = GetValue($id);
            if (is_string($value) && preg_match('/^\s*(\d{1,2}):(\d{2})/', $value, $m)) {
                return sprintf('%02d:%02d', $m[1], $m[2]);
            }
            if (is_numeric($value)) {
                $value = (int) $value;
                return $value >= 0 && $value < 86400 ? sprintf('%02d:%02d', intdiv($value, 3600), intdiv($value % 3600, 60)) : date('H:i', $value);
            }
        }
        return trim($this->ReadPropertyString('Time'));
    }

    /** Next time (>= $from) when the announcement is active, or null. */
    private function DueTime(int $from): ?int
    {
        if (!@$this->GetIDForIdent('Active') || !$this->GetValue('Active')
            || !preg_match('/^(\d{1,2}):(\d{2})$/', $this->TimeOfDay(), $m)) {
            return null;
        }
        for ($day = 0; $day <= 8; $day++) {
            $date = strtotime('+' . $day . ' day', strtotime('today', $from));
            $time = mktime((int) $m[1], (int) $m[2], 0, (int) date('n', $date), (int) date('j', $date), (int) date('Y', $date));
            if ($time >= $from && $this->DayMatches($this->ReadPropertyInteger('Days'), $time)) {
                return $time;
            }
        }
        return null;
    }

    /** 0 daily, 1 Mon–Fri, 2 Sat/Sun, 3 workdays (variable), 4 days off (variable), 5–11 Sunday … Saturday. */
    private function DayMatches(int $days, int $time): bool
    {
        $weekday = (int) date('w', $time);
        if ($days >= 5) {
            return $weekday === $days - 5;
        }
        if ($days === 3 || $days === 4) {
            $workday = $this->IsWorkday($time);
            return $days === 3 ? $workday : !$workday;
        }
        return match ($days) {
            1       => $weekday >= 1 && $weekday <= 5,
            2       => $weekday === 0 || $weekday === 6,
            default => true
        };
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Calendar: workday, public holidays, school holidays
    // ---------------------------------------------------------------------------------------------------------------

    /** Workday: workday variable (for today) if set, otherwise Monday–Friday without public holiday. */
    private function IsWorkday(int $time): bool
    {
        $variable = $this->ReadPropertyInteger('WorkdayVariable');
        if ($variable > 0 && IPS_VariableExists($variable) && date('Y-m-d', $time) === date('Y-m-d')) {
            return (bool) GetValue($variable);
        }
        $weekday = (int) date('w', $time);
        return $weekday >= 1 && $weekday <= 5 && $this->PublicHoliday($time) === '';
    }

    /** "Workday", "Weekend" or "Public holiday, <name>", plus ", <school holidays>" – for {daytype}. */
    private function DayTypeText(int $time): string
    {
        $holiday = $this->PublicHoliday($time);
        if ($holiday !== '') {
            $text = sprintf($this->Translate('Public holiday, %s'), $holiday);
        } else {
            $text = $this->Translate($this->IsWorkday($time) ? 'Workday' : 'Weekend');
        }
        $vacation = $this->SchoolHolidays();
        return $vacation === '' ? $text : $text . ', ' . $vacation;
    }

    /**
     * Name of the school holidays from the list: switch variable on, text variable containing the name,
     * or – without variable – an appointment of the calendar today containing the name. '' = none.
     */
    private function SchoolHolidays(): string
    {
        foreach (json_decode($this->ReadPropertyString('Vacations'), true) ?: [] as $row) {
            $id = (int) ($row['VariableID'] ?? 0);
            $name = trim((string) ($row['Name'] ?? ''));
            if ($id <= 0 && $name !== '') {
                foreach ($this->CalendarToday(time()) as $event) {
                    if (mb_stripos($event['name'], $name) !== false) {
                        return $name;
                    }
                }
                continue;
            }
            if ($id <= 0 || !IPS_VariableExists($id)) {
                continue;
            }
            $value = GetValue($id);
            if (is_string($value)) {
                if ($name !== '' && mb_stripos($value, $name) !== false) {
                    return $name;
                }
            } elseif ((bool) $value) {
                return $name !== '' ? $name : $this->Translate('School holidays');
            }
        }
        return '';
    }

    /** Name of the public holiday on that day ('' = none): country (1 AT, 2 DE, 3 CH, 4 IT, 5 FR) plus own days "DD.MM Name; …". */
    private function PublicHoliday(int $time): string
    {
        if ($this->ReadPropertyBoolean('CalendarHolidays')) {
            foreach ($this->CalendarToday($time) as $event) {
                if ($event['allDay']) {
                    return $event['name'];
                }
            }
        }
        $date = date('d.m', $time);
        foreach (preg_split('/[;\n]+/', $this->ReadPropertyString('ExtraHolidays')) ?: [] as $entry) {
            if (preg_match('/^\s*(\d{1,2})\.(\d{1,2})\.?\s+(.+?)\s*$/u', $entry, $m) && sprintf('%02d.%02d', $m[1], $m[2]) === $date) {
                return $m[3];
            }
        }
        $year = (int) date('Y', $time);
        $easter = $this->EasterSunday($year);
        $offset = (int) round((mktime(0, 0, 0, (int) date('n', $time), (int) date('j', $time), $year) - $easter) / 86400);
        $fixed = [
            1 => ['01.01' => 'New Year', '06.01' => 'Epiphany', '01.05' => 'Labour Day', '15.08' => 'Assumption Day', '26.10' => 'National Day',
                '01.11'   => 'All Saints\' Day', '08.12' => 'Immaculate Conception', '25.12' => 'Christmas Day', '26.12' => 'St. Stephen\'s Day'],
            2 => ['01.01' => 'New Year', '01.05' => 'Labour Day', '03.10' => 'German Unity Day', '25.12' => 'Christmas Day', '26.12' => 'Second Day of Christmas'],
            3 => ['01.01' => 'New Year', '01.08' => 'Swiss National Day', '25.12' => 'Christmas Day', '26.12' => 'St. Stephen\'s Day'],
            4 => ['01.01' => 'New Year', '06.01' => 'Epiphany', '25.04' => 'Liberation Day', '01.05' => 'Labour Day', '02.06' => 'Republic Day',
                '15.08'   => 'Assumption Day', '01.11' => 'All Saints\' Day', '08.12' => 'Immaculate Conception', '25.12' => 'Christmas Day', '26.12' => 'St. Stephen\'s Day'],
            5 => ['01.01' => 'New Year', '01.05' => 'Labour Day', '08.05' => 'Victory in Europe Day', '14.07' => 'National Day', '15.08' => 'Assumption Day',
                '01.11'   => 'All Saints\' Day', '11.11' => 'Armistice Day', '25.12' => 'Christmas Day']
        ];
        $moving = [
            1 => [1 => 'Easter Monday', 39 => 'Ascension Day', 50 => 'Whit Monday', 60 => 'Corpus Christi'],
            2 => [-2 => 'Good Friday', 1 => 'Easter Monday', 39 => 'Ascension Day', 50 => 'Whit Monday'],
            3 => [-2 => 'Good Friday', 1 => 'Easter Monday', 39 => 'Ascension Day', 50 => 'Whit Monday'],
            4 => [1 => 'Easter Monday'],
            5 => [1 => 'Easter Monday', 39 => 'Ascension Day', 50 => 'Whit Monday']
        ];
        $country = $this->ReadPropertyInteger('HolidayCountry');
        if (isset($fixed[$country][$date])) {
            return $this->Translate($fixed[$country][$date]);
        }
        return isset($moving[$country][$offset]) ? $this->Translate($moving[$country][$offset]) : '';
    }

    /** Appointments of the selected calendar (iCal Calendar Reader) on the day of $time: [name, from, allDay], sorted by time. */
    private function CalendarToday(int $time): array
    {
        $calendar = $this->ReadPropertyInteger('CalendarInstance');
        if ($calendar <= 0 || !IPS_InstanceExists($calendar) || !function_exists('ICCR_GetCachedCalendar')) {
            return [];
        }
        $start = strtotime('today', $time);
        $end = $start + 86400;
        $events = [];
        foreach (json_decode((string) @ICCR_GetCachedCalendar($calendar), true) ?: [] as $event) {
            $from = (int) ($event['From'] ?? 0);
            $to = (int) ($event['To'] ?? $from);
            $name = trim((string) ($event['Name'] ?? ''));
            if ($name !== '' && $from < $end && max($to, $from + 1) > $start) {
                $events[] = ['name' => $name, 'from' => $from, 'allDay' => !empty($event['allDay'])];
            }
        }
        usort($events, fn ($a, $b) => [!$a['allDay'], $a['from']] <=> [!$b['allDay'], $b['from']]);
        return $events;
    }

    /** {events}: appointments of today, e.g. "Dentist at 10:00, Waste paper" ('' = none). */
    private function EventsText(): string
    {
        $parts = [];
        foreach ($this->CalendarToday(time()) as $event) {
            $parts[] = $event['allDay'] || $event['from'] < strtotime('today') ? $event['name'] : sprintf($this->Translate('%s at %s'), $event['name'], date('H:i', $event['from']));
        }
        return implode(', ', $parts);
    }

    /** Easter Sunday (Gregorian, algorithm of Gauss/Lichtenberg) as timestamp at 0:00. */
    private function EasterSunday(int $year): int
    {
        $k = intdiv($year, 100);
        $m = 15 + intdiv(3 * $k + 3, 4) - intdiv(8 * $k + 13, 25);
        $s = 2 - intdiv(3 * $k + 3, 4);
        $a = $year % 19;
        $d = (19 * $a + $m) % 30;
        $r = intdiv($d + intdiv($a, 11), 29);
        $og = 21 + $d - $r;
        $sz = 7 - ($year + intdiv($year, 4) + $s) % 7;
        $oe = 7 - ($og - $sz) % 7;
        return mktime(0, 0, 0, 3, $og + $oe, $year);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Sources
    // ---------------------------------------------------------------------------------------------------------------

    private function BlockRows(): array
    {
        return array_values(array_filter(json_decode($this->ReadPropertyString('Blocks'), true) ?: [], 'is_array'));
    }

    /** Block list plus one (inactive) row per found source that is not used yet (interface, catalog, suggestions by name). */
    private function SourceRows(): array
    {
        $rows = $this->BlockRows();
        $used = array_map(fn ($r) => (int) ($r['ObjectID'] ?? 0), $rows);
        $position = 0;
        foreach ($rows as $row) {
            $position = max($position, (int) ($row['Position'] ?? 0));
        }
        foreach ($this->DiscoveredSources(true) as $source) {
            if (!in_array($source['ObjectID'], $used, true)) {
                $position += 10;
                $rows[] = array_merge($source, ['Active' => false, 'Position' => $position]);
            }
        }
        return $rows;
    }

    /**
     * Sources found in the system as block rows: instances with the announcement interface, variables of known modules (catalog)
     * and – only with $suggestions – up to three outdoor temperatures recognized by profile and name.
     */
    private function DiscoveredSources(bool $suggestions): array
    {
        $sources = [];
        $row = fn (int $id, string $text, int $condition = 0, string $value = '', string $reason = '', int $min = 0): array => [
            'ObjectID' => $id, 'Text' => $text, 'Condition' => $condition, 'Value' => $value, 'Reason' => $reason, 'MinSeverity' => $min];
        foreach (IPS_GetInstanceList() as $id) {
            if ($id === $this->InstanceID) {
                continue;
            }
            $prefix = (string) (IPS_GetModule(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])['Prefix'] ?? '');
            if ($prefix !== '' && $prefix !== 'INFOA' && function_exists($prefix . '_GetAnnouncement')) {
                $sources[] = $row($id, '');
            }
        }
        foreach (IPS_GetInstanceListByModuleID(self::WARNHUB) as $id) {
            $sources[] = $row($id, '');
        }
        $catalogued = [];
        foreach (self::CATALOG as [$module, $ident, $required, $text, $condition, $value, $reason, $min]) {
            foreach (IPS_GetInstanceListByModuleID($module) as $instance) {
                $variable = @IPS_GetObjectIDByIdent($ident, $instance);
                if (!$variable || !IPS_VariableExists($variable) || ($required !== '' && !@IPS_GetObjectIDByIdent($required, $instance))) {
                    continue;
                }
                $catalogued[] = $instance;
                $sources[] = $row($variable, $this->Translate($text), $condition, $value, $reason === '' ? '' : $this->Translate($reason), $min);
            }
        }
        if ($suggestions) {
            $found = 0;
            foreach (IPS_GetVariableList() as $variable) {
                if ($found >= 3) {
                    break;
                }
                $info = IPS_GetVariable($variable);
                $profile = $info['VariableCustomProfile'] !== '' ? $info['VariableCustomProfile'] : $info['VariableProfile'];
                if ($info['VariableType'] !== VARIABLETYPE_FLOAT || stripos($profile, 'temp') === false || in_array(IPS_GetParent($variable), $catalogued, true)) {
                    continue;
                }
                if (preg_match('/au(ß|ss)en|outdoor|outside/iu', IPS_GetName($variable) . ' ' . IPS_GetName(IPS_GetParent($variable)))) {
                    $sources[] = $row($variable, $this->Translate('Outdoor temperature {value}.'), 2, '-10', $this->Translate('Cold'));
                    $found++;
                }
            }
        }
        return $sources;
    }
}
