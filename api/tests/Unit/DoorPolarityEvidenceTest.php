<?php
declare(strict_types=1);

/**
 * F104.3.1/RF-219 — la polaridad se deduce del valor CRUDO del contacto con la
 * puerta físicamente cerrada (confirmación del operador), sin inferencia
 * circular sobre eventos ya canonizados.
 *
 * Regresión del incidente HOTEL1 (2026-11-24): puerta cerrada, último reporte
 * crudo `true` y evento canónico antiguo `OPEN`; el algoritmo anterior se
 * quedaba en `normal` y daba la prueba por buena al revés.
 *
 * Run:
 *   php tests/Unit/DoorPolarityEvidenceTest.php
 */

require __DIR__ . '/../../src/Support/Autoload.php';

use App\Domain\Presence\DoorPolarity;
use App\Domain\Presence\DoorPolarityEvidence;

$passed = 0;
$failed = 0;
function pass(string $m): void { global $passed; $passed++; echo "  ✅ {$m}\n"; }
function fail(string $m): void { global $failed; $failed++; echo "  ❌ {$m}\n"; }
function same(string $m, mixed $a, mixed $e): void
{
    if ($a === $e) { pass($m); return; }
    fail($m . ' — expected ' . var_export($e, true) . ', got ' . var_export($a, true));
}
function check(string $m, bool $c, string $d = ''): void { $c ? pass($m) : fail($m . ($d ? " — {$d}" : '')); }

function pe(string $value, mixed $raw, string $polarity, array $extra = []): array
{
    return [
        'id' => $extra['id'] ?? 1,
        'value' => $value,
        'occurred_at' => $extra['occurred_at'] ?? '2026-10-30T12:00:00Z',
        'discard_reason' => $extra['discard'] ?? null,
        'meta' => array_merge([
            'entity' => 'contact',
            'zigbee_value' => $raw,
            'door_polarity' => $polarity,
        ], $extra['meta'] ?? []),
    ];
}

echo "Door polarity evidence (F104.3.1)\n";

// ── Regresión exacta del incidente de HOTEL1 ────────────────────────────────
$incident = [
    // Reporte más reciente: puerta físicamente CERRADA, crudo `true`.
    // Con la polaridad equivocada (`normal`) quedó canonizado como OPEN.
    pe('OPEN', true, 'normal', ['id' => 200, 'occurred_at' => '2026-11-24 13:34:23.166']),
    // Un cierre histórico (crudo `false`) no debe ganar a la evidencia fresca.
    pe('CLOSED', false, 'normal', ['id' => 199, 'occurred_at' => '2026-11-24 13:30:49.017']),
];
$r = DoorPolarityEvidence::infer($incident, 'normal', '0x983268fffe99107b');
same('HOTEL1: puerta cerrada con crudo true ⇒ inversa', $r['polarity'], DoorPolarity::INVERTED);
same('HOTEL1: la corrección se aplica', $r['changed'], true);
same('HOTEL1: evidencia verificada', $r['verified'], true);
same('HOTEL1: base del veredicto', $r['basis'], DoorPolarityEvidence::BASIS_PHYSICAL_CLOSED_RAW);
same('HOTEL1: usa el reporte más reciente', $r['event_id'], 200);
same('HOTEL1: valor crudo documentado', $r['raw'], true);
check('HOTEL1: edad calculada', is_int($r['age_seconds']) && $r['age_seconds'] >= 0);
same('HOTEL1: dispositivo de la evidencia', $r['device_external_id'], '0x983268fffe99107b');

// Con la polaridad ya correcta, el mismo reporte confirma sin cambiar.
$r = DoorPolarityEvidence::infer($incident, 'inverted', '0x983268fffe99107b');
same('HOTEL1: ya invertida ⇒ sin cambio', $r['changed'], false);
same('HOTEL1: sigue invertida', $r['polarity'], DoorPolarity::INVERTED);

// ── Montaje normal: la puerta cerrada reporta `false` ───────────────────────
$normal = [pe('CLOSED', false, 'normal', ['id' => 20])];
$r = DoorPolarityEvidence::infer($normal, 'normal');
same('crudo false ⇒ normal', $r['polarity'], DoorPolarity::NORMAL);
same('normal verificada', $r['verified'], true);
same('normal sin cambio', $r['changed'], false);

