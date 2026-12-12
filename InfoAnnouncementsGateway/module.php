<?php

declare(strict_types=1);

/**
 * Info Announcements Gateway – common part of all announcements: output devices (Sonos, Echo, Fully Kiosk, LG webOS, own script),
 * speech synthesis (Google, Polly, script), bell, conditions and quiet time for audio, messages (push, script).
 * The announcements (module "Info Announcement") send their texts with SendDataToParent; the gateway plays them.
 * The spoken MP3 is kept in a media object of the gateway and served to the players by its WebHook.
 */
class InfoAnnouncementsGateway extends IPSModule
{
    private const WEBHOOK_CONTROL = '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}';
    private const DATA_TO_CHILDREN = '{8F98F60D-6D55-48CE-8116-CEB394EBD68E}';
    // module ID => [type, caption]
    private const DEVICE_MODULES = [
        '{52F6586D-A1C7-AAC6-309B-E12A70F6EEF6}' => ['sonos', 'Sonos'],
        '{496AB8B5-396A-40E4-AF41-32F4C48AC90D}' => ['echo', 'Echo'],
        '{D632C897-19CA-2750-A12A-8550700655C3}' => ['fully', 'Fully Kiosk'],
        '{4E7979D8-52BE-43A9-9B4D-BDD8702D67ED}' => ['webos', 'LG webOS']
    ];
    private const STATUS_NO_TTS = 201;
    private const GOOGLE_TTS = 'https://texttospeech.googleapis.com/v1/text:synthesize';

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Devices', '[]');
        $this->RegisterPropertyString('Conditions', '[]');
        $this->RegisterPropertyString('QuietFrom', '');
        $this->RegisterPropertyString('QuietTo', '');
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
        $this->RegisterPropertyBoolean('MessageEnabled', false);
        $this->RegisterPropertyInteger('MessageList', 0);
        $this->RegisterPropertyInteger('MessageCategoryInfo', -1);
        $this->RegisterPropertyInteger('MessageCategoryNotice', 2);
        $this->RegisterPropertyInteger('MessageCategoryAlert', 1);
        $this->RegisterPropertyInteger('MessageHours', 24);
        $this->RegisterPropertyInteger('AudioScript', 0);
        $this->RegisterPropertyString('SharedQueue', '');
        $this->RegisterPropertyInteger('SharedQueueWait', 300);

        $this->RegisterAttributeString('HookToken', '');
        $this->RegisterAttributeString('Usage', '{}');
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

