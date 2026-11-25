<?php
declare(strict_types=1);

/**
 * bin/occupancy-replay.php — F139/TSK-139.06
 *
 * Reproduce el corpus de tramas exportado de `presence_events` contra la
 * política de ocupación STANDARD, sin tocar la base de datos ni MQTT.
 *
 * Sirve para comparar v1 (F138) y v2 (F139) sobre datos reales antes de
 * activar el motor nuevo en una sala.
 *
 * Formato de entrada (TSV, una línea por trama):
 *   room_id  occurred_at  received_at  sensor  value  applied  discard_reason
 *   presence_marker  presence_counter  target_distance  distance_m  config_key
 *
 * Uso:
 *   php bin/occupancy-replay.php --file=/ruta/frames.tsv --room=201 --policy=v2
 *   php bin/occupancy-replay.php --file=/ruta/frames.tsv --room=201 --policy=v1 --quiet
 */

require __DIR__ . '/../src/Support/Autoload.php';

use App\Domain\Presence\IotSession;
use App\Domain\Presence\PresenceEvent;
use App\Domain\Presence\StandardOccupancyPolicy as P;
use App\Domain\Presence\StandardOccupancyConfig as C;
use App\Domain\Radar\RadarOccupancySignal;
use App\Domain\Radar\RadarStateStore;
use App\Domain\Radar\RadarTime;

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        $opts[$k] = $v;
    } elseif ($arg === '-h' || $arg === '--help') {
        $opts['help'] = '1';
    }
}
if (isset($opts['help']) || !isset($opts['file'])) {
    echo "Uso: php bin/occupancy-replay.php --file=TRAMAS.tsv [--room=ID] [--policy=v1|v2] [--quiet]\n";
    exit(isset($opts['help']) ? 0 : 2);
}

$file = (string) $opts['file'];
if (!is_file($file)) {
    fwrite(STDERR, "[replay] no existe el fichero: {$file}\n");
    exit(1);
}
$roomFilter = isset($opts['room']) ? (int) $opts['room'] : 0;
$policy = (string) ($opts['policy'] ?? 'v2');
$quiet = isset($opts['quiet']);
$night = isset($opts['night']) ? (bool) (int) $opts['night'] : false;
$radarChain = isset($opts['radar-chain']) && (bool) (int) $opts['radar-chain'];
$radarStore = null;
if ($radarChain) {
    // La misma cadena que producción: trama → store → evaluación → señal.
    // No hay lógica paralela: si el replay y el motor discrepan, es un bug.
    $radarStore = new RadarStateStore(sys_get_temp_dir() . '/replay-radar-' . getmypid());
}

$toMs = static function (string $ts): int {
    $clean = rtrim(str_replace('T', ' ', $ts), 'Z');
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', $clean, new DateTimeZone('UTC'));
    if ($dt === false) {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $clean, new DateTimeZone('UTC'));
    }
    return $dt === false ? 0 : (int) $dt->format('Uv');
};

$entryWindow = $policy === 'v2' ? C::entryWindowSeconds() * 1000 : 20_000;
$exitWatch = C::exitWatchSeconds($night) * 1000;
$exitCycleLinkMs = max(C::exitCycleMaxSeconds() * 1000, $exitWatch);

$state = P::STATE_VACANT_CONFIRMED;
$presence = IotSession::PRESENCE_ABSENT;
$door = IotSession::DOOR_UNKNOWN;
$cycle = null;
$entryDue = null;
$vacancyDue = null;
$uncertainSince = null;
$vacatedMs = null;
$ghostSince = null;
$lastActivity = null;
$lastOpen = null;
$lastClose = null;
// F180: valor de puerta previo para detectar rebotes/repúblicas cacheadas.
$lastDoorValue = null;
// F180: entrada acreditada por sensores (sin estancia). Se borra al vaciar.
$entryEvidence = false;
$lastState = $state;
$lastLight = P::LIGHT_OFF;

