<?php

declare(strict_types=1);

/**
 * Info Announcements – scheduled spoken announcements (e.g. morning, noon, evening) assembled from text blocks, variables,
 * scripts and modules with the announcement interface (<PREFIX>_GetAnnouncement), optionally with a bell sound before.
 * Output to Sonos, Echo (Echo Remote), Fully Kiosk tablets, LG webOS (notification), tile visualization push and own scripts.
 * The spoken MP3 is kept in a media object of the instance and served to the players by a WebHook of the instance.
 */
class InfoAnnouncements extends IPSModule
{
    private const WEBHOOK_CONTROL = '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}';
    // module ID => [type, caption]
    private const DEVICE_MODULES = [
        '{52F6586D-A1C7-AAC6-309B-E12A70F6EEF6}' => ['sonos', 'Sonos'],
        '{496AB8B5-396A-40E4-AF41-32F4C48AC90D}' => ['echo', 'Echo'],
        '{D632C897-19CA-2750-A12A-8550700655C3}' => ['fully', 'Fully Kiosk'],
        '{4E7979D8-52BE-43A9-9B4D-BDD8702D67ED}' => ['webos', 'LG webOS']
    ];
    private const STATUS_NO_TTS = 201;
    private const GOOGLE_TTS = 'https://texttospeech.googleapis.com/v1/text:synthesize';
    private const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Announcements', json_encode([
            ['Active'     => false, 'Name' => $this->Translate('Morning'), 'Time' => '06:45', 'Days' => 1, 'Bell' => false, 'Group' => 0,
                'Intro'   => $this->Translate('Good morning. Today is {weekday}, {date}.'), 'Outro' => $this->Translate('Have a nice day.')],
            ['Active'     => false, 'Name' => $this->Translate('Noon'), 'Time' => '12:00', 'Days' => 0, 'Bell' => true, 'Group' => 0,
                'Intro'   => $this->Translate('It is {time}.'), 'Outro' => ''],
            ['Active'     => false, 'Name' => $this->Translate('Evening'), 'Time' => '19:00', 'Days' => 0, 'Bell' => false, 'Group' => 0,
                'Intro'   => $this->Translate('Good evening.'), 'Outro' => '']
        ]));
        $this->RegisterPropertyString('Blocks', '[]');
        $this->RegisterPropertyString('Devices', '[]');
        $this->RegisterPropertyString('Conditions', '[]');
        $this->RegisterPropertyString('QuietFrom', '');
        $this->RegisterPropertyString('QuietTo', '');
        $this->RegisterPropertyInteger('WorkdayVariable', 0);
        $this->RegisterPropertyInteger('TTSProvider', 0);
        $this->RegisterPropertyString('GoogleKey', '');
        $this->RegisterPropertyString('GoogleVoice', 'de-DE-Wavenet-F');
        $this->RegisterPropertyInteger('MonthlyLimit', 1000000);
        $this->RegisterPropertyInteger('PollyInstance', 0);
        $this->RegisterPropertyInteger('TTSScript', 0);
        $this->RegisterPropertyInteger('BellMedia', 0);
        $this->RegisterPropertyString('BellURL', '');
        $this->RegisterPropertyString('BaseURL', '');
        $this->RegisterPropertyInteger('EchoMode', 0);
        $this->RegisterPropertyInteger('NotifyVisualization', 0);
        $this->RegisterPropertyBoolean('NotifyOnlyAlerts', false);
        $this->RegisterPropertyInteger('MessageScript', 0);
        $this->RegisterPropertyInteger('AudioScript', 0);

        $this->RegisterAttributeString('HookToken', '');
        $this->RegisterAttributeString('Usage', '{}');
        $this->RegisterAttributeString('Fired', '{}');

        $this->RegisterTimer('Schedule', 0, 'INFOA_Schedule($_IPS[\'TARGET\']);');
    }

    public function Destroy(): void
    {
        if (!IPS_InstanceExists($this->InstanceID)) {
            $this->UnregisterHook();
        }
        parent::Destroy();
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->RegisterVariableBoolean('Enabled', $this->Translate('Announcements on'), '~Switch', 1);
        $this->EnableAction('Enabled');
        $this->RegisterVariableString('LastText', $this->Translate('Last announcement'), '', 2);
        $this->RegisterVariableInteger('LastRun', $this->Translate('Last announcement at'), '~UnixTimestamp', 3);
        $this->RegisterVariableInteger('LastSeverity', $this->Translate('Last severity (0 info, 1 notice, 2 alert)'), '', 4);
        $this->RegisterVariableString('Next', $this->Translate('Next announcement'), '', 5);

        if ($this->ReadAttributeString('HookToken') === '') {
            $this->WriteAttributeString('HookToken', bin2hex(random_bytes(12)));
        }
        foreach ($this->GetReferenceList() as $reference) {
            $this->UnregisterReference($reference);
        }
        foreach ($this->ReferencedObjects() as $id) {
            $this->RegisterReference($id);
        }

        if (IPS_GetKernelRunlevel() !== KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }
        if (IPS_GetVariable($this->GetIDForIdent('Enabled'))['VariableUpdated'] === 0) {
            $this->SetValue('Enabled', true);
        }
        $this->RegisterHook();
        $this->SetStatus($this->CheckConfiguration());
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
            case 'Enabled':
                $this->SetValue('Enabled', (bool) $Value);
                break;
            case 'SearchDevices':
                $this->UpdateFormField('Devices', 'values', json_encode($this->DeviceRows()));
                break;
            case 'SearchSources':
                $this->UpdateFormField('Blocks', 'values', json_encode($this->SourceRows((string) $Value)));
                break;
            case 'Preview':
                $this->UpdateFormField('PreviewText', 'caption', $this->PreviewText((string) $Value));
                $this->UpdateFormField('PreviewText', 'visible', true);
                break;
            case 'RunNow':
                $this->Run((string) $Value);
                break;
            default:
                throw new Exception('Invalid ident');
        }
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $names = [];
        foreach ($this->AnnouncementRows() as $row) {
            $names[] = ['caption' => (string) $row['Name'], 'value' => (string) $row['Name']];
        }
        if ($names === []) {
            $names[] = ['caption' => '-', 'value' => ''];
        }
        $walk = function (array &$items) use (&$walk, $names): void
        {
            foreach ($items as &$item) {
                if (($item['name'] ?? '') === 'Blocks') {
                    foreach ($item['columns'] as &$column) {
                        if ($column['name'] === 'Announcement') {
                            $column['edit']['options'] = $names;
                            $column['add'] = $names[0]['value'];
                        }
                    }
                    unset($column);
                }
                if (in_array($item['name'] ?? '', ['PreviewAnnouncement', 'SourceAnnouncement'], true)) {
                    $item['options'] = $names;
                    $item['value'] = $names[0]['value'];
                }
                if (($item['name'] ?? '') === 'Devices') {
                    $item['values'] = $this->DeviceRows(false);
                }
                if (($item['name'] ?? '') === 'UsageLabel') {
                    $usage = json_decode($this->ReadAttributeString('Usage'), true) ?: [];
                    $item['caption'] = sprintf($this->Translate('Characters sent to Google this month: %d'), ($usage['month'] ?? '') === date('Y-m') ? (int) $usage['chars'] : 0);
                }
                if (isset($item['items']) && is_array($item['items'])) {
                    $walk($item['items']);
                }
            }
            unset($item);
        };
        $walk($form['elements']);
        $walk($form['actions']);
        return (string) json_encode($form);
    }

    /** Timer: runs the announcements due now and sets the timer to the next one. */
    public function Schedule(): void
    {
        $now = time();
        $fired = json_decode($this->ReadAttributeString('Fired'), true) ?: [];
        foreach ($this->AnnouncementRows() as $row) {
            $due = $this->DueTime($row, $now - 90);
            if ($due !== null && $due <= $now && ($fired[$row['Name']] ?? 0) < $due) {
                $fired[$row['Name']] = $due;
                $this->WriteAttributeString('Fired', json_encode($fired));
                $this->Run((string) $row['Name']);
            }
        }
        $next = null;
        $nextName = '';
        foreach ($this->AnnouncementRows() as $row) {
            $due = $this->DueTime($row, time() + 1);
            if ($due !== null && ($next === null || $due < $next)) {
                $next = $due;
                $nextName = (string) $row['Name'];
            }
        }
        $this->SetTimerInterval('Schedule', $next === null ? 0 : max(1000, ($next - time()) * 1000 + 500));
        $text = $next === null ? '-' : $nextName . ' · ' . $this->Translate(self::WEEKDAYS[(int) date('w', $next)]) . ' ' . date('d.m. H:i', $next);
        if (@$this->GetIDForIdent('Next') && $this->GetValue('Next') !== $text) {
            $this->SetValue('Next', $text);
        }
    }

    /** Runs an announcement now (name as in the list). Returns false if it does not exist. */
    public function Run(string $Name): bool
    {
        $row = $this->FindAnnouncement($Name);
        if ($row === null) {
            $this->LogMessage(sprintf($this->Translate('Announcement "%s" not found'), $Name), KL_WARNING);
            return false;
        }
        $result = $this->Compose($row);
        $this->Deliver($row, $result);
        return true;
    }

    /** Spoken text of an announcement without playing it (for tests). */
    public function Preview(string $Name): string
    {
        $row = $this->FindAnnouncement($Name);
        return $row === null ? '' : $this->Compose($row)['speech'];
    }

    /** Free announcement on all active devices of group 0 (all), without bell. */
    public function Say(string $Text): bool
    {
        $row = ['Name' => $this->Translate('Announcement'), 'Bell' => false, 'Group' => 0, 'Intro' => '', 'Outro' => ''];
        $text = trim($this->Fill($Text));
        if ($text === '') {
            return false;
        }
        $this->Deliver($row, ['speech' => $text, 'message' => $text, 'severity' => 0, 'reasons' => []]);
        return true;
    }

    /** Serves the spoken MP3 and the bell to the players. */
    protected function ProcessHookData()
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!preg_match('~/(speech|bell)-([0-9a-f]+)\.mp3$~', $path, $m) || !hash_equals($this->ReadAttributeString('HookToken'), $m[2])) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $media = $m[1] === 'bell' ? $this->ReadPropertyInteger('BellMedia') : (int) @$this->GetIDForIdent('Speech');
        $data = $media > 0 && IPS_MediaExists($media) ? base64_decode(IPS_GetMediaContent($media)) : '';
        if ($data === '' || $data === false) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        header('Content-Type: audio/mpeg');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: no-cache');
        echo $data;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Composition
    // ---------------------------------------------------------------------------------------------------------------

    /** Collects the texts of all active blocks of the announcement: speech, message (with "Notice:" line), severity, reasons. */
    private function Compose(array $row): array
    {
        $context = $this->Context((string) ($row['Time'] ?? date('H:i')));
        $blocks = array_values(array_filter(
            json_decode($this->ReadPropertyString('Blocks'), true) ?: [],
            fn ($b) => is_array($b) && !empty($b['Active']) && (string) ($b['Announcement'] ?? '') === (string) $row['Name']
        ));
        usort($blocks, fn ($a, $b) => (int) ($a['Position'] ?? 0) <=> (int) ($b['Position'] ?? 0));
        $texts = [];
        $severity = 0;
        $reasons = [];
        $intro = trim($this->Fill((string) ($row['Intro'] ?? '')));
        if ($intro !== '') {
            $texts[] = $intro;
        }
        foreach ($blocks as $block) {
            foreach ($this->BlockItems($block, $context, (string) $row['Name']) as $item) {
                $text = trim((string) ($item['text'] ?? ''));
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
        $outro = trim($this->Fill((string) ($row['Outro'] ?? '')));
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

    /** Items of one block: plain text, variable, script or module with GetAnnouncement. */
    private function BlockItems(array $block, string $context, string $name): array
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
                    $formatted = GetValueFormatted($id);
                    $text = $template === '' ? IPS_GetName($id) . ': ' . $formatted : str_replace(['{value}', '{raw}'], [$formatted, (string) $value], $template);
                    $alert = $this->ConditionMet((int) ($block['Condition'] ?? 0), $value, (string) ($block['Value'] ?? ''));
                    return [['text' => $this->Fill($text), 'severity' => $alert ? 2 : 0, 'reason' => (string) ($block['Reason'] ?? '')]];
                case OBJECTTYPE_SCRIPT:
                    $result = (string) IPS_RunScriptWaitEx($id, ['CONTEXT' => $context, 'ANNOUNCEMENT' => $name, 'TEXT' => $template]);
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

    /** Placeholders {date}, {time}, {weekday}, {var:12345}. */
    private function Fill(string $text): string
    {
        $text = str_replace(
            ['{date}', '{time}', '{weekday}'],
            [date('j.') . ' ' . $this->Translate(['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'][(int) date('n') - 1]),
                date('H:i'), $this->Translate(self::WEEKDAYS[(int) date('w')])],
            $text
        );
        return (string) preg_replace_callback('/\{var:(\d+)\}/', function ($m)
        {
            $id = (int) $m[1];
            return IPS_VariableExists($id) ? GetValueFormatted($id) : '';
        }, $text);
    }

    /** morning (before 11), noon (before 15) or evening. */
    private function Context(string $time): string
    {
        $hour = (int) substr($time, 0, 2);
        return $hour < 11 ? 'morning' : ($hour < 15 ? 'noon' : 'evening');
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Delivery
    // ---------------------------------------------------------------------------------------------------------------

    private function Deliver(array $row, array $result): void
    {
        $name = (string) $row['Name'];
        $this->SetValue('LastText', $result['message']);
        $this->SetValue('LastRun', time());
        $this->SetValue('LastSeverity', (int) $result['severity']);
        $this->SendDebug('Announcement ' . $name, $result['message'], 0);

        $visualization = $this->ReadPropertyInteger('NotifyVisualization');
        if ($visualization > 0 && IPS_InstanceExists($visualization) && $result['message'] !== ''
            && (!$this->ReadPropertyBoolean('NotifyOnlyAlerts') || $result['severity'] === 2)) {
            @VISU_PostNotification($visualization, $name, $result['message'], $result['severity'] === 2 ? 'Warning' : 'Information', $this->InstanceID);
        }
        $script = $this->ReadPropertyInteger('MessageScript');
        if ($script > 0 && IPS_ScriptExists($script)) {
            IPS_RunScriptEx($script, ['TITLE' => $name, 'TEXT' => $result['message'], 'SPOKEN' => $result['speech'],
                'SEVERITY'                    => (string) $result['severity'], 'REASONS' => implode(', ', $result['reasons']), 'INSTANCE' => (string) $this->InstanceID]);
        }

        $blocked = $this->AudioBlocked();
        if ($blocked !== '') {
            $this->LogMessage(sprintf($this->Translate('%s: audio suppressed (%s)'), $name, $blocked), KL_MESSAGE);
            return;
        }
        $devices = $this->ActiveDevices((int) ($row['Group'] ?? 0));
        $audioScript = $this->ReadPropertyInteger('AudioScript');
        $bell = !empty($row['Bell']) ? $this->BellURL() : '';
        if ($devices === [] && $audioScript <= 0) {
            return;
        }
        if (!IPS_SemaphoreEnter('INFOA_' . $this->InstanceID, 120000)) {
            $this->LogMessage($this->Translate('Another announcement is still playing, skipped'), KL_WARNING);
            return;
        }
        try {
            $needsMp3 = $result['speech'] !== '' && ($audioScript > 0 || array_filter($devices, fn ($d) => in_array($d['type'], ['sonos', 'fully'], true)) !== []);
            $speech = $needsMp3 ? $this->SpeechURL($result['parts']) : '';
            $this->PowerOn($devices);
            foreach ($devices as $device) {
                try {
                    switch ($device['type']) {
                        case 'echo':
                            if ($result['speech'] !== '') {
                                if ($this->ReadPropertyInteger('EchoMode') === 1) {
                                    ECHOREMOTE_Announcement($device['id'], $result['speech']);
                                } else {
                                    ECHOREMOTE_TextToSpeechVolume($device['id'], $result['speech'], $device['volume']);
                                }
                            }
                            break;
                        case 'fully':
                            FKB_setAudioVolume($device['id'], $device['volume'], 3);
                            if ($speech !== '') {
                                FKB_playSound($device['id'], $speech, false, 3);
                            } elseif ($result['speech'] !== '') {
                                FKB_textToSpeech($device['id'], $result['speech']);
                            } elseif ($bell !== '' && str_starts_with($bell, 'http')) {
                                FKB_playSound($device['id'], $bell, false, 3);
                            }
                            break;
                        case 'webos':
                            if ($result['speech'] !== '') {
                                WEBOS_Notify($device['id'], mb_substr($result['speech'], 0, 250));
                            }
                            break;
                    }
                } catch (Throwable $e) {
                    $this->LogMessage(sprintf($this->Translate('Output to #%d failed: %s'), $device['id'], $e->getMessage()), KL_WARNING);
                }
            }
            if ($audioScript > 0 && IPS_ScriptExists($audioScript)) {
                IPS_RunScriptEx($audioScript, ['TITLE' => $name, 'TEXT' => $result['speech'], 'MP3' => $speech, 'BELL' => $bell, 'INSTANCE' => (string) $this->InstanceID]);
            }
            $sonos = array_values(array_filter($devices, fn ($d) => $d['type'] === 'sonos'));
            $files = array_values(array_filter([$bell, $speech], fn ($f) => $f !== ''));
            if ($sonos !== [] && $files !== []) {
                $others = [];
                foreach (array_slice($sonos, 1) as $device) {
                    $others[$device['id']] = ['volume' => (string) $device['volume']];
                }
                try {
                    if ($others === []) {
                        SNS_PlayFiles($sonos[0]['id'], json_encode($files), (string) $sonos[0]['volume']);
                    } else {
                        SNS_PlayFilesGrouping($sonos[0]['id'], json_encode($others), json_encode($files), (string) $sonos[0]['volume']);
                    }
                } catch (Throwable $e) {
                    $this->LogMessage(sprintf($this->Translate('Output to #%d failed: %s'), $sonos[0]['id'], $e->getMessage()), KL_WARNING);
                }
            }
        } finally {
            IPS_SemaphoreLeave('INFOA_' . $this->InstanceID);
        }
    }

    /** Reason why no audio is played ('' = audio allowed): switched off, condition variable false, quiet time. */
    private function AudioBlocked(): string
    {
        if (!$this->GetValue('Enabled')) {
            return $this->Translate('switched off');
        }
        foreach (json_decode($this->ReadPropertyString('Conditions'), true) ?: [] as $condition) {
            $id = (int) ($condition['VariableID'] ?? 0);
            if ($id > 0 && IPS_VariableExists($id) && !GetValue($id)) {
                return sprintf($this->Translate('condition %s'), IPS_GetName($id));
            }
        }
        $from = $this->ReadPropertyString('QuietFrom');
        $to = $this->ReadPropertyString('QuietTo');
        if (preg_match('/^\d{1,2}:\d{2}$/', $from) && preg_match('/^\d{1,2}:\d{2}$/', $to)) {
            $now = date('H:i');
            $from = str_pad($from, 5, '0', STR_PAD_LEFT);
            $to = str_pad($to, 5, '0', STR_PAD_LEFT);
            if ($from <= $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to)) {
                return $this->Translate('quiet time');
            }
        }
        return '';
    }

    /** Active devices of the group with their own enable variable switched on. */
    private function ActiveDevices(int $group): array
    {
        $devices = [];
        foreach (json_decode($this->ReadPropertyString('Devices'), true) ?: [] as $row) {
            $id = (int) ($row['InstanceID'] ?? 0);
            if (empty($row['Active']) || $id <= 0 || !IPS_InstanceExists($id)) {
                continue;
            }
            if ($group > 0 && empty($row['G' . $group])) {
                continue;
            }
            $enable = (int) ($row['EnableVariable'] ?? 0);
            if ($enable > 0 && IPS_VariableExists($enable) && !GetValue($enable)) {
                continue;
            }
            $type = self::DEVICE_MODULES[IPS_GetInstance($id)['ModuleInfo']['ModuleID']][0] ?? '';
            if ($type === '') {
                continue;
            }
            $devices[] = ['id' => $id, 'type' => $type, 'volume' => max(0, min(100, (int) ($row['Volume'] ?? 20))),
                'power'        => (int) ($row['PowerVariable'] ?? 0), 'delay' => max(0, min(90, (int) ($row['PowerDelay'] ?? 0)))];
        }
        return $devices;
    }

    /** Switches on the power variables (e.g. smart plug of the speakers) that are off and waits the longest delay. */
    private function PowerOn(array $devices): void
    {
        $wait = 0;
        foreach ($devices as $device) {
            $id = $device['power'];
            if ($id > 0 && IPS_VariableExists($id) && !GetValue($id)) {
                RequestAction($id, true);
                $wait = max($wait, $device['delay']);
            }
        }
        if ($wait > 0) {
            IPS_Sleep($wait * 1000);
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Speech (MP3) and bell
    // ---------------------------------------------------------------------------------------------------------------

    /** Creates the MP3 of the speech, stores it in the media object "Speech" and returns its URL ('' on error). */
    private function SpeechURL(array $parts): string
    {
        try {
            $mp3 = $this->Synthesize($parts);
        } catch (Throwable $e) {
            $this->LogMessage(sprintf($this->Translate('Speech synthesis failed: %s'), $e->getMessage()), KL_ERROR);
            return '';
        }
        if ($this->IsURL($mp3)) {
            return $mp3;
        }
        $media = @$this->GetIDForIdent('Speech');
        if (!$media) {
            $media = IPS_CreateMedia(MEDIATYPE_SOUND);
            IPS_SetParent($media, $this->InstanceID);
            IPS_SetIdent($media, 'Speech');
            IPS_SetName($media, $this->Translate('Last announcement (MP3)'));
            IPS_SetPosition($media, 10);
            IPS_SetMediaFile($media, 'media/' . $media . '.mp3', false);
        }
        IPS_SetMediaContent($media, base64_encode($mp3));
        return $this->BaseURL() . '/speech-' . $this->ReadAttributeString('HookToken') . '.mp3?v=' . time();
    }

    /** http(s) URL or Samba path (//server/share/file) – short, without blanks; base64 MP3 data also starts with "//". */
    private function IsURL(string $value): bool
    {
        return strlen($value) < 1000 && preg_match('~^(https?://|//)[A-Za-z0-9.\-]+(:\d+)?/[^\s]*$~', $value) === 1
            && (str_starts_with($value, 'http') || preg_match('~\.(mp3|wav|m4a|ogg)$~i', $value) === 1);
    }

    /** MP3 data (or a URL from a TTS script) of the text parts with the selected provider. */
    private function Synthesize(array $parts): string
    {
        $text = implode(' ', $parts);
        switch ($this->ReadPropertyInteger('TTSProvider')) {
            case 1:
                $polly = $this->ReadPropertyInteger('PollyInstance');
                foreach (['TTSAWSPOLLY_GenerateData', 'POLLY_getMP3'] as $function) {
                    if (function_exists($function) && $polly > 0 && IPS_InstanceExists($polly)) {
                        $data = (string) $function($polly, $text);
                        if (strlen($data) > 100) {
                            return $data;
                        }
                    }
                }
                throw new Exception($this->Translate('No Polly instance with GenerateData/getMP3'));
            case 2:
                $script = $this->ReadPropertyInteger('TTSScript');
                if ($script <= 0 || !IPS_ScriptExists($script)) {
                    throw new Exception($this->Translate('No TTS script selected'));
                }
                $result = trim((string) IPS_RunScriptWaitEx($script, ['TEXT' => $text]));
                if ($this->IsURL($result)) {
                    return $result;
                }
                $decoded = base64_decode($result, true);
                $data = $decoded !== false && strlen($decoded) > 100 ? $decoded : $result;
                if (strlen($data) < 100) {
                    throw new Exception($this->Translate('The TTS script returned no MP3'));
                }
                return $data;
            default:
                return $this->GoogleTTS($parts);
        }
    }

    private function GoogleTTS(array $parts): string
    {
        $key = trim($this->ReadPropertyString('GoogleKey'));
        if ($key === '') {
            throw new Exception($this->Translate('Google API key missing'));
        }
        $ssml = '<speak>' . implode('<break time="400ms"/>', array_map(fn ($p) => htmlspecialchars($p, ENT_XML1 | ENT_QUOTES, 'UTF-8'), $parts)) . '</speak>';
        $chars = mb_strlen($ssml, 'UTF-8');
        $usage = json_decode($this->ReadAttributeString('Usage'), true) ?: [];
        if (($usage['month'] ?? '') !== date('Y-m')) {
            $usage = ['month' => date('Y-m'), 'chars' => 0];
        }
        $limit = $this->ReadPropertyInteger('MonthlyLimit');
        if ($limit > 0 && $usage['chars'] + $chars > $limit) {
            throw new Exception(sprintf($this->Translate('Monthly limit of %d characters reached'), $limit));
        }
        $voice = trim($this->ReadPropertyString('GoogleVoice')) ?: 'de-DE-Wavenet-F';
        $request = ['input'  => ['ssml' => $ssml], 'voice' => ['languageCode' => implode('-', array_slice(explode('-', $voice), 0, 2)), 'name' => $voice],
            'audioConfig'    => ['audioEncoding' => 'MP3']];
        $curl = curl_init(self::GOOGLE_TTS);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER                 => ['Content-Type: application/json; charset=utf-8', 'X-goog-api-key: ' . $key],
            CURLOPT_POSTFIELDS                 => json_encode($request)]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        $json = is_string($response) ? json_decode($response, true) : null;
        $audio = base64_decode((string) ($json['audioContent'] ?? ''), true);
        if ($status !== 200 || $audio === false || strlen($audio) < 100) {
            throw new Exception(sprintf('Google HTTP %d %s %s', $status, $error, (string) ($json['error']['message'] ?? '')));
        }
        $usage['chars'] += $chars;
        $this->WriteAttributeString('Usage', json_encode($usage));
        return $audio;
    }

    /** URL of the bell: own URL (Samba share or http) or the selected media object via the WebHook. */
    private function BellURL(): string
    {
        $url = trim($this->ReadPropertyString('BellURL'));
        if ($url !== '') {
            return $url;
        }
        $media = $this->ReadPropertyInteger('BellMedia');
        return $media > 0 && IPS_MediaExists($media) ? $this->BaseURL() . '/bell-' . $this->ReadAttributeString('HookToken') . '.mp3' : '';
    }

    private function BaseURL(): string
    {
        $base = rtrim(trim($this->ReadPropertyString('BaseURL')), '/');
        if ($base === '') {
            $ip = '127.0.0.1';
            foreach (Sys_GetNetworkInfo() as $adapter) {
                if (!empty($adapter['IP']) && $adapter['IP'] !== '127.0.0.1') {
                    $ip = $adapter['IP'];
                    break;
                }
            }
            $base = 'http://' . $ip . ':3777';
        }
        return $base . $this->HookPath();
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Configuration helpers
    // ---------------------------------------------------------------------------------------------------------------

    private function AnnouncementRows(): array
    {
        return array_values(array_filter(
            json_decode($this->ReadPropertyString('Announcements'), true) ?: [],
            fn ($r) => is_array($r) && trim((string) ($r['Name'] ?? '')) !== ''
        ));
    }

    private function FindAnnouncement(string $name): ?array
    {
        foreach ($this->AnnouncementRows() as $row) {
            if ((string) $row['Name'] === $name) {
                return $row;
            }
        }
        return null;
    }

    /** Next time (>= $from) of an active announcement, or null. */
    private function DueTime(array $row, int $from): ?int
    {
        if (empty($row['Active']) || !preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) ($row['Time'] ?? '')), $m)) {
            return null;
        }
        for ($day = 0; $day <= 8; $day++) {
            $date = strtotime('+' . $day . ' day', strtotime('today', $from));
            $time = mktime((int) $m[1], (int) $m[2], 0, (int) date('n', $date), (int) date('j', $date), (int) date('Y', $date));
            if ($time >= $from && $this->DayMatches((int) ($row['Days'] ?? 0), $time)) {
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

    /** Device list: saved rows plus all instances of supported modules (new ones inactive). */
    private function DeviceRows(bool $search = true): array
    {
        $rows = [];
        foreach (json_decode($this->ReadPropertyString('Devices'), true) ?: [] as $row) {
            $id = (int) ($row['InstanceID'] ?? 0);
            if ($id > 0 && IPS_InstanceExists($id)) {
                $rows[$id] = $row;
            }
        }
        foreach (self::DEVICE_MODULES as $module => [$type, $caption]) {
            foreach (IPS_GetInstanceListByModuleID($module) as $id) {
                if (!isset($rows[$id]) && $search) {
                    $rows[$id] = ['Active' => false, 'InstanceID' => $id, 'Volume' => 20, 'G1' => false, 'G2' => false, 'G3' => false,
                        'PowerVariable'    => 0, 'PowerDelay' => 0, 'EnableVariable' => 0];
                }
                if (isset($rows[$id])) {
                    $rows[$id]['Type'] = $caption;
                    $rows[$id]['Name'] = IPS_GetLocation($id);
                }
            }
        }
        return array_values($rows);
    }

    /** Block list plus one (inactive) row per instance with the announcement interface that is not used yet. */
    private function SourceRows(string $announcement): array
    {
        $rows = array_values(json_decode($this->ReadPropertyString('Blocks'), true) ?: []);
        $used = array_map(fn ($r) => (int) ($r['ObjectID'] ?? 0), $rows);
        $position = count($rows) * 10;
        foreach (IPS_GetInstanceList() as $id) {
            if ($id === $this->InstanceID || in_array($id, $used, true)) {
                continue;
            }
            $prefix = (string) (IPS_GetModule(IPS_GetInstance($id)['ModuleInfo']['ModuleID'])['Prefix'] ?? '');
            if ($prefix !== '' && function_exists($prefix . '_GetAnnouncement')) {
                $position += 10;
                $rows[] = ['Active' => false, 'Announcement' => $announcement, 'Position' => $position, 'ObjectID' => $id, 'Text' => '',
                    'Condition'     => 0, 'Value' => '', 'Reason' => '', 'MinSeverity' => 0];
            }
        }
        return $rows;
    }

    private function PreviewText(string $name): string
    {
        $row = $this->FindAnnouncement($name);
        if ($row === null) {
            return '-';
        }
        $result = $this->Compose($row);
        return $result['message'] === '' ? $this->Translate('(empty)') : $result['message'];
    }

    private function CheckConfiguration(): int
    {
        if ($this->ReadPropertyInteger('TTSProvider') === 0 && trim($this->ReadPropertyString('GoogleKey')) === '') {
            foreach (json_decode($this->ReadPropertyString('Devices'), true) ?: [] as $row) {
                $id = (int) ($row['InstanceID'] ?? 0);
                if (!empty($row['Active']) && $id > 0 && IPS_InstanceExists($id)
                    && in_array(self::DEVICE_MODULES[IPS_GetInstance($id)['ModuleInfo']['ModuleID']][0] ?? '', ['sonos', 'fully'], true)) {
                    return self::STATUS_NO_TTS;
                }
            }
        }
        return IS_ACTIVE;
    }

    private function ReferencedObjects(): array
    {
        $ids = [];
        foreach (['WorkdayVariable', 'PollyInstance', 'TTSScript', 'BellMedia', 'NotifyVisualization', 'MessageScript', 'AudioScript'] as $property) {
            $ids[] = $this->ReadPropertyInteger($property);
        }
        foreach (json_decode($this->ReadPropertyString('Blocks'), true) ?: [] as $row) {
            $ids[] = (int) ($row['ObjectID'] ?? 0);
        }
        foreach (json_decode($this->ReadPropertyString('Devices'), true) ?: [] as $row) {
            foreach (['InstanceID', 'PowerVariable', 'EnableVariable'] as $field) {
                $ids[] = (int) ($row[$field] ?? 0);
            }
        }
        foreach (json_decode($this->ReadPropertyString('Conditions'), true) ?: [] as $row) {
            $ids[] = (int) ($row['VariableID'] ?? 0);
        }
        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0 && IPS_ObjectExists($id))));
    }

    // ---------------------------------------------------------------------------------------------------------------
    // WebHook
    // ---------------------------------------------------------------------------------------------------------------

    private function HookPath(): string
    {
        return '/hook/InfoAnnouncements' . $this->InstanceID;
    }

    private function RegisterHook(): void
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_CONTROL);
        if ($ids === []) {
            $this->LogMessage($this->Translate('WebHook Control not found, MP3 output is not available'), KL_WARNING);
            return;
        }
        $hooks = json_decode(IPS_GetProperty($ids[0], 'Hooks'), true) ?: [];
        foreach ($hooks as $hook) {
            if ($hook['Hook'] === $this->HookPath() && $hook['TargetID'] === $this->InstanceID) {
                return;
            }
        }
        $hooks = array_values(array_filter($hooks, fn (array $hook): bool => $hook['Hook'] !== $this->HookPath()));
        $hooks[] = ['Hook' => $this->HookPath(), 'TargetID' => $this->InstanceID];
        IPS_SetProperty($ids[0], 'Hooks', json_encode($hooks));
        IPS_ApplyChanges($ids[0]);
    }

    private function UnregisterHook(): void
    {
        $ids = IPS_GetInstanceListByModuleID(self::WEBHOOK_CONTROL);
        if ($ids === []) {
            return;
        }
        $hooks = json_decode(IPS_GetProperty($ids[0], 'Hooks'), true) ?: [];
        $rest = array_values(array_filter($hooks, fn (array $hook): bool => $hook['Hook'] !== $this->HookPath()));
        if (count($rest) !== count($hooks)) {
            IPS_SetProperty($ids[0], 'Hooks', json_encode($rest));
            IPS_ApplyChanges($ids[0]);
        }
    }
}
