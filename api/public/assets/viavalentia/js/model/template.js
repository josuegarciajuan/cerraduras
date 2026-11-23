/**
 * template.js — validador de la plantilla del plano (F149 / RF-573).
 *
 * Réplica exacta de `App\Domain\HotelMap\MapTemplate::validate()` en PHP.
 * Los códigos de error y las rutas deben coincidir; un test de paridad compara
 * ambos veredictos sobre la plantilla real y sobre plantillas rotas.
 *
 * UMD: `window.VVTemplate` en el navegador, `module.exports` en Node.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVTemplate = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var SCHEMA = 'cerraduras.map/1';
  var WALLS = ['A', 'B', 'E', 'S'];
  var CENTERS = ['lobby', 'atrium'];
  var COVERAGES = ['direct', 'pillar', 'corridor'];

  function num(v) {
    var n = Number(v);
    return isFinite(n) ? n : 0;
  }

  function dimensions(t) {
    var d = (t && t.dimensions) || {};
    return {
      length: num(d.length),
      width: num(d.width),
      height: num(d.height),
      corridor: num(d.corridor),
      floor_height: num(d.floor_height),
      door_width: num(d.door_width),
      door_height: num(d.door_height),
      wall_thickness: num(d.wall_thickness),
      room_depth: num(d.room_depth),
      cut_height: num(d.cut_height),
    };
  }

  function alongWall(d, wall, t) {
    var axis = wall === 'A' || wall === 'B' ? d.length : d.width;
    return num(t) * axis;
  }

  /**
   * Valida una plantilla y devuelve la lista de errores
   * `[{code, path, message}]`, igual que el validador PHP.
   */
  function validate(t) {
    var out = [];
    function add(code, path, message) {
      out.push({ code: code, path: path, message: message });
    }

    t = t || {};
    if (t.schema !== SCHEMA) add('schema_invalid', 'schema', 'schema debe ser ' + SCHEMA);
    if (!t.code) add('code_missing', 'code', 'code obligatorio');
    if (num(t.version) < 1) add('version_invalid', 'version', 'version >= 1');
    if (t.units !== 'm') add('units_invalid', 'units', 'units debe ser "m"');

    var d = dimensions(t);
    ['length', 'width', 'height', 'corridor'].forEach(function (k) {
      if (d[k] <= 0) add('dimension_invalid', 'dimensions.' + k, k + ' > 0');
    });
    if (d.corridor * 2 >= d.width) add('corridor_too_wide', 'dimensions.corridor', 'el pasillo no deja hueco central');
    if (d.door_width <= 0 || d.door_width >= d.length / 20) add('door_width_invalid', 'dimensions.door_width', 'door_width fuera de rango');

    // ── Plantas ──────────────────────────────────────────────────
    var floors = Array.isArray(t.floors) ? t.floors : [];
    if (floors.length === 0) add('floors_missing', 'floors', 'al menos una planta');
    var seenFloors = {};
    floors.forEach(function (f, i) {
      var n = num(f && f.n);
      if (n <= 0) add('floor_invalid', 'floors[' + i + '].n', 'planta > 0');
      if (seenFloors[n]) add('floor_duplicated', 'floors[' + i + '].n', 'planta repetida');
      seenFloors[n] = true;
      if (CENTERS.indexOf(f && f.center) === -1) add('floor_center_invalid', 'floors[' + i + '].center', 'center ∈ lobby|atrium');
    });

    // ── Posiciones de habitación ─────────────────────────────────
    var slots = Array.isArray(t.room_slots) ? t.room_slots : [];
    if (slots.length !== 20) add('room_slots_count', 'room_slots', 'se esperan 20 posiciones, hay ' + slots.length);
    var seenKeys = {};
    var seenSuffix = {};
    var byWall = {};
    slots.forEach(function (s, i) {
      var key = (s && s.key) || '';
      var path = 'room_slots[' + i + ']';
      if (!/^H\d{2}$/.test(key)) add('slot_key_invalid', path + '.key', 'clave Hnn');
      if (seenKeys[key]) add('slot_duplicated', path + '.key', 'posición repetida: ' + key);
      seenKeys[key] = true;

      var suffix = (s && s.suffix) || '';
      if (!/^\d{2}$/.test(suffix)) add('slot_suffix_invalid', path + '.suffix', 'sufijo de 2 dígitos');
      if (seenSuffix[suffix]) add('slot_suffix_duplicated', path + '.suffix', 'sufijo repetido: ' + suffix);
      seenSuffix[suffix] = true;

      var wall = (s && s.wall) || '';
      if (WALLS.indexOf(wall) === -1) {
        add('wall_invalid', path + '.wall', 'wall ∈ A|B|E|S');
        return;
      }
      var tt = s && s.t !== undefined ? num(s.t) : -1;
      if (tt <= 0 || tt >= 1) add('slot_t_invalid', path + '.t', 't debe estar en (0,1)');
      if (['L', 'R'].indexOf((s && s.hinge) || '') === -1) add('hinge_invalid', path + '.hinge', 'hinge ∈ L|R');
      byWall[wall] = byWall[wall] || [];
      byWall[wall].push({ key: key, pos: alongWall(d, wall, s && s.t), path: path });
    });

    var minGap = d.door_width + 0.1;
    Object.keys(byWall).forEach(function (wall) {
      var doors = byWall[wall].slice().sort(function (a, b) { return a.pos - b.pos; });
      for (var i = 1; i < doors.length; i++) {
        var gap = doors[i].pos - doors[i - 1].pos;
        if (gap < minGap) {
          add('doors_overlap', doors[i].path + '.t',
            doors[i - 1].key + ' y ' + doors[i].key + ' a ' + gap.toFixed(2) + ' m (< ' + minGap.toFixed(2) + ' m)');
        }
      }
    });

    var pillars = Array.isArray(t.pillars) ? t.pillars : [];
    pillars.forEach(function (p, i) {
      var pwall = (p && p.wall) || '';
      if (pwall !== 'A' && pwall !== 'B') {
        add('pillar_wall_invalid', 'pillars[' + i + '].wall', 'pilar en muro A|B');
        return;
      }
      var pt = p && p.t !== undefined ? num(p.t) : -1;
      if (pt <= 0 || pt >= 1) add('pillar_t_invalid', 'pillars[' + i + '].t', 't en (0,1)');
      var ppos = pt * d.length;
      var radius = p && p.radius !== undefined ? num(p.radius) : 0.2;
      (byWall[pwall] || []).forEach(function (door) {
        var dist = Math.abs(door.pos - ppos);
        if (dist < radius + d.door_width / 2 + 0.05) {
          add('door_pillar_overlap', 'pillars[' + i + ']',
            'el pilar pisa la puerta ' + door.key + ' (' + dist.toFixed(2) + ' m)');
        }
      });
    });

    // ── Cámaras ──────────────────────────────────────────────────
    var cameras = Array.isArray(t.camera_slots) ? t.camera_slots : [];
    var seenCam = {};
    var covered = {};
    cameras.forEach(function (c, i) {
      var path = 'camera_slots[' + i + ']';
      var key = (c && c.key) || '';
      if (!/^C\d+$/.test(key)) add('camera_key_invalid', path + '.key', 'clave Cnn');
      if (seenCam[key]) add('camera_duplicated', path + '.key', 'cámara repetida: ' + key);
      seenCam[key] = true;

      var fov = c && c.fov_deg !== undefined ? num(c.fov_deg) : 0;
      if (fov < 30 || fov > 170) add('camera_fov_invalid', path + '.fov_deg', 'fov entre 30 y 170');
      var yaw = c && c.yaw_deg !== undefined ? num(c.yaw_deg) : -1;
      if (yaw < 0 || yaw >= 360) add('camera_yaw_invalid', path + '.yaw_deg', 'yaw en [0,360)');

      var cx = c && c.x !== undefined ? num(c.x) : -1;
      var cz = c && c.z !== undefined ? num(c.z) : -1;
      if (cx < 0 || cx > d.length || cz < 0 || cz > d.width) add('camera_outside', path, 'la cámara debe estar dentro del plano');

      // F149.1: objetivo explícito opcional (cámara frontal al ascensor).
      var target = c ? c.target : null;
      if (target !== undefined && target !== null) {
        if (typeof target !== 'object' || Array.isArray(target)) {
          add('camera_target_invalid', path + '.target', 'objeto {x,y,z}');
        } else {
          var tx = target.x === undefined || target.x === null ? NaN : Number(target.x);
          var ty = target.y === undefined || target.y === null ? NaN : Number(target.y);
          var tz = target.z === undefined || target.z === null ? NaN : Number(target.z);
          if (!isFinite(tx) || !isFinite(ty) || !isFinite(tz)) {
            add('camera_target_invalid', path + '.target', 'x, y y z numéricos');
          } else if (tx < 0 || tx > d.length || tz < 0 || tz > d.width) {
            add('camera_target_outside', path + '.target', 'el objetivo debe estar dentro de la planta');
          } else if (ty < 0 || ty > d.height) {
            add('camera_target_height', path + '.target.y', 'y entre 0 y la altura de la planta');
          } else if (Math.abs(tx - cx) < 0.2 && Math.abs(tz - cz) < 0.2) {
            add('camera_target_self', path + '.target', 'el objetivo no puede coincidir con la cámara');
          }
        }
      }

      var covers = c && c.covers;
      if (!Array.isArray(covers) || covers.length === 0) {
        add('camera_covers_empty', path + '.covers', 'la cámara no cubre ninguna habitación');
        return;
      }
      covers.forEach(function (cv, j) {
        var slotKey = (cv && cv.slot) || '';
        if (!seenKeys[slotKey]) add('camera_cover_unknown_slot', path + '.covers[' + j + '].slot', 'posición inexistente: ' + slotKey);
        var coverage = (cv && cv.coverage) || '';
        if (COVERAGES.indexOf(coverage) === -1) add('camera_coverage_invalid', path + '.covers[' + j + '].coverage', 'coverage ∈ direct|pillar|corridor');
        covered[slotKey] = true;
      });
    });
    if (cameras.length === 0) add('cameras_missing', 'camera_slots', 'al menos una cámara');
    Object.keys(seenKeys).forEach(function (key) {
      if (!covered[key]) add('room_not_covered', 'room_slots.' + key, 'ninguna cámara cubre ' + key);
    });

    // ── Canales por planta ───────────────────────────────────────
    var channels = t.camera_channels || {};
    floors.forEach(function (f) {
      var map = channels[String(f && f.n)];
      if (!map) {
        add('channels_missing', 'camera_channels.' + (f && f.n), 'faltan canales de la planta ' + (f && f.n));
        return;
      }
      var used = {};
      Object.keys(seenCam).forEach(function (camKey) {
        if (!map[camKey]) {
          add('channel_missing', 'camera_channels.' + (f && f.n) + '.' + camKey, 'falta el canal');
        } else if (used[map[camKey]]) {
          add('channel_duplicated', 'camera_channels.' + (f && f.n), 'canal repetido: ' + map[camKey]);
        } else {
          used[map[camKey]] = true;
        }
      });
    });

    // ── Núcleo y bloque de servicio ──────────────────────────────
    var core = t.elevator_core || {};
    var cx0 = num(core.x0 === undefined ? -1 : core.x0);
    var cx1 = num(core.x1 === undefined ? -1 : core.x1);
    var cz0 = num(core.z0 === undefined ? -1 : core.z0);
    var cz1 = num(core.z1 === undefined ? -1 : core.z1);
    if (!(cx0 >= 0 && cx1 <= d.length && cz0 >= 0 && cz1 <= d.width && cx1 > cx0 && cz1 > cz0)) {
      add('core_invalid', 'elevator_core', 'el núcleo debe caber dentro del plano');
    }
    var cdoors = core.doors;
    if (!Array.isArray(cdoors) || cdoors.length < 2) {
      add('core_doors_missing', 'elevator_core.doors', 'se esperan 2 puertas de ascensor');
    } else {
      var prevEnd = -1.0;
      cdoors.forEach(function (door, i) {
        var tt = door && door.t !== undefined ? num(door.t) : -1;
        var w = door && door.width !== undefined ? num(door.width) : 0;
        if (tt <= 0 || tt >= 1 || w <= 0) {
          add('core_door_invalid', 'elevator_core.doors[' + i + ']', 't en (0,1) y width > 0');
          return;
        }
        var start = (cz1 - cz0) * tt - w / 2;
        if (start < prevEnd + 0.05) add('core_doors_overlap', 'elevator_core.doors[' + i + ']', 'puertas de ascensor solapadas');
        prevEnd = start + w;
      });
    }

    var svc = t.service_block || {};
    var sx0 = num(svc.x0 === undefined ? -1 : svc.x0);
    var sx1 = num(svc.x1 === undefined ? -1 : svc.x1);
    var sz0 = num(svc.z0 === undefined ? -1 : svc.z0);
    var sz1 = num(svc.z1 === undefined ? -1 : svc.z1);
    if (!(sx0 >= 0 && sx1 <= d.length && sz0 >= 0 && sz1 <= d.width && sx1 > sx0 && sz1 > sz0)) {
      add('service_block_invalid', 'service_block', 'el bloque de servicio debe caber dentro del plano');
    } else {
      var overlapX = Math.min(sx1, cx1) - Math.max(sx0, cx0);
      var overlapZ = Math.min(sz1, cz1) - Math.max(sz0, cz0);
      if (overlapX > 0 && overlapZ > 0) add('blocks_overlap', 'service_block', 'el servicio solapa con el núcleo del ascensor');
    }

    // ── Atrio ────────────────────────────────────────────────────
    var atriumFloors = floors.filter(function (f) { return f && f.center === 'atrium'; });
    var railings = (t.furniture && t.furniture.atrium_edge) || [];
    if (atriumFloors.length > 0 && (!Array.isArray(railings) || railings.length === 0)) {
      add('atrium_without_railing', 'furniture.atrium_edge', 'las plantas con atrio necesitan barandilla');
    }
    if (atriumFloors.length === 0 && Array.isArray(railings) && railings.length > 0) {
      add('railing_without_atrium', 'furniture.atrium_edge', 'hay barandilla pero ninguna planta con atrio');
    }

    return out;
  }

  function isValid(t) {
    return validate(t).length === 0;
  }

  return {
    SCHEMA: SCHEMA,
    WALLS: WALLS,
    CENTERS: CENTERS,
    COVERAGES: COVERAGES,
    dimensions: dimensions,
    alongWall: alongWall,
    validate: validate,
    isValid: isValid,
  };
});