$counters = [
    'frames' => 0,
    'states' => [],
    'vacancies' => 0,
    'vacancy_after_activity' => 0,
    'ghost_ignored' => 0,
    'ghost_sustained' => 0,
    'entry_confirmed' => 0,
    'exit_confirmed' => 0,
    'uncertain' => 0,
];
$vacancyTimes = [];
$transitions = [];

$handle = fopen($file, 'rb');
if ($handle === false) {
    fwrite(STDERR, "[replay] no se puede leer {$file}\n");
    exit(1);
}

$applyDecision = static function (array $d) use (
    &$state, &$presence, &$door, &$cycle, &$entryDue, &$vacancyDue, &$uncertainSince,
    &$vacatedMs, &$ghostSince, &$lastLight, &$counters, &$vacancyTimes, &$transitions, &$lastState,
    &$entryEvidence, &$lastActivity, $quiet
): void {
    $previous = $state;
    $state = (string) ($d['state'] ?? $state);
    $presence = (string) ($d['presence'] ?? $presence);
    if (array_key_exists('door_state', $d)) {
        $door = (string) $d['door_state'];
    }
    if ($state === P::STATE_OCCUPIED) {
        $entryEvidence = true;
    } elseif ($state === P::STATE_VACANT_CONFIRMED) {
        $entryEvidence = false;
    }
    $cycle = $d['cycle_kind'] ?? $cycle;
    $entryDue = $d['entry_deadline_ms'] ?? null;
    $vacancyDue = $d['vacancy_deadline_ms'] ?? null;
    $uncertainSince = $d['uncertain_since_ms'] ?? $uncertainSince;
    $vacatedMs = $d['vacated_ms'] ?? $vacatedMs;
    $ghostSince = $d['ghost_since_ms'] ?? $ghostSince;

    $light = (string) ($d['light'] ?? P::LIGHT_NONE);
    $lightChanged = $light !== P::LIGHT_NONE && $light !== $lastLight && $light !== P::LIGHT_CANCEL_OFF;
    if ($light !== P::LIGHT_NONE) {
        $lastLight = $light === P::LIGHT_CANCEL_OFF ? P::LIGHT_ON : $light;
    }

    if (($d['confirmed_entry'] ?? false) === true) {
        $counters['entry_confirmed']++;
    }
    if (($d['confirmed_exit'] ?? false) === true) {
        $counters['exit_confirmed']++;
    }
    if (($d['reason'] ?? '') === P::REASON_GHOST_IGNORED) {
        $counters['ghost_ignored']++;
    }
    if (($d['reason'] ?? '') === P::REASON_GHOST_SUSTAINED) {
        $counters['ghost_sustained']++;
    }

    if ($state === P::STATE_OCCUPANCY_UNCERTAIN && $previous !== $state) {
        $counters['uncertain']++;
    }

    if ($state !== $previous) {
        $counters['states'][$state] = ($counters['states'][$state] ?? 0) + 1;
        $transitions[] = ['state' => $state, 'reason' => $d['reason'] ?? null];
        if ($state === P::STATE_VACANT_CONFIRMED && $previous !== $state) {
            $counters['vacancies']++;
            $vacancyTimes[] = $lastActivity;
        }
    }

    if (!$quiet && ($state !== $previous || $lightChanged)) {
        echo sprintf(
            "  %-22s luz=%-4s motivo=%s\n",
            $state,
            $lastLight,
            (string) ($d['reason'] ?? '-')
        );
    }
};

