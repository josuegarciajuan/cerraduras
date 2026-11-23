/**
 * geometry.js — F149 / RF-573, RF-577.
 *
 * Traduce la plantilla del plano (JSON) a geometría **pura** (sin Three.js):
 * muros con sus huecos de puerta, puertas, pilares, núcleo del ascensor,
 * bloque de servicio, atrio, barandillas y cámaras con su cobertura.
 *
 * Todo es determinista y se prueba en Node (`map-geometry.test.js`), de modo que
 * un error de planta se detecta antes de dibujar nada.
 *
 * UMD: `window.VVGeometry` en el navegador, `module.exports` en Node.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.VVGeometry = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DEG = Math.PI / 180;

  function num(v, d) {
    var n = Number(v);
    return isFinite(n) ? n : (d || 0);
  }

  function round(v, p) {
    var f = Math.pow(10, p || 3);
    return Math.round(v * f) / f;
  }

  /** Posición y orientación de una puerta en el plano. */
  function doorPosition(dims, slot) {
    var t = num(slot.t);
    switch (slot.wall) {
      case 'A':
        return { x: t * dims.length, z: 0, nx: 0, nz: 1, along: 'x' };
      case 'B':
        return { x: t * dims.length, z: dims.width, nx: 0, nz: -1, along: 'x' };
      case 'E':
        return { x: 0, z: t * dims.width, nx: 1, nz: 0, along: 'z' };
      case 'S':
        return { x: dims.length, z: t * dims.width, nx: -1, nz: 0, along: 'z' };
      default:
        return { x: 0, z: 0, nx: 0, nz: 0, along: 'x' };
    }
  }

  /** Centro (a lo largo del muro) de una puerta. */
  function doorAlong(dims, slot) {
    return slot.wall === 'A' || slot.wall === 'B'
      ? num(slot.t) * dims.length
      : num(slot.t) * dims.width;
  }

  /**
   * Segmentos sólidos de cada muro: el muro menos los huecos de las puertas.
   *
   * @returns {Array<{id:string, axis:string, from:number, to:number, x:number, z:number,
   *   length:number, thickness:number, height:number}>}
   */
  function wallSegments(floorPlan) {
    var dims = floorPlan.dimensions;
    var walls = [
      { id: 'W-N', axis: 'x', fixed: 0, length: dims.length, x: 0, z: 0 },
      { id: 'W-S', axis: 'x', fixed: dims.width, length: dims.length, x: 0, z: dims.width },
      { id: 'W-W', axis: 'z', fixed: 0, length: dims.width, x: 0, z: 0 },
      { id: 'W-E', axis: 'z', fixed: dims.length, length: dims.width, x: dims.length, z: 0 },
    ];
    var wallOfSlot = { A: 'W-N', B: 'W-S', E: 'W-W', S: 'W-E' };

    var out = [];
    walls.forEach(function (wall) {
      var doors = floorPlan.rooms.filter(function (r) { return wallOfSlot[r.wall] === wall.id; });
      var cuts = doors.map(function (r) {
        // `r.slot` es la clave textual; la posición sale de `t` y `wall`.
        var c = doorAlong(dims, { t: r.t, wall: r.wall });
        return { from: c - dims.door_width / 2, to: c + dims.door_width / 2 };
      }).sort(function (a, b) { return a.from - b.from; });

      var cursor = 0;
      var index = 0;
      cuts.forEach(function (cut) {
        var from = Math.max(0, cut.from);
        if (from > cursor + 1e-6) {
          out.push({
            id: wall.id + '-' + (index++),
            axis: wall.axis,
            from: round(cursor),
            to: round(from),
            length: round(from - cursor),
            x: wall.axis === 'x' ? round(cursor) : wall.x,
            z: wall.axis === 'x' ? wall.z : round(cursor),
            thickness: dims.wall_thickness,
            height: dims.cut_height,
          });
        }
        cursor = Math.max(cursor, cut.to);
      });
      if (cursor < wall.length - 1e-6) {
        out.push({
          id: wall.id + '-' + (index++),
          axis: wall.axis,
          from: round(cursor),
          to: round(wall.length),
          length: round(wall.length - cursor),
          x: wall.axis === 'x' ? round(cursor) : wall.x,
          z: wall.axis === 'x' ? wall.z : round(cursor),
          thickness: dims.wall_thickness,
          height: dims.cut_height,
        });
      }
    });
    return out;
  }

  /** Rectángulo interior del atrio (solo en plantas con `center: atrium`). */
  function atriumRect(dims, core, service) {
    var x0 = core.x1 + dims.corridor;
    var x1 = service.x0 - dims.corridor;
    var z0 = dims.corridor;
    var z1 = dims.width - dims.corridor;
    if (x1 <= x0 || z1 <= z0) {
      return null;
    }
    return { x0: round(x0), x1: round(x1), z0: round(z0), z1: round(z1) };
  }

  /**
   * Construye la geometría de una planta.
   *
   * @param {object} template plantilla validada
   * @param {number} floorNumber 2 | 3 | 4
   */
  function buildFloor(template, floorNumber) {
    var dims = template.dimensions;
    var floorMeta = (template.floors || []).filter(function (f) { return num(f.n) === num(floorNumber); })[0];
    if (!floorMeta) {
      throw new Error('floor_not_in_template:' + floorNumber);
    }
    var core = {
      x0: num(template.elevator_core.x0),
      x1: num(template.elevator_core.x1),
      z0: num(template.elevator_core.z0),
      z1: num(template.elevator_core.z1),
    };
    var service = {
      x0: num(template.service_block.x0),
      x1: num(template.service_block.x1),
      z0: num(template.service_block.z0),
      z1: num(template.service_block.z1),
    };

    var suffix = String(floorNumber);
    var rooms = (template.room_slots || []).map(function (slot) {
      var pos = doorPosition(dims, slot);
      return {
        slot: slot.key,
        code: suffix + '00'.slice(String(slot.suffix).length) + String(slot.suffix),
        wall: slot.wall,
        t: num(slot.t),
        hinge: slot.hinge,
        door: {
          x: round(pos.x),
          z: round(pos.z),
          nx: pos.nx,
          nz: pos.nz,
          along: pos.along,
          width: dims.door_width,
          height: dims.door_height,
          openAngle: 80,
        },
        depth: dims.room_depth,
      };
    });

    var pillars = (template.pillars || []).map(function (p) {
      var along = num(p.t) * (p.wall === 'A' || p.wall === 'B' ? dims.length : dims.width);
      return {
        id: p.id,
        radius: num(p.radius, 0.22),
        x: p.wall === 'A' || p.wall === 'B' ? round(along) : (p.wall === 'E' ? 0 : round(dims.length)),
        z: p.wall === 'A' ? 0 : (p.wall === 'B' ? round(dims.width) : round(along)),
      };
    });

    var floorPlan = {
      floor: num(floorNumber),
      center: floorMeta.center,
      dimensions: dims,
      rooms: rooms,
    };

    var atrium = floorMeta.center === 'atrium' ? atriumRect(dims, core, service) : null;
    var channels = (template.camera_channels || {})[String(floorNumber)] || {};
    var cameras = (template.camera_slots || []).map(function (cam) {
      return {
        slot: cam.key,
        channel: channels[cam.key] || null,
        x: num(cam.x),
        y: num(cam.y, dims.height - 0.3),
        z: num(cam.z),
        yawDeg: num(cam.yaw_deg),
        pitchDeg: num(cam.pitch_deg),
        fovDeg: num(cam.fov_deg, 110),
        // F149.1: objetivo explícito opcional (la cámara frontal apunta a las
        // puertas del ascensor aunque su `yaw` no sea exacto).
        target: cam.target && typeof cam.target === 'object'
          ? { x: num(cam.target.x), y: num(cam.target.y), z: num(cam.target.z) }
          : null,
        covers: (cam.covers || []).map(function (c) {
          return { slot: c.slot, coverage: c.coverage };
        }),
      };
    });

    return {
      floor: num(floorNumber),
      center: floorMeta.center,
      label: floorMeta.label || ('Planta ' + floorNumber),
      dimensions: dims,
      walls: wallSegments(floorPlan),
      rooms: rooms,
      pillars: pillars,
      core: core,
      coreDoors: (template.elevator_core.doors || []).map(function (d) {
        return {
          id: d.id,
          x: round(core.x1),
          z: round(core.z0 + (core.z1 - core.z0) * num(d.t)),
          width: num(d.width, 1.1),
          height: num(d.height, 2.2),
        };
      }),
      service: service,
      atrium: atrium,
      railings: atrium
        ? [
            { side: 'N', x0: atrium.x0, x1: atrium.x1, z: atrium.z0 },
            { side: 'S', x0: atrium.x0, x1: atrium.x1, z: atrium.z1 },
            { side: 'W', x0: atrium.x0, z0: atrium.z0, z1: atrium.z1 },
            { side: 'E', x0: atrium.x1, z0: atrium.z0, z1: atrium.z1 },
          ]
        : [],
      cameras: cameras,
      furniture: {
        lobby: floorMeta.center === 'lobby' ? ((template.furniture && template.furniture.lobby) || []) : [],
        core: (template.furniture && template.furniture.core) || [],
        service: (template.furniture && template.furniture.service) || [],
      },
    };
  }

  /** Geometría de todas las plantas de la plantilla. */
  function build(template) {
    return (template.floors || []).map(function (f) {
      return buildFloor(template, num(f.n));
    });
  }

  /**
   * ¿Está la puerta de una habitación dentro del frustum horizontal de la cámara?
   * Se usa para validar la cobertura declarada en la plantilla.
   */
  function doorInFrustum(camera, door, halfWidthToleranceDeg) {
    var dx = door.x - camera.x;
    var dz = door.z - camera.z;
    var dist = Math.sqrt(dx * dx + dz * dz);
    if (dist < 0.2) {
      return true;
    }
    // Convención de la plantilla: `yaw_deg` se mide desde +X hacia +Z
    // (0 = +X, 90 = +Z, 180 = -X, 270 = -Z).
    var yaw = Math.atan2(dz, dx);
    var camYaw = camera.yawDeg * DEG;
    var delta = Math.abs(normalizeAngle(yaw - camYaw));
    var tol = num(halfWidthToleranceDeg, 0);
    return delta <= (camera.fovDeg / 2) * DEG + tol * DEG;
  }

  function normalizeAngle(a) {
    while (a > Math.PI) a -= Math.PI * 2;
    while (a < -Math.PI) a += Math.PI * 2;
    return a;
  }

  /**
   * Comprueba que cada cobertura declarada sea geométricamente plausible.
   *
   * Las coberturas las declara el operador (ve la puerta, aunque sea al fondo
   * del pasillo y en ángulo muy oblicuo). Un domo de techo con lente de ~110°
   * no se modela con un frustum perfecto, así que se admite una tolerancia y
   * se rechaza lo que sí sería un error: puertas **detrás** de la cámara o
   * fuera de alcance.
   *
   * @param {object} floorPlan
   * @param {{toleranceDeg?:number, maxDistanceM?:number}} [options] (tol. por defecto 40°)
   */
  function coverageReport(floorPlan, options) {
    var opts = options || {};
    var tolerance = num(opts.toleranceDeg, 40);
    var maxDistance = num(opts.maxDistanceM, 45);
    var bySlot = {};
    floorPlan.rooms.forEach(function (r) { bySlot[r.slot] = r; });
    var out = [];
    floorPlan.cameras.forEach(function (cam) {
      cam.covers.forEach(function (c) {
        var room = bySlot[c.slot];
        if (!room) {
          out.push({ camera: cam.slot, slot: c.slot, coverage: c.coverage, ok: false, reason: 'unknown_slot' });
          return;
        }
        var dx = room.door.x - cam.x;
        var dz = room.door.z - cam.z;
        var distance = Math.sqrt(dx * dx + dz * dz);
        var deltaDeg = Math.abs(normalizeAngle(Math.atan2(dz, dx) - cam.yawDeg * DEG)) / DEG;
        var inAngle = deltaDeg <= cam.fovDeg / 2 + tolerance;
        var inRange = distance <= maxDistance;
        var behind = deltaDeg > 90 + tolerance;
        out.push({
          camera: cam.slot,
          slot: c.slot,
          coverage: c.coverage,
          ok: inAngle && inRange && !behind,
          reason: !inRange ? 'out_of_range' : (behind ? 'behind_camera' : (inAngle ? 'in_frustum' : 'out_of_frustum')),
          angleDeg: Math.round(deltaDeg * 10) / 10,
          distanceM: Math.round(distance * 100) / 100,
        });
      });
    });
    return out;
  }

  return {
    DEG: DEG,
    build: build,
    buildFloor: buildFloor,
    doorPosition: doorPosition,
    doorAlong: doorAlong,
    wallSegments: wallSegments,
    atriumRect: atriumRect,
    doorInFrustum: doorInFrustum,
    coverageReport: coverageReport,
    normalizeAngle: normalizeAngle,
  };
});