        $this->RegisterVariableBoolean('Enabled', $this->Translate('Audio on (all announcements)'), '~Switch', 1);
        $this->EnableAction('Enabled');
        $this->RegisterVariableString('LastText', $this->Translate('Last announcement'), '', 2);
        $this->RegisterVariableInteger('LastRun', $this->Translate('Last announcement at'), '~UnixTimestamp', 3);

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
                $this->UpdateFormField('Devices', 'values', json_encode($this->DeviceRows(true)));
                break;
            case 'SayTest':
                $this->Say((string) $Value);
                break;
            case 'MessageEnabled':
                foreach (['MessageList', 'MessageCategories'] as $field) {
                    $this->UpdateFormField($field, 'visible', (bool) $Value);
                }
                break;
            default:
                throw new Exception('Invalid ident');
        }
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $walk = function (array &$items) use (&$walk): void
        {
            foreach ($items as &$item) {
                if (($item['name'] ?? '') === 'Devices') {
                    $item['values'] = $this->DeviceRows(false);
                }
                if (in_array($item['name'] ?? '', ['MessageList', 'MessageCategories'], true)) {
                    $item['visible'] = $this->ReadPropertyBoolean('MessageEnabled');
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
        return (string) json_encode($form);
    }

    /** Announcement from an "Info Announcement" instance: {"Action":"Deliver","Payload":{name, speech, parts, message, severity, reasons, bell, group}}. */
    public function ForwardData($JSONString): string
    {
        $data = json_decode($JSONString, true);
        if (($data['Action'] ?? '') === 'Deliver' && is_array($data['Payload'] ?? null)) {
            return $this->Deliver($data['Payload']);
        }
        return '';
    }

    /** Free announcement on all active devices (no bell). */
    public function Say(string $Text): bool
    {
        $text = trim($Text);
        if ($text === '') {
            return false;
        }
        $this->Deliver(['name'  => $this->Translate('Announcement'), 'speech' => $text, 'parts' => [$text], 'message' => $text,
            'severity'          => 0, 'reasons' => [], 'bell' => false, 'group' => 0]);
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
    // Delivery
    // ---------------------------------------------------------------------------------------------------------------

    /** Writes the messages and plays the announcement. Returns the result: played, suppressed: <reason>, no devices, busy. */
    private function Deliver(array $a): string
    {
        $name = (string) ($a['name'] ?? '');
        $speech = trim((string) ($a['speech'] ?? ''));
        $parts = array_values(array_filter((array) ($a['parts'] ?? []), fn ($p) => trim((string) $p) !== ''));
        $message = (string) ($a['message'] ?? $speech);
        $severity = (int) ($a['severity'] ?? 0);
        $reasons = (array) ($a['reasons'] ?? []);
        if ($message !== '') {
            $this->SetValue('LastText', $name . ': ' . $message);
            $this->SetValue('LastRun', time());
        }
        $visualization = $this->ReadPropertyInteger('NotifyVisualization');
        if ($visualization > 0 && IPS_InstanceExists($visualization) && $message !== ''
            && (!$this->ReadPropertyBoolean('NotifyOnlyAlerts') || $severity === 2)) {
            @VISU_PostNotification($visualization, $name, $message, $severity === 2 ? 'Warning' : 'Information', $this->InstanceID);
        }
        $this->MessageEntry($a, $name, $message, $severity);
        $script = $this->ReadPropertyInteger('MessageScript');
        if ($script > 0 && IPS_ScriptExists($script) && $message !== '') {
            IPS_RunScriptEx($script, ['TITLE' => $name, 'TEXT' => $message, 'SPOKEN' => $speech, 'SEVERITY' => (string) $severity,
                'REASONS'                     => implode(', ', $reasons), 'INSTANCE' => (string) $this->InstanceID]);
        }

        $blocked = $this->AudioBlocked();
        if ($blocked !== '') {
            $this->LogMessage(sprintf($this->Translate('%s: audio suppressed (%s)'), $name, $blocked), KL_MESSAGE);
            return 'suppressed: ' . $blocked;
        }
        $devices = $this->ActiveDevices((int) ($a['group'] ?? 0));
        $audioScript = $this->ReadPropertyInteger('AudioScript');
        $bell = !empty($a['bell']) ? $this->BellURL() : '';
        // music after the speech (birthday song, jingle …): Samba path or http URL
        $sounds = array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($a['sounds'] ?? [])), fn ($s) => $this->IsURL($s)));
        if ($devices === [] && $audioScript <= 0) {
            return 'no devices';
        }
        $queue = trim($this->ReadPropertyString('SharedQueue'));
        $ticket = null;
        if ($queue !== '') {
            // shared FIFO queue with other scripts (same lock name): wait in line instead of talking over them
            $ticket = $this->QueueEnter($queue, $name, max(10, $this->ReadPropertyInteger('SharedQueueWait')));
            if ($ticket === null) {
                $this->LogMessage($this->Translate('Another announcement is still playing, skipped'), KL_WARNING);
                return 'busy';
            }
        } elseif (!IPS_SemaphoreEnter('INFOG_' . $this->InstanceID, 120000)) {
            $this->LogMessage($this->Translate('Another announcement is still playing, skipped'), KL_WARNING);
            return 'busy';
        }
        try {
            $needsMp3 = $speech !== '' && ($audioScript > 0 || array_filter($devices, fn ($d) => in_array($d['type'], ['sonos', 'fully'], true)) !== []);
            $mp3 = $needsMp3 ? $this->SpeechURL($parts !== [] ? $parts : [$speech]) : '';
            $this->PowerOn($devices);
            foreach ($devices as $device) {
                try {
                    switch ($device['type']) {
                        case 'echo':
                            if ($speech !== '') {
                                if ($this->ReadPropertyInteger('EchoMode') === 1) {
                                    ECHOREMOTE_Announcement($device['id'], $speech);
                                } else {
                                    ECHOREMOTE_TextToSpeechVolume($device['id'], $speech, $device['volume']);
                                }
                            }
                            break;
                        case 'fully':
                            FKB_setAudioVolume($device['id'], $device['volume'], 3);
                            if ($mp3 !== '' && str_starts_with($mp3, 'http')) {
                                FKB_playSound($device['id'], $mp3, false, 3);
                            } elseif ($speech !== '') {
                                FKB_textToSpeech($device['id'], $speech);
                            } elseif (str_starts_with($bell, 'http')) {
                                FKB_playSound($device['id'], $bell, false, 3);
                            }
                            break;
                        case 'webos':
                            if ($speech !== '') {
                                WEBOS_Notify($device['id'], mb_substr($speech, 0, 250));
                            }
                            break;
                    }
                } catch (Throwable $e) {
                    $this->LogMessage(sprintf($this->Translate('Output to #%d failed: %s'), $device['id'], $e->getMessage()), KL_WARNING);
                }
            }
            if ($audioScript > 0 && IPS_ScriptExists($audioScript)) {
                IPS_RunScriptEx($audioScript, ['TITLE' => $name, 'TEXT' => $speech, 'MP3' => $mp3, 'BELL' => $bell, 'SOUNDS' => implode(',', $sounds),
                    'INSTANCE'                         => (string) $this->InstanceID]);
            }
            $sonos = array_values(array_filter($devices, fn ($d) => $d['type'] === 'sonos'));
            $files = array_values(array_filter(array_merge([$bell, $mp3], $sounds), fn ($f) => $f !== ''));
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
            if ($ticket !== null) {
                $this->QueueLeave($queue, $ticket);
            } else {
                IPS_SemaphoreLeave('INFOG_' . $this->InstanceID);
            }
        }
        return 'played';
    }

    /**
     * Shared FIFO queue: ticket file <kernel>/announce_queue_<name>.json (under flock) plus the semaphore <name>.
     * A ticket waits until it is first in line AND IPS_SemaphoreEnter(<name>, 0) succeeds, so scripts that only take
     * the semaphore are respected too. Waiting tickets refresh "seen"; tickets without a sign of life for 15 s or past
     * their deadline are dropped. The holder keeps its ticket ("active") for at most 300 s.
     */
    private function QueueEnter(string $name, string $who, int $waitS): ?string
    {
        $id = bin2hex(random_bytes(6));
        $deadline = time() + $waitS;
        $who = 'INFOG #' . $this->InstanceID . ' ' . $who;
        $this->QueueUpdate($name, function (array $t) use ($id, $who, $deadline): array
        {
            $t[] = ['id' => $id, 'who' => $who, 't' => time(), 'seen' => time(), 'deadline' => $deadline];
            return $t;
        });
        $logged = false;
        while (true) {
            $head = null;
            $this->QueueUpdate($name, function (array $t) use (&$head, $id, $who, $deadline): array
            {
                $found = false;
                foreach ($t as &$e) {
                    if ($e['id'] === $id) {
                        $e['seen'] = time();
                        $found = true;
                    }
                }
                unset($e);
                if (!$found) {
                    $t[] = ['id' => $id, 'who' => $who, 't' => time(), 'seen' => time(), 'deadline' => $deadline];
                }
                $head = $t[0]['id'] ?? null;
                return $t;
            });
            if ($head === $id && IPS_SemaphoreEnter($name, 0)) {
                $this->QueueUpdate($name, function (array $t) use ($id): array
                {
                    foreach ($t as &$e) {
                        if ($e['id'] === $id) {
                            $e['deadline'] = time() + 300;
                            $e['active'] = true;
                        }
                    }
                    unset($e);
                    return $t;
                });
                return $id;
            }
            if (!$logged) {
                $this->SendDebug('Queue', $who . ' waiting', 0);
                $logged = true;
            }
            if (time() >= $deadline) {
                $this->QueueUpdate($name, fn (array $t): array => array_values(array_filter($t, fn ($e) => $e['id'] !== $id)));
                return null;
            }
            usleep(300000);
        }
    }

    private function QueueLeave(string $name, string $id): void
    {
        IPS_SemaphoreLeave($name);
        $this->QueueUpdate($name, fn (array $t): array => array_values(array_filter($t, fn ($e) => $e['id'] !== $id)));
    }

    private function QueueUpdate(string $name, callable $fn): void
    {
        $file = IPS_GetKernelDir() . 'announce_queue_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name) . '.json';
        $h = @fopen($file, 'c+');
        if ($h === false) {
            return;
        }
        try {
            flock($h, LOCK_EX);
            $data = json_decode((string) stream_get_contents($h), true);
            $t = is_array($data['tickets'] ?? null) ? $data['tickets'] : [];
            $now = time();
            $t = array_values(array_filter($t, fn ($e) => is_array($e) && isset($e['id']) && (int) ($e['deadline'] ?? 0) > $now
                && (!empty($e['active']) || (int) ($e['seen'] ?? 0) > $now - 15)));
            $t = array_values($fn($t));
            ftruncate($h, 0);
            rewind($h);
            fwrite($h, (string) json_encode(['tickets' => $t]));
            fflush($h);
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    /**
     * Entry in a message list of the module "Meldungszentrale" (MZ_AddMessage): list of the announcement or of the gateway,
     * category by severity, display duration in hours. $a['messageWhen']: 0 always, 1 only notices and alerts, 2 never.
     */
    private function MessageEntry(array $a, string $name, string $message, int $severity): void
    {
        $when = (int) ($a['messageWhen'] ?? 0);
        $list = (int) ($a['messageList'] ?? 0) > 0 ? (int) $a['messageList'] : $this->ReadPropertyInteger('MessageList');
        if (!$this->ReadPropertyBoolean('MessageEnabled') || $message === '' || $when === 2 || ($when === 1 && $severity === 0) || $list <= 0 || !IPS_InstanceExists($list) || !function_exists('MZ_AddMessage')) {
            return;
        }
        $category = [$this->ReadPropertyInteger('MessageCategoryInfo'), $this->ReadPropertyInteger('MessageCategoryNotice'),
            $this->ReadPropertyInteger('MessageCategoryAlert')][max(0, min(2, $severity))];
        $hours = $this->ReadPropertyInteger('MessageHours');
        try {
            MZ_AddMessage($list, $name, str_replace("\n", ' – ', $message), $category, $hours > 0 ? time() + $hours * 3600 : 0, true, (int) ($a['sender'] ?? $this->InstanceID));
        } catch (Throwable $e) {
            $this->LogMessage(sprintf($this->Translate('Message entry in #%d failed: %s'), $list, $e->getMessage()), KL_WARNING);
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
            $volume = (int) ($row['Volume'] ?? 20);
            $volumeVariable = (int) ($row['VolumeVariable'] ?? 0);
            if ($volumeVariable > 0 && IPS_VariableExists($volumeVariable)) {
                $volume = (int) GetValue($volumeVariable);
            }
            $devices[] = ['id' => $id, 'type' => $type, 'volume' => max(0, min(100, $volume)),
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
        $ssml = '<speak>' . implode('<break time="400ms"/>', array_map(fn ($p) => htmlspecialchars((string) $p, ENT_XML1 | ENT_QUOTES, 'UTF-8'), $parts)) . '</speak>';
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

    /** Device list: saved rows plus (with $search) all instances of supported modules, new ones inactive. */
    private function DeviceRows(bool $search): array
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
                    $rows[$id] = ['Active' => false, 'InstanceID' => $id, 'Volume' => 20, 'VolumeVariable' => 0, 'G1' => false, 'G2' => false, 'G3' => false,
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
        foreach (['PollyInstance', 'TTSScript', 'BellMedia', 'NotifyVisualization', 'MessageScript', 'AudioScript', 'MessageList'] as $property) {
            $ids[] = $this->ReadPropertyInteger($property);
        }
        foreach (json_decode($this->ReadPropertyString('Devices'), true) ?: [] as $row) {
            foreach (['InstanceID', 'PowerVariable', 'EnableVariable', 'VolumeVariable'] as $field) {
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