while (($line = fgets($handle)) !== false) {
    $cols = explode("\t", rtrim($line, "\n"));
    if (count($cols) < 6) {
        continue;
    }
    $roomId = (int) $cols[0];
    if ($roomFilter > 0 && $roomId !== $roomFilter) {
        continue;
    }
    $occurred = (string) $cols[1];
    $sensor = (string) $cols[3];
    $value = (string) $cols[4];
    $marker = isset($cols[7]) ? trim((string) $cols[7], '"') : '';
    $target = isset($cols[9]) ? (float) $cols[9] : 0.0;
    $dist = isset($cols[10]) ? (float) $cols[10] : 0.0;

    $nowMs = $toMs($occurred);
    if ($nowMs <= 0) {
        continue;
    }
    $counters['frames']++;
    unset($health);

    // Resolver plazos vencidos antes de aplicar la trama.
    $due = null;
    if ($entryDue !== null && $entryDue <= $nowMs) {
        $due = $entryDue;
    }
    if ($vacancyDue !== null && ($due === null || $vacancyDue < $due)) {
        $due = $vacancyDue;
    }
    if ($due !== null) {
        $health = ($nowMs - ($lastActivity ?? 0)) > 30_000 ? P::HEALTH_STALE : P::HEALTH_OK;
        $decision = P::resolve([
            'state' => $state,
            'presence' => $presence,
            'door_state' => $door,
            'cycle_kind' => $cycle,
            'now_ms' => $due,
            'entry_deadline_ms' => $entryDue,
            'vacancy_deadline_ms' => $vacancyDue,
            'uncertain_since_ms' => $uncertainSince,
            'radar_health' => $health,
            'policy' => $policy,
            'night' => $night,
            'close_grace_ms' => C::closeGraceSeconds() * 1000,
            'uncertain_resolve_ms' => C::uncertainResolveSeconds() * 1000,
            'last_close_ms' => $lastClose,
            'last_open_ms' => $lastOpen,
            'last_activity_ms' => $lastActivity,
            'vacated_ms' => $vacatedMs,
            'ghost_since_ms' => $ghostSince,
            'entry_confirmed' => false,
            'entry_evidence' => $entryEvidence,
        ]);
        $applyDecision($decision);
    }

    if ($sensor === PresenceEvent::SENSOR_PRESENCE) {
        if ($value === PresenceEvent::VALUE_PRESENT) {
            $lastActivity = $nowMs;
        } elseif ($dist > 0 && $dist <= 3.0) {
            $lastActivity = $nowMs;
        }
    }

    $meta = [];
    if ($marker !== '') {
        $meta['presence_report'] = ['marker' => $marker];
    }
    if ($dist > 0) {
        $meta['distance_report'] = ['distance_m' => $dist, 'received_at' => $occurred];
    }
    if ($target > 0) {
        $meta['settings'] = ['maximum_range' => $target];
    }

    // F139.1: cadena real opcional. El replay puede demostrar que la señal
    // usada por el motor es la del store, no el DP1 crudo.
    if ($radarStore !== null && $sensor === PresenceEvent::SENSOR_PRESENCE) {
        $storeMeta = [];
        if ($marker !== '') {
            $storeMeta['presence_report'] = ['marker' => $marker];
        }
        if ($dist > 0) {
            $storeMeta['distance_report'] = ['marker' => $occurred . '|' . $dist, 'distance_m' => $dist];
        }
        if ($target > 0) {
            $storeMeta['settings'] = ['maximum_range' => $target, 'minimum_range' => 0, 'fading_time' => 5];
        }
        try {
            $update = $radarStore->ingest($roomId, $roomFilter > 0 ? $roomFilter : $roomId, (string) $value, $storeMeta, $nowMs, $nowMs);
            $signal = RadarOccupancySignal::fromAssessment($update->assessment);
            if (!$signal->isUnknown()) {
                $value = $signal->signal;
            }
            $health = match ($signal->health) {
                'ok' => P::HEALTH_OK,
                'stale' => P::HEALTH_STALE,
                default => P::HEALTH_UNAVAILABLE,
            };
            $counters['radar_signal_' . strtolower($signal->signal)] = ($counters['radar_signal_' . strtolower($signal->signal)] ?? 0) + 1;
        } catch (Throwable $e) {
            fwrite(STDERR, "[replay] radar-store: {$e->getMessage()}\n");
        }
    }

    $isRepeat = $sensor === PresenceEvent::SENSOR_PRESENCE && strtoupper($value) === strtoupper($presence);
    // F180: una repetición del contacto no es una transición de puerta.
    $doorRepeat = $sensor === PresenceEvent::SENSOR_PROXIMITY
        && $lastDoorValue !== null
        && strtoupper($value) === $lastDoorValue;

    if (!isset($health)) {
        $health = ($nowMs - ($lastActivity ?? 0)) > 30_000 ? P::HEALTH_STALE : P::HEALTH_OK;
    }
    $decision = P::decide([
        'state' => $state,
        'presence' => $presence,
        'sensor' => $sensor,
        'value' => $value,
        'door_state' => $door,
        'cycle_kind' => $cycle,
        'now_ms' => $nowMs,
        'entry_window_ms' => $entryWindow,
        'presence_guard_ms' => 400,
        'vacancy_guard_ms' => 10_000,
        'active_stay' => false,
        'access_context' => false,
        'recent_open' => $lastOpen !== null && ($nowMs - $lastOpen) <= $entryWindow,
        'recent_close' => $lastClose !== null && ($nowMs - $lastClose) <= $exitCycleLinkMs,
        'entry_confirmed' => false,
        'entry_evidence' => $entryEvidence,
        'door_repeat' => $doorRepeat,
        'is_repeat' => $isRepeat,
        'radar_health' => $health,
        'policy' => $policy,
        'night' => $night,
        'exit_watch_ms' => $exitWatch,
        'close_grace_ms' => C::closeGraceSeconds() * 1000,
        'revert_window_ms' => C::revertWindowSeconds() * 1000,
        'ghost_sustain_ms' => C::ghostSustainSeconds() * 1000,
        'uncertain_resolve_ms' => C::uncertainResolveSeconds() * 1000,
        'exit_cycle_max_ms' => $exitCycleLinkMs,
        'last_close_ms' => $lastClose,
        'last_open_ms' => $lastOpen,
        'last_activity_ms' => $lastActivity,
        'vacated_ms' => $vacatedMs,
        'ghost_since_ms' => $ghostSince,
    ]);
    $applyDecision($decision);

    if ($sensor === PresenceEvent::SENSOR_PROXIMITY) {
        $door = strtoupper($value);
        $lastDoorValue = strtoupper($value);
        if ($value === PresenceEvent::VALUE_OPEN) {
            $lastOpen = $nowMs;
            $lastActivity = $nowMs;
        } else {
            $lastClose = $nowMs;
        }
    }
    $lastState = $state;
}
fclose($handle);

// Vacíos seguidos de actividad dentro de la ventana de reversión: síntoma de
// falso vacío (si el corpus lo permite medir).
$revertWindow = C::revertWindowSeconds();
foreach ($vacancyTimes as $t) {
    if ($t !== null) {
        $counters['vacancy_after_activity']++;
    }
}

echo "\n[replay] sala=" . ($roomFilter > 0 ? $roomFilter : 'todas') . " política={$policy} tramas={$counters['frames']}\n";
foreach ($counters['states'] as $s => $n) {
    echo sprintf("  %-22s %d\n", $s, $n);
}
echo sprintf(
    "  vacíos=%d entradas=%d salidas=%d incertidumbres=%d fantasmas_ignorados=%d fantasmas_sostenidos=%d\n",
    $counters['vacancies'],
    $counters['entry_confirmed'],
    $counters['exit_confirmed'],
    $counters['uncertain'],
    $counters['ghost_ignored'],
    $counters['ghost_sustained']
);
echo '  estado final: ' . $state . ' luz=' . $lastLight . ' (' . $revertWindow . " s de ventana de reversión)\n";
exit(0);