// Abrir (crudo `true`) y volver a comprobar con la puerta cerrada: el operador
// acaba de cerrar, así que el último reporte es `false` otra vez.
$afterCycle = [
    pe('CLOSED', false, 'normal', ['id' => 31, 'occurred_at' => '2026-10-30T12:00:10Z']),
    pe('OPEN', true, 'normal', ['id' => 30, 'occurred_at' => '2026-10-30T12:00:05Z']),
];
$r = DoorPolarityEvidence::infer($afterCycle, 'normal');
same('tras ciclo, el cierre decide', $r['polarity'], DoorPolarity::NORMAL);
same('tras ciclo, gana el más reciente', $r['event_id'], 31);

// ── Un evento de OTRA polaridad ya no se descarta (era la circularidad) ─────
$differentPolarity = [
    pe('OPEN', true, 'inverted', ['id' => 40]),
];
$r = DoorPolarityEvidence::infer($differentPolarity, 'normal');
same('no filtra por la polaridad guardada', $r['polarity'], DoorPolarity::INVERTED);
same('el filtro se elimina: queda verificado', $r['verified'], true);

// ── Exclusiones ────────────────────────────────────────────────────────────
$bootstrap = [pe('CLOSED', true, 'inverted', ['id' => 50, 'discard' => 'bootstrap'])];
$r = DoorPolarityEvidence::infer($bootstrap, 'inverted');
same('ignora bootstrap', $r['basis'], DoorPolarityEvidence::BASIS_MISSING_RAW);
same('bootstrap no verifica', $r['verified'], false);

$resync = [pe('CLOSED', true, 'inverted', ['id' => 51, 'meta' => ['source' => 'resync']])];
$r = DoorPolarityEvidence::infer($resync, 'inverted');
same('ignora resync', $r['verified'], false);

$otherEntity = [pe('CLOSED', false, 'inverted', ['id' => 52, 'meta' => ['entity' => 'presence']])];
$r = DoorPolarityEvidence::infer($otherEntity, 'inverted');
same('ignora entidad que no es contact', $r['verified'], false);

// Evento de otro dispositivo: no describe este montaje.
$otherDevice = [pe('CLOSED', true, 'normal', ['id' => 53,
    'meta' => ['device_external_id' => '0x0000000000000001']])];
$r = DoorPolarityEvidence::infer($otherDevice, 'normal', '0x983268fffe99107b');
same('ignora otro dispositivo', $r['verified'], false);
same('sin evidencia mantiene la polaridad', $r['polarity'], DoorPolarity::NORMAL);

// ── Compatibilidad con eventos antiguos sin zigbee_value ───────────────────
$canonicalFallback = [[
    'id' => 60,
    'value' => 'CLOSED',
    'occurred_at' => '2026-10-30T12:00:00Z',
    'discard_reason' => null,
    'meta' => ['entity' => 'contact', 'door_polarity' => 'normal',
        'canonical_before_polarity' => 'CLOSED'],
]];
$r = DoorPolarityEvidence::infer($canonicalFallback, 'normal');
same('deriva raw desde canonical_before_polarity', $r['polarity'], DoorPolarity::NORMAL);

$canonicalOpen = [[
    'id' => 61,
    'value' => 'OPEN',
    'occurred_at' => '2026-10-30T12:00:00Z',
    'discard_reason' => null,
    'meta' => ['entity' => 'contact', 'canonical_before_polarity' => 'OPEN'],
]];
$r = DoorPolarityEvidence::infer($canonicalOpen, 'normal');
same('canonical_before_polarity OPEN ⇒ inversa', $r['polarity'], DoorPolarity::INVERTED);

$empty = DoorPolarityEvidence::infer([], 'inverted');
same('sin eventos mantiene la actual', $empty['polarity'], DoorPolarity::INVERTED);
same('sin eventos no verifica', $empty['verified'], false);

check('raw false es cerrado', DoorPolarityEvidence::isClosedRaw(false));
check('raw "false" es cerrado', DoorPolarityEvidence::isClosedRaw('false'));
check('raw 0 es cerrado', DoorPolarityEvidence::isClosedRaw(0));
check('raw true no es cerrado', !DoorPolarityEvidence::isClosedRaw(true));
check('raw "true" no es cerrado', !DoorPolarityEvidence::isClosedRaw('true'));

same('normal canónico', DoorPolarity::canonical(['door_polarity' => 'normal'], 'CLOSED'), 'CLOSED');
same('invertido canónico', DoorPolarity::canonical(['door_polarity' => 'inverted'], 'CLOSED'), 'OPEN');

echo "\nTotal: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
