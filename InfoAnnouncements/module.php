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
        ['{97621F9C-C61B-4A7F-9B03-C34BC58B04A6}', 'AktiveWarnungen', 'StatusText', 'Official warnings: {ident:StatusText}', 1, '0', 'Official warning', 2],
        ['{AE370BEA-2B51-4C64-A147-0CCE3494FE08}', 'sunrise', 'sunset', 'Sunrise {clock:sunrise}, sunset {clock:sunset}.', 0, '', '', 0],
        ['{A84E350B-55B7-2841-A6F1-C0B17FA0C4CD}', 'ErrorCode', 'ErrorText', '{name}: {ident:ErrorText}', 4, '0', 'Wallbox', 2]
    ];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Time', '07:00');
        $this->RegisterPropertyInteger('Days', 0);
        $this->RegisterPropertyBoolean('Bell', false);
        $this->RegisterPropertyInteger('Group', 0);
        $this->RegisterPropertyInteger('AutoSources', 1);
        $this->RegisterPropertyString('Intro', $this->Translate('Good morning. Today is {weekday}, {date}.'));
        $this->RegisterPropertyString('Outro', '');
        $this->RegisterPropertyString('Blocks', '[]');
        $this->RegisterPropertyInteger('WorkdayVariable', 0);
        $this->RegisterPropertyInteger('MessageList', 0);
        $this->RegisterPropertyInteger('MessageWhen', 0);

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

        foreach ($this->GetReferenceList() as $reference) {
            $this->UnregisterReference($reference);
        }
        $ids = [$this->ReadPropertyInteger('WorkdayVariable'), $this->ReadPropertyInteger('MessageList')];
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
            case 'SearchSources':
                $this->UpdateFormField('Blocks', 'values', json_encode($this->SourceRows()));
                break;
            case 'Preview':
                $result = $this->Compose();
                $this->UpdateFormField('PreviewText', 'caption', $result['message'] === '' ? $this->Translate('(empty)') : $result['message']);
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
        $due = $this->DueTime($now - 90);
        if ($due !== null && $due <= $now && $this->ReadAttributeInteger('Fired') < $due) {
            $this->WriteAttributeInteger('Fired', $due);
            $this->Run();
        }
        $next = $this->DueTime(time() + 1);
        $this->SetTimerInterval('Schedule', $next === null ? 0 : max(1000, ($next - time()) * 1000 + 500));
        $text = $next === null ? '-' : $this->Translate(self::WEEKDAYS[(int) date('w', $next)]) . ' ' . date('d.m. H:i', $next);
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
        if (!$this->HasActiveParent()) {
            $this->LogMessage($this->Translate('No active gateway connected'), KL_WARNING);
            return 'no gateway';
        }
        $payload = ['name' => IPS_GetName($this->InstanceID), 'speech' => $result['speech'], 'parts' => $result['parts'], 'message' => $result['message'],
            'severity'     => $result['severity'], 'reasons' => $result['reasons'], 'bell' => $this->ReadPropertyBoolean('Bell'),
            'group'        => $this->ReadPropertyInteger('Group'), 'sender' => $this->InstanceID,
            'messageList'  => $this->ReadPropertyInteger('MessageList'), 'messageWhen' => $this->ReadPropertyInteger('MessageWhen')];
        $answer = (string) $this->SendDataToParent(json_encode(['DataID' => self::DATA_TO_PARENT, 'Action' => 'Deliver', 'Payload' => $payload]));
        $this->SendDebug('Run', $answer . ' | ' . $result['message'], 0);
        return $answer;
    }

    /** Text of the announcement without playing it (for tests). */
    public function Preview(): string
    {
        return $this->Compose()['message'];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Composition
    // ---------------------------------------------------------------------------------------------------------------

    /** Texts of intro, active blocks, automatic sources and outro: speech, parts, message (with "Notice:" line), severity, reasons. */
    private function Compose(): array
    {
        $context = $this->Context($this->ReadPropertyString('Time'));
        $blocks = array_values(array_filter($this->BlockRows(), fn ($b) => !empty($b['Active'])));
        usort($blocks, fn ($a, $b) => (int) ($a['Position'] ?? 0) <=> (int) ($b['Position'] ?? 0));
        $auto = $this->ReadPropertyInteger('AutoSources');
        if ($auto > 0) {
            $used = array_map(fn ($b) => (int) ($b['ObjectID'] ?? 0), $this->BlockRows());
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
        $outro = $this->Clean($this->Fill($this->ReadPropertyString('Outro')));
        if ($outro !== '') {
            $texts[] = $outro;
        }
        $reasons = array_values(array_unique($reasons));
        $message = implode(' ', $texts);
        if ($reasons !== []) {
            $message .= "\n" . $this->Translate('Notice') . ': ' . implode(', ', $reasons);
        }
        return ['speech' => implode(' ', $texts), 'parts' => $texts, 'message' => $message, 'severity' => $severity, 'reasons' => $reasons];
    }

    /** One blank between words, sentence ends with a full stop. */
    private function Clean(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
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
                    $prefix = (string) (IPS_GetModule(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])['Prefix'] ?? '');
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

    /** Next time (>= $from) when the announcement is active, or null. */
    private function DueTime(int $from): ?int
    {
        if (!@$this->GetIDForIdent('Active') || !$this->GetValue('Active')
            || !preg_match('/^(\d{1,2}):(\d{2})$/', trim($this->ReadPropertyString('Time')), $m)) {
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
            $variable = $this->ReadPropertyInteger('WorkdayVariable');
            $workday = $variable > 0 && IPS_VariableExists($variable) && date('Y-m-d', $time) === date('Y-m-d')
                ? (bool) GetValue($variable)
                : ($weekday >= 1 && $weekday <= 5);
            return $days === 3 ? $workday : !$workday;
        }
        return match ($days) {
            1       => $weekday >= 1 && $weekday <= 5,
            2       => $weekday === 0 || $weekday === 6,
            default => true
        };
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
