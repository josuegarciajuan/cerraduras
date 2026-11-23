<?php
declare(strict_types=1);

namespace App\Domain\HotelMap;

/**
 * MapTemplate — F149 / RF-573.
 *
 * Plantilla de geometría del plano del hotel: muros, núcleo del ascensor,
 * bloque de servicio, pilares, posiciones de habitación y de cámara, coberturas
 * y canales de cámara por planta.
 *
 * La plantilla es **la misma para las 3 plantas**: aquí solo se describen las
 * posiciones relativas; la planta concreta (2, 3, 4) se añade al resolver.
 * La validación es determinista y se replica en JS (`model/template.js`) con un
 * test de paridad, para que cliente y servidor no puedan divergir.
 */
final class MapTemplate
{
    public const SCHEMA = 'cerraduras.map/1';
    public const WALLS = ['A', 'B', 'E', 'S'];
    public const CENTERS = ['lobby', 'atrium'];
    public const COVERAGES = ['direct', 'pillar', 'corridor'];

    /** @var array<string,mixed> */
    private array $data;

    /** @param array<string,mixed> $data */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function fromFile(string $file): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException('Map template not found: ' . $file);
        }
        $raw = (string) file_get_contents($file);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Map template is not valid JSON: ' . json_last_error_msg());
        }
        return new self($data);
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    public function code(): string
    {
        return (string) ($this->data['code'] ?? '');
    }

    public function name(): string
    {
        return (string) ($this->data['name'] ?? '');
    }

    public function version(): int
    {
        return (int) ($this->data['version'] ?? 0);
    }

    public function sha256(): string
    {
        return hash('sha256', json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    /** @return array<string,float> */
    public function dimensions(): array
    {
        $d = $this->data['dimensions'] ?? [];
        $out = [];
        foreach (['length', 'width', 'height', 'corridor', 'floor_height', 'door_width', 'door_height', 'wall_thickness', 'room_depth', 'cut_height'] as $k) {
            $out[$k] = (float) ($d[$k] ?? 0);
        }
        return $out;
    }

    /** @return list<array{n:int,center:string,label:string}> */
    public function floors(): array
    {
        $out = [];
        foreach (($this->data['floors'] ?? []) as $f) {
            $out[] = [
                'n' => (int) ($f['n'] ?? 0),
                'center' => (string) ($f['center'] ?? ''),
                'label' => (string) ($f['label'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function roomSlots(): array
    {
        return array_values($this->data['room_slots'] ?? []);
    }

    /** @return list<array<string,mixed>> */
    public function cameraSlots(): array
    {
        return array_values($this->data['camera_slots'] ?? []);
    }

    /** @return list<array<string,mixed>> */
    public function pillars(): array
    {
        return array_values($this->data['pillars'] ?? []);
    }

    /** @return array<string,array<string,string>> planta => (posición => canal) */
    public function cameraChannels(): array
    {
        $out = [];
        foreach (($this->data['camera_channels'] ?? []) as $floor => $map) {
            $out[(string) $floor] = array_map('strval', (array) $map);
        }
        return $out;
    }

    /**
     * Posición de la puerta de una habitación en coordenadas del plano.
     *
     * Convención: `t` es la distancia normalizada a lo largo del muro.
     *   A → z = 0,      x = t · length
     *   B → z = width,  x = t · length
     *   E → x = 0,      z = t · width
     *   S → x = length, z = t · width
     *
     * @param array<string,mixed> $slot
     * @return array{x:float,z:float,wall:string,normal_x:int,normal_z:int}
     */
    public function doorGeometry(array $slot): array
    {
        $d = $this->dimensions();
        $t = (float) ($slot['t'] ?? 0);
        switch ((string) ($slot['wall'] ?? '')) {
            case 'A':
                return ['x' => $t * $d['length'], 'z' => 0.0, 'wall' => 'A', 'normal_x' => 0, 'normal_z' => 1];
            case 'B':
                return ['x' => $t * $d['length'], 'z' => $d['width'], 'wall' => 'B', 'normal_x' => 0, 'normal_z' => -1];
            case 'E':
                return ['x' => 0.0, 'z' => $t * $d['width'], 'wall' => 'E', 'normal_x' => 1, 'normal_z' => 0];
            case 'S':
                return ['x' => $d['length'], 'z' => $t * $d['width'], 'wall' => 'S', 'normal_x' => -1, 'normal_z' => 0];
            default:
                return ['x' => 0.0, 'z' => 0.0, 'wall' => '', 'normal_x' => 0, 'normal_z' => 0];
        }
    }

    /**
     * Coordenada escalar (a lo largo del muro) de una posición, para comparar
     * separaciones dentro del mismo muro.
     *
     * @param array<string,mixed> $item
     */
    public function alongWall(string $wall, array $item): float
    {
        $d = $this->dimensions();
        $axisLength = in_array($wall, ['A', 'B'], true) ? $d['length'] : $d['width'];
        return (float) ($item['t'] ?? 0) * $axisLength;
    }

    /**
     * Error de validación con código estable (usado también por el cliente JS).
     *
     * @param list<array{code:string,path:string,message:string}> $out
     * @return list<array{code:string,path:string,message:string}>
     */
    public function validate(array $out = []): array
    {
        $add = static function (array &$res, string $code, string $path, string $message): void {
            $res[] = ['code' => $code, 'path' => $path, 'message' => $message];
        };

        if (($this->data['schema'] ?? null) !== self::SCHEMA) {
            $add($out, 'schema_invalid', 'schema', 'schema debe ser ' . self::SCHEMA);
        }
        if ($this->code() === '') {
            $add($out, 'code_missing', 'code', 'code obligatorio');
        }
        if ($this->version() < 1) {
            $add($out, 'version_invalid', 'version', 'version >= 1');
        }
        if (($this->data['units'] ?? '') !== 'm') {
            $add($out, 'units_invalid', 'units', 'units debe ser "m"');
        }

        $d = $this->dimensions();
        foreach (['length', 'width', 'height', 'corridor'] as $k) {
            if ($d[$k] <= 0) {
                $add($out, 'dimension_invalid', 'dimensions.' . $k, $k . ' > 0');
            }
        }
        if ($d['corridor'] * 2 >= $d['width']) {
            $add($out, 'corridor_too_wide', 'dimensions.corridor', 'el pasillo no deja hueco central');
        }
        if ($d['door_width'] <= 0 || $d['door_width'] >= $d['length'] / 20) {
            $add($out, 'door_width_invalid', 'dimensions.door_width', 'door_width fuera de rango');
        }

        // ── Plantas ────────────────────────────────────────────────────
        $floors = $this->floors();
        if ($floors === []) {
            $add($out, 'floors_missing', 'floors', 'al menos una planta');
        }
        $seenFloors = [];
        foreach ($floors as $i => $f) {
            if ($f['n'] <= 0) {
                $add($out, 'floor_invalid', "floors[{$i}].n", 'planta > 0');
            }
            if (isset($seenFloors[$f['n']])) {
                $add($out, 'floor_duplicated', "floors[{$i}].n", 'planta repetida');
            }
            $seenFloors[$f['n']] = true;
            if (!in_array($f['center'], self::CENTERS, true)) {
                $add($out, 'floor_center_invalid', "floors[{$i}].center", 'center ∈ lobby|atrium');
            }
        }

        // ── Posiciones de habitación ───────────────────────────────────
        $slots = $this->roomSlots();
        if (count($slots) !== 20) {
            $add($out, 'room_slots_count', 'room_slots', 'se esperan 20 posiciones, hay ' . count($slots));
        }
        $seenKeys = [];
        $seenSuffix = [];
        $byWall = [];
        foreach ($slots as $i => $s) {
            $key = (string) ($s['key'] ?? '');
            $path = "room_slots[{$i}]";
            if (!preg_match('/^H\d{2}$/', $key)) {
                $add($out, 'slot_key_invalid', $path . '.key', 'clave Hnn');
            }
            if (isset($seenKeys[$key])) {
                $add($out, 'slot_duplicated', $path . '.key', 'posición repetida: ' . $key);
            }
            $seenKeys[$key] = true;

            $suffix = (string) ($s['suffix'] ?? '');
            if (!preg_match('/^\d{2}$/', $suffix)) {
                $add($out, 'slot_suffix_invalid', $path . '.suffix', 'sufijo de 2 dígitos');
            }
            if (isset($seenSuffix[$suffix])) {
                $add($out, 'slot_suffix_duplicated', $path . '.suffix', 'sufijo repetido: ' . $suffix);
            }
            $seenSuffix[$suffix] = true;

            $wall = (string) ($s['wall'] ?? '');
            if (!in_array($wall, self::WALLS, true)) {
                $add($out, 'wall_invalid', $path . '.wall', 'wall ∈ A|B|E|S');
                continue;
            }
            $t = (float) ($s['t'] ?? -1);
            if ($t <= 0 || $t >= 1) {
                $add($out, 'slot_t_invalid', $path . '.t', 't debe estar en (0,1)');
            }
            if (!in_array((string) ($s['hinge'] ?? ''), ['L', 'R'], true)) {
                $add($out, 'hinge_invalid', $path . '.hinge', 'hinge ∈ L|R');
            }
            $byWall[$wall][] = ['key' => $key, 'pos' => $this->alongWall($wall, $s), 'path' => $path];
        }

        // Separación entre puertas del mismo muro.
        $minGap = $d['door_width'] + 0.10;
        foreach ($byWall as $wall => $doors) {
            usort($doors, static fn(array $a, array $b): int => $a['pos'] <=> $b['pos']);
            for ($i = 1, $n = count($doors); $i < $n; $i++) {
                $gap = $doors[$i]['pos'] - $doors[$i - 1]['pos'];
                if ($gap < $minGap) {
                    $add(
                        $out,
                        'doors_overlap',
                        $doors[$i]['path'] . '.t',
                        sprintf('%s y %s a %.2f m (< %.2f m)', $doors[$i - 1]['key'], $doors[$i]['key'], $gap, $minGap)
                    );
                }
            }
        }

        // Puertas contra pilares.
        foreach ($this->pillars() as $i => $p) {
            $pwall = (string) ($p['wall'] ?? '');
            if (!in_array($pwall, ['A', 'B'], true)) {
                $add($out, 'pillar_wall_invalid', "pillars[{$i}].wall", 'pilar en muro A|B');
                continue;
            }
            $pt = (float) ($p['t'] ?? -1);
            if ($pt <= 0 || $pt >= 1) {
                $add($out, 'pillar_t_invalid', "pillars[{$i}].t", 't en (0,1)');
            }
            $ppos = $pt * $d['length'];
            $radius = (float) ($p['radius'] ?? 0.2);
            foreach ($byWall[$pwall] ?? [] as $door) {
                if (abs($door['pos'] - $ppos) < $radius + $d['door_width'] / 2 + 0.05) {
                    $add(
                        $out,
                        'door_pillar_overlap',
                        "pillars[{$i}]",
                        sprintf('el pilar pisa la puerta %s (%.2f m)', $door['key'], abs($door['pos'] - $ppos))
                    );
                }
            }
        }

        // ── Cámaras ────────────────────────────────────────────────────
        $cameras = $this->cameraSlots();
        $seenCam = [];
        $covered = [];
        foreach ($cameras as $i => $c) {
            $path = "camera_slots[{$i}]";
            $key = (string) ($c['key'] ?? '');
            if (!preg_match('/^C\d+$/', $key)) {
                $add($out, 'camera_key_invalid', $path . '.key', 'clave Cnn');
            }
            if (isset($seenCam[$key])) {
                $add($out, 'camera_duplicated', $path . '.key', 'cámara repetida: ' . $key);
            }
            $seenCam[$key] = true;
            $fov = (float) ($c['fov_deg'] ?? 0);
            if ($fov < 30 || $fov > 170) {
                $add($out, 'camera_fov_invalid', $path . '.fov_deg', 'fov entre 30 y 170');
            }
            $yaw = (float) ($c['yaw_deg'] ?? -1);
            if ($yaw < 0 || $yaw >= 360) {
                $add($out, 'camera_yaw_invalid', $path . '.yaw_deg', 'yaw en [0,360)');
            }
            $cx = (float) ($c['x'] ?? -1);
            $cz = (float) ($c['z'] ?? -1);
            if ($cx < 0 || $cx > $d['length'] || $cz < 0 || $cz > $d['width']) {
                $add($out, 'camera_outside', $path, 'la cámara debe estar dentro del plano');
            }
            // F149.1: objetivo explícito opcional (la cámara frontal mira a las
            // puertas del ascensor sin depender de un `yaw` exacto).
            $target = $c['target'] ?? null;
            if ($target !== null) {
                if (!is_array($target)) {
                    $add($out, 'camera_target_invalid', $path . '.target', 'objeto {x,y,z}');
                } else {
                    $numeric = isset($target['x'], $target['y'], $target['z'])
                        && is_numeric($target['x']) && is_numeric($target['y']) && is_numeric($target['z']);
                    $tx = $numeric ? (float) $target['x'] : NAN;
                    $ty = $numeric ? (float) $target['y'] : NAN;
                    $tz = $numeric ? (float) $target['z'] : NAN;
                    if (!$numeric || !is_finite($tx) || !is_finite($ty) || !is_finite($tz)) {
                        $add($out, 'camera_target_invalid', $path . '.target', 'x, y y z numéricos');
                    } elseif ($tx < 0 || $tx > $d['length'] || $tz < 0 || $tz > $d['width']) {
                        $add($out, 'camera_target_outside', $path . '.target', 'el objetivo debe estar dentro de la planta');
                    } elseif ($ty < 0 || $ty > $d['height']) {
                        $add($out, 'camera_target_height', $path . '.target.y', 'y entre 0 y la altura de la planta');
                    } elseif (abs($tx - $cx) < 0.2 && abs($tz - $cz) < 0.2) {
                        $add($out, 'camera_target_self', $path . '.target', 'el objetivo no puede coincidir con la cámara');
                    }
                }
            }
            $covers = $c['covers'] ?? [];
            if (!is_array($covers) || $covers === []) {
                $add($out, 'camera_covers_empty', $path . '.covers', 'la cámara no cubre ninguna habitación');
                continue;
            }
            foreach ($covers as $j => $cv) {
                $slotKey = (string) ($cv['slot'] ?? '');
                if (!isset($seenKeys[$slotKey])) {
                    $add($out, 'camera_cover_unknown_slot', "{$path}.covers[{$j}].slot", 'posición inexistente: ' . $slotKey);
                }
                $coverage = (string) ($cv['coverage'] ?? '');
                if (!in_array($coverage, self::COVERAGES, true)) {
                    $add($out, 'camera_coverage_invalid', "{$path}.covers[{$j}].coverage", 'coverage ∈ direct|pillar|corridor');
                }
                $covered[$slotKey] = true;
            }
        }
        if ($cameras === []) {
            $add($out, 'cameras_missing', 'camera_slots', 'al menos una cámara');
        }
        foreach ($seenKeys as $key => $_) {
            if (!isset($covered[$key])) {
                $add($out, 'room_not_covered', 'room_slots.' . $key, 'ninguna cámara cubre ' . $key);
            }
        }

        // ── Canales por planta ─────────────────────────────────────────
        $channels = $this->cameraChannels();
        foreach ($floors as $f) {
            $map = $channels[(string) $f['n']] ?? null;
            if ($map === null) {
                $add($out, 'channels_missing', 'camera_channels.' . $f['n'], 'faltan canales de la planta ' . $f['n']);
                continue;
            }
            $used = [];
            foreach ($seenCam as $camKey => $_) {
                if (!isset($map[$camKey])) {
                    $add($out, 'channel_missing', 'camera_channels.' . $f['n'] . '.' . $camKey, 'falta el canal');
                } elseif (isset($used[$map[$camKey]])) {
                    $add($out, 'channel_duplicated', 'camera_channels.' . $f['n'], 'canal repetido: ' . $map[$camKey]);
                } else {
                    $used[$map[$camKey]] = true;
                }
            }
        }

        // ── Núcleo y bloque de servicio ────────────────────────────────
        $core = $this->data['elevator_core'] ?? [];
        $cx0 = (float) ($core['x0'] ?? -1);
        $cx1 = (float) ($core['x1'] ?? -1);
        $cz0 = (float) ($core['z0'] ?? -1);
        $cz1 = (float) ($core['z1'] ?? -1);
        if (!($cx0 >= 0 && $cx1 <= $d['length'] && $cz0 >= 0 && $cz1 <= $d['width'] && $cx1 > $cx0 && $cz1 > $cz0)) {
            $add($out, 'core_invalid', 'elevator_core', 'el núcleo debe caber dentro del plano');
        }
        $doors = $core['doors'] ?? [];
        if (!is_array($doors) || count($doors) < 2) {
            $add($out, 'core_doors_missing', 'elevator_core.doors', 'se esperan 2 puertas de ascensor');
        } else {
            $prevEnd = -1.0;
            foreach ($doors as $i => $door) {
                $t = (float) ($door['t'] ?? -1);
                $w = (float) ($door['width'] ?? 0);
                if ($t <= 0 || $t >= 1 || $w <= 0) {
                    $add($out, 'core_door_invalid', "elevator_core.doors[{$i}]", 't en (0,1) y width > 0');
                    continue;
                }
                $start = ($cz1 - $cz0) * $t - $w / 2;
                if ($start < $prevEnd + 0.05) {
                    $add($out, 'core_doors_overlap', "elevator_core.doors[{$i}]", 'puertas de ascensor solapadas');
                }
                $prevEnd = $start + $w;
            }
        }

        $svc = $this->data['service_block'] ?? [];
        $sx0 = (float) ($svc['x0'] ?? -1);
        $sx1 = (float) ($svc['x1'] ?? -1);
        $sz0 = (float) ($svc['z0'] ?? -1);
        $sz1 = (float) ($svc['z1'] ?? -1);
        if (!($sx0 >= 0 && $sx1 <= $d['length'] && $sz0 >= 0 && $sz1 <= $d['width'] && $sx1 > $sx0 && $sz1 > $sz0)) {
            $add($out, 'service_block_invalid', 'service_block', 'el bloque de servicio debe caber dentro del plano');
        } else {
            $overlapX = min($sx1, $cx1) - max($sx0, $cx0);
            $overlapZ = min($sz1, $cz1) - max($sz0, $cz0);
            if ($overlapX > 0 && $overlapZ > 0) {
                $add($out, 'blocks_overlap', 'service_block', 'el servicio solapa con el núcleo del ascensor');
            }
        }

        // ── Atrio ──────────────────────────────────────────────────────
        $atriumFloors = array_values(array_filter($floors, static fn(array $f): bool => $f['center'] === 'atrium'));
        $railings = $this->data['furniture']['atrium_edge'] ?? [];
        if ($atriumFloors !== [] && $railings === []) {
            $add($out, 'atrium_without_railing', 'furniture.atrium_edge', 'las plantas con atrio necesitan barandilla');
        }
        if ($atriumFloors === [] && $railings !== []) {
            $add($out, 'railing_without_atrium', 'furniture.atrium_edge', 'hay barandilla pero ninguna planta con atrio');
        }

        return $out;
    }

    public function isValid(): bool
    {
        return $this->validate() === [];
    }
}
