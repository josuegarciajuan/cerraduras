/* =========================================================================
   F119 — Panel CRM v2
   Capa de presentación que envuelve el componente histórico `crm()`.
   Mantiene intactos los métodos CRUD existentes y sustituye las vistas.
   ========================================================================= */
(function () {
  'use strict';

  if (typeof window.crm !== 'function') return;
  var baseCrm = window.crm;
  var F = window.PanelFormat;
  var C = window.PanelCharts;
  var AI = window.AnomalyInfo || { catalog: {}, info: function () { return { title: '', desc: '', action: '' }; }, title: function (x) { return x; }, severityLabel: function (x) { return x; }, stateLabel: function (x) { return x; }, cell: function (x) { return x; } };

  /* ── F148 — luz del listado de habitaciones ─────────────────────────
     `lightView` guarda la última foto de la luz por sala. Vive fuera del
     estado reactivo de Alpine a propósito: el poller actualiza este cache y
     parchea solo las celdas afectadas, así una bombilla que cambia desde
     fuera no re-renderiza toda la página ni roba el foco.            */
  var LIGHT_POLL_MS = 4000;
  var lightView = {};

  function lightSnapshot(light) {
    var l = light || {};
    var snap = {
      installed: !!l.installed,
      state: l.state === 'ON' || l.state === 'OFF' ? l.state : 'UNKNOWN',
      state_at: l.state_at || null,
      last_command: l.last_command || null,
      commanded_at: l.commanded_at || null,
      pending_confirmation: !!l.pending_confirmation,
      confirmed: !!l.confirmed,
      unreachable: !!l.unreachable,
      last_error: l.last_error || null,
      last_error_at: l.last_error_at || null,
      // F197: hechos separados (reporte / orden / verificación).
      reported_state: l.reported_state || null,
      reported_at: l.reported_at || null,
      requested_state: l.requested_state || (l.last_command || null),
      requested_at: l.requested_at || (l.commanded_at || null),
      verification_status: l.verification_status || null,
      state_confirmed: !!l.state_confirmed,
      command_confirmed: !!l.command_confirmed,
      reason: l.reason || null
    };
    snap._sig = JSON.stringify(snap);
    return snap;
  }

  var TITLES = {
    db: ['Dashboard', 'Resumen operativo en tiempo real'],
    ro: ['Habitaciones', 'Estado, ocupación y actividad por sala'],
    pk: ['Packs', 'Agrupaciones de hardware por habitación'],
    dv: ['Dispositivos', 'Inventario físico, batería y firmware'],
    st: ['Estancias', 'Ciclos de alquiler y ocupación'],
    qr: ['QRs', 'Credenciales emitidas y su vigencia'],
    dbts: ['Deudas', 'Excesos y sincronización con VB6'],
    w: ['Trabajadores', 'Personas, accesos y actividad por sala'],
    ky: ['Llaves', 'Llaves QR y fichas NFC con permisos'],
    nc: ['Fichas NFC', 'Inventario y asignación de fichas'],
    ac: ['Accesos', 'Intentos, resultados y patrones'],
    fd: ['Fábrica', 'Equipos anunciados antes del montaje'],
    wr: ['Roles', 'Permisos de acceso por tipo de sala'],
    mon: ['Monitor', 'Eventos recientes y cola VB6'],
    us: ['Usuarios', 'Cuentas del panel CRM'],
    cl: ['API Clients', 'Credenciales de integración'],
    an: ['Anomalías', 'Detección y seguimiento de incidencias'],
    ana: ['Analítica', 'Explorador de datos de uso'],
    ev: ['Registro de eventos', 'Cronología unificada de sensores, accesos y luz'],
    hc: ['Cámaras del hotel', 'Inventario global y asignación a habitaciones STANDARD'],
    sv: ['Servidores Zigbee', 'Servidores donde viven Zigbee2MQTT, Mosquitto y los coordinadores'],
    at: ['Antenas Zigbee', 'Coordinadores, broker, pipeline de ingesta y dispositivos vinculados'],
    he: ['Salud', 'Estado de servicios e integraciones'],
    cfg: ['Configuración', 'Parámetros en tiempo de ejecución']
  };

  window.crm = function () {
    var o = baseCrm();

    /* ── Estado v2 ─────────────────────────────────────────────────── */
    o.sidebarOpen = false;
    o.globalSearch = '';
    o.searchResults = null;
    o.analyticsDays = 7;
    o.analytics = null;
    o.analyticsLoading = false;
    o.live = null;
    o.liveOk = false;
    o.analyticsTab = 'resumen';
    o.workersAnalytics = null;
    o.roomsAnalytics = null;
    o.accessAnalytics = null;
    o.anomalyAnalytics = null;
    // La vista por defecto muestra las anomalías todavía operativas:
    // pendientes (OPEN) y en seguimiento (ACKNOWLEDGED). Reconocer no las
    // oculta; solo descartar las saca de esta vista.
    o.anomalyFilters = { status: 'ACTIVE', type: '', severity: '', room_id: '' };
    o.deviceAnalytics = null;
    o.warehouseAnalytics = null;
    o.keysAnalytics = null;
    o.workerQ = '';
    o.roomQ = '';
    o.roomStatusFilter = '';
    // F149: filtro por planta del hotel ('' = todas).
    o.roomFloorFilter = '';
    o.roomControls = {};
    o.roomControlsList = [];
    o.roomStatus = null;
    // F186: packs y huecos del plano que puede elegir la sala del cajón.
    o.roomAssignables = null;
    o.roomActionBusy = {};
    o.stayStatusFilter = '';
    o.occupations = null;
    o.occupationFilters = { kind: '', status: '', room_id: '', q: '' };
    o.warehouseLogs = null;
    o.warehouseVisit = null;
    o.whRoomId = '';
    o.whLogKind = '';
    o.whLogApplied = '';
    o.accessResultFilter = '';
    // F121 — filtros de listados.
    o.accessFilters = { worker_id: '', key_id: '', result: '', room_id: '', type: '', from: '', to: '' };
    o.qrFilters = { room_id: '', status: '', q: '' };
    o.debtFilters = { status: '', room_id: '', from: '', to: '' };
    o.keyFilters = { worker_id: '', status: '', q: '', key_type: '' };
    o.monitorFilters = { room_id: '', kind: '', result: '' };
    // F129 — registro de eventos unificado.
    o.eventFilters = { room_id: '', category: '', type: '', result: '', applied: '', worker_id: '', q: '', from: '', to: '', without_stay: false };
    o.events = [];
    o.eventsMeta = null;
    o.eventSummary = {};
    o.eventsLoading = false;
    o.eventsLive = false;
    o._eventsTimer = null;
    o.drawer = { show: false, title: '', subtitle: '', content: '', footer: '' };
    // F143 — ocupaciones físicas en emergente a pantalla completa
    o.occModal = { show: false, title: '', subtitle: '', content: '' };
    // F141 — cámaras del hotel
    o.hotelCameras = null;
    o.hotelCamerasLoading = false;
    // F152 — huecos del plano y vínculos cámara→hueco
    o.cameraSlots = null;
    o.hotelCameraForm = { id: null, label: '', connection_url: '', enabled: true, audio_expected: true };
    o.hotelCameraBusy = {};
    o.roomHotelCameras = null;
    o.roomHotelEvents = null;
    // F147 — servidores, antenas y transferencia de packs
    o.zigbeeServers = null;
    o.zigbeeServersLoading = false;
    o.serverForm = { id: null, code: '', name: '', description: '', address: '', access_command: '', environment: 'other', enabled: true, notes: '' };
    o.serverBusy = {};
    o.antennas = null;
    o.antennasLoading = false;
    o.antennaForm = { id: null, code: '', external_name: '', description: '', server_id: '', enabled: true, pipeline_profile: '', topic_prefix: 'zigbee2mqtt', mqtt_host: '127.0.0.1', mqtt_port: 1883, mqtt_username: '', password: '' };
    o.antennaBusy = {};
    o.antennaDevices = null;
    o.antennaDevicesTitle = '';
    o.transfer = {};
    o._transferTimer = null;
    // F143 — ocupaciones físicas
    o.roomOccupations = null;
    o.roomOccupationRoomId = null;
    o.roomOccupationFilters = { range: 'today', from: '', to: '', status: '', origin: '', with_video: '' };
    o.roomOccupationExpanded = null;
    o.roomOccupationDetail = null;
    o.roomOccupationLoading = false;
    o.roomOccupationCursor = null;
    o._v2Timer = null;
    o._liveClock = null;

    /* ── Utilidades de render ──────────────────────────────────────── */
    o.pageTitle = function () { return (TITLES[this.p] || ['Panel', ''])[0]; };
    o.pageSubtitle = function () { return (TITLES[this.p] || ['', ''])[1]; };

    // F121 — tipos de acceso: credenciales y eventos de puerta comparten filtro.
    o.accessTypeLabel = function (type) {
      var map = {
        QR: 'QR de llave',
        NFC: 'Ficha NFC',
        QR_VALIDATE: 'QR validado',
        OPEN: 'Apertura',
        AUTO_LOCK: 'Cierre automático',
        MANUAL_LOCK: 'Cierre manual',
        DENIED: 'Denegado',
        WORKER_EXIT: 'Salida de empleado'
      };
      return map[type] || (type || '—');
    };

    o.accessTypeOptions = function (selected) {
      var groups = [
        ['Credenciales', [['QR', 'QR de llave'], ['NFC', 'Ficha NFC']]],
        ['Eventos de puerta', [
          ['QR_VALIDATE', 'QR validado'],
          ['OPEN', 'Apertura'],
          ['AUTO_LOCK', 'Cierre automático'],
          ['MANUAL_LOCK', 'Cierre manual'],
          ['DENIED', 'Denegado'],
          ['WORKER_EXIT', 'Salida de empleado']
        ]]
      ];
      return groups.map(function (g) {
        return '<optgroup label="' + F.escape(g[0]) + '">' + g[1].map(function (item) {
          return '<option value="' + item[0] + '"' + (selected === item[0] ? ' selected' : '') + '>' + F.escape(item[1]) + '</option>';
        }).join('') + '</optgroup>';
      }).join('');
    };

    o.roomFilterOptions = function (selected, allLabel) {
      return '<option value="">' + F.escape(allLabel || 'Todas las salas') + '</option>'
        + (this.rooms || []).map(function (r) {
          return '<option value="' + r.id + '"' + (String(selected) === String(r.id) ? ' selected' : '') + '>' + F.escape(r.code) + '</option>';
        }).join('');
    };

    o.dtLocalValue = function (value) {
      if (!value) return '';
      return String(value).replace(' ', 'T').slice(0, 16);
    };

    o.v2Kpi = function (label, value, sub, color, icon) {
      return '<div class="kpi" style="--kc:' + (color || 'var(--accent)') + '">'
        + '<div class="kpi-label">' + (icon ? '<span>' + icon + '</span>' : '') + F.escape(label) + '</div>'
        + '<div class="kpi-value">' + value + '</div>'
        + '<div class="kpi-sub">' + (sub || '') + '</div></div>';
    };
    o.v2Card = function (title, subtitle, body, actions) {
      return '<section class="card"><div class="card-head"><div><h3>' + F.escape(title) + '</h3>'
        + (subtitle ? '<p>' + subtitle + '</p>' : '') + '</div><div class="row">' + (actions || '') + '</div></div>'
        + '<div class="card-body">' + body + '</div></section>';
    };
    o.v2Rank = function (items, labelKey, valueKey, onClick) {
      if (!items || !items.length) return '<div class="table-empty">Sin datos</div>';
      var max = 1;
      items.forEach(function (x) { max = Math.max(max, Number(x[valueKey]) || 0); });
      return '<div class="rank-list">' + items.map(function (x, i) {
        var v = Number(x[valueKey]) || 0;
        return '<div class="rank-item" ' + (onClick ? 'style="cursor:pointer" @click="' + onClick + '(' + x.id + ')"' : '') + '>'
          + '<span class="rank-n">' + (i + 1) + '</span>'
          + '<div class="rank-main"><strong>' + F.escape(x[labelKey] || '—') + '</strong>'
          + '<div class="rank-bar"><i style="width:' + Math.max(4, v / max * 100) + '%"></i></div></div>'
          + '<span class="rank-val">' + v + '</span></div>';
      }).join('') + '</div>';
    };
    o.v2Table = function (head, rows, empty) {
      var body = Array.isArray(rows) ? rows.join('') : String(rows || '');
      if (!body) return '<div class="table-empty">' + F.escape(empty || 'Sin datos en el periodo') + '</div>';
      return '<div class="table-wrap"><table><thead><tr>' + head.map(function (h) { return '<th>' + F.escape(h) + '</th>'; }).join('')
        + '</tr></thead><tbody>' + body + '</tbody></table></div>';
    };
    o.roomTypeCode = function (roomId) {
      var room = (this.rooms || []).find(function (r) { return r.id === roomId; });
      if (!room) return null;
      var t = (this.roomTypes || []).find(function (x) { return x.id === room.room_type_id; });
      return t ? String(t.code || '').toUpperCase() : null;
    };
    o.panelUrlForRoom = function (roomId) {
      var code = this.roomTypeCode(roomId);
      if (code === 'ALMACEN_BEBIDAS') return '/almacen?room=' + roomId;
      if (code === 'TIMBRADO') return '/timbre?room=' + roomId;
      return '/dashboard?room=' + roomId;
    };
    o.panelLabelForRoom = function (roomId) {
      var code = this.roomTypeCode(roomId);
      if (code === 'ALMACEN_BEBIDAS') return 'Ver almacén';
      if (code === 'TIMBRADO') return 'Ver timbre';
      return 'Ver dashboard';
    };
    o.occupationLabel = function (kind) { return kind === 'worker' ? 'Empleado' : 'Huésped'; };
    o.accessMediumLabel = function (m) {
      return {
        QR_STAY: 'QR de estancia',
        QR_KEY: 'QR de llave',
        NFC: 'Ficha NFC',
        WORKER_QR: 'QR maestro',
        UNKNOWN: 'No identificado'
      }[m] || 'No identificado';
    };
    o.openEntity = function (kind, id) {
      if (kind === 'room') { this.nav('ro'); this.openRoomDrawer(id); return; }
      if (kind === 'stay') { this.openOccupationDrawer('stay', id); return; }
      if (kind === 'worker') { this.nav('w'); this.openWorkerDrawer(id); return; }
      if (kind === 'anomaly') { this.nav('an'); this.openAnomalyDrawer(id); return; }
      if (kind === 'visit') { this.openWarehouseVisit(id); return; }
    };
    o.v2Badge = function (status, label) { return F.badge(status, label); };
    o.v2Avatar = function (name) {
      return '<span class="avatar" style="width:28px;height:28px;border-radius:50%;display:inline-grid;place-items:center;background:#e8efff;color:var(--accent);font-weight:700;font-size:10.5px;flex:none">'
        + F.escape(F.initials(name)) + '</span>';
    };

    /* ── Arranque ──────────────────────────────────────────────────── */
    var baseInit = o.init;
    o.init = async function () {
      try { await baseInit.call(this); } catch (e) { return; }
      this.bindGlobalKeys();
      this.startLiveClock();
      this.bindFocusRestore();
      await this.applyHash();
      await this.refreshAll();
      this._v2Timer = setInterval(function () {
        if (document.hidden) return;
        this.loadLiveV2();
        if (this.p === 'ro') this.loadRoomControlsV2();
      }.bind(this), 20000);
    };

    o.bindGlobalKeys = function () {
      document.addEventListener('keydown', function (e) {
        if ((e.metaKey || e.ctrlKey) && String(e.key).toLowerCase() === 'k') {
          e.preventDefault();
          var el = document.querySelector('.search-wrap input');
          if (el) el.focus();
        }
        if (e.key === 'Escape') o.drawer.show = false;
      });
      window.addEventListener('hashchange', function () { o.applyHash(); });
    };

    o.parseHash = function () {
      var raw = String(location.hash || '').replace(/^#/, '');
      var parts = raw.split('?');
      var query = {};
      if (parts[1]) {
        try { new URLSearchParams(parts[1]).forEach(function (v, k) { query[k] = v; }); } catch (e) { query = {}; }
      }
      return { page: parts[0] || '', query: query };
    };

    o.setHash = function (page, params) {
      var qs = [];
      Object.keys(params || {}).forEach(function (k) {
        if (params[k] !== '' && params[k] != null) qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
      });
      var hash = '#' + page + (qs.length ? '?' + qs.join('&') : '');
      if (location.hash !== hash) history.replaceState(null, '', hash);
    };

    o.applyHash = async function () {
      var h = this.parseHash();
      var page = h.page;
      if (!page || !TITLES[page]) return;
      if (page !== this.p) this.nav(page);
      var q = h.query;
      if (!(q.room && String(q.occ) === '1') && this.occModal && this.occModal.show) {
        // Navegar fuera del deep link de ocupaciones cierra la emergente.
        this.occModal = { show: false, title: '', subtitle: '', content: '' };
        this.roomOccupationExpanded = null;
        this.roomOccupationDetail = null;
        document.body.classList.remove('occ-open');
      }
      if (q.room && String(q.occ) === '1') this.openRoomOccupations(parseInt(q.room, 10));
      else if (q.room) this.openRoomDrawer(parseInt(q.room, 10));
      else if (q.stay) this.openOccupationDrawer('stay', parseInt(q.stay, 10));
      else if (q.occ && String(q.occ).indexOf(':') > 0) {
        var occ = String(q.occ).split(':');
        this.openOccupationDrawer(occ[0] === 'worker' ? 'worker' : 'stay', parseInt(occ[1], 10));
      }
      else if (q.worker) this.openWorkerDrawer(parseInt(q.worker, 10));
      else if (q.anomaly) this.openAnomalyDrawer(parseInt(q.anomaly, 10));
      else if (q.visit) this.openWarehouseVisit(parseInt(q.visit, 10));
    };

    o.bindFocusRestore = function () {
      if (!this.$watch) return;
      var that = this;
      this.$watch('drawer.show', function (open) {
        if (open) {
          that._focusBefore = document.activeElement;
          setTimeout(function () {
            var el = document.querySelector('.drawer [aria-label="Cerrar detalle"]');
            if (el) el.focus();
          }, 30);
        } else if (that._focusBefore && that._focusBefore.focus) {
          that._focusBefore.focus();
        }
      });
      this.$watch('modal.show', function (open) {
        if (open) {
          that._focusBeforeModal = document.activeElement;
          setTimeout(function () {
            var el = document.querySelector('.modal [autofocus], .modal input, .modal select, .modal button');
            if (el) el.focus();
          }, 30);
        } else if (that._focusBeforeModal && that._focusBeforeModal.focus) {
          that._focusBeforeModal.focus();
        }
      });
    };

    o.startLiveClock = function () {
      if (this._liveClock) return;
      this._liveClock = setInterval(function () {
        document.querySelectorAll('[data-live-entered]').forEach(function (el) {
          var d = F.toDate(el.getAttribute('data-live-entered'));
          if (!d) return;
          el.textContent = F.duration(Math.max(0, Math.round((Date.now() - d.getTime()) / 60000)));
        });
      }, 1000);
    };

    o.refreshAll = async function () {
      await Promise.all([this.loadAnalyticsV2(), this.loadLiveV2()]);
      if (this.p === 'w') await this.loadWorkersAnalyticsV2();
      if (this.p === 'ro') await this.loadRoomsAnalyticsV2();
      if (this.p === 'ac') await this.loadAccessAnalyticsV2();
      if (this.p === 'an') await this.loadAnomalyAnalyticsV2();
      if (this.p === 'dv' || this.p === 'pk') await this.loadDeviceAnalyticsV2();
      if (this.p === 'mon') await this.loadWarehouseAnalyticsV2();
      if (this.p === 'st') await this.loadOccupationsV2();
    };

    o.setDays = function (days) {
      this.analyticsDays = Number(days) || 7;
      this.refreshAll();
    };

    /* ── Carga de datos ────────────────────────────────────────────── */
    o.loadAnalyticsV2 = async function () {
      if (!this.analytics) this.analyticsLoading = true;
      try {
        this.analytics = await this.api('/api/v1/analytics/overview?days=' + this.analyticsDays);
        this.liveOk = true;
      } catch (e) {
        this.liveOk = false;
      } finally {
        this.analyticsLoading = false;
      }
    };

    o.loadLiveV2 = async function () {
      try {
        this.live = await this.api('/api/v1/analytics/live');
        this.liveOk = true;
      } catch (e) {
        this.liveOk = false;
      }
    };

    o.loadWorkersAnalyticsV2 = async function () {
      try {
        this.workersAnalytics = await this.api('/api/v1/analytics/workers?days=' + this.analyticsDays
          + (this.workerQ ? '&q=' + encodeURIComponent(this.workerQ) : ''));
      } catch (e) { this.workersAnalytics = null; }
    };
    o.loadRoomsAnalyticsV2 = async function () {
      try {
        this.roomsAnalytics = await this.api('/api/v1/analytics/rooms?days=' + this.analyticsDays
          + (this.roomQ ? '&q=' + encodeURIComponent(this.roomQ) : '')
          + (this.roomStatusFilter ? '&status=' + encodeURIComponent(this.roomStatusFilter) : '')
          + (this.roomFloorFilter !== '' && this.roomFloorFilter !== null && this.roomFloorFilter !== undefined ? '&floor=' + encodeURIComponent(this.roomFloorFilter) : ''));
      } catch (e) { this.roomsAnalytics = null; }
      await this.loadRoomControlsV2();
    };

    // F126 — resumen remoto por sala para el listado y los botones.
    o.loadRoomControlsV2 = async function () {
      var changed = [];
      try {
        var d = await this.api('/api/v1/rooms/controls');
        var list = (d && d.items) || [];
        var map = {};
        for (var i = 0; i < list.length; i++) {
          var item = list[i];
          map[item.room_id] = item;
          // F148: el dato del servidor manda y refresca el cache del poller.
          var snap = lightSnapshot(item.light);
          var prev = lightView[item.room_id];
          lightView[item.room_id] = snap;
          if (prev && prev._sig !== snap._sig) changed.push(item.room_id);
        }
        // F148: si nada cambió, no se reasigna el estado (evita un re-render
        // completo de la página cada 20 s que robaría el foco de la búsqueda).
        var sig = JSON.stringify(list);
        if (sig !== this._roomControlsSig) {
          this._roomControlsSig = sig;
          this.roomControlsList = list;
          this.roomControls = map;
        }
      } catch (e) {
        this.roomControlsList = [];
        this.roomControls = {};
        this._roomControlsSig = null;
      }
      var that = this;
      changed.forEach(function (id) { that.patchLightCell(id, lightView[id]); });
    };
    o.roomControl = function (id) { return this.roomControls ? this.roomControls[id] : null; };

    /* ── F148 — indicador de luz ─────────────────────────────────────── */
    o.roomLightView = function (id) {
      if (lightView[id]) return lightView[id];
      var s = this.roomStatus;
      if (s && s.light && s.room && Number(s.room.id) === Number(id)) return lightSnapshot(s.light);
      var c = this.roomControl(id);
      return lightSnapshot(c && c.light);
    };
    o.lightChipClass = function (light) {
      if (!light || !light.installed) return 'light-chip lc-none';
      var cls = 'light-chip lc-' + (light.state === 'ON' ? 'on' : (light.state === 'OFF' ? 'off' : 'unk'));
      if (light.pending_confirmation) cls += ' is-pending';
      if (light.unreachable) cls += ' is-unreachable';
      return cls;
    };
    // F197: un reporte histórico no es el estado actual. Solo ON/OFF salen de
    // `state`; `reported_state` se describe aparte como último hecho físico.
    o.lightIsVerified = function (light) {
      return !!light && (light.state === 'ON' || light.state === 'OFF');
    };
    o.lightChipTitle = function (light) {
      if (!light || !light.installed) return 'Sin luz instalada';
      var parts = [];
      if (light.state === 'ON') parts.push('Luz encendida');
      else if (light.state === 'OFF') parts.push('Luz apagada');
      else parts.push('Estado actual sin confirmar');

      if (light.pending_confirmation && light.last_command) {
        parts.push('orden ' + light.last_command + ' enviada, esperando confirmación');
      }
      if (light.verification_status === 'UNREACHABLE') {
        parts.push('el dispositivo no confirma');
      }
      if (light.verification_status === 'CONFLICT') {
        parts.push('la orden ' + (light.requested_state || '') + ' no se aplicó: reporta ' + (light.reported_state || ''));
      }
      if (light.reported_state) {
        var at = light.reported_at ? F.dateTime(light.reported_at) : '';
        parts.push('último reporte: ' + (light.reported_state === 'ON' ? 'encendida' : 'apagada')
          + (at && at !== '—' ? ' (' + at + ')' : ''));
      }
      if (light.unreachable) {
        parts.push('sin conexión' + (light.last_error ? ': ' + light.last_error : ''));
      }
      parts.push(light.state === 'ON'
        ? 'clic para apagar'
        : (light.state === 'OFF' ? 'clic para encender' : 'clic para elegir encender o apagar'));
      return parts.join(' · ');
    };
    // F197: texto corto del cajón que separa reporte, orden y conectividad.
    o.lightDetailText = function (light) {
      if (!light || !light.installed) return 'Sin luz instalada';
      var parts = [];
      if (light.reported_state) {
        var at = light.reported_at ? F.dateTime(light.reported_at) : '';
        parts.push('reporte ' + (light.reported_state === 'ON' ? 'encendida' : 'apagada')
          + (at && at !== '—' ? ' ' + at : ''));
      } else {
        parts.push('sin reporte');
      }
      if (light.requested_state) {
        var qat = light.requested_at ? F.dateTime(light.requested_at) : '';
        parts.push('orden ' + light.requested_state + (qat && qat !== '—' ? ' ' + qat : '')
          + (light.command_confirmed ? ' · aplicada' : ' · sin confirmar'));
      }
      if (light.unreachable) parts.push('inalcanzable');
      return parts.join(' · ');
    };
    o.roomLightChip = function (id) {
      var light = this.roomLightView(id);
      if (!light || !light.installed) return '<span class="muted">—</span>';
      var title = this.lightChipTitle(light);
      return '<button type="button" class="' + this.lightChipClass(light) + '" data-light-chip="' + id + '"'
        + ' title="' + F.escape(title) + '" aria-label="' + F.escape(title) + '"'
        + ' aria-pressed="' + (light.state === 'ON' ? 'true' : 'false') + '"'
        + ' @click="toggleRoomLight(' + id + ')"' + (this.roomBusy(id, 'light') ? ' disabled' : '') + '>'
        + '<span class="lc-ic" aria-hidden="true">💡</span>'
        + '</button>';
    };
    /** Parchea la celda sin re-renderizar la página (mantiene foco y scroll). */
    o.patchLightCell = function (id, light) {
      var el = document.querySelector('[data-light-chip="' + id + '"]');
      if (!el) return;
      var title = this.lightChipTitle(light);
      el.className = this.lightChipClass(light);
      el.title = title;
      el.setAttribute('aria-label', title);
      el.setAttribute('aria-pressed', light.state === 'ON' ? 'true' : 'false');
      el.disabled = this.roomBusy(id, 'light');
    };
    o.startLightWatch = function () {
      if (this._lightWatch) { this.pollLightStates(); return; }
      var that = this;
      this.pollLightStates();
      this._lightWatch = setInterval(function () { that.pollLightStates(); }, LIGHT_POLL_MS);
    };
    o.stopLightWatch = function () {
      if (this._lightWatch) { clearInterval(this._lightWatch); this._lightWatch = null; }
    };
    o.pollLightStates = async function () {
      if (document.hidden || this.p !== 'ro' || this._lightPolling) return;
      this._lightPolling = true;
      try {
        var d = await this.api('/api/v1/rooms/light-states');
        var items = (d && d.items) || [];
        for (var i = 0; i < items.length; i++) {
          var next = lightSnapshot(items[i]);
          var prev = lightView[items[i].room_id];
          if (prev && prev._sig === next._sig) continue;
          lightView[items[i].room_id] = next;
          this.patchLightCell(items[i].room_id, next);
        }
      } catch (e) { /* silencio: la columna conserva el último estado conocido */ }
      this._lightPolling = false;
    };

    o.roomLightText = function (id) {
      var c = this.roomControl(id);
      if (!c || !c.light || !c.light.installed) return '—';
      return c.light.state || 'UNKNOWN';
    };

    /* ── F182 — componentes del pack (ESP · QR · cerradura · puerta ·
       luz · radar). Se alimentan de /api/v1/rooms/controls; no hay
       peticiones ni sondeos adicionales.                              */
    var COMPONENT_SPEC = [
      ['esp', 'ESP', '🖥️'],
      ['qr', 'Lector QR', '📷'],
      ['lock', 'Cerradura', '🔒'],
      ['door_sensor', 'Sensor de puerta', '🚪'],
      ['light_sensor', 'Sensor de luz', '💡'],
      ['presence_radar', 'Radar', '📡']
    ];
    var COMPONENT_STATE = {
      ok: ['Correcto', 'cs-ok'],
      warning: ['Atención', 'cs-warn'],
      error: ['Caído', 'cs-err'],
      missing: ['No instalado', 'cs-miss']
    };
    var COMPONENT_REASON = {
      offline: 'sin latido',
      esp_error: 'el ESP está caído',
      inherited_from_esp: 'estado heredado del ESP',
      stale: 'señal antigua',
      no_signal: 'sin señal',
      missing_mapping: 'sin mapeo Zigbee',
      no_state_confirmation: 'orden sin confirmación',
      quarantine: 'en cuarentena',
      disabled: 'deshabilitado',
      not_probed: 'sin sonda',
      installation_pack_mismatch: 'pack grabado distinto',
      retired: 'dispositivo retirado',
      not_installed: 'no instalado',
      /* F183 — radar: salud viva separada de la presencia. */
      telemetry_stale: 'telemetría antigua',
      no_radar_snapshot: 'aún sin tramas',
      pipeline_unavailable: 'ingesta Zigbee sin actividad',
      online_without_telemetry: 'conectado, pero sin tramas',
      availability_offline: 'availability offline',
      connectivity_unknown: 'conectividad sin verificar'
    };
    /* F183 — la presencia nunca decide el color del radar. */
    var COMPONENT_PRESENCE = {
      present: 'Presencia detectada',
      absent: 'Sin presencia',
      unknown: 'Presencia sin datos'
    };
    var COMPONENT_CONNECTIVITY = {
      online: 'conectado',
      offline: 'desconectado',
      unknown: 'conexión sin verificar'
    };

    o.roomComponents = function (id) {
      var c = this.roomControl(id);
      return c && c.components ? c.components : null;
    };
    o.componentMeta = function (state) {
      return COMPONENT_STATE[state] || COMPONENT_STATE.warning;
    };
    o.componentAge = function (c) {
      if (!c || c.age_seconds === null || c.age_seconds === undefined) return null;
      var s = Number(c.age_seconds);
      if (!isFinite(s) || s < 0) return null;
      if (s < 60) return 'hace ' + Math.round(s) + ' s';
      if (s < 3600) return 'hace ' + Math.round(s / 60) + ' min';
      if (s < 86400) return 'hace ' + Math.round(s / 3600) + ' h';
      return 'hace ' + Math.round(s / 86400) + ' d';
    };
    o.componentPresence = function (presence) {
      return COMPONENT_PRESENCE[presence] || null;
    };
    o.componentTitle = function (name, c) {
      var meta = this.componentMeta(c && c.state);
      var parts = [name + ': ' + meta[0]];
      if (c && c.detail) parts.push(c.detail);
      if (c && c.presence) {
        var presence = this.componentPresence(c.presence);
        if (presence) parts.push(presence);
      }
      if (c && c.connectivity && c.connectivity !== 'online') {
        parts.push(COMPONENT_CONNECTIVITY[c.connectivity] || c.connectivity);
      }
      if (c && c.reason) parts.push(COMPONENT_REASON[c.reason] || c.reason);
      var age = this.componentAge(c);
      if (age) parts.push((c && c.presence ? 'última recepción ' : 'última señal ') + age);
      if (c && c.radars && c.radars.length > 1) {
        parts.push(c.radars.map(function (r) {
          var bit = (r.label || ('#' + r.device_id)) + ' · ' + this.componentMeta(r.state)[0];
          var presence = this.componentPresence(r.presence);
          if (presence) bit += ' · ' + presence;
          return bit;
        }.bind(this)).join(' / '));
      }
      return parts.join(' · ');
    };
    o.renderRoomComponents = function (id) {
      var comps = this.roomComponents(id);
      if (!comps) return '<span class="muted">—</span>';
      var chips = COMPONENT_SPEC.map(function (spec) {
        var c = comps[spec[0]] || { installed: false, state: 'missing' };
        var meta = this.componentMeta(c.state);
        var title = this.componentTitle(spec[1], c);
        var label = spec[1] + ': ' + meta[0];
        var presence = this.componentPresence(c.presence);
        if (presence) label += ', ' + presence;
        return '<span class="comp-chip ' + meta[1] + (c.installed === false ? ' is-off' : '') + '"'
          + ' title="' + F.escape(title) + '" aria-label="' + F.escape(label) + '" tabindex="0">'
          + '<span class="cc-ic" aria-hidden="true">' + spec[2] + '</span>'
          + '</span>';
      }.bind(this)).join('');
      var sum = (this.roomControl(id) || {}).components_summary || {};
      var alert = (sum.warning || 0) + (sum.error || 0);
      return '<div class="comp-strip" role="group" aria-label="Componentes del pack'
        + (alert ? ' · ' + alert + ' con aviso' : '') + '">' + chips + '</div>';
    };

    o.roomActionLabel = function (label, busy) {
      return busy ? '⏳ ' + label : label;
    };
    o.loadAccessAnalyticsV2 = async function () {
      var f = this.accessFilters || {};
      var params = ['days=' + this.analyticsDays];
      ['room_id', 'type', 'worker_id', 'result', 'from', 'to'].forEach(function (k) {
        if (f[k] !== undefined && f[k] !== null && f[k] !== '') {
          params.push(k + '=' + encodeURIComponent(f[k]));
        }
      });
      try { this.accessAnalytics = await this.api('/api/v1/analytics/accesses?' + params.join('&')); }
      catch (e) { this.accessAnalytics = null; }
    };
    o.setAccessFilterV2 = function (key, value) {
      if (!this.accessFilters) this.accessFilters = {};
      this.accessFilters[key] = value;
      this.loadAccessAnalyticsV2();
    };
    o.clearAccessFiltersV2 = function () {
      this.accessFilters = { worker_id: '', key_id: '', result: '', room_id: '', type: '', from: '', to: '' };
      this.loadAccessAnalyticsV2();
    };

    // F121 — QRs: sala, estado real y JTI. El endpoint ya acepta estos filtros.
    o.loadQrs = async function () {
      var f = this.qrFilters || {};
      var p = new URLSearchParams();
      if (f.room_id) p.set('room_id', f.room_id);
      if (f.status) p.set('status', f.status);
      if (f.q) p.set('jti', f.q);
      p.set('limit', '200');
      try { var d = await this.api('/api/v1/qr?' + p.toString()); this.qrs = d.items || []; }
      catch (e) { this.qrs = []; }
    };
    o.setQrFilter = function (key, value) {
      if (!this.qrFilters) this.qrFilters = {};
      this.qrFilters[key] = value;
      this.loadQrs();
    };
    o.clearQrFilters = function () {
      this.qrFilters = { room_id: '', status: '', q: '' };
      this.loadQrs();
    };

    // F121 — Deudas: estado, sala y fechas. Límite visible de 200.
    o.loadDebts = async function () {
      var f = this.debtFilters || {};
      var p = new URLSearchParams();
      if (f.status) p.set('status', f.status);
      if (f.room_id) p.set('room_id', f.room_id);
      if (f.from) p.set('from', String(f.from).replace('T', ' '));
      if (f.to) p.set('to', String(f.to).replace('T', ' '));
      p.set('limit', '200');
      try { var d = await this.api('/api/v1/debts?' + p.toString()); this.debts = d.items || []; }
      catch (e) { this.debts = []; }
    };
    o.setDebtFilter = function (key, value) {
      if (!this.debtFilters) this.debtFilters = {};
      this.debtFilters[key] = value;
      this.loadDebts();
    };
    o.clearDebtFilters = function () {
      this.debtFilters = { status: '', room_id: '', from: '', to: '' };
      this.loadDebts();
    };

    // F121 — Llaves: el endpoint ya acepta key_type y worker_id.
    o.loadKeys = async function () {
      var f = this.keyFilters || {};
      var p = new URLSearchParams();
      ['worker_id', 'status', 'q', 'key_type'].forEach(function (k) {
        if (f[k]) p.set(k, f[k]);
      });
      try { var d = await this.api('/api/v1/keys' + (p.toString() ? '?' + p.toString() : '')); this.accessKeys = d.data || []; }
      catch (e) { this.toastErr(e.message); }
    };

    // F121 — Monitor: sala, tipo de evento y resultado.
    o.loadMonitor = async function () {
      var f = this.monitorFilters || {};
      var p = new URLSearchParams();
      if (f.room_id) p.set('room_id', f.room_id);
      if (f.kind) p.set('kind', f.kind);
      if (f.result) p.set('result', f.result);
      p.set('limit', '200');
      try { var d = await this.api('/api/v1/admin/access-events?' + p.toString()); this.events = d.items || []; }
      catch (e) { this.events = []; }
      try { var o = await this.api('/api/v1/admin/outbox'); this.outbox = o.items || []; }
      catch (e) { /* la cola no bloquea el monitor */ }
    };
    o.loadAnomalyAnalyticsV2 = async function () {
      try { this.anomalyAnalytics = await this.api('/api/v1/analytics/anomalies?days=' + this.analyticsDays); }
      catch (e) { this.anomalyAnalytics = null; }
    };
    o.loadDeviceAnalyticsV2 = async function () {
      try { this.deviceAnalytics = await this.api('/api/v1/analytics/devices'); }
      catch (e) { this.deviceAnalytics = null; }
    };
    o.loadWarehouseAnalyticsV2 = async function () {
      try {
        this.warehouseAnalytics = await this.api('/api/v1/analytics/warehouse?days=' + this.analyticsDays
          + (this.whRoomId ? '&room_id=' + encodeURIComponent(this.whRoomId) : ''));
      } catch (e) { this.warehouseAnalytics = null; }
      this.loadWarehouseLogsV2();
    };
    o.loadWarehouseLogsV2 = async function () {
      try {
        this.warehouseLogs = await this.api('/api/v1/analytics/warehouse/logs?days=' + this.analyticsDays
          + (this.whRoomId ? '&room_id=' + encodeURIComponent(this.whRoomId) : '')
          + (this.whLogKind ? '&kind=' + encodeURIComponent(this.whLogKind) : '')
          + (this.whLogApplied !== '' ? '&applied=' + encodeURIComponent(this.whLogApplied) : ''));
      } catch (e) { this.warehouseLogs = null; }
    };
    o.loadKeysAnalyticsV2 = async function () {
      try { this.keysAnalytics = await this.api('/api/v1/analytics/keys?days=' + this.analyticsDays); }
      catch (e) { this.keysAnalytics = null; }
    };

    /* ── Búsqueda global ───────────────────────────────────────────── */
    o.doSearch = async function () {
      var q = (this.globalSearch || '').trim();
      if (q.length < 2) { this.searchResults = null; return; }
      try { this.searchResults = await this.api('/api/v1/analytics/search?q=' + encodeURIComponent(q)); }
      catch (e) { this.searchResults = null; }
    };
    o.openSearchResult = function (group, item) {
      this.searchResults = null;
      this.globalSearch = '';
      if (group === 'rooms') { this.nav('ro'); this.openRoomDrawer(item.id); return; }
      if (group === 'workers') { this.nav('w'); this.openWorkerDrawer(item.id); return; }
      if (group === 'keys') { this.nav('ky'); return; }
      if (group === 'devices') { this.nav('dv'); return; }
      if (group === 'packs') { this.nav('pk'); return; }
      if (group === 'anomalies') { this.nav('an'); this.openAnomalyDrawer(item.id); return; }
      if (group === 'stays') { this.nav('st'); this.openOccupationDrawer('stay', item.id); return; }
    };

    /* ── Navegación y render ───────────────────────────────────────── */
    var baseNav = o.nav;
    o.nav = function (p) {
      this.p = p;
      this.drawer.show = false;
      if (this.occModal && this.occModal.show) {
        this.occModal = { show: false, title: '', subtitle: '', content: '' };
        this.roomOccupationExpanded = null;
        this.roomOccupationDetail = null;
        document.body.classList.remove('occ-open');
      }
      this.sidebarOpen = false;
      if (this._eventsTimer) { clearInterval(this._eventsTimer); this._eventsTimer = null; }
      if (p !== 'ev') this.eventsLive = false;
      if (this.parseHash().page !== p) history.replaceState(null, '', '#' + p);
      baseNav.call(this, p);
      if (p === 'ev') this.enterEventsV2();
      if (p === 'ro') this.startLightWatch(); else this.stopLightWatch();
      if (p === 'st') this.loadOccupationsV2();
      if (p === 'db') this.refreshAll();
      if (p === 'ana') this.refreshAll();
      if (p === 'w') this.loadWorkersAnalyticsV2();
      if (p === 'ro') this.loadRoomsAnalyticsV2();
      if (p === 'ac') this.loadAccessAnalyticsV2();
      if (p === 'an') this.loadAnomalyAnalyticsV2();
      if (p === 'dv' || p === 'pk') this.loadDeviceAnalyticsV2();
      if (p === 'mon') this.loadWarehouseAnalyticsV2();
      if (p === 'ky') this.loadKeysAnalyticsV2();
      if (p === 'hc') this.loadHotelCamerasV2();
      if (p === 'sv') this.loadZigbeeServersV2();
      if (p === 'at') { this.loadZigbeeServersV2(); this.loadZigbeeAntennasV2(); }
    };

    o.render = function () {
      if (this.p === 'db' && !this.analytics) return this.v2SkeletonDashboard();
      switch (this.p) {
        case 'db': return this.dbV2();
        case 'ro': return this.roomsPageV2();
        case 'pk': return this.packPage();
        case 'dv': return this.devPage();
        case 'st': return this.stayPageV2();
        case 'qr': return this.qrPageV2();
        case 'dbts': return this.debtPageV2();
        case 'w': return this.workersPageV2();
        case 'ky': return this.keysPageV2();
        case 'nc': return this.nfcPageV2();
        case 'ac': return this.accessesPageV2();
        case 'fd': return this.factoryPageV2();
        case 'wr': return this.workerRolesPageV2();
        case 'mon': return this.monitorPageV2();
        case 'us': return this.crmUserPageV2();
        case 'cl': return this.apiClientPageV2();
        case 'an': return this.anomalyPageV2();
        case 'ana': return this.analyticsPageV2();
        case 'ev': return this.eventsPageV2();
        case 'hc': return this.hotelCamerasPageV2();
        case 'sv': return this.serversPageV2();
        case 'at': return this.antennasPageV2();
        case 'he': return this.healthPageV2();
        case 'cfg': return this.settingsPageV2();
        default: return this.dbV2();
      }
    };

    o.v2SkeletonDashboard = function () {
      var cards = '';
      for (var i = 0; i < 8; i++) cards += '<div class="skeleton skeleton-kpi"></div>';
      return '<div class="ph"><div><h1>Dashboard</h1><p>Cargando datos…</p></div></div>'
        + '<div class="kpi-grid">' + cards + '</div>'
        + '<div class="grid-2"><div class="skeleton skeleton-card"></div><div class="skeleton skeleton-card"></div></div>';
    };

    /* ═══════════════════════════════════════════════════════════════
       DASHBOARD
       ═══════════════════════════════════════════════════════════════ */
    o.dbV2 = function () {
      var a = this.analytics || {};
      var k = a.kpis || {};
      var l = this.live || { rooms: [], workers_inside: [], alerts: [], counts: {} };
      var act = a.activity_series || [];
      var labels = act.map(function (x) { return x.label; });
      var occ = a.occupancy_series || [];
      var occLabels = occ.map(function (x) { return String(x.date).slice(5); });
      var occValues = occ.map(function (x) { return x.occupancy_pct; });

      var statusItems = (a.status_distribution || []).map(function (s) {
        var colors = { FREE: '#16a34a', OCCUPIED: '#2563eb', OVERSTAY: '#dc2626', RESERVED: '#d97706', CLEANING: '#d97706', OUT_OF_SERVICE: '#64748b' };
        return { label: s.label, value: s.count, color: colors[s.status] || '#94a3b8' };
      });

      var kpis = ''
        + this.v2Kpi('Ocupación', F.pct(k.occupancy_pct || 0), (k.rooms_occupied || 0) + ' de ' + (k.rooms_total || 0) + ' ocupadas', '#2563eb', '🏨')
        + this.v2Kpi('Personas dentro', k.workers_inside || 0, 'trabajadores ahora', '#16a34a', '👤')
        + this.v2Kpi('Accesos hoy', F.number(k.accesses_today || 0), (k.denied_today || 0) + ' denegados', '#0ea5e9', '🚪')
        + this.v2Kpi('Escaneos hoy', F.number(k.scans_today || 0), 'QR + fichas', '#7c3aed', '📷')
        + this.v2Kpi('Anomalías abiertas', k.anomalies_open || 0, 'requieren revisión', '#dc2626', '⚠️')
        + this.v2Kpi('Estancia media', F.duration(k.avg_stay_minutes || 0), 'en el periodo', '#d97706', '⏱️')
        + this.v2Kpi('Visitas almacén', k.warehouse_visits_today || 0, 'hoy', '#0d9488', '📦')
        + this.v2Kpi('Dispositivos', (k.devices_online || 0) + '/' + ((k.devices_online || 0) + (k.devices_offline || 0) + (k.devices_unknown || 0)), (k.devices_offline || 0) + ' offline · ' + (k.devices_unknown || 0) + ' sin verificar', '#64748b', '🔌');

      var alerts = this.v2Alerts(a, l);

      var occupancyCard = this.v2Card('Ocupación ahora', 'Distribución por estado', ''
        + '<div class="donut-wrap">' + C.donut(statusItems, { size: 180, stroke: 18, centerLabel: F.pct(k.occupancy_pct || 0, 0), centerSub: 'ocupación', aria: 'Distribución de habitaciones por estado' }) + '</div>');

      var trendCard = this.v2Card('Tendencia de ocupación', 'Últimos ' + this.analyticsDays + ' días', ''
        + C.line(occLabels, [{ name: 'Ocupación %', values: occValues, color: '#2563eb' }], { height: 190, area: true, legend: false, aria: 'Evolución de la ocupación' }));

      var activityCard = this.v2Card('Actividad', 'Entradas, salidas y accesos', ''
        + C.bars(labels, [
          { name: 'Entradas', values: act.map(function (x) { return x.entries; }), color: '#2563eb' },
          { name: 'Salidas', values: act.map(function (x) { return x.exits; }), color: '#93c5fd' },
          { name: 'Accesos', values: act.map(function (x) { return x.accesses; }), color: '#0ea5e9' }
        ], { height: 200, aria: 'Actividad por periodo' }), '<button class="btn btn-ghost btn-sm" @click="nav(\'ana\')">Ver analítica →</button>');

      var roomTiles = (l.rooms || []).map(function (r) {
        var m = F.statusMeta(r.status);
        return '<div class="room-tile" style="--rc:' + m[1] + '" @click="openRoomDrawer(' + r.id + ')">'
          + '<div class="rt-code">' + F.escape(r.code) + '</div>'
          + '<div class="rt-type">' + F.escape(r.room_type || '—') + '</div>'
          + '<div class="rt-foot"><span class="rt-status">' + F.escape(m[0]) + '</span>'
          + '<span class="rt-people">' + (r.workers_inside ? '👤 ' + r.workers_inside : '') + '</span></div></div>';
      }).join('');
      var roomsCard = this.v2Card('Mapa de habitaciones', (l.rooms || []).length + ' salas · clic para ver detalle', ''
        + (roomTiles ? '<div class="room-grid">' + roomTiles + '</div>' : '<div class="table-empty">Sin habitaciones</div>'),
        '<button class="btn btn-o btn-sm" @click="nav(\'ro\')">Ver todas</button>');

      var liveRows = (l.workers_inside || []).map(function (w) {
        return '<div class="live-item">' + this.v2Avatar(w.worker_name)
          + '<div class="li-main"><strong>' + F.escape(w.worker_name) + '</strong>'
          + '<small>' + F.escape(w.room_code) + ' · ' + F.escape(w.role || 'Sin rol') + '</small></div>'
          + '<span class="li-time" data-live-entered="' + F.escape(w.entered_at) + '">' + F.duration(w.duration_minutes) + '</span></div>';
      }.bind(this)).join('');
      var liveCard = this.v2Card('Ahora mismo', 'Personas dentro de las salas', ''
        + (liveRows ? '<div class="live-list">' + liveRows + '</div>' : '<div class="table-empty">Nadie dentro ahora</div>'),
        '<span class="badge badge-live"><i></i>En vivo</span>');

      var topWorkers = this.v2Card('Trabajadores más activos', 'Sesiones en el periodo', this.v2Rank(a.top_workers || [], 'name', 'sessions', 'openWorkerDrawer'));
      var topRooms = this.v2Card('Habitaciones con más actividad', 'Sesiones + accesos', this.v2Rank(a.top_rooms || [], 'code', 'accesses', 'openRoomDrawer'));

      var access = a.access_summary || { ok: 0, fail: 0, success_rate: 0 };
      var accessCard = this.v2Card('Accesos', 'Concedidos vs denegados', ''
        + '<div class="donut-wrap">' + C.donut([
          { label: 'Concedidos', value: access.ok || 0, color: '#16a34a' },
          { label: 'Denegados', value: access.fail || 0, color: '#dc2626' }
        ], { size: 150, stroke: 16, centerLabel: F.pct(access.success_rate || 0, 0), centerSub: 'éxito', legend: false })
        + '<div class="stack" style="flex:1;min-width:120px">'
        + '<div class="stat-line"><span>Concedidos</span><span style="color:#16a34a">' + F.number(access.ok) + '</span></div>'
        + '<div class="stat-line"><span>Denegados</span><span style="color:#dc2626">' + F.number(access.fail) + '</span></div>'
        + '<div class="stat-line"><span>Tasa de éxito</span><span>' + F.pct(access.success_rate) + '</span></div>'
        + '</div></div>');

      var anomalyItems = (a.anomaly_summary || []).map(function (s) {
        var colors = { CRITICAL: '#b91c1c', HIGH: '#dc2626', MEDIUM: '#d97706', LOW: '#64748b' };
        return { label: AI.severityLabel(s.severity), value: s.count, color: colors[s.severity] || '#64748b' };
      });
      var anomalyCard = this.v2Card('Anomalías abiertas', 'Por severidad', ''
        + (anomalyItems.some(function (x) { return x.value > 0; })
          ? '<div class="donut-wrap">' + C.donut(anomalyItems, { size: 150, stroke: 16, centerLabel: String(k.anomalies_open || 0), centerSub: 'abiertas', legend: false })
          + '<div class="stack" style="flex:1;min-width:120px">' + anomalyItems.map(function (x) {
            return '<div class="stat-line"><span>' + F.escape(x.label) + '</span><span>' + x.value + '</span></div>';
          }).join('') + '</div></div>'
          : '<div class="table-empty">Sin anomalías abiertas 🎉</div>'),
        '<button class="btn btn-o btn-sm" @click="nav(\'an\')">Revisar</button>');

      var w = a.warehouse || {};
      var warehouseCard = this.v2Card('Almacén', 'Visitas del periodo', ''
        + '<div class="row" style="gap:18px;flex-wrap:wrap">'
        + '<div><div class="kpi-label">Visitas</div><div class="kpi-value" style="font-size:22px">' + F.number(w.visits || 0) + '</div></div>'
        + '<div><div class="kpi-label">Entradas</div><div class="kpi-value" style="font-size:22px;color:#16a34a">' + F.number(w.entered || 0) + '</div></div>'
        + '<div><div class="kpi-label">Sin entrada</div><div class="kpi-value" style="font-size:22px;color:#64748b">' + F.number(w.no_show || 0) + '</div></div>'
        + '<div><div class="kpi-label">Grabaciones</div><div class="kpi-value" style="font-size:22px;color:#7c3aed">' + F.number(w.recordings || 0) + '</div></div>'
        + '</div>', '<button class="btn btn-o btn-sm" @click="nav(\'mon\')">Ver monitor</button>');

      var quick = this.v2Card('Acciones rápidas', '', ''
        + '<div class="quick-actions">'
        + '<button class="quick-action" @click="nav(\'qr\')"><span class="qa-ic">🎫</span><strong>Gestionar QRs</strong><small>Emitir y revisar</small></button>'
        + '<button class="quick-action" @click="nav(\'w\')"><span class="qa-ic">👤</span><strong>Trabajadores</strong><small>Historial y accesos</small></button>'
        + '<button class="quick-action" @click="nav(\'ro\')"><span class="qa-ic">🚪</span><strong>Habitaciones</strong><small>Estado en vivo</small></button>'
        + '<button class="quick-action" @click="nav(\'ana\')"><span class="qa-ic">📊</span><strong>Analítica</strong><small>Gráficas y tendencias</small></button>'
        + '<button class="quick-action" @click="nav(\'an\')"><span class="qa-ic">⚠️</span><strong>Anomalías</strong><small>Revisar incidencias</small></button>'
        + '<button class="quick-action" @click="refreshAll()"><span class="qa-ic">↻</span><strong>Actualizar</strong><small>Datos locales</small></button>'
        + '</div>');

      return '<div class="ph"><div><h1>Hola, ' + F.escape((this.user && (this.user.display_name || this.user.username)) || '') + '</h1>'
        + '<p>Resumen de los últimos ' + this.analyticsDays + ' días · actualizado ' + F.relative(a.generated_at) + '</p></div>'
        + '<div class="page-actions"><span class="badge badge-live"><i></i>En vivo</span>'
        + '<button class="btn btn-o btn-sm" title="Exportar gráfica PNG" @click="exportChartPng()">PNG</button>'
        + '<button class="btn btn-o btn-sm" @click="refreshAll()">↻ Actualizar</button></div></div>'
        + alerts
        + '<div class="kpi-grid">' + kpis + '</div>'
        + '<div class="grid-12">'
        + '<div class="col-4">' + occupancyCard + '</div>'
        + '<div class="col-8">' + activityCard + '</div>'
        + '<div class="col-7">' + roomsCard + '</div>'
        + '<div class="col-5">' + liveCard + '</div>'
        + '<div class="col-6">' + trendCard + '</div>'
        + '<div class="col-6">' + accessCard + '</div>'
        + '<div class="col-4">' + topWorkers + '</div>'
        + '<div class="col-4">' + topRooms + '</div>'
        + '<div class="col-4">' + anomalyCard + '</div>'
        + '<div class="col-6">' + warehouseCard + '</div>'
        + '<div class="col-6">' + quick + '</div>'
        + '</div>';
    };

    o.v2Alerts = function (a, l) {
      var k = a.kpis || {};
      var out = [];
      if ((k.anomalies_open || 0) > 0) {
        out.push('<div class="alert danger"><span>⚠️</span><span><b>' + k.anomalies_open + '</b> anomalías abiertas requieren revisión.</span><button class="btn btn-o btn-sm" @click="nav(\'an\')">Revisar</button></div>');
      }
      if ((k.devices_offline || 0) > 0) {
        out.push('<div class="alert"><span>🔌</span><span><b>' + k.devices_offline + '</b> dispositivo(s) offline.</span><button class="btn btn-o btn-sm" @click="nav(\'dv\')">Ver dispositivos</button></div>');
      }
      if ((k.low_battery || 0) > 0) {
        out.push('<div class="alert"><span>🔋</span><span><b>' + k.low_battery + '</b> dispositivo(s) con batería baja.</span><button class="btn btn-o btn-sm" @click="nav(\'dv\')">Ver batería</button></div>');
      }
      (l.alerts || []).forEach(function (al) {
        if (al.type === 'door_open') {
          out.push('<div class="alert info"><span>🚪</span><span><b>' + al.text + '</b>.</span><button class="btn btn-o btn-sm" @click="nav(\'ro\')">Ver salas</button></div>');
        }
      });
      return out.length ? '<div class="alert-strip">' + out.join('') + '</div>' : '';
    };

    /* ═══════════════════════════════════════════════════════════════
       ANALÍTICA
       ═══════════════════════════════════════════════════════════════ */
    o.analyticsPageV2 = function () {
      var tabs = [['resumen', 'Resumen'], ['workers', 'Trabajadores'], ['rooms', 'Habitaciones'], ['accesses', 'Accesos'], ['anomalies', 'Anomalías'], ['devices', 'Dispositivos'], ['warehouse', 'Almacén']];
      var tabBar = '<div class="tabs" role="tablist" aria-label="Secciones de analítica">' + tabs.map(function (t) {
        var act = this.analyticsTab === t[0];
        return '<button type="button" role="tab" aria-selected="' + (act ? 'true' : 'false') + '" class="tab' + (act ? ' act' : '') + '" @click="analyticsTab=\'' + t[0] + '\';loadAnalyticsV2();loadWorkersAnalyticsV2();loadRoomsAnalyticsV2();loadAccessAnalyticsV2();loadAnomalyAnalyticsV2();loadDeviceAnalyticsV2();loadWarehouseAnalyticsV2()">' + t[1] + '</button>';
      }.bind(this)).join('') + '</div>';

      var body = '';
      if (this.analyticsTab === 'workers') body = this.v2AnalyticsWorkers();
      else if (this.analyticsTab === 'rooms') body = this.v2AnalyticsRooms();
      else if (this.analyticsTab === 'accesses') body = this.v2AnalyticsAccesses();
      else if (this.analyticsTab === 'anomalies') body = this.v2AnalyticsAnomalies();
      else if (this.analyticsTab === 'devices') body = this.v2AnalyticsDevices();
      else if (this.analyticsTab === 'warehouse') body = this.v2AnalyticsWarehouse();
      else body = this.v2AnalyticsOverview();

      return '<div class="ph"><div><h1>Analítica</h1><p>Explorador de uso · últimos ' + this.analyticsDays + ' días</p></div>'
        + '<div class="page-actions"><button class="btn btn-o btn-sm" title="Exportar gráfica PNG" @click="exportChartPng()">PNG</button>'
        + '<button class="btn btn-o btn-sm" title="Exportar tabla CSV" @click="exportCsv()">CSV</button>'
        + '<button class="btn btn-o btn-sm" @click="refreshAll()">↻ Actualizar</button></div></div>'
        + tabBar + body;
    };

    o.v2AnalyticsOverview = function () {
      var a = this.analytics || {};
      var act = a.activity_series || [];
      var access = a.access_summary || {};
      var k = a.kpis || {};
      return '<div class="kpi-grid">'
        + this.v2Kpi('Sesiones', F.number(k.sessions_today || 0), 'hoy', '#2563eb', '👤')
        + this.v2Kpi('Accesos', F.number(k.accesses_today || 0), 'hoy', '#0ea5e9', '🚪')
        + this.v2Kpi('Éxito de acceso', F.pct(access.success_rate || 0), (access.ok || 0) + ' OK / ' + (access.fail || 0) + ' KO', '#16a34a', '✅')
        + this.v2Kpi('Ocupación', F.pct(k.occupancy_pct || 0), (k.rooms_occupied || 0) + '/' + (k.rooms_total || 0), '#7c3aed', '🏨')
        + '</div>'
        + '<div class="grid-2">'
        + this.v2Card('Actividad', 'Entradas, salidas y accesos', C.bars(act.map(function (x) { return x.label; }), [
          { name: 'Entradas', values: act.map(function (x) { return x.entries; }), color: '#2563eb' },
          { name: 'Salidas', values: act.map(function (x) { return x.exits; }), color: '#93c5fd' },
          { name: 'Accesos', values: act.map(function (x) { return x.accesses; }), color: '#0ea5e9' }
        ], { height: 240 }))
        + this.v2Card('Ocupación', 'Evolución del periodo', C.line((a.occupancy_series || []).map(function (x) { return String(x.date).slice(5); }), [
          { name: 'Ocupación %', values: (a.occupancy_series || []).map(function (x) { return x.occupancy_pct; }), color: '#2563eb' }
        ], { height: 240, area: true, legend: false }))
        + '</div>'
        + '<div class="grid-2" style="margin-top:16px">'
        + this.v2Card('Top trabajadores', 'Por sesiones', this.v2Rank(a.top_workers || [], 'name', 'sessions', 'openWorkerDrawer'))
        + this.v2Card('Top habitaciones', 'Por accesos', this.v2Rank(a.top_rooms || [], 'code', 'accesses', 'openRoomDrawer'))
        + '</div>';
    };

    o.v2AnalyticsWorkers = function () {
      var d = this.workersAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var items = d.items || [];
      var rows = items.map(function (w) {
        return '<tr><td><div class="row">' + this.v2Avatar(w.name) + '<div><strong>' + F.escape(w.name) + '</strong><div class="small muted">' + F.escape(w.role || '—') + '</div></div></div></td>'
          + '<td>' + F.badge(w.status, w.status === 'INSIDE' ? 'Dentro' : 'Fuera') + '</td>'
          + '<td>' + (w.current_room ? '<span class="badge badge-soft">' + F.escape(w.current_room) + '</span>' : '<span class="muted">—</span>') + '</td>'
          + '<td>' + w.sessions + '</td><td>' + F.duration(w.minutes) + '</td><td>' + w.rooms_visited + '</td>'
          + '<td>' + w.keys_active + '</td><td>' + (w.denials ? '<span style="color:#dc2626">' + w.denials + '</span>' : '0') + '</td>'
          + '<td>' + F.relative(w.last_seen) + '</td>'
          + '<td><button class="btn btn-o btn-sm" @click="openWorkerDrawer(' + w.id + ')">Ver</button></td></tr>';
      }.bind(this)).join('');
      return '<div class="kpi-grid">'
        + this.v2Kpi('Trabajadores', items.length, 'en el filtro', '#2563eb', '👥')
        + this.v2Kpi('Dentro ahora', items.filter(function (x) { return x.status === 'INSIDE'; }).length, 'con sesión abierta', '#16a34a', '🟢')
        + this.v2Kpi('Sesiones', items.reduce(function (a, x) { return a + x.sessions; }, 0), 'en el periodo', '#0ea5e9', '🚪')
        + this.v2Kpi('Tiempo total', F.duration(items.reduce(function (a, x) { return a + x.minutes; }, 0)), 'acumulado', '#d97706', '⏱️')
        + '</div>'
        + '<div class="fbar"><input class="grow" type="search" placeholder="Buscar trabajador…" x-model="workerQ" @keydown.enter="loadWorkersAnalyticsV2()"><button class="btn btn-o" @click="loadWorkersAnalyticsV2()">Buscar</button></div>'
        + this.v2Table(['Trabajador', 'Estado', 'Sala actual', 'Sesiones', 'Tiempo', 'Salas', 'Llaves', 'Deneg.', 'Último'], rows, 'Sin trabajadores');
    };

    o.v2AnalyticsRooms = function () {
      var d = this.roomsAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var items = d.items || [];
      var rows = items.map(function (r) {
        return '<tr><td><strong>' + F.escape(r.code) + '</strong><div class="small muted">' + F.escape(r.room_type || '—') + '</div></td>'
          + '<td>' + F.badge(r.status) + '</td>'
          + '<td>' + (r.pack_name ? F.escape(r.pack_name) : '<span class="muted">—</span>') + '</td>'
          + '<td>' + r.sessions + '</td><td>' + r.accesses + '</td>'
          + '<td>' + (r.denied ? '<span style="color:#dc2626">' + r.denied + '</span>' : '0') + '</td>'
          + '<td>' + r.anomalies + '</td><td>' + r.visits + '</td>'
          + '<td>' + F.relative(r.last_access_at) + '</td>'
          + '<td><button class="btn btn-o btn-sm" @click="openRoomDrawer(' + r.id + ')">Ver</button></td></tr>';
      }.bind(this)).join('');
      // F149: filtro por planta del hotel.
      var floorList = [{ v: '', t: 'Todas las plantas' }, { v: '0', t: 'Sin planta' }];
      var seenFloors = {};
      items.forEach(function (x) {
        var f = Number(x.floor || 0);
        if (f > 0 && !seenFloors[f]) { seenFloors[f] = true; floorList.push({ v: String(f), t: 'Planta ' + f }); }
      });
      floorList.sort(function (a, b) { return (a.v === '' ? -1 : a.v === '0' ? 0 : 1) - (b.v === '' ? -1 : b.v === '0' ? 0 : 1) || Number(a.v) - Number(b.v); });
      var floorOpts = floorList.map(function (o) {
        return '<option value="' + o.v + '"' + (String(this.roomFloorFilter || '') === o.v ? ' selected' : '') + '>' + F.escape(o.t) + '</option>';
      }.bind(this)).join('');
      var statusOpts = ['', 'FREE', 'OCCUPIED', 'OVERSTAY', 'RESERVED', 'CLEANING', 'OUT_OF_SERVICE'].map(function (s) {
        var m = s ? F.statusMeta(s) : ['Todos los estados'];
        return '<option value="' + s + '"' + (this.roomStatusFilter === s ? ' selected' : '') + '>' + F.escape(m[0]) + '</option>';
      }.bind(this)).join('');
      return '<div class="kpi-grid">'
        + this.v2Kpi('Habitaciones', items.length, 'en el filtro', '#2563eb', '🚪')
        + this.v2Kpi('Ocupadas', items.filter(function (x) { return x.status === 'OCCUPIED' || x.status === 'OVERSTAY'; }).length, 'ahora', '#16a34a', '🟢')
        + this.v2Kpi('Accesos', items.reduce(function (a, x) { return a + x.accesses; }, 0), 'en el periodo', '#0ea5e9', '📷')
        + this.v2Kpi('Anomalías', items.reduce(function (a, x) { return a + x.anomalies; }, 0), 'detectadas', '#dc2626', '⚠️')
        + '</div>'
        + '<div class="fbar"><input class="grow" type="search" placeholder="Buscar sala o tipo…" x-model="roomQ" @keydown.enter="loadRoomsAnalyticsV2()"><select x-model="roomStatusFilter" @change="loadRoomsAnalyticsV2()">' + statusOpts + '</select>'
        + '<select x-model="roomFloorFilter" @change="loadRoomsAnalyticsV2()" aria-label="Filtrar por planta">' + floorOpts + '</select>'
        + '<button class="btn btn-o" @click="loadRoomsAnalyticsV2()">Aplicar</button></div>'
        + this.v2Table(['Sala', 'Estado', 'Pack', 'Sesiones', 'Accesos', 'Deneg.', 'Anomalías', 'Visitas', 'Último'], rows, 'Sin habitaciones');
    };

    o.v2AnalyticsAccesses = function () {
      var d = this.accessAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var s = d.summary || {};
      var series = d.series || [];
      var rows = (d.recent || []).slice(0, 40).map(function (e) {
        return '<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td>'
          + '<td>' + (e.room_code ? '<span class="badge badge-soft">' + F.escape(e.room_code) + '</span>' : '—') + '</td>'
          + '<td>' + F.escape(e.type || '—') + '</td>'
          + '<td>' + (e.worker_name ? F.escape(e.worker_name) : '<span class="muted">—</span>') + '</td>'
          + '<td>' + (e.key_label ? F.escape(e.key_label) : '<span class="muted">—</span>') + '</td>'
          + '<td>' + F.badge(e.result) + '</td><td class="small muted">' + F.escape(e.reason || '') + '</td></tr>';
      });
      return '<div class="kpi-grid">'
        + this.v2Kpi('Total', F.number(s.total || 0), 'intentos', '#2563eb', '📜')
        + this.v2Kpi('Concedidos', F.number(s.ok || 0), F.pct(s.success_rate || 0), '#16a34a', '✅')
        + this.v2Kpi('Denegados', F.number(s.fail || 0), 'revisar motivos', '#dc2626', '⛔')
        + this.v2Kpi('Tasa de éxito', F.pct(s.success_rate || 0), 'global', '#0ea5e9', '📈')
        + '</div>'
        + '<div class="grid-2">'
        + this.v2Card('Evolución', 'Accesos y llaves', C.bars(series.map(function (x) { return x.label; }), [
          { name: 'Accesos', values: series.map(function (x) { return x.accesses; }), color: '#2563eb' },
          { name: 'Llaves', values: series.map(function (x) { return x.keys; }), color: '#0d9488' }
        ], { height: 230 }))
        + this.v2Card('Resultado', 'Concedidos vs denegados', '<div class="donut-wrap">' + C.donut([
          { label: 'Concedidos', value: s.ok || 0, color: '#16a34a' },
          { label: 'Denegados', value: s.fail || 0, color: '#dc2626' }
        ], { size: 170, stroke: 18, centerLabel: F.pct(s.success_rate || 0, 0), centerSub: 'éxito' }) + '</div>')
        + '</div>'
        + '<div class="grid-2" style="margin-top:16px">'
        + this.v2Card('Top llaves', 'Por uso', this.v2Rank((d.top_keys || []).map(function (k) { return { id: k.id, label: k.label, c: k.c }; }), 'label', 'c'))
        + this.v2Card('Top trabajadores', 'Por accesos con llave', this.v2Rank((d.top_workers || []).map(function (w) { return { id: w.id, name: w.name, c: w.c }; }), 'name', 'c', 'openWorkerDrawer'))
        + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Últimos accesos', 'Máximo 40', this.v2Table(['Fecha', 'Sala', 'Tipo', 'Trabajador', 'Llave', 'Resultado', 'Motivo'], rows, 'Sin accesos')) + '</div>';
    };

    o.v2AnalyticsAnomalies = function () {
      var d = this.anomalyAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var sev = d.by_severity || {};
      var sevItems = ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'].map(function (s) {
        var colors = { CRITICAL: '#b91c1c', HIGH: '#dc2626', MEDIUM: '#d97706', LOW: '#64748b' };
        return { label: s, value: sev[s] || 0, color: colors[s] };
      });
      var series = d.series || [];
      var rows = (d.recent || []).slice(0, 40).map(function (a) {
        return '<tr><td>#' + a.id + '</td><td><span class="badge badge-soft">' + F.escape(a.room_code || '—') + '</span></td>'
          + '<td>' + AI.cell(a.anomaly_type) + '</td><td>' + F.badge(a.severity, AI.severityLabel(a.severity)) + '</td>'
          + '<td>' + F.badge(a.status, AI.stateLabel(a.status)) + '</td><td class="small">' + F.dateTime(a.detected_at) + '</td></tr>';
      });
      return '<div class="kpi-grid">'
        + this.v2Kpi('Total', F.number((d.by_status ? Object.values(d.by_status).reduce(function (a, b) { return a + b; }, 0) : 0)), 'detectadas', '#2563eb', '⚠️')
        + this.v2Kpi('Abiertas', (d.by_status || {}).OPEN || 0, 'pendientes', '#dc2626', '🔴')
        + this.v2Kpi('Críticas', sev.CRITICAL || 0, 'prioridad máxima', '#b91c1c', '🚨')
        + this.v2Kpi('Tiempo medio', d.mtta_minutes != null ? F.duration(d.mtta_minutes) : '—', 'hasta reconocer', '#d97706', '⏱️')
        + '</div>'
        + '<div class="grid-2">'
        + this.v2Card('Evolución', 'Anomalías por día', C.bars(series.map(function (x) { return x.label; }), [{ name: 'Anomalías', values: series.map(function (x) { return x.value; }), color: '#dc2626' }], { height: 230, legend: false }))
        + this.v2Card('Severidad', 'Distribución', '<div class="donut-wrap">' + C.donut(sevItems, { size: 170, stroke: 18, centerLabel: String((d.by_status || {}).OPEN || 0), centerSub: 'abiertas' }) + '</div>')
        + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Últimas anomalías', 'Máximo 40', this.v2Table(['ID', 'Sala', 'Tipo', 'Severidad', 'Estado', 'Detectada'], rows, 'Sin anomalías')) + '</div>';
    };

    o.v2AnalyticsDevices = function () {
      var d = this.deviceAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var s = d.summary || {};
      var kindRows = (d.by_kind || []).map(function (k) {
        return '<tr><td><b>' + F.escape(k.kind) + '</b></td><td>' + k.c + '</td><td style="color:#16a34a">' + k.online + '</td><td style="color:#dc2626">' + k.offline + '</td><td class="muted">' + k.unknown + '</td></tr>';
      });
      var lowRows = (d.low_battery || []).map(function (b) {
        return '<tr><td>' + F.escape(b.label || b.kind) + '</td><td>' + F.escape(b.kind) + '</td><td>' + (b.room_code || '—') + '</td><td><b style="color:#dc2626">' + b.battery_pct + '%</b></td></tr>';
      });
      var packRows = (d.packs || []).map(function (p) {
        return '<tr><td><b>' + F.escape(p.name) + '</b><div class="small muted">' + F.escape(p.code) + '</div></td><td>' + (p.room_code || '—') + '</td><td>' + p.devices + '</td></tr>';
      });
      var pipelines = d.pipelines || {};
      var downProfiles = Object.keys(pipelines).filter(function (k) {
        var p = pipelines[k];
        return p && p.enabled !== false && p.healthy === false;
      });
      var pipelineAlert = downProfiles.length
        ? '<div class="alert"><span>⚠️</span><span><b>Ingesta Zigbee detenida</b> ('
          + downProfiles.map(function (k) { return F.escape(k); }).join(', ')
          + '). El sensor puede estar conectado; revisa ingress/spool.</span></div>'
        : '';
      return pipelineAlert + '<div class="kpi-grid">'
        + this.v2Kpi('Dispositivos', s.total || 0, 'inventario', '#2563eb', '🔌')
        + this.v2Kpi('Online', s.online || 0, 'verificados', '#16a34a', '🟢')
        + this.v2Kpi('Offline', s.offline || 0, 'revisar', '#dc2626', '🔴')
        + this.v2Kpi('Sin verificar', s.unknown || 0, 'sin sonda', '#d97706', '🟠')
        + '</div>'
        + '<div class="grid-2">'
        + this.v2Card('Por tipo', 'Estado de conexión', this.v2Table(['Tipo', 'Total', 'Online', 'Offline', 'Sin verificar'], kindRows, 'Sin dispositivos'))
        + this.v2Card('Batería baja', '≤ 20%', this.v2Table(['Dispositivo', 'Tipo', 'Sala', 'Batería'], lowRows, 'Sin batería baja'))
        + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Packs', 'Dispositivos por pack', this.v2Table(['Pack', 'Sala', 'Dispositivos'], packRows, 'Sin packs')) + '</div>';
    };

    o.v2AnalyticsWarehouse = function () {
      var d = this.warehouseAnalytics;
      if (!d) return '<div class="skeleton skeleton-card"></div>';
      var trig = (d.by_trigger || []).map(function (x) { return { label: x.entry_trigger, value: x.c, color: x.entry_trigger === 'QR' ? '#2563eb' : (x.entry_trigger === 'DOOR' ? '#0d9488' : '#7c3aed') }; });
      var out = (d.by_outcome || []).map(function (x) { return { label: AI.stateLabel(x.outcome), value: x.c, color: x.outcome === 'ENTERED' ? '#16a34a' : (x.outcome === 'NO_SHOW' ? '#64748b' : '#d97706') }; });
      var rec = d.recordings || {};
      var recTotal = 0, recBytes = 0, recSeconds = 0;
      Object.keys(rec).forEach(function (k) { recTotal += rec[k].count; recBytes += rec[k].bytes; recSeconds += rec[k].seconds; });
      var series = d.series || [];
      var vs = d.visit_summary || {};
      var cam = d.cameras || {};
      var roomOpts = '<option value="">Todos los almacenes</option>' + (d.rooms || []).map(function (r) {
        return '<option value="' + r.id + '"' + (String(this.whRoomId) === String(r.id) ? ' selected' : '') + '>' + F.escape(r.code) + ' · ' + F.escape(r.room_type || '') + '</option>';
      }.bind(this)).join('');
      var rows = (d.recent || []).slice(0, 40).map(function (v) {
        return '<tr><td><button class="link-cell" @click="openWarehouseVisit(' + v.id + ')">#' + v.id + '</button></td>'
          + '<td>' + F.escape(v.room_code || '—') + '</td><td>' + F.escape(v.worker_name || 'Anónimo') + '</td>'
          + '<td>' + F.escape(v.entry_trigger) + '</td><td>' + F.badge(v.outcome, AI.stateLabel(v.outcome)) + '</td>'
          + '<td class="small">' + (v.entered_at ? F.dateTime(v.entered_at) : '—') + '</td>'
          + '<td>' + (v.recordings || 0) + ' · ' + F.bytes(v.recording_bytes || 0) + '</td>'
          + '<td class="small">' + F.dateTime(v.created_at) + '</td></tr>';
      });
      var recRows = Object.keys(rec).map(function (k) {
        return '<tr><td>' + F.badge(k === 'SAVED' ? 'SYNCED' : k, { RECORDING: 'Grabando', SAVED: 'Guardada', DISCARDED: 'Descartada', FAILED: 'Fallida', PENDING: 'Pendiente' }[k] || k) + '</td>'
          + '<td>' + rec[k].count + '</td><td>' + F.seconds(rec[k].seconds) + '</td><td>' + F.bytes(rec[k].bytes) + '</td></tr>';
      });
      var logs = (this.warehouseLogs && this.warehouseLogs.items) || [];
      var logRows = logs.slice(0, 120).map(function (e) {
        var applied = e.applied === null ? '<span class="muted">—</span>' : (e.applied ? '<span class="badge badge-ok">Aplicado</span>' : '<span class="badge badge-danger">Descartado</span>');
        return '<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td>'
          + '<td>' + F.escape(e.room_code || '—') + '</td>'
          + '<td><span class="entity-chip">' + F.escape(e.kind) + '</span></td>'
          + '<td><b>' + F.escape(e.label || e.value || '—') + '</b>' + (e.source ? '<div class="small muted">' + F.escape(e.source) + '</div>' : '') + '</td>'
          + '<td>' + applied + '</td><td class="small muted">' + F.escape(e.discard_reason || '') + '</td></tr>';
      });
      return '<div class="fbar"><select x-model="whRoomId" @change="loadWarehouseAnalyticsV2()">' + roomOpts + '</select>'
        + '<button class="btn btn-o" @click="loadWarehouseAnalyticsV2()">Aplicar</button>'
        + '<a class="btn btn-o" href="' + (this.whRoomId ? ('/almacen?room=' + this.whRoomId) : '/almacen') + '" target="_blank" rel="noopener">Abrir /almacen</a></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Visitas', F.number(vs.total || 0), 'en el periodo', '#2563eb', '📦')
        + this.v2Kpi('Entradas', F.number(vs.entered || 0), 'confirmadas', '#16a34a', '✅')
        + this.v2Kpi('Ruido / sin entrada', F.number((vs.noise || 0) + (vs.no_show || 0)), 'descartadas', '#64748b', '🚫')
        + this.v2Kpi('Estancia media', vs.avg_seconds != null ? F.seconds(vs.avg_seconds) : '—', 'dentro', '#d97706', '⏱️')
        + this.v2Kpi('Cámaras online', (cam.online || 0) + '/' + (cam.total || 0), (cam.offline || 0) + ' offline · ' + (cam.unknown || 0) + ' sin verificar', '#0ea5e9', '🎥')
        + this.v2Kpi('Grabaciones', recTotal, F.bytes(recBytes), '#7c3aed', '🎬')
        + '</div>'
        + '<div class="grid-2">'
        + this.v2Card('Disparador', 'Cómo empezó la visita', '<div class="donut-wrap">' + C.donut(trig, { size: 170, stroke: 18 }) + '</div>')
        + this.v2Card('Resultado', 'Qué ocurrió', '<div class="donut-wrap">' + C.donut(out, { size: 170, stroke: 18 }) + '</div>')
        + '</div>'
        + '<div class="grid-2" style="margin-top:16px">'
        + this.v2Card('Visitas por día', 'Evolución', C.bars(series.map(function (x) { return x.label; }), [{ name: 'Visitas', values: series.map(function (x) { return x.value; }), color: '#0d9488' }], { height: 220, legend: false }))
        + this.v2Card('Grabaciones','Por estado (periodo)', this.v2Table(['Estado', 'Clips', 'Duración', 'Tamaño'], recRows, 'Sin grabaciones'))
        + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Visitas recientes', 'Máximo 40 · clic para ver y reproducir', this.v2Table(['ID', 'Sala', 'Trabajador', 'Disparador', 'Resultado', 'Entrada', 'Grabaciones', 'Inicio'], rows, 'Sin visitas')) + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Eventos físicos y decisiones',
          'Puerta, presencia y luz · sin payloads técnicos',
          '<div class="fbar"><select x-model="whLogKind" @change="loadWarehouseLogsV2()"><option value="">Todos los eventos</option><option value="door">Puerta</option><option value="presence">Presencia</option><option value="light">Luz</option></select>'
          + '<select x-model="whLogApplied" @change="loadWarehouseLogsV2()"><option value="">Aplicados y descartados</option><option value="1">Solo aplicados</option><option value="0">Solo descartados</option></select>'
          + '<button class="btn btn-o btn-sm" @click="loadWarehouseLogsV2()">Actualizar</button></div>'
          + this.v2Table(['Fecha', 'Sala', 'Tipo', 'Evento', 'Decisión', 'Motivo'], logRows, 'Sin eventos en el periodo')) + '</div>';
    };

    o.openWarehouseVisit = async function (id) {
      this.setHash('ana', { visit: id });
      this.drawer = { show: true, title: 'Visita #' + id, subtitle: 'Cargando…', content: '<div class="skeleton skeleton-card"></div>', footer: '' };
      try {
        var d = await this.api('/api/v1/analytics/warehouse/visits/' + id);
        var v = d.visit || {};
        this.drawer.title = 'Visita #' + id + ' · ' + (v.room_code || '');
        this.drawer.subtitle = (v.room_type || '') + ' · ' + AI.stateLabel(v.outcome || '') + ' · ' + F.escape(v.entry_trigger || '');
        var recs = (d.recordings || []).map(function (r) {
          return '<tr><td>' + F.escape(r.position || '—') + '</td><td>' + F.escape(r.episode || '—') + '</td>'
            + '<td>' + F.badge(r.status === 'SAVED' ? 'SYNCED' : r.status, { RECORDING: 'Grabando', SAVED: 'Guardada', DISCARDED: 'Descartada', FAILED: 'Fallida', PENDING: 'Pendiente' }[r.status] || r.status) + '</td>'
            + '<td>' + (r.duration_s != null ? F.seconds(r.duration_s) : '—') + '</td><td>' + F.bytes(r.size_bytes || 0) + '</td>'
            + '<td class="small">' + F.dateTime(r.requested_at) + '</td><td class="small muted">' + F.escape(r.error || '') + '</td></tr>';
        });
        this.drawer.content = '<div class="kpi-grid">'
          + this.v2Kpi('Sala', F.escape(v.room_code || '—'), v.room_type || '', '#2563eb', '🚪')
          + this.v2Kpi('Trabajador', F.escape(v.worker_name || 'Anónimo'), v.worker_session_id ? ('Sesión #' + v.worker_session_id) : 'sin sesión', '#7c3aed', '👤')
          + this.v2Kpi('Entrada', v.entered_at ? F.dateTime(v.entered_at) : '—', v.entry_trigger || '', '#16a34a', '➡️')
          + this.v2Kpi('Salida', v.exited_at ? F.dateTime(v.exited_at) : '—', v.outcome || '', '#0ea5e9', '⬅️')
          + '</div>'
          + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Grabaciones</h3><p>' + (d.recordings || []).length + ' clips</p></div><div class="card-body">'
          + this.v2Table(['Cámara', 'Episodio', 'Estado', 'Duración', 'Tamaño', 'Solicitada', 'Error'], recs, 'Sin grabaciones registradas') + '</div></div>';
        this.drawer.footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
          + '<a class="btn btn-p" href="/almacen?room=' + (v.room_id || '') + '" target="_blank" rel="noopener">Abrir /almacen</a>';
      } catch (e) {
        this.drawer.content = '<div class="empty"><h2>No se pudo cargar</h2><p>' + F.escape(e.message) + '</p></div>';
      }
    };

    /* ═══════════════════════════════════════════════════════════════
       TRABAJADORES
       ═══════════════════════════════════════════════════════════════ */
    o.workersPageV2 = function () {
      var d = this.workersAnalytics;
      var items = d ? (d.items || []) : (this.workers || []).map(function (w) {
        return {
          id: w.id, name: w.name, role: (w.role || {}).name, active: w.active,
          status: w.current_room ? 'INSIDE' : 'OUTSIDE',
          current_room: w.current_room ? w.current_room.code : null,
          sessions: w.sessions_today || 0, minutes: 0, rooms_visited: 0,
          keys_active: 0, denials: 0, last_seen: w.last_access_at
        };
      });
      var rows = items.map(function (w) {
        return '<tr><td><div class="row">' + this.v2Avatar(w.name) + '<div><strong>' + F.escape(w.name) + '</strong><div class="small muted">' + F.escape(w.role || 'Sin rol') + '</div></div></div></td>'
          + '<td>' + F.badge(w.active === false ? 'DISABLED' : w.status, w.active === false ? 'Inactivo' : (w.status === 'INSIDE' ? 'Dentro' : 'Fuera')) + '</td>'
          + '<td>' + (w.current_room ? '<span class="badge badge-soft">' + F.escape(w.current_room) + '</span>' : '<span class="muted">—</span>') + '</td>'
          + '<td>' + (w.sessions || 0) + '</td><td>' + F.duration(w.minutes || 0) + '</td>'
          + '<td>' + (w.rooms_visited || 0) + '</td><td>' + (w.keys_active || 0) + '</td>'
          + '<td>' + (w.denials ? '<span style="color:#dc2626">' + w.denials + '</span>' : '0') + '</td>'
          + '<td class="small">' + F.relative(w.last_seen) + '</td>'
          + '<td style="white-space:nowrap"><button class="btn btn-o btn-sm" @click="openWorkerDrawer(' + w.id + ')">Ver</button> '
          + '<button class="btn btn-o btn-sm" title="Llaves" @click="openWorkerKeys(' + w.id + ')">🔑</button> '
          + '<button class="btn btn-o btn-sm" @click="openWorkerForm(' + w.id + ')">Editar</button></td></tr>';
      }.bind(this)).join('');
      return '<div class="ph"><div><h1>Trabajadores</h1><p>' + items.length + ' personas · historial por sala y accesos</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openWorkerForm()">+ Nuevo trabajador</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', items.length, 'personas', '#2563eb', '👥')
        + this.v2Kpi('Dentro', items.filter(function (x) { return x.status === 'INSIDE'; }).length, 'ahora', '#16a34a', '🟢')
        + this.v2Kpi('Sesiones', items.reduce(function (a, x) { return a + (x.sessions || 0); }, 0), 'en el periodo', '#0ea5e9', '🚪')
        + this.v2Kpi('Tiempo', F.duration(items.reduce(function (a, x) { return a + (x.minutes || 0); }, 0)), 'acumulado', '#d97706', '⏱️')
        + '</div>'
        + '<div class="fbar"><input class="grow" type="search" placeholder="Buscar por nombre…" x-model="workerQ" @keydown.enter="loadWorkersAnalyticsV2()"><button class="btn btn-o" @click="loadWorkersAnalyticsV2()">Buscar</button>'
        + (this.workerAlerts && this.workerAlerts.length ? '<span class="badge badge-danger">' + this.workerAlerts.length + ' alertas</span>' : '') + '</div>'
        + (this.workerAlerts && this.workerAlerts.length ? '<div class="alert-strip">' + this.workerAlerts.map(function (al) { return '<div class="alert danger">' + al.msg + '</div>'; }).join('') + '</div>' : '')
        + this.v2Table(['Trabajador', 'Estado', 'Sala actual', 'Sesiones', 'Tiempo', 'Salas', 'Llaves', 'Deneg.', 'Último', ''], rows, 'Sin trabajadores');
    };

    o.openWorkerDrawer = async function (id) {
      this.drawer = { show: true, title: 'Trabajador', subtitle: 'Cargando…', content: '<div class="skeleton skeleton-card"></div>', footer: '' };
      try {
        var d = await this.api('/api/v1/analytics/workers/' + id + '?days=' + this.analyticsDays);
        this.workerDetailData = d;
        this.drawer.title = d.worker.name;
        this.drawer.subtitle = (d.worker.role || 'Sin rol') + ' · ' + (d.worker.active ? 'Activo' : 'Inactivo');
        this.drawer.content = this.renderWorkerDrawer(d);
        this.drawer.footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
          + '<button class="btn btn-o" @click="openWorkerKeys(' + id + ')">🔑 Llaves</button>'
          + '<button class="btn btn-p" @click="openWorkerForm(' + id + ')">Editar</button>';
      } catch (e) {
        this.drawer.content = '<div class="empty"><h2>No se pudo cargar</h2><p>' + F.escape(e.message) + '</p></div>';
      }
    };

    o.renderWorkerDrawer = function (d) {
      var t = d.totals || {};
      var daily = (d.daily || []).map(function (x) { return x.value.sessions; });
      var dailyLabels = (d.daily || []).map(function (x) { return x.label; });
      var perRoom = (d.per_room || []).map(function (r) { return { id: r.room_id, label: r.room_code, minutes: r.minutes, sessions: r.sessions }; });
      var sessions = (d.sessions || []).slice(0, 30).map(function (s) {
        return '<tr><td><button class="link-cell" @click="openRoomDrawer(' + s.room_id + ')"><b>' + F.escape(s.room_code || '—') + '</b></button></td><td class="small">' + F.dateTime(s.entered_at) + '</td>'
          + '<td class="small">' + (s.exited_at ? F.dateTime(s.exited_at) : '<span class="badge badge-live"><i></i>Activo</span>') + '</td>'
          + '<td>' + F.duration(s.duration_minutes) + '</td><td class="small muted">' + F.escape(s.exit_kind || '—') + '</td></tr>';
      });
      var keys = (d.keys || []).map(function (k) {
        return '<tr><td>' + F.escape(k.label) + '</td><td>' + F.escape(k.key_type) + '</td><td>' + F.badge(k.status) + '</td>'
          + '<td class="small">' + F.date(k.valid_until) + '</td><td>' + k.uses + '</td><td>' + (k.denials || 0) + '</td></tr>';
      });
      var keyEvents = (d.key_events || []).slice(0, 12).map(function (e) {
        return '<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td><td>' + F.escape(e.room_code || '—') + '</td>'
          + '<td>' + F.escape(e.key_label || '—') + '</td><td>' + F.badge(e.result) + '</td><td class="small muted">' + F.escape(e.reason || '') + '</td></tr>';
      });
      var visits = (d.visits || []).map(function (v) {
        return '<tr><td><button class="link-cell" @click="openWarehouseVisit(' + v.id + ')">#' + v.id + '</button></td>'
          + '<td>' + F.escape(v.room_code || '—') + '</td><td>' + F.escape(v.entry_trigger) + '</td>'
          + '<td>' + F.badge(v.outcome, AI.stateLabel(v.outcome)) + '</td><td>' + (v.recordings || 0) + '</td>'
          + '<td class="small">' + F.dateTime(v.created_at) + '</td></tr>';
      });
      var heat = d.heatmap || {};
      var matrix = [1, 2, 3, 4, 5, 6, 7].map(function (dw) {
        var row = [];
        for (var h = 0; h < 24; h++) row.push((heat[dw] || {})[h] || 0);
        return row;
      });
      return '<div class="kpi-grid">'
        + this.v2Kpi('Sesiones', t.sessions || 0, 'en el periodo', '#2563eb', '🚪')
        + this.v2Kpi('Tiempo', F.duration(t.minutes || 0), 'acumulado', '#d97706', '⏱️')
        + this.v2Kpi('Salas', t.rooms_visited || 0, 'distintas', '#0d9488', '🚪')
        + this.v2Kpi('Denegaciones', t.denials || 0, 'con llave', '#dc2626', '⛔')
        + '</div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Actividad diaria</h3></div><div class="card-body">'
        + C.bars(dailyLabels, [{ name: 'Sesiones', values: daily, color: '#2563eb' }], { height: 190, legend: false })
        + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Salas visitadas</h3></div><div class="card-body">'
        + this.v2Rank(perRoom, 'label', 'minutes') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Mapa de calor</h3><p>Entradas por día y hora</p></div><div class="card-body">'
        + C.heatmap(matrix) + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Sesiones</h3><p>Últimas 30</p></div><div class="card-body">'
        + this.v2Table(['Sala', 'Entrada', 'Salida', 'Duración', 'Motivo'], sessions, 'Sin sesiones') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Llaves</h3></div><div class="card-body">'
        + this.v2Table(['Etiqueta', 'Tipo', 'Estado', 'Validez', 'Usos', 'Deneg.'], keys, 'Sin llaves') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Últimos accesos con llave</h3></div><div class="card-body">'
        + this.v2Table(['Fecha', 'Sala', 'Llave', 'Resultado', 'Motivo'], keyEvents, 'Sin accesos') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Visitas de almacén</h3><p>' + visits.length + ' visitas</p></div><div class="card-body">'
        + this.v2Table(['Visita', 'Sala', 'Disparador', 'Resultado', 'Grabaciones', 'Fecha'], visits, 'Sin visitas de almacén') + '</div></div>';
    };

    /* ═══════════════════════════════════════════════════════════════
       HABITACIONES
       ═══════════════════════════════════════════════════════════════ */
    o.roomsPageV2 = function () {
      var d = this.roomsAnalytics;
      var items = d ? (d.items || []) : (this.rooms || []).map(function (r) {
        var t = this.roomTypes.find(function (x) { return x.id === r.room_type_id; });
        return { id: r.id, code: r.code, status: r.status, room_type: t ? t.name : null, pack_name: null, sessions: 0, accesses: 0, denied: 0, anomalies: 0, visits: 0, last_access_at: null };
      }.bind(this));
      // F149: filtro por planta del hotel.
      var floorList = [{ v: '', t: 'Todas las plantas' }, { v: '0', t: 'Sin planta' }];
      var seenFloors = {};
      items.forEach(function (x) {
        var f = Number(x.floor || 0);
        if (f > 0 && !seenFloors[f]) { seenFloors[f] = true; floorList.push({ v: String(f), t: 'Planta ' + f }); }
      });
      floorList.sort(function (a, b) { return (a.v === '' ? -1 : a.v === '0' ? 0 : 1) - (b.v === '' ? -1 : b.v === '0' ? 0 : 1) || Number(a.v) - Number(b.v); });
      var floorOpts = floorList.map(function (o) {
        return '<option value="' + o.v + '"' + (String(this.roomFloorFilter || '') === o.v ? ' selected' : '') + '>' + F.escape(o.t) + '</option>';
      }.bind(this)).join('');
      var statusOpts = ['', 'FREE', 'OCCUPIED', 'OVERSTAY', 'RESERVED', 'CLEANING', 'OUT_OF_SERVICE'].map(function (s) {
        var m = s ? F.statusMeta(s) : ['Todos los estados'];
        return '<option value="' + s + '"' + (this.roomStatusFilter === s ? ' selected' : '') + '>' + F.escape(m[0]) + '</option>';
      }.bind(this)).join('');
      // F149 / RF-584: los KPIs no cuentan las salas STANDARD sin dispositivos;
      // se muestran aparte para no ocultar que existen.
      var kpiItems = items.filter(function (x) { return x.kpi_eligible !== false; });
      var noDevices = items.length - kpiItems.length;
      var rows = items.map(function (r) {
        var panelUrl = this.panelUrlForRoom(r.id);
        var floorTag = (r.floor && Number(r.floor) > 0) ? '🏢 ' + Number(r.floor) + ' · ' : '';
        var noDevTag = !r.kpi_eligible ? ' <span class="small muted">sin dispositivos</span>' : '';
        var ctl = this.roomControl(r.id) || {};
        var res = ctl.reservation || {};
        var occ = ctl.occupancy || {};
        var door = ctl.door || {};
        var caps = ctl.capabilities || {};
        var reserveText = res.active
          ? (F.statusMeta(res.status || 'RESERVED')[0] + (res.started ? ' · iniciada' : ' · pendiente'))
          : '<span class="muted">Libre</span>';
        var insideText = (occ.guest_inside ? '👤' : '') + (occ.workers_inside ? ' 🧹' + occ.workers_inside : '');
        if (!insideText) insideText = '<span class="muted">—</span>';
        var doorText = door.state && door.state !== 'UNKNOWN'
          ? (F.badge(door.state === 'OPEN' ? 'OVERSTAY' : 'FREE', door.state === 'OPEN' ? 'Abierta' : 'Cerrada') + (door.stale ? ' <span class="small muted">sin datos</span>' : ''))
          : '<span class="muted">—</span>';
        var ua = ctl.unattended_activity;
        if (ua && ua.level) {
          doorText += ' ' + this.unattendedBadge(ua.level, ua.reason);
        }
        var lightText = this.roomLightChip(r.id);
        return '<tr><td><button class="link-cell" @click="openRoomDrawer(' + r.id + ')"><strong>' + F.escape(r.code) + '</strong></button><div class="small muted">' + floorTag + F.escape(r.room_type || '—') + (r.pack_name ? ' · ' + F.escape(r.pack_name) : '') + noDevTag + '</div></td>'
          + '<td>' + F.badge(r.status) + '</td>'
          + '<td class="small">' + reserveText + '</td>'
          + '<td class="small">' + insideText + '</td>'
          + '<td class="small">' + doorText + '</td>'
          + '<td class="small">' + lightText + '</td>'
          + '<td class="small">' + this.renderRoomComponents(r.id) + '</td>'
          + '<td><button class="link-cell" @click="openRoomAnomalies(' + r.id + ')">' + (ctl.anomalies_open || 0) + '</button></td>'
          + '<td><div class="row-actions">'
          + (caps.unlock ? '<button class="btn btn-o btn-sm" title="Abrir cerradura" @click="openRoomLock(' + r.id + ')" ' + (this.roomBusy(r.id, 'lock') ? 'disabled' : '') + '>🔓</button> ' : '')
          + '<button class="btn btn-o btn-sm" title="Ver ocupaciones físicas" aria-label="Ver ocupaciones de la sala ' + F.escape(r.code) + '" @click="openRoomOccupations(' + r.id + ')">👥 Ocupaciones' + (r.occupations_today ? ' (' + r.occupations_today + ')' : '') + '</button> '
          + '<button class="btn btn-o btn-sm" title="Ver estado completo" @click="openRoomDrawer(' + r.id + ')">🧾</button> '
          + '<button class="btn btn-d btn-sm" title="Liberar/resetear" @click="resetRoomCycle(' + r.id + ')" ' + (this.roomBusy(r.id, 'reset') ? 'disabled' : '') + '>🔄</button> '
          + '<button class="btn btn-o btn-sm" title="Editar" @click="openRoomForm(' + r.id + ')">✎</button> '
          + '<a class="btn btn-o btn-sm" title="Calibrar sensores" href="/sensores?room=' + r.id + '">Calibrar</a>'
          + '</div></td></tr>';
      }.bind(this)).join('');
      return '<div class="ph"><div><h1>Habitaciones</h1><p>' + items.length + ' salas · estado, ocupación y actividad</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openRoomForm()">+ Nueva sala</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', kpiItems.length, 'salas', '#2563eb', '🚪')
        + this.v2Kpi('Ocupadas', kpiItems.filter(function (x) { return x.status === 'OCCUPIED' || x.status === 'OVERSTAY'; }).length, 'ahora', '#16a34a', '🟢')
        + this.v2Kpi('Libres', kpiItems.filter(function (x) { return x.status === 'FREE'; }).length, 'disponibles', '#0ea5e9', '🔓')
        + this.v2Kpi('Sin dispositivos', noDevices, 'sin pack', '#94a3b8', '🚧')
        + this.v2Kpi('Anomalías', kpiItems.reduce(function (a, x) { return a + (x.anomalies || 0); }, 0), 'en el periodo', '#dc2626', '⚠️')
        + '</div>'
        // F149: el «Mapa en vivo» es el plano 3D persistente de index.html
        // (iframe fuera de `x-html`), no una rejilla de baldosas.
        + '<div class="fbar"><input class="grow" type="search" placeholder="Buscar sala o tipo…" x-model="roomQ" @keydown.enter="loadRoomsAnalyticsV2()"><select x-model="roomStatusFilter" @change="loadRoomsAnalyticsV2()">' + statusOpts + '</select>'
        + '<select x-model="roomFloorFilter" @change="loadRoomsAnalyticsV2()" aria-label="Filtrar por planta">' + floorOpts + '</select>'
        + '<button class="btn btn-o" @click="loadRoomsAnalyticsV2()">Aplicar</button></div>'
        + this.v2Table(['Sala', 'Estado', 'Reserva', 'Dentro', 'Puerta', 'Luz', 'Componentes', 'Anomalías', 'Acciones'], rows, 'Sin habitaciones');
    };

    o.openRoomOccupations = async function (roomId) {
      var room = (this.rooms || []).find(function (r) { return Number(r.id) === Number(roomId); });
      this.roomOccupationRoomId = roomId;
      this.roomOccupationFilters = { range: 'today', from: '', to: '', status: '', origin: '', with_video: '' };
      this.roomOccupationExpanded = null;
      this.roomOccupationDetail = null;
      this.roomOccupationCursor = null;
      this.roomOccupations = null;
      this.roomOccupationError = null;
      this.setHash('ro', { room: roomId, occ: 1 });
      this.occModal = {
        show: true,
        title: 'Ocupaciones · ' + (room ? room.code : ('sala #' + roomId)),
        subtitle: 'Episodios físicos de la habitación',
        content: '<div class="skeleton skeleton-card"></div>'
      };
      document.body.classList.add('occ-open');
      await this.loadRoomOccupations(false);
    };

    o.closeRoomOccupations = function () {
      this.occModal = { show: false, title: '', subtitle: '', content: '' };
      this.roomOccupationExpanded = null;
      this.roomOccupationDetail = null;
      this.roomOccupations = null;
      this.roomOccupationCursor = null;
      document.body.classList.remove('occ-open');
      if (this.parseHash().query.occ) {
        // Volver al listado, sin abrir la ficha de la sala: cerrar ocupaciones
        // no debe encadenar otra capa.
        this.setHash('ro', {});
      }
    };

    o.occupationStatusLabel = function (status) {
      var map = {
        ENTRY_PENDING: 'Pendiente de entrada',
        OCCUPIED: 'Ocupada',
        VACANCY_VERIFY: 'Verificando vacío',
        UNCERTAIN: 'Incierta',
        COMPLETED: 'Completada',
        ENTRY_NOT_CONFIRMED: 'Acceso sin ocupación',
        MANUALLY_CLOSED: 'Cerrada manualmente'
      };
      return map[status] || status || '—';
    };

    o.occupationOriginLabel = function (origin) {
      return ({ CREDENTIAL: 'Credencial', SENSORS: 'Sensores', MANUAL: 'Manual' })[origin] || origin || '—';
    };

    o.occupationEventLabel = function (ev) {
      // F199.1: acepta el evento (no solo el tipo) para que una fila histórica
      // `DOOR_MOVEMENT` use el estado físico de su evento de presencia
      // vinculado (`door_state`) en lugar de quedarse sin información.
      var type = typeof ev === 'string' ? ev : (ev && ev.event_type);
      var state = ev && typeof ev === 'object' ? String(ev.door_state || '').toUpperCase() : '';
      var map = {
        CREDENTIAL_ACCEPTED: 'Credencial aceptada',
        ENTRY_CONFIRMED: 'Entrada confirmada',
        // F199: el estado físico de la puerta es la información conocida; el
        // sentido (entrada/salida) es lo que el sensor no puede demostrar.
        DOOR_OPENED: 'Puerta abierta',
        DOOR_CLOSED: 'Puerta cerrada',
        // Sin `door_state` no se inventa: solo se registraba el movimiento.
        DOOR_MOVEMENT: 'Movimiento de puerta',
        PRESENCE_CONFIRMED: 'Presencia confirmada',
        VACANCY_VERIFY_STARTED: 'Verificación de vacío iniciada',
        VACANCY_VERIFY_CANCELLED: 'Verificación cancelada',
        VACANCY_CONFIRMED: 'Habitación completamente vacía',
        ENTRY_TIMEOUT: 'Ventana de entrada vencida',
        MANUAL_CLOSE: 'Cierre manual'
      };
      if (type === 'DOOR_MOVEMENT' && (state === 'OPEN' || state === 'CLOSED')) {
        return map[state === 'OPEN' ? 'DOOR_OPENED' : 'DOOR_CLOSED'];
      }
      return map[type] || type || '—';
    };

    /** F202: motivos de cierre legibles. */
    o.closeReasonLabel = function (reason) {
      var map = {
        vacancy_confirmed: 'Vacío confirmado',
        door_open_long_absence: 'Vacío por ausencia con la puerta abierta',
        vacancy_audit_split: 'División por auditoría',
        backfill_split: 'División histórica',
        manual: 'Cierre manual',
        reset: 'Reset de la sala',
        exit_without_entry: 'Salida sin entrada',
        entry_timeout: 'Ventana de entrada vencida'
      };
      return map[reason] || reason || '—';
    };

    /**
     * F200 — filas de la cronología. Los eventos consecutivos idénticos (tipo,
     * sentido y confianza) sin vídeo se muestran una sola vez con su rango y el
     * número de repeticiones. La lógica pura vive en
     * `/assets/occupation-events.js`, compartida con el plano de Vía Valentia.
     */
    o.groupOccupationEvents = function (events) {
      var list = Array.isArray(events) ? events : [];
      var mod = typeof window !== 'undefined' ? window.VVOccupationEvents : null;
      if (mod && typeof mod.group === 'function') return mod.group(list);
      return list.map(function (e) {
        return {
          event: e,
          events: [e],
          count: 1,
          firstAt: e && e.occurred_at,
          lastAt: e && e.occurred_at,
          grouped: false
        };
      });
    };

    o.roomOccupationQuery = function (withCursor) {
      var f = this.roomOccupationFilters || {};
      var params = ['limit=50'];
      if (f.range === '7d' || f.range === '30d') {
        var days = f.range === '30d' ? 29 : 6;
        var to = new Date();
        var from = new Date();
        from.setDate(from.getDate() - days);
        params.push('from=' + o.localDate(from) + '&to=' + o.localDate(to));
      } else if (f.range === 'custom') {
        if (f.from) params.push('from=' + f.from);
        if (f.to) params.push('to=' + f.to);
      }
      if (f.status) params.push('status=' + encodeURIComponent(f.status));
      if (f.origin) params.push('origin=' + encodeURIComponent(f.origin));
      if (f.with_video) params.push('with_video=1');
      if (withCursor && this.roomOccupationCursor) params.push('cursor=' + encodeURIComponent(this.roomOccupationCursor));
      return '/api/v1/rooms/' + this.roomOccupationRoomId + '/occupations?' + params.join('&');
    };

    o.localDate = function (d) {
      var m = String(d.getMonth() + 1).padStart(2, '0');
      var day = String(d.getDate()).padStart(2, '0');
      return d.getFullYear() + '-' + m + '-' + day;
    };

    o.loadRoomOccupations = async function (append) {
      if (!this.roomOccupationRoomId) return;
      this.roomOccupationLoading = true;
      if (!append) {
        this.roomOccupationCursor = null;
      }
      this.renderRoomOccupations();
      try {
        var d = await this.api(this.roomOccupationQuery(append));
        var items = (d && d.items) || [];
        this.roomOccupations = append ? (this.roomOccupations || []).concat(items) : items;
        this.roomOccupationCursor = (d && d.next_cursor) || null;
        this.roomOccupationError = null;
        this.roomOccupationsMeta = { total: this.roomOccupations.length, next_cursor: this.roomOccupationCursor };
      } catch (e) {
        this.roomOccupations = [];
        this.roomOccupationError = e.message;
      } finally {
        this.roomOccupationLoading = false;
        this.renderRoomOccupations();
      }
    };

    o.setRoomOccupationFilter = function (key, value) {
      this.roomOccupationFilters = Object.assign({}, this.roomOccupationFilters, { [key]: value });
      this.loadRoomOccupations(false);
    };

    o.renderRoomOccupations = function () {
      if (!this.occModal.show) return;
      var items = this.roomOccupations || [];
      var open = items.filter(function (x) { return x.open; }).length;
      var done = items.filter(function (x) { return x.status === 'COMPLETED'; }).length;
      var attention = items.filter(function (x) { return (x.attention || []).length > 0; }).length;
      var f = this.roomOccupationFilters || {};
      var statusOpts = [
        ['', 'Todos los estados'], ['ENTRY_PENDING', 'Pendiente de entrada'],
        ['OCCUPIED', 'Ocupada'], ['VACANCY_VERIFY', 'Verificando vacío'],
        ['UNCERTAIN', 'Incierta'], ['COMPLETED', 'Completada'],
        ['ENTRY_NOT_CONFIRMED', 'Acceso sin ocupación'], ['MANUALLY_CLOSED', 'Cerrada manualmente']
      ].map(function (opt) {
        return '<option value="' + opt[0] + '"' + (f.status === opt[0] ? ' selected' : '') + '>' + F.escape(opt[1]) + '</option>';
      }).join('');
      var originOpts = [['', 'Todos los orígenes'], ['CREDENTIAL', 'Credencial'], ['SENSORS', 'Sensores'], ['MANUAL', 'Manual']]
        .map(function (opt) {
          return '<option value="' + opt[0] + '"' + (f.origin === opt[0] ? ' selected' : '') + '>' + F.escape(opt[1]) + '</option>';
        }).join('');
      var rangeOpts = [['today', 'Hoy + abiertas'], ['7d', 'Últimos 7 días'], ['30d', 'Últimos 30 días'], ['custom', 'Intervalo personalizado']]
        .map(function (opt) {
          return '<option value="' + opt[0] + '"' + (f.range === opt[0] ? ' selected' : '') + '>' + F.escape(opt[1]) + '</option>';
        }).join('');

      var rows = items.map(function (it) {
        var expanded = Number(this.roomOccupationExpanded) === Number(it.id);
        var status = F.badge(it.status, this.occupationStatusLabel(it.status));
        var people = (it.participant_labels || []).length
          ? it.participant_labels.map(function (x) { return F.escape(x); }).join(' · ')
          : '<span class="muted">—</span>';
        var videoChip = it.video && it.video.saved > 0
          ? '<span class="entity-chip">▶ ' + it.video.saved + ' clip' + (it.video.saved === 1 ? '' : 's') + '</span>'
          : (it.video && it.video.state === 'PENDING'
            ? '<span class="badge badge-soft">Grabando</span>'
            : '<span class="muted small">Sin vídeo</span>');
        var thumb = it.video && it.video.poster_url
          ? '<img class="occ-thumb" src="' + it.video.poster_url + '" alt="Póster de la ocupación ' + it.id + '" loading="lazy">'
          : '';
        var video = '<div class="occ-video-cell">' + thumb + '<div>' + videoChip + '</div></div>';
        var flags = (it.attention || []).map(function (x) {
          var label = { entry_not_confirmed: 'Sin entrada', manual_close: 'Cierre manual', uncertain: 'Incierta', no_camera: 'Sin cámara' }[x] || x;
          return '<span class="badge badge-soft">' + F.escape(label) + '</span>';
        }).join(' ');
        var detail = '';
        if (expanded) {
          detail = '<tr class="occupation-detail-row"><td colspan="8">' + this.renderOccupationDetail(it) + '</td></tr>';
        }
        return '<tr class="' + (expanded ? 'occupation-row-open' : '') + '">'
          + '<td data-label="Estado"><button class="link-cell" @click="toggleOccupation(' + it.id + ')"><strong>' + status + '</strong></button>'
          + (flags ? '<div class="small" style="margin-top:4px">' + flags + '</div>' : '')
          + '<div class="small muted">' + F.escape(this.occupationOriginLabel(it.origin)) + ' · #' + it.id + '</div></td>'
          + '<td data-label="Inicio" class="small">' + F.dateTime(it.opened_at) + '</td>'
          + '<td data-label="Fin" class="small">' + (it.closed_at ? F.dateTime(it.closed_at) : '<span class="badge badge-live"><i></i>Abierta</span>') + '</td>'
          + '<td data-label="Duración">' + F.seconds(it.duration_seconds) + '</td>'
          + '<td data-label="Participantes" class="small">' + people + '</td>'
          + '<td data-label="Actividad" class="small">' + (it.counts.entries || 0) + ' entradas<div class="small muted">' + (it.counts.movements || 0) + ' movimientos</div></td>'
          + '<td data-label="Vídeo">' + video + '</td>'
          + '<td data-label="Acciones"><button class="btn btn-o btn-sm" @click="toggleOccupation(' + it.id + ')" aria-expanded="' + (expanded ? 'true' : 'false') + '">' + (expanded ? 'Contraer' : 'Ver eventos y vídeos') + '</button></td>'
          + '</tr>' + detail;
      }.bind(this)).join('');

      var html = '<div class="fbar" style="flex-wrap:wrap;gap:6px">'
        + '<select @change="setRoomOccupationFilter(\'range\',$event.target.value)">' + rangeOpts + '</select>'
        + (f.range === 'custom'
          ? '<input type="date" x-model="roomOccupationFilters.from" aria-label="Desde">'
            + '<input type="date" x-model="roomOccupationFilters.to" aria-label="Hasta">'
            + '<button class="btn btn-o btn-sm" @click="loadRoomOccupations(false)">Aplicar</button>'
          : '')
        + '<select @change="setRoomOccupationFilter(\'status\',$event.target.value)">' + statusOpts + '</select>'
        + '<select @change="setRoomOccupationFilter(\'origin\',$event.target.value)">' + originOpts + '</select>'
        + '<label class="small" style="display:flex;align-items:center;gap:4px"><input type="checkbox" ' + (f.with_video ? 'checked' : '') + ' @change="setRoomOccupationFilter(\'with_video\',$event.target.checked)"> Solo con vídeo</label>'
        + '</div>'
        + '<div class="kpi-grid" style="margin-bottom:12px">'
        + this.v2Kpi('Ocupaciones', F.number(items.length), 'en el periodo', '#2563eb', '👥')
        + this.v2Kpi('Abiertas', F.number(open), 'ahora', '#16a34a', '🟢')
        + this.v2Kpi('Completadas', F.number(done), 'con salida confirmada', '#0ea5e9', '✅')
        + this.v2Kpi('Atención', F.number(attention), 'sin entrada, inciertas o cierre manual', '#d97706', '⚠️')
        + '</div>'
        + (this.roomOccupationError ? '<div class="form-error" style="margin-bottom:8px">' + F.escape(this.roomOccupationError) + '</div>' : '')
        + '<div class="card"><div class="card-head"><h3>Episodios físicos</h3><p>Abiertas primero · una estancia puede contener varias ocupaciones</p></div><div class="card-body">'
        + '<div class="occ-table">' + this.v2Table(['Estado', 'Inicio', 'Fin', 'Duración', 'Participantes', 'Actividad', 'Vídeo', 'Acciones'], rows,
            this.roomOccupationLoading ? 'Cargando ocupaciones…' : 'Sin ocupaciones en el periodo') + '</div>'
        + (this.roomOccupationCursor
          ? '<div class="row-actions is-mobile" style="margin-top:10px"><button class="btn btn-o btn-sm" @click="loadRoomOccupations(true)">Cargar más</button></div>'
          : '')
        + '</div></div>';
      this.occModal.content = html;
      this.occModal.title = 'Ocupaciones · ' + this.roomCodeById(this.roomOccupationRoomId);
      this.occModal.subtitle = items.length + ' episodio(s) · ' + open + ' abierta(s)';
    };

    o.toggleOccupation = async function (id) {
      if (Number(this.roomOccupationExpanded) === Number(id)) {
        this.roomOccupationExpanded = null;
        this.roomOccupationDetail = null;
        this.renderRoomOccupations();
        return;
      }
      this.roomOccupationExpanded = id;
      this.roomOccupationDetail = { loading: true };
      this.renderRoomOccupations();
      try {
        var d = await this.api('/api/v1/room-occupations/' + id);
        this.roomOccupationDetail = (d && d.occupation) || { error: 'Sin datos' };
      } catch (e) {
        this.roomOccupationDetail = { error: e.message };
      } finally {
        this.renderRoomOccupations();
      }
    };

    o.renderOccupationDetail = function (it) {
      if (Number(this.roomOccupationExpanded) !== Number(it.id)) return '';
      var d = this.roomOccupationDetail;
      if (!d || d.loading) return '<div class="skeleton skeleton-card"></div>';
      if (d.error) return '<div class="form-error">No se pudo cargar el detalle: ' + F.escape(d.error) + '</div>';
      var people = (d.participants || []).map(function (p) {
        return '<span class="entity-chip">' + F.escape(p.display_label || p.participant_type) + '</span>';
      }).join(' ') || '<span class="muted">Sensores</span>';
      var events = this.groupOccupationEvents(d.events || []).map(function (row) {
        var ev = row.event;
        var clips = row.grouped ? '' : (ev.clips || []).map(function (cl) { return o.occupationClipHtml(cl); }).join('');
        // F199: solo se pinta el sentido cuando el evento lo declara. Inventar
        // un sentido confundía el evento de puerta, que ya dice si se abrió o
        // se cerró (DOOR_OPENED / DOOR_CLOSED).
        var dir = ev.direction === 'ENTRY' ? 'Entrada' : (ev.direction === 'EXIT' ? 'Salida' : '');
        var conf = ev.confidence && String(ev.confidence).toUpperCase() !== 'UNKNOWN' ? String(ev.confidence) : '';
        // F200: la fila agrupada declara la primera y la última hora de la serie.
        var when = row.grouped
          ? F.dateTime(row.firstAt) + ' → ' + F.dateTime(row.lastAt)
          : F.dateTime(ev.occurred_at);
        var extra = row.grouped ? [dir, conf, row.count + ' veces'] : [dir, conf];
        var meta = [when].concat(extra).filter(function (x) { return !!x; }).join(' · ');
        return '<li class="occ-event' + (row.grouped ? ' occ-event--group' : '') + '"><div class="occ-event-head"><strong>' + F.escape(this.occupationEventLabel(ev)) + '</strong>'
          + '<small>' + F.escape(meta) + '</small></div>'
          + (row.grouped ? '' : (clips ? '<div class="occ-clips">' + clips + '</div>' : '<div class="small muted">Sin vídeo asociado</div>'))
          + '</li>';
      }.bind(this)).join('');
      var legacy = this.groupOccupationEvents(d.legacy_events || []).map(function (row) {
        var ev = row.event;
        var clips = row.grouped ? '' : (ev.clips || []).map(function (cl) { return o.occupationClipHtml(cl); }).join('');
        var label = ev.event_type === 'ENTRY' ? 'Entrada antigua' : (ev.event_type === 'EXIT' ? 'Salida antigua' : 'Movimiento antiguo');
        var meta = row.grouped
          ? F.dateTime(row.firstAt) + ' → ' + F.dateTime(row.lastAt) + ' · ' + row.count + ' veces'
          : F.dateTime(ev.occurred_at) + ' · sin agrupar';
        return '<li class="occ-event' + (row.grouped ? ' occ-event--group' : '') + '"><div class="occ-event-head"><strong>' + F.escape(label) + '</strong>'
          + '<small>' + F.escape(meta) + '</small></div>'
          + (clips ? '<div class="occ-clips">' + clips + '</div>' : '') + '</li>';
      }.bind(this)).join('');
      return '<div class="occ-detail">'
        + '<div class="row-actions is-mobile" style="flex-wrap:wrap;gap:6px;margin-bottom:8px">' + people + '</div>'
        + '<div class="small muted" style="margin-bottom:8px">'
        + 'Duración: ' + F.seconds(d.duration_seconds) + ' · Origen: ' + F.escape(this.occupationOriginLabel(d.origin))
        + (d.confirmed_at ? ' · Confirmada: ' + F.dateTime(d.confirmed_at) : '')
        + (d.close_reason ? ' · Motivo: ' + F.escape(o.closeReasonLabel(d.close_reason)) : '')
        + '</div>'
        + '<ol class="occ-timeline">' + (events || '<li class="muted small">Sin eventos.</li>') + '</ol>'
        + (legacy ? '<details class="occ-legacy"><summary>Eventos anteriores sin agrupar (' + (d.legacy_events || []).length + ')</summary><ol class="occ-timeline">' + legacy + '</ol></details>' : '')
        + '</div>';
    };

    o.occupationClipHtml = function (cl) {
      if (cl.video_url) {
        return '<div class="occ-clip"><video controls preload="none" poster="' + (cl.poster_url || '') + '" src="' + cl.video_url + '"></video>'
          + '<div class="small muted">' + F.escape(cl.camera_label || ('Cámara #' + cl.camera_id))
          + (cl.duration_s != null ? ' · ' + cl.duration_s + ' s' : '')
          + '</div><a class="btn btn-o btn-xs" href="' + cl.video_url + '" download>Descargar</a></div>';
      }
      return '<div class="occ-clip occ-clip-missing"><span class="badge badge-soft">' + F.escape(cl.status || 'SIN VÍDEO') + '</span>'
        + '<div class="small muted">' + F.escape(cl.camera_label || ('Cámara #' + cl.camera_id)) + (cl.error ? ' · ' + F.escape(cl.error) : '') + '</div></div>';
    };

    o.openRoomAnomalies = function (roomId) {
      this.nav('an');
      this.anomalyFilters.room_id = String(roomId);
      this.loadAnomalies();
    };

    // ── F126 — acciones remotas ──────────────────────────────────────
    o.roomBusy = function (id, key) {
      var k = id + ':' + key;
      return !!(this.roomActionBusy && this.roomActionBusy[k]);
    };
    o.setRoomBusy = function (id, key, value) {
      if (!this.roomActionBusy) this.roomActionBusy = {};
      this.roomActionBusy[id + ':' + key] = !!value;
    };
    o.reloadRoomControlV2 = async function (id) {
      await this.loadRoomControlsV2();
      if (this.drawer.show && this.roomStatus && Number(this.roomStatus.room && this.roomStatus.room.id) === Number(id)) {
        try {
          this.roomStatus = await this.api('/api/v1/rooms/' + id + '/status');
          if (this.roomDetailData) this.drawer.content = this.renderRoomDrawer(this.roomDetailData);
        } catch (e) { /* keep old */ }
      }
    };
    o.toggleRoomLight = function (id) {
      if (this.roomBusy(id, 'light')) return;
      var light = this.roomLightView(id);
      // F197/RF-F197.7: con estado desconocido no se alterna a ciegas; se abre
      // el detalle para que el operador elija Encender o Apagar/Reintentar.
      if (!this.lightIsVerified(light)) {
        if (typeof this.openRoomDrawer === 'function') this.openRoomDrawer(id);
        return;
      }
      return this.sendRoomLight(id, light.state === 'ON' ? 'OFF' : 'ON');
    };
    o.applyRoomLight = function (id, state) {
      return this.sendRoomLight(id, state);
    };
    o.sendRoomLight = async function (id, nextState) {
      if (this.roomBusy(id, 'light')) return;
      var light = this.roomLightView(id);
      this.setRoomBusy(id, 'light', true);
      // Optimista: la orden enviada se ve al instante; el poller la sustituye
      // por el estado real (o por el pendiente) sin re-renderizar la página.
      // F197: mientras la orden no esté confirmada el estado actual es
      // desconocido; el reporte anterior queda solo como dato histórico.
      lightView[id] = lightSnapshot({
        installed: light.installed !== false,
        state: null,
        reported_state: light.reported_state || light.state || null,
        reported_at: light.reported_at || light.state_at || null,
        requested_state: nextState,
        requested_at: new Date().toISOString(),
        state_at: light.reported_at || light.state_at || null,
        last_command: nextState,
        commanded_at: new Date().toISOString(),
        verification_status: 'PENDING',
        pending_confirmation: true,
        state_confirmed: false,
        command_confirmed: false,
        confirmed: false,
        unreachable: false,
        reason: 'awaiting_confirmation',
        last_error: null,
        last_error_at: null
      });
      this.patchLightCell(id, lightView[id]);
      try {
        var r = await this.api('/api/v1/rooms/' + id + '/light/' + nextState.toLowerCase(), {
          method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}'
        });
        this.toastOk('Luz ' + nextState + (r.confirmed ? ' confirmada' : ' enviada · esperando confirmación'));
        var that = this;
        [0, 1800, 5000].forEach(function (ms) {
          setTimeout(function () { that.pollLightStates(); }, ms);
        });
        await this.reloadRoomControlV2(id);
      } catch (e) {
        delete lightView[id];
        this.toastErr('Luz: ' + e.message);
        this.pollLightStates();
      }
      this.setRoomBusy(id, 'light', false);
      var cur = lightView[id];
      if (cur) this.patchLightCell(id, cur);
    };
    o.openRoomLock = async function (id) {
      if (this.roomBusy(id, 'lock')) return;
      if (!confirm('¿Abrir la cerradura de la sala ahora?')) return;
      this.setRoomBusy(id, 'lock', true);
      try {
        var body = { reason: 'panel_manual' };
        try {
          await this.api('/api/v1/rooms/' + id + '/unlock', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Idempotency-Key': 'room-unlock-' + id + '-' + Date.now() },
            body: JSON.stringify(body)
          });
          this.toastOk('Apertura solicitada');
        } catch (e) {
          if (e.code === 'room_cooldown' && this.user && this.user.role === 'admin'
            && confirm('La sala está en anti-reentrada. ¿Forzar la apertura?')) {
            await this.api('/api/v1/rooms/' + id + '/unlock', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Idempotency-Key': 'room-unlock-force-' + id + '-' + Date.now() },
              body: JSON.stringify({ reason: 'panel_force', override_cooldown: true })
            });
            this.toastOk('Apertura forzada solicitada');
          } else { throw e; }
        }
        await this.reloadRoomControlV2(id);
      } catch (e) { this.toastErr('Apertura: ' + e.message); }
      this.setRoomBusy(id, 'lock', false);
    };
    o.resetRoomCycle = async function (id) {
      if (this.roomBusy(id, 'reset')) return;
      if (!confirm('¿Liberar la sala? Se cierran estancias, se revoca el QR, se limpian deudas y se apaga la luz.')) return;
      this.setRoomBusy(id, 'reset', true);
      try {
        var r = await this.api('/api/v1/rooms/' + id + '/reset', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ confirm: true })
        });
        var s = (r && r.summary) || {};
        this.toastOk('Sala liberada · estancias ' + (s.stays_closed || 0) + ' · QR ' + (s.qr_revoked || 0));
        await this.reloadRoomControlV2(id);
        if (this.drawer.show) await this.openRoomDrawer(id);
      } catch (e) { this.toastErr('Reset: ' + e.message); }
      this.setRoomBusy(id, 'reset', false);
    };
    o.closeRoomStay = async function (id) {
      var st = this.roomStatus && Number(this.roomStatus.room && this.roomStatus.room.id) === Number(id) ? this.roomStatus : null;
      if (!st) { try { st = await this.api('/api/v1/rooms/' + id + '/status'); } catch (e) { this.toastErr(e.message); return; } }
      var stay = st.reservation || {};
      if (!stay.active || !stay.id) { this.toastErr('La sala no tiene una estancia activa'); return; }
      if (!confirm('¿Cerrar la estancia #' + stay.id + '?')) return;
      try {
        await this.api('/api/v1/stays/' + stay.id + '/close', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ reason: 'panel_manual' })
        });
        this.toastOk('Estancia cerrada');
        await this.reloadRoomControlV2(id);
        if (this.drawer.show) await this.openRoomDrawer(id);
      } catch (e) { this.toastErr(e.message); }
    };
    o.revokeRoomQr = async function (id) {
      var st = this.roomStatus && Number(this.roomStatus.room && this.roomStatus.room.id) === Number(id) ? this.roomStatus : null;
      if (!st) { try { st = await this.api('/api/v1/rooms/' + id + '/status'); } catch (e) { this.toastErr(e.message); return; } }
      var jti = st.qr && st.qr.jti;
      if (!jti) { this.toastErr('No hay QR activo'); return; }
      if (!confirm('¿Revocar el QR activo de esta sala?')) return;
      try {
        await this.api('/api/v1/qr/' + encodeURIComponent(jti) + '/revoke', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ reason: 'panel_manual' })
        });
        this.toastOk('QR revocado');
        await this.reloadRoomControlV2(id);
        if (this.drawer.show) await this.openRoomDrawer(id);
      } catch (e) { this.toastErr(e.message); }
    };
    o.setRoomOperationalState = async function (id, status) {
      var labels = { FREE: 'Libre', CLEANING: 'Limpieza', OUT_OF_SERVICE: 'Fuera de servicio' };
      if (!confirm('¿Marcar la sala como ' + (labels[status] || status) + '?')) return;
      try {
        await this.api('/api/v1/rooms/' + id + '/state', {
          method: 'PATCH', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ status: status })
        });
        this.toastOk('Estado actualizado');
        await this.reloadRoomControlV2(id);
        if (this.drawer.show) await this.openRoomDrawer(id);
      } catch (e) { this.toastErr(e.message); }
    };
    o.pingRoomDevices = async function (id) {
      var st = this.roomStatus && Number(this.roomStatus.room && this.roomStatus.room.id) === Number(id) ? this.roomStatus : null;
      if (!st) { try { st = await this.api('/api/v1/rooms/' + id + '/status'); } catch (e) { this.toastErr(e.message); return; } }
      var ids = (st.devices || []).map(function (d) { return d.id; });
      if (!ids.length) { this.toastErr('La sala no tiene dispositivos'); return; }
      try {
        var r = await this.api('/dashboard-api/ping-all-devices', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ device_ids: ids, verify_cameras: true })
        });
        var online = (r.results || []).filter(function (x) { return x.state === 'online'; }).length;
        this.toastOk('Comprobados ' + ids.length + ' dispositivos · ' + online + ' online');
        await this.reloadRoomControlV2(id);
      } catch (e) { this.toastErr(e.message); }
    };
    o.identifyRoom = async function (id) {
      var st = this.roomStatus && Number(this.roomStatus.room && this.roomStatus.room.id) === Number(id) ? this.roomStatus : null;
      if (!st) { try { st = await this.api('/api/v1/rooms/' + id + '/status'); } catch (e) { this.toastErr(e.message); return; } }
      var rpi = (st.devices || []).find(function (d) { return d.kind === 'RPI'; });
      if (!rpi) { this.toastErr('La sala no tiene un ESP32'); return; }
      try {
        await this.api('/api/v1/devices/identify', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ external_id: rpi.external_id, state: true })
        });
        this.toastOk('Localizando ' + (rpi.label || 'ESP32') + '…');
      } catch (e) { this.toastErr(e.message); }
    };
    o.pauseRoomAutomation = async function (id, action) {
      if (!confirm('¿' + (action === 'pause' ? 'Pausar' : 'Reanudar') + ' las automatizaciones de esta sala?')) return;
      try {
        await this.api('/dashboard-api/sensores/v2/automation/pause', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ room_id: id, action: action })
        });
        this.toastOk(action === 'pause' ? 'Automatizaciones pausadas' : 'Automatizaciones reanudadas');
      } catch (e) { this.toastErr(e.message); }
    };
    o.setRoomCamera = async function (roomId, cameraId, field, value) {
      try {
        var body = {};
        body[field] = value;
        await this.api('/almacen-api/cameras/' + cameraId, {
          method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
        });
        await this.api('/almacen-api/cameras/sync', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        this.toastOk('Cámara actualizada');
        await this.reloadRoomControlV2(roomId);
        if (this.drawer.show) await this.openRoomDrawer(roomId);
      } catch (e) { this.toastErr(e.message); }
    };
    o.updateRoomFirmware = async function (roomId, deviceId, variant) {
      var body = variant ? { variant: variant } : { upgrade: true };
      var msg = variant ? ('¿Cambiar la variante a ' + variant + '?') : '¿Actualizar a la última versión publicada?';
      if (!confirm(msg)) return;
      try {
        await this.api('/api/v1/devices/' + deviceId + '/firmware-update', {
          method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
        });
        this.toastOk('Operación OTA solicitada');
        await this.reloadRoomControlV2(roomId);
        if (this.drawer.show) await this.openRoomDrawer(roomId);
      } catch (e) { this.toastErr(this.deviceSaveError ? this.deviceSaveError(e) : e.message); }
    };
    o.cancelRoomFirmware = async function (roomId, operationId) {
      if (!operationId || !confirm('¿Cancelar la actualización de firmware en curso?')) return;
      try {
        await this.api('/api/v1/firmware-operations/' + operationId + '/cancel', { method: 'POST' });
        this.toastOk('Actualización cancelada');
        await this.reloadRoomControlV2(roomId);
        if (this.drawer.show) await this.openRoomDrawer(roomId);
      } catch (e) { this.toastErr(this.deviceSaveError ? this.deviceSaveError(e) : e.message); }
    };

    o.openRoomDrawer = async function (id) {
      this.setHash('ro', { room: id });
      this.drawer = { show: true, title: 'Habitación', subtitle: 'Cargando…', content: '<div class="skeleton skeleton-card"></div>', footer: '' };
      try {
        var d = await this.api('/api/v1/analytics/rooms/' + id + '?days=' + this.analyticsDays);
        this.roomDetailData = d;
        this.roomStatus = await this.api('/api/v1/rooms/' + id + '/status');
        // F186: packs y huecos del plano que puede elegir esta sala.
        try {
          this.roomAssignables = await this.api('/api/v1/rooms/' + id + '/assignables');
        } catch (e) { this.roomAssignables = null; }
        // F141: cámaras del hotel asignadas + últimos eventos con clips.
        try {
          this.roomHotelCameras = await this.api('/api/v1/rooms/' + id + '/hotel-cameras');
        } catch (e) { this.roomHotelCameras = null; }
        if (!this.hotelCameras) { await this.loadHotelCamerasV2(); }
        try {
          this.roomHotelEvents = await this.api('/api/v1/rooms/' + id + '/hotel-camera-events?limit=15');
        } catch (e) { this.roomHotelEvents = null; }
        this.drawer.title = 'Sala ' + d.room.code;
        this.drawer.subtitle = (d.room.room_type || '—') + ' · ' + F.statusMeta(d.room.status)[0];
        this.drawer.content = this.renderRoomDrawer(d);
        this.drawer.footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
          + '<button class="btn btn-p" @click="openRoomForm(' + id + ')">Editar sala</button>';
      } catch (e) {
        this.drawer.content = '<div class="empty"><h2>No se pudo cargar</h2><p>' + F.escape(e.message) + '</p></div>';
      }
    };

    o.renderRoomRemoteCard = function (id) {
      var s = this.roomStatus;
      if (!s || Number(s.room && s.room.id) !== Number(id)) {
        return '<div class="card" style="margin-bottom:12px"><div class="card-head"><h3>Control remoto</h3></div><div class="card-body"><span class="muted">Cargando estado remoto…</span></div></div>';
      }
      var res = s.reservation || {};
      var occ = s.occupancy || {};
      var door = s.door || {};
      var light = s.light || {};
      var lock = s.lock || {};
      var qr = s.qr || {};
      var stayText = res.active
        ? (F.statusMeta(res.status || 'RESERVED')[0] + (res.started ? ' · iniciada' : ' · sin empezar'))
        : 'Sin reserva';
      var timeText = res.active
        ? (res.remaining_minutes != null ? (res.remaining_minutes + ' min restantes') : '—')
        : '—';
      if (res.active && res.overstay_minutes > 0) timeText = res.overstay_minutes + ' min de exceso';
      var people = [];
      if (occ.guest_inside) people.push('huésped');
      if (occ.workers_inside_count) people.push(occ.workers_inside_count + ' trabajador(es)');
      var peopleText = people.length ? people.join(' · ') : 'nadie dentro';
      return '<div class="card" style="margin-bottom:12px"><div class="card-head"><h3>Control remoto</h3><p>Estado verídico por sensores y dispositivos</p></div><div class="card-body">'
        + '<div class="kpi-grid" style="margin-bottom:12px">'
        + this.v2Kpi('Reserva', stayText, timeText, res.started ? '#16a34a' : '#2563eb', '📅')
        + this.v2Kpi('Dentro', peopleText, 'presencia ' + (occ.presence_state || 'UNKNOWN') + (occ.presence_stale ? ' · sin datos' : ''), occ.any_inside ? '#16a34a' : '#64748b', '👤')
        + this.v2Kpi('Puerta', door.state || 'UNKNOWN', door.stale ? 'sin datos frescos' : (door.age_seconds != null ? door.age_seconds + ' s' : '—'), door.state === 'OPEN' ? '#dc2626' : '#0ea5e9', '🚪')
        + this.v2Kpi('Luz',
          light.installed
            ? (light.state === 'ON' ? 'Encendida' : (light.state === 'OFF' ? 'Apagada'
              : (light.reported_state ? 'Sin confirmar' : 'Sin datos')))
            : 'Sin luz',
          this.lightDetailText(light),
          light.state === 'ON' ? '#eab308' : (light.state === 'OFF' ? '#64748b' : '#f97316'),
          '💡')
        + '</div>'
        + '<div class="row-actions" style="flex-wrap:wrap;gap:6px">'
        + (s.capabilities && s.capabilities.light
          ? '<button class="btn btn-o btn-sm" @click="applyRoomLight(' + id + ',\'ON\')" '
            + (this.roomBusy(id, 'light') || light.state === 'ON' ? 'disabled' : '') + '>💡 Encender</button>'
            + '<button class="btn btn-o btn-sm" @click="applyRoomLight(' + id + ',\'OFF\')" '
            + (this.roomBusy(id, 'light') || light.state === 'OFF' ? 'disabled' : '') + '>🌙 '
            + (light.state === 'OFF' ? 'Apagar' : 'Apagar / reintentar') + '</button>'
          : '')
        + (s.capabilities && s.capabilities.unlock
          ? '<button class="btn btn-o btn-sm" @click="openRoomLock(' + id + ')" ' + (this.roomBusy(id, 'lock') ? 'disabled' : '') + '>🔓 Abrir</button>'
          : '')
        + '<button class="btn btn-d btn-sm" @click="resetRoomCycle(' + id + ')" ' + (this.roomBusy(id, 'reset') ? 'disabled' : '') + '>🔄 Liberar / reset</button>'
        + '<button class="btn btn-o btn-sm" @click="pingRoomDevices(' + id + ')">📡 Comprobar dispositivos</button>'
        + '<button class="btn btn-o btn-sm" @click="identifyRoom(' + id + ')">📍 Identificar</button>'
        + '</div>'
        + '<div class="row-actions" style="flex-wrap:wrap;gap:6px;margin-top:6px">'
        + '<button class="btn btn-o btn-sm" @click="closeRoomStay(' + id + ')" ' + (!res.active ? 'disabled' : '') + '>⏹ Cerrar estancia</button>'
        + '<button class="btn btn-o btn-sm" @click="revokeRoomQr(' + id + ')" ' + (!qr.jti ? 'disabled' : '') + '>🎫 Revocar QR</button>'
        + '<button class="btn btn-o btn-sm" @click="setRoomOperationalState(' + id + ',\'CLEANING\')">🧹 Limpieza</button>'
        + '<button class="btn btn-o btn-sm" @click="setRoomOperationalState(' + id + ',\'OUT_OF_SERVICE\')">🚫 Fuera de servicio</button>'
        + '<button class="btn btn-o btn-sm" @click="setRoomOperationalState(' + id + ',\'FREE\')">🔓 Libre</button>'
        + '<button class="btn btn-o btn-sm" @click="pauseRoomAutomation(' + id + ',\'pause\')">⏸ Pausar automatizaciones</button>'
        + '<button class="btn btn-o btn-sm" @click="pauseRoomAutomation(' + id + ',\'resume\')">▶ Reanudar</button>'
        + '</div>'
        + '<div class="small muted" style="margin-top:8px">QR: ' + F.escape(qr.state || 'sin QR') + (qr.jti ? ' · ' + F.escape(String(qr.jti).slice(0, 12)) + '…' : '') + ' · Cerradura: ' + (lock.installed ? 'disponible' : 'no instalada') + (lock.cooldown_active ? ' · anti-reentrada activa' : '') + '</div>'
        + '</div></div>';
    };

    /* ── F186: pack y hueco del plano desde el cajón ─────────────────── */
    o.renderRoomAssignmentCard = function (id) {
      var a = this.roomAssignables;
      var head = '<div class="card" style="margin-bottom:12px"><div class="card-head"><h3>Pack y posición en el plano</h3>'
        + '<p>Un pack y un hueco solo pueden pertenecer a una habitación</p></div><div class="card-body">';
      if (!a || !a.room || Number(a.room.id) !== Number(id)) {
        return head + '<span class="muted">Cargando packs y posiciones…</span></div></div>';
      }
      var currentPack = a.room.pack || null;
      var packOpts = '<option value="">Sin pack</option>' + (a.packs || []).map(function (p) {
        var label = F.escape(p.code) + ' · ' + F.escape(p.name);
        if (!p.free && p.used_by_room) {
          label += ' · en uso por ' + F.escape(p.used_by_room.code);
        }
        return '<option value="' + p.id + '"' + (p.current ? ' selected' : '')
          + (p.free ? '' : ' disabled') + '>' + label + '</option>';
      }).join('');

      var slotOpts = '<option value="">Sin posición en el plano</option>';
      var byFloor = {};
      (a.slots || []).forEach(function (s) {
        if (!byFloor[s.floor]) byFloor[s.floor] = [];
        byFloor[s.floor].push(s);
      });
      Object.keys(byFloor).sort(function (x, y) { return Number(x) - Number(y); }).forEach(function (floor) {
        slotOpts += '<optgroup label="Planta ' + F.escape(String(floor)) + '">';
        byFloor[floor].forEach(function (s) {
          var label = F.escape(s.label || (s.floor + '/' + s.slot_key));
          if (!s.free && s.used_by_room) label += ' · ocupado por ' + F.escape(s.used_by_room.code);
          slotOpts += '<option value="' + s.floor + '|' + F.escape(s.slot_key) + '"'
            + (s.current ? ' selected' : '') + (s.free ? '' : ' disabled') + '>' + label + '</option>';
        });
        slotOpts += '</optgroup>';
      });

      var currentSlotText = a.slot
        ? '<b>' + F.escape(a.slot.label || (a.slot.floor + '/' + a.slot.slot_key)) + '</b>'
        : '<span class="muted">sin hueco</span>';
      var currentPackText = currentPack
        ? '<b>' + F.escape(currentPack.code) + '</b> · ' + F.escape(currentPack.name)
        : '<span class="muted">sin pack</span>';

      var noLayout = !a.layout
        ? '<p class="field-hint">No hay plano configurado en esta instalación; la posición no se puede asignar.</p>'
        : '';

      return head
        + '<div class="v2-assign-grid">'
        + '<div class="field"><label for="rmp_pack">Pack asignado — ' + currentPackText + '</label>'
        + '<select id="rmp_pack"' + ((a.packs || []).length ? '' : ' disabled') + '>' + packOpts + '</select>'
        + '<p class="field-hint">Las opciones ocupadas por otra sala aparecen deshabilitadas.</p></div>'
        + '<div class="field"><label for="rmp_slot">Posición — ' + currentSlotText + '</label>'
        + '<select id="rmp_slot"' + (noLayout ? ' disabled' : '') + '>' + slotOpts + '</select>'
        + '<p class="field-hint">' + (a.layout ? 'Las cámaras pertenecen al hueco: mover la sala no las mueve.' : '') + '</p></div>'
        + '</div>'
        + '<div class="row-actions" style="margin-top:10px">'
        + '<button class="btn btn-p btn-sm" @click="saveRoomPack(' + id + ')" ' + (this.roomBusy(id, 'pack') ? 'disabled' : '') + '>Guardar pack</button>'
        + '<button class="btn btn-o btn-sm" @click="saveRoomSlot(' + id + ')" ' + (this.roomBusy(id, 'slot') || noLayout ? 'disabled' : '') + '>Guardar posición</button>'
        + (currentPack ? '<button class="btn btn-d btn-sm" @click="clearRoomPack(' + id + ')" ' + (this.roomBusy(id, 'pack') ? 'disabled' : '') + '>Quitar pack</button>' : '')
        + '</div>'
        + '</div></div>';
    };

    o.reloadRoomAssignables = async function (id) {
      try { this.roomAssignables = await this.api('/api/v1/rooms/' + id + '/assignables'); }
      catch (e) { this.roomAssignables = null; }
      if (this.roomDetailData) this.drawer.content = this.renderRoomDrawer(this.roomDetailData);
    };

    o.assignableError = function (e) {
      if (e && e.code === 'pack_in_use') return 'Ese pack ya es de otra habitación. Elige otro o quítalo antes allí.';
      if (e && e.code === 'slot_in_use') return 'Esa posición del plano ya está ocupada por otra habitación. Elige otra.';
      if (e && e.code === 'revision_conflict') return 'El plano cambió mientras lo mirabas. Recarga y vuelve a intentarlo.';
      return (e && e.message) || 'No se pudo completar el cambio';
    };

    o.applyRoomAssignment = async function (id, url, body, key, okMessage) {
      if (this.roomBusy(id, key)) return false;
      this.setRoomBusy(id, key, true);
      try {
        var r = await this.api('/api/v1/rooms/' + id + url, {
          method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
        });
        this.roomAssignables = r;
        this.toastOk(okMessage);
        this.setRoomBusy(id, key, false);
        await this.openRoomDrawer(id);
        return true;
      } catch (e) {
        this.setRoomBusy(id, key, false);
        this.toastErr(this.assignableError(e));
        await this.reloadRoomAssignables(id);
        return false;
      }
    };

    o.saveRoomPack = async function (id) {
      var el = document.getElementById('rmp_pack');
      if (!el) return;
      var value = el.value === '' ? null : parseInt(el.value, 10);
      var a = this.roomAssignables || {};
      var currentPackId = a.room && a.room.pack_id != null ? Number(a.room.pack_id) : null;
      if (value === currentPackId) { this.toastOk('El pack ya es ese'); return; }
      if (value !== null) {
        var chosen = (a.packs || []).filter(function (p) { return Number(p.id) === value; })[0];
        if (chosen && !chosen.free) {
          this.toastErr('Ese pack ya es de ' + (chosen.used_by_room ? chosen.used_by_room.code : 'otra habitación'));
          return;
        }
      }
      await this.applyRoomAssignment(id, '/pack', { pack_id: value }, 'pack',
        value === null ? 'Pack quitado' : 'Pack asignado');
    };

    o.clearRoomPack = async function (id) {
      var a = this.roomAssignables || {};
      var code = (a.room && a.room.code) || ('#' + id);
      var message = '¿Quitar el pack de la sala ' + code + '?\n\n'
        + 'La habitación se queda sin dispositivos y, si estaba reservada u ocupada, se libera.';
      if (!window.confirm(message)) return;
      await this.applyRoomAssignment(id, '/pack', { pack_id: null }, 'pack', 'Pack quitado');
    };

    o.saveRoomSlot = async function (id) {
      var el = document.getElementById('rmp_slot');
      if (!el) return;
      var a = this.roomAssignables || {};
      var current = a.slot || null;
      var raw = el.value || '';
      var floor = null;
      var slotKey = null;
      if (raw !== '') {
        var parts = raw.split('|');
        floor = parseInt(parts[0], 10);
        slotKey = parts.slice(1).join('|');
      }
      var isSame = current
        ? (raw !== '' && Number(current.floor) === floor && String(current.slot_key) === slotKey)
        : raw === '';
      if (isSame) { this.toastOk('La posición ya es esa'); return; }

      if (raw === '' && current) {
        if (!window.confirm('¿Dejar la sala sin posición en el plano? El hueco ' + (current.label || '') + ' quedará libre.')) return;
      } else if (raw !== '') {
        var entry = (a.slots || []).filter(function (s) { return Number(s.floor) === floor && String(s.slot_key) === slotKey; })[0];
        if (entry && !entry.free) {
          this.toastErr('Esa posición ya es de ' + (entry.used_by_room ? entry.used_by_room.code : 'otra habitación'));
          return;
        }
        if (!window.confirm('¿Mover la sala ' + ((a.room && a.room.code) || id) + ' a la posición ' + (entry ? (entry.label || raw) : raw) + '?')) return;
      }
      await this.applyRoomAssignment(id, '/slot', { floor: floor, slot_key: slotKey }, 'slot',
        raw === '' ? 'Sala sin posición' : 'Posición actualizada');
    };

    o.renderRoomWarehouse = function (id) {
      var wh = this.roomStatus && this.roomStatus.warehouse;
      if (!wh) return '';
      var cams = (wh.cameras || []).map(function (c) {
        return '<tr><td><b>' + F.escape(c.label || c.position) + '</b><div class="small muted">' + F.escape(c.position) + '</div></td>'
          + '<td>' + F.badge(c.enabled ? 'online' : 'offline', c.enabled ? 'Encendida' : 'Apagada') + '</td>'
          + '<td>' + F.badge(c.recording ? 'RECORDING' : (c.record_enabled ? 'SAVED' : 'DISCARDED'), c.recording ? 'Grabando' : (c.record_enabled ? 'Lista' : 'Sin grabar')) + '</td>'
          + '<td class="small">' + F.relative(c.last_motion_at) + '</td>'
          + '<td><div class="row-actions"><button class="btn btn-o btn-xs" @click="setRoomCamera(' + id + ',' + c.id + ',\'enabled\',' + (!c.enabled) + ')">' + (c.enabled ? 'Apagar' : 'Encender') + '</button> '
          + '<button class="btn btn-o btn-xs" @click="setRoomCamera(' + id + ',' + c.id + ',\'record_enabled\',' + (!c.record_enabled) + ')">' + (c.record_enabled ? 'No grabar' : 'Grabar') + '</button></div></td></tr>';
      });
      return '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Almacén</h3><p>' + F.escape(wh.state || 'IDLE') + ' · ' + (wh.cameras || []).length + ' cámaras</p></div><div class="card-body">'
        + this.v2Table(['Cámara', 'Estado', 'Grabación', 'Movimiento', ''], cams, 'Sin cámaras')
        + '<div class="row-actions" style="margin-top:8px"><a class="btn btn-o btn-sm" href="/almacen?room=' + id + '" target="_blank" rel="noopener">Ver almacén en directo</a>'
        + '<button class="btn btn-o btn-sm" @click="openRoomLock(' + id + ')">🔓 Abrir puerta remota</button></div>'
        + '</div></div>';
    };

    o.renderRoomFirmware = function (id) {
      var fw = this.roomStatus && this.roomStatus.firmware;
      if (!fw || !(fw.devices || []).length) return '';
      var releases = fw.releases || [];
      var rows = (fw.devices || []).map(function (d) {
        var op = d.operation;
        var active = op && !op.finished_at && ['WAITING', 'ACCEPTED', 'DOWNLOADING', 'APPLYING'].indexOf(op.status) >= 0;
        var variants = [];
        releases.forEach(function (r) {
          if (variants.indexOf(r.variant) < 0) variants.push(r.variant);
        });
        var variantBtns = variants.filter(function (v) { return v !== d.variant; }).map(function (v) {
          return '<button class="btn btn-o btn-xs" @click="updateRoomFirmware(' + id + ',' + d.device_id + ',\'' + F.escape(v) + '\')">' + F.escape(v) + '</button>';
        }).join(' ');
        return '<tr><td><b>' + F.escape(d.label || d.external_id) + '</b><div class="small muted">' + F.escape(d.external_id) + '</div></td>'
          + '<td>' + F.escape(d.variant || '—') + '<div class="small muted">' + F.escape(d.version || 'sin versión') + '</div></td>'
          + '<td>' + (d.ota_capable ? F.badge('online', 'OTA') : F.badge('unknown', 'Cable')) + '</td>'
          + '<td class="small">' + (op ? (F.escape(op.status) + (op.progress_pct != null ? ' · ' + op.progress_pct + '%' : '')) : '—') + '</td>'
          + '<td><div class="row-actions">'
          + '<button class="btn btn-o btn-xs" @click="updateRoomFirmware(' + id + ',' + d.device_id + ')" ' + (!d.ota_capable || active ? 'disabled' : '') + '>Actualizar</button> '
          + variantBtns
          + (active && op ? ' <button class="btn btn-d btn-xs" @click="cancelRoomFirmware(' + id + ',' + op.id + ')">Cancelar</button>' : '')
          + '</div></td></tr>';
      });
      return '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Firmware de la sala</h3><p>OTA por dispositivo ESP</p></div><div class="card-body">'
        + this.v2Table(['Dispositivo', 'Variante / versión', 'OTA', 'Operación', ''], rows, 'Sin dispositivos ESP')
        + '</div></div>';
    };

    o.renderRoomDrawer = function (d) {
      var r = d.room || {};
      var daily = d.daily || [];
      var sessions = (d.sessions || []).slice(0, 25).map(function (s) {
        return '<tr><td><b>' + F.escape(s.worker_name || '—') + '</b></td><td class="small">' + F.dateTime(s.entered_at) + '</td>'
          + '<td class="small">' + (s.exited_at ? F.dateTime(s.exited_at) : '<span class="badge badge-live"><i></i>Activo</span>') + '</td>'
          + '<td>' + F.duration(s.duration_minutes) + '</td></tr>';
      });
      var accesses = (d.accesses || []).slice(0, 25).map(function (a) {
        return '<tr><td class="small">' + F.dateTime(a.occurred_at) + '</td><td>' + F.escape(a.kind) + '</td><td>' + F.badge(a.result) + '</td><td class="small muted">' + F.escape(a.reason || '') + '</td></tr>';
      });
      var stays = (d.stays || []).slice(0, 15).map(function (s) {
        return '<tr><td>#' + s.id + '</td><td>' + F.badge(s.status) + '</td><td>' + F.duration(s.duracion_minutos) + '</td><td class="small">' + F.dateTime(s.reserved_at) + '</td><td class="small">' + (s.closed_at ? F.dateTime(s.closed_at) : '—') + '</td></tr>';
      });
      var occupations = (d.occupations || []).slice(0, 10).map(function (x) {
        return '<tr><td>' + F.badge(x.status, this.occupationStatusLabel(x.status)) + '</td>'
          + '<td class="small">' + F.dateTime(x.opened_at) + '</td>'
          + '<td class="small">' + (x.closed_at ? F.dateTime(x.closed_at) : '<span class="badge badge-live"><i></i>Abierta</span>') + '</td>'
          + '<td>' + (x.participants || 0) + ' pers.</td><td>' + (x.entries || 0) + ' entradas</td></tr>';
      }.bind(this));
      var unattended = ((d.unattended_activity && d.unattended_activity.rows) || []).slice(0, 20).map(function (u) {
        var ctx = u.open_occupation_id ? ('Ocupación #' + u.open_occupation_id + ' abierta') : 'Sin ocupación abierta';
        return '<tr><td class="small" style="white-space:nowrap">' + F.dateTime(u.occurred_at) + '</td>'
          + '<td>' + this.unattendedBadge(u.level, u.reason) + '</td>'
          + '<td class="small">' + (u.closed_at ? F.dateTime(u.closed_at) : '<span class="muted">sin cierre</span>') + '</td>'
          + '<td class="small">' + (u.presence_count || 0) + ' evento(s) · ' + F.duration(Math.round((u.presence_seconds || 0) / 60)) + '</td>'
          + '<td class="small muted">' + F.escape(ctx) + '</td>'
          + '<td>' + this.unattendedReasonCell(u.reason) + '</td></tr>';
      }.bind(this));
      var unattendedSum = (d.unattended_activity && d.unattended_activity.summary) || {};
      var visits = (d.visits || []).slice(0, 15).map(function (v) {
        return '<tr><td>#' + v.id + '</td><td>' + F.escape(v.entry_trigger) + '</td><td>' + F.badge(v.outcome) + '</td><td class="small">' + F.dateTime(v.created_at) + '</td></tr>';
      });
      var anomalies = (d.anomalies || []).slice(0, 15).map(function (a) {
        return '<tr><td>#' + a.id + '</td><td>' + F.escape(a.anomaly_type) + '</td><td>' + F.badge(a.severity) + '</td><td>' + F.badge(a.status) + '</td><td class="small">' + F.dateTime(a.detected_at) + '</td></tr>';
      });
      var devices = (d.devices || []).map(function (x) {
        var online = x.online_state === 1 ? 'online' : (x.online_state === 0 ? 'offline' : 'unknown');
        return '<tr><td><b>' + F.escape(x.label || x.kind) + '</b><div class="small muted">' + F.escape(x.external_id) + '</div></td>'
          + '<td>' + F.escape(x.kind) + '</td><td>' + F.badge(online) + '</td><td>' + (x.battery_pct != null ? x.battery_pct + '%' : '—') + '</td>'
          + '<td class="small">' + F.escape(x.transport || '—') + '</td><td class="small">' + F.escape(x.firmware_version || '—') + '</td></tr>';
      });
      return this.renderRoomRemoteCard(r.id)
        + this.renderRoomAssignmentCard(r.id)
        + '<div class="kpi-grid">'
        + this.v2Kpi('Estado', F.statusMeta(r.status)[0], r.pack_name || 'Sin pack', F.statusMeta(r.status)[1], '🚪')
        + this.v2Kpi('Sesiones', (d.sessions || []).length, 'en el periodo', '#2563eb', '👤')
        + this.v2Kpi('Accesos', (d.accesses || []).length, 'en el periodo', '#0ea5e9', '📷')
        + this.v2Kpi('Anomalías', (d.anomalies || []).length, 'detectadas', '#dc2626', '⚠️')
        + '</div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Actividad diaria</h3></div><div class="card-body">'
        + C.bars(daily.map(function (x) { return x.label; }), [
          { name: 'Sesiones', values: daily.map(function (x) { return x.value.sessions; }), color: '#2563eb' },
          { name: 'Accesos', values: daily.map(function (x) { return x.value.accesses; }), color: '#0ea5e9' }
        ], { height: 190 })
        + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Sesiones de trabajadores</h3></div><div class="card-body">'
        + this.v2Table(['Trabajador', 'Entrada', 'Salida', 'Duración'], sessions, 'Sin sesiones') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Accesos</h3></div><div class="card-body">'
        + this.v2Table(['Fecha', 'Tipo', 'Resultado', 'Motivo'], accesses, 'Sin accesos') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Actividad sin estancia</h3><p>'
        + (unattendedSum.total ? (unattendedSum.total + ' apertura(s) · ' + (unattendedSum.review || 0) + ' a revisar') : 'Aperturas de puerta sin estancia vigente')
        + '</p></div><div class="card-body">'
        + this.v2Table(['Fecha', 'Nivel', 'Cierre', 'Presencia', 'Contexto', 'Motivo'], unattended, 'Sin aperturas fuera de estancia en el periodo')
        + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Ocupaciones físicas</h3><p>Episodios de uso de la sala</p></div><div class="card-body">'
        + this.v2Table(['Estado', 'Inicio', 'Fin', 'Participantes', 'Entradas'], occupations, 'Sin ocupaciones en el periodo')
        + '<div class="row-actions is-mobile" style="margin-top:8px"><button class="btn btn-o btn-sm" @click="openRoomOccupations(' + r.id + ')">Ver todas con vídeos</button></div></div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Estancias</h3></div><div class="card-body">'
        + this.v2Table(['ID', 'Estado', 'Duración', 'Reservada', 'Cerrada'], stays, 'Sin estancias') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Visitas de almacén</h3></div><div class="card-body">'
        + this.v2Table(['ID', 'Disparador', 'Resultado', 'Fecha'], visits, 'Sin visitas') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Anomalías</h3></div><div class="card-body">'
        + this.v2Table(['ID', 'Tipo', 'Severidad', 'Estado', 'Detectada'], anomalies, 'Sin anomalías') + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Dispositivos</h3></div><div class="card-body">'
        + this.v2Table(['Dispositivo', 'Tipo', 'Conexión', 'Batería', 'Transporte', 'Firmware'], devices, 'Sin dispositivos') + '</div></div>'
        + this.renderRoomWarehouse(r.id)
        + this.renderRoomHotelCameras(r.id)
        + this.renderRoomFirmware(r.id);
    };

    /* ═══════════════════════════════════════════════════════════════
       ESTANCIAS / QR / DEUDAS
       ═══════════════════════════════════════════════════════════════ */
    o.loadOccupationsV2 = async function () {
      var f = this.occupationFilters || {};
      var params = ['days=' + this.analyticsDays];
      if (f.kind) params.push('kind=' + encodeURIComponent(f.kind));
      if (f.status) params.push('status=' + encodeURIComponent(f.status));
      if (f.room_id) params.push('room_id=' + encodeURIComponent(f.room_id));
      if (f.q) params.push('q=' + encodeURIComponent(f.q));
      try { this.occupations = await this.api('/api/v1/analytics/occupations?' + params.join('&')); }
      catch (e) { this.occupations = null; }
    };

    o.stayPageV2 = function () {
      var d = this.occupations;
      var f = this.occupationFilters || {};
      var items = d ? (d.items || []) : [];
      var s = d ? (d.summary || {}) : {};
      var roomOpts = '<option value="">Todas las salas</option>' + (this.rooms || []).map(function (r) {
        return '<option value="' + r.id + '"' + (String(f.room_id) === String(r.id) ? ' selected' : '') + '>' + F.escape(r.code) + '</option>';
      }).join('');
      var rows = items.map(function (o) {
        var kindBadge = '<span class="entity-chip">' + (o.kind === 'worker' ? '👤 Empleado' : '🎫 Huésped') + '</span>';
        var person = o.kind === 'worker' ? F.escape(o.worker_name || '—') : '<span class="muted">Huésped</span>';
        var reserved = o.kind === 'worker' ? '<span class="muted">No aplica</span>' : F.duration(o.reserved_minutes);
        var real = o.real_minutes == null ? '<span class="muted">—</span>' : F.duration(o.real_minutes);
        var exitCell;
        if (o.kind === 'worker') {
          if (o.exit_confidence === 'OPEN') {
            exitCell = '<span class="badge badge-live"><i></i>Dentro</span>';
          } else if (o.exit_confidence === 'INFERRED') {
            exitCell = (o.exited_at ? F.dateTime(o.exited_at) : '—') + '<div class="small muted">inferida · siguiente acceso</div>';
          } else {
            exitCell = (o.exited_at ? F.dateTime(o.exited_at) : '—') + '<div class="small muted">confirmada · sensor</div>';
          }
        } else {
          exitCell = o.exited_at ? F.dateTime(o.exited_at) : (o.status === 'INSIDE' ? '<span class="badge badge-live"><i></i>Dentro</span>' : '—');
        }
        var personCell = person + (o.kind === 'worker' && o.attempt_count ? '<div class="small muted">' + o.attempt_count + ' intento(s)</div>' : '');
        return '<tr><td>' + kindBadge + '<div class="small muted">#' + o.id + '</div></td>'
          + '<td><button class="link-cell" @click="openRoomDrawer(' + o.room_id + ')"><strong>' + F.escape(o.room_code || '—') + '</strong></button>'
          + '<div class="small muted">' + F.escape(o.room_type || '') + '</div></td>'
          + '<td>' + personCell + '</td>'
          + '<td>' + F.badge(o.status, AI.stateLabel(o.status)) + '</td>'
          + '<td><span class="entity-chip">' + F.escape(this.accessMediumLabel(o.access_medium)) + '</span></td>'
          + '<td><div class="duration-pair"><span>Reservada: ' + reserved + '</span><small>Real: ' + real + '</small></div></td>'
          + '<td class="small">' + F.dateTime(o.entered_at || o.reserved_at) + '</td>'
          + '<td class="small">' + exitCell + '</td>'
          + '<td><div class="row-actions"><button class="btn btn-o btn-sm" @click="openOccupationDrawer(\'' + o.kind + '\',' + o.id + ')">Expediente</button>'
          + (o.kind === 'stay' && o.status !== 'CLOSED' && o.status !== 'CANCELED' ? ' <button class="btn btn-o btn-sm" @click="closeStayV2(' + o.id + ')">Cerrar</button>' : '')
          + '</div></td></tr>';
      }.bind(this)).join('');

      return '<div class="ph"><div><h1>Estancias</h1><p>Huéspedes y empleados · duración reservada vs real · últimos ' + this.analyticsDays + ' días</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Ocupaciones', F.number(s.total || 0), 'en el periodo', '#2563eb', '⏱️')
        + this.v2Kpi('Huéspedes', F.number(s.stays || 0), 'estancias', '#0ea5e9', '🎫')
        + this.v2Kpi('Empleados', F.number(s.workers || 0), 'sesiones', '#7c3aed', '👤')
        + this.v2Kpi('Excedidas', F.number(s.overstay || 0), 'revisar', '#dc2626', '⚠️')
        + '</div>'
        + '<div class="fbar">'
        + '<input class="grow" type="search" placeholder="Buscar sala o empleado…" x-model="occupationFilters.q" @keydown.enter="loadOccupationsV2()">'
        + '<select x-model="occupationFilters.kind" @change="loadOccupationsV2()"><option value="">Todos los tipos</option><option value="stay">Huéspedes</option><option value="worker">Empleados</option></select>'
        + '<select x-model="occupationFilters.status" @change="loadOccupationsV2()"><option value="">Todos los estados</option><option value="RESERVED">Reservada</option><option value="OCCUPIED">Ocupada</option><option value="OVERSTAY">Excedida</option><option value="EXITED">Salida</option><option value="CLOSED">Cerrada</option><option value="CANCELED">Cancelada</option><option value="INSIDE">Dentro (empleado)</option><option value="OUTSIDE">Fuera (empleado)</option></select>'
        + '<select x-model="occupationFilters.room_id" @change="loadOccupationsV2()">' + roomOpts + '</select>'
        + '<button class="btn btn-o" @click="loadOccupationsV2()">Aplicar</button>'
        + '<button class="btn btn-o" @click="occupationFilters={kind:\'\',status:\'\',room_id:\'\',q:\'\'};loadOccupationsV2()">Limpiar</button>'
        + '</div>'
        + this.v2Table(['Ocupación', 'Sala', 'Persona', 'Estado', 'Acceso', 'Duración', 'Entrada', 'Salida', ''], rows, 'Sin ocupaciones en el periodo');
    };

    o.closeStayV2 = function (id) {
      var that = this;
      var occ = ((this.occupations && this.occupations.items) || []).find(function (x) { return x.kind === 'stay' && x.id === id; });
      var label = occ ? ('la estancia #' + id + ' de la sala ' + occ.room_code) : ('la estancia #' + id);
      if (!confirm('¿Cerrar ' + label + '?')) return;
      var key = 'stay-close-' + id + '-' + Date.now();
      this.api('/api/v1/stays/' + id + '/close', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Idempotency-Key': key },
        body: JSON.stringify({ reason: 'checkout' })
      }).then(function () { that.loadOccupationsV2(); that.toastOk('Estancia cerrada'); })
        .catch(function (e) { that.toastErr(e.message); });
    };

    o.openOccupationDrawer = async function (kind, id) {
      this.setHash('st', kind === 'stay' ? { stay: id } : { occ: kind + ':' + id });
      this.drawer = { show: true, title: kind === 'worker' ? 'Sesión de empleado' : 'Estancia', subtitle: 'Cargando…', content: '<div class="skeleton skeleton-card"></div>', footer: '' };
      try {
        var d = await this.api('/api/v1/analytics/occupations/' + encodeURIComponent(kind) + '/' + id + '?days=' + this.analyticsDays);
        var o = d.occupation || {};
        this.drawer.title = kind === 'worker'
          ? ((o.worker_name || 'Empleado') + ' · ' + (o.room_code || ''))
          : ('Estancia #' + id + ' · ' + (o.room_code || ''));
        this.drawer.subtitle = (o.room_type || '') + ' · ' + AI.stateLabel(o.status || '');
        this.drawer.content = this.renderOccupationDrawer(d);
        this.drawer.footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
          + '<button class="btn btn-o" @click="openRoomDrawer(' + (o.room_id || 0) + ')">Ver sala</button>';
      } catch (e) {
        this.drawer.content = '<div class="empty"><h2>No se pudo cargar</h2><p>' + F.escape(e.message) + '</p></div>';
      }
    };

    o.renderOccupationDrawer = function (d) {
      var o = d.occupation || {};
      var tl = (d.timeline || []).map(function (t) {
        return '<li><span class="tl-dot"></span><div class="tl-body"><strong>' + F.escape(t.label || '—') + '</strong>'
          + '<small>' + F.dateTime(t.at) + (t.detail ? ' · ' + F.escape(t.detail) : '') + '</small></div></li>';
      }).join('');
      var qr = (d.qr || []).map(function (q) {
        return '<tr><td class="mono small">' + F.escape(String(q.jti || '').slice(0, 14)) + '…</td>'
          + '<td>' + F.badge(q.revoked_at ? 'REVOKED' : (q.expires_at && F.toDate(q.expires_at) < new Date() ? 'EXPIRED' : (q.first_used_at ? 'ACTIVE' : 'PENDING')), q.first_used_at ? 'En uso' : 'Emitido') + '</td>'
          + '<td class="small">' + F.dateTime(q.issued_at) + '</td><td class="small">'
          + ((q.valid_until || q.expires_at) ? F.dateTime(q.valid_until || q.expires_at) : 'Sin caducidad')
          + '</td></tr>';
      });
      var debts = (d.debts || []).map(function (x) {
        return '<tr><td>#' + x.id + '</td><td>' + x.exceso_minutos + ' min</td><td>' + F.badge(x.status, AI.stateLabel(x.status)) + '</td><td class="small">' + F.dateTime(x.created_at) + '</td></tr>';
      });
      var anomalies = (d.anomalies || []).map(function (x) {
        return '<tr><td>#' + x.id + '</td><td>' + AI.cell(x.anomaly_type) + '</td><td>' + F.badge(x.severity, AI.severityLabel(x.severity)) + '</td><td>' + F.badge(x.status, AI.stateLabel(x.status)) + '</td></tr>';
      });
      var keys = (d.keys || []).map(function (x) {
        return '<tr><td class="small">' + F.dateTime(x.occurred_at) + '</td><td>' + F.escape(x.credential_type || '—') + '</td><td>' + F.badge(x.result) + '</td><td class="small muted">' + F.escape(x.reason || '') + '</td></tr>';
      });
      var visits = (d.visits || []).map(function (x) {
        return '<tr><td><button class="link-cell" @click="openWarehouseVisit(' + x.id + ')">#' + x.id + '</button></td><td>' + F.escape(x.entry_trigger) + '</td><td>' + F.badge(x.outcome, AI.stateLabel(x.outcome)) + '</td><td class="small">' + F.dateTime(x.created_at) + '</td></tr>';
      });
      var reserved = o.reserved_minutes == null ? 'No aplica' : F.duration(o.reserved_minutes);
      var real = o.real_minutes == null ? '—' : F.duration(o.real_minutes);
      return '<div class="kpi-grid">'
        + this.v2Kpi('Estado', AI.stateLabel(o.status || ''), o.room_code || '', '#2563eb', '🚪')
        + this.v2Kpi('Duración reservada', reserved, o.kind === 'worker' ? 'sesión de empleado' : 'contratada', '#0ea5e9', '🗓️')
        + this.v2Kpi('Duración real', real, o.first_entry_at || o.entered_at ? 'desde la entrada' : 'sin entrada', '#d97706', '⏱️')
        + this.v2Kpi('Acceso', this.accessMediumLabel(o.access_medium || (d.kind === 'stay' ? 'QR_STAY' : 'UNKNOWN')), 'medio registrado', '#7c3aed', '🔑')
        + '</div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Cronología</h3><p>Más reciente primero</p></div><div class="card-body">'
        + (tl ? '<ul class="timeline">' + tl + '</ul>' : '<p class="muted small">Sin eventos registrados.</p>') + '</div></div>'
        + (qr.length ? '<div class="card" style="margin-top:12px"><div class="card-head"><h3>QR de la estancia</h3></div><div class="card-body">' + this.v2Table(['JTI', 'Estado', 'Emitido', 'Válido hasta'], qr, '') + '</div></div>' : '')
        + (debts.length ? '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Deudas</h3></div><div class="card-body">' + this.v2Table(['ID', 'Exceso', 'Estado', 'Creada'], debts, '') + '</div></div>' : '')
        + (anomalies.length ? '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Anomalías</h3></div><div class="card-body">' + this.v2Table(['ID', 'Tipo', 'Severidad', 'Estado'], anomalies, '') + '</div></div>' : '')
        + (keys.length ? '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Accesos con llave</h3></div><div class="card-body">' + this.v2Table(['Fecha', 'Credencial', 'Resultado', 'Motivo'], keys, '') + '</div></div>' : '')
        + (visits.length ? '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Visitas de almacén</h3></div><div class="card-body">' + this.v2Table(['Visita', 'Disparador', 'Resultado', 'Fecha'], visits, '') + '</div></div>' : '');
    };

    o.qrState = function (q) {
      var now = new Date();
      var valid = q.valid_until ? F.toDate(q.valid_until) : null;
      var arrival = q.expires_at ? F.toDate(q.expires_at) : null;
      if (q.revoked_at) return { status: 'REVOKED', label: 'Revocado' };
      if (valid && valid < now) return { status: 'EXPIRED', label: 'Caducado' };
      if (!q.first_used_at && arrival && arrival < now) return { status: 'EXPIRED', label: 'Caducado para llegada' };
      if (q.first_used_at) return { status: 'ACTIVE', label: 'En uso' };
      return { status: 'RESERVED', label: 'Emitido · sin usar' };
    };

    o.qrPageV2 = function () {
      var qrs = this.qrs || [];
      var rows = qrs.map(function (q) {
        var st = this.qrState(q);
        return '<tr><td class="mono small">' + F.escape(String(q.jti || '').slice(0, 18)) + '…</td>'
          + '<td><button class="link-cell" @click="openRoomDrawer(' + q.room_id + ')"><strong>' + F.escape(q.room_code || ('#' + q.room_id)) + '</strong></button></td>'
          + '<td>' + (q.stay_id ? '<button class="link-cell" @click="openOccupationDrawer(\'stay\',' + q.stay_id + ')">#' + q.stay_id + '</button>' : '<span class="muted">—</span>') + '</td>'
          + '<td>' + F.badge(st.status, st.label) + '</td><td class="small">' + F.dateTime(q.issued_at) + '</td>'
          + '<td class="small">' + ((q.valid_until || q.expires_at) ? F.dateTime(q.valid_until || q.expires_at) : 'Sin caducidad') + '</td>'
          + '<td><button class="btn btn-o btn-sm" @click="openOccupationDrawer(\'stay\',' + (q.stay_id || 0) + ')" ' + (q.stay_id ? '' : 'disabled') + '>Ver estancia</button></td></tr>';
      }.bind(this));
      var active = qrs.filter(function (q) {
        var st = this.qrState(q);
        return st.status === 'ACTIVE' || st.status === 'RESERVED';
      }.bind(this)).length;
      return '<div class="ph"><div><h1>QRs</h1><p>' + qrs.length + ' credenciales emitidas</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', qrs.length, 'emitidos', '#2563eb', '🎫')
        + this.v2Kpi('Utilizables', active, 'no caducados ni revocados', '#16a34a', '🟢')
        + this.v2Kpi('En uso', qrs.filter(function (q) { return !!q.first_used_at && !q.revoked_at; }).length, 'primer uso registrado', '#0ea5e9', '✅')
        + this.v2Kpi('Revocados', qrs.filter(function (q) { return !!q.revoked_at; }).length, 'invalidados', '#dc2626', '⛔')
        + '</div>'
        + '<div class="fbar"><select @change="setQrFilter(\'room_id\',$event.target.value)">' + this.roomFilterOptions((this.qrFilters || {}).room_id) + '</select>'
        + '<select @change="setQrFilter(\'status\',$event.target.value)"><option value="">Todos los estados</option>'
        + '<option value="active"' + ((this.qrFilters || {}).status === 'active' ? ' selected' : '') + '>Utilizables</option>'
        + '<option value="consumed"' + ((this.qrFilters || {}).status === 'consumed' ? ' selected' : '') + '>Consumidos</option>'
        + '<option value="revoked"' + ((this.qrFilters || {}).status === 'revoked' ? ' selected' : '') + '>Revocados</option>'
        + '<option value="expired"' + ((this.qrFilters || {}).status === 'expired' ? ' selected' : '') + '>Caducados</option></select>'
        + '<input type="search" placeholder="Buscar JTI…" x-model="qrFilters.q" @keydown.enter="loadQrs()">'
        + '<button class="btn btn-o" @click="loadQrs()">Aplicar</button>'
        + '<button class="btn btn-o" @click="clearQrFilters()">Limpiar</button>'
        + '<span class="small muted">Máx. 200 resultados</span></div>'
        + this.v2Table(['JTI', 'Sala', 'Estancia', 'Estado', 'Emitido', 'Válido hasta', ''], rows, 'Sin QRs');
    };

    o.debtPageV2 = function () {
      var debts = this.debts || [];
      var labels = {
        PENDING_SYNC: 'Pendiente de envío',
        SYNCING: 'Enviando',
        SYNCED: 'Sincronizada',
        FAILED: 'Error de sincronización'
      };
      var retryable = function (st) { return st === 'PENDING_SYNC' || st === 'FAILED'; };
      var rows = debts.map(function (d) {
        return '<tr><td>#' + d.id + '</td>'
          + '<td>' + (d.stay_id ? '<button class="link-cell" @click="openOccupationDrawer(\'stay\',' + d.stay_id + ')">#' + d.stay_id + '</button>' : '<span class="muted">—</span>') + '</td>'
          + '<td><button class="link-cell" @click="openRoomDrawer(' + d.room_id + ')"><strong>' + F.escape(this.roomCodeById(d.room_id)) + '</strong></button></td>'
          + '<td><b>' + (d.exceso_minutos || 0) + ' min</b></td><td>' + (d.amount_eur_snapshot != null ? Number(d.amount_eur_snapshot).toFixed(2) + ' €' : '—') + '</td>'
          + '<td>' + F.badge(d.status, labels[d.status] || d.status) + '</td><td>' + (d.attempts || 0) + '</td>'
          + '<td class="small">' + F.dateTime(d.created_at) + (d.last_error ? '<div class="form-error">' + F.escape(d.last_error) + '</div>' : '') + '</td>'
          + '<td><div class="row-actions">' + (retryable(d.status)
            ? '<button class="btn btn-o btn-sm" @click="resyncDebt(' + d.id + ')">Reintentar</button>'
            : '<span class="muted small">No requiere acción</span>') + '</div></td></tr>';
      }.bind(this)).join('');
      var pending = debts.filter(function (d) { return d.status === 'PENDING_SYNC' || d.status === 'SYNCING'; }).length;
      return '<div class="ph"><div><h1>Deudas</h1><p>' + debts.length + ' registros de exceso</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', debts.length, 'deudas', '#2563eb', '💰')
        + this.v2Kpi('Pendientes', pending, 'de envío', '#d97706', '🟡')
        + this.v2Kpi('Sincronizadas', debts.filter(function (d) { return d.status === 'SYNCED'; }).length, 'en VB6', '#16a34a', '✅')
        + this.v2Kpi('Con error', debts.filter(function (d) { return d.status === 'FAILED'; }).length, 'revisar', '#dc2626', '⛔')
        + '</div>'
        + '<div class="fbar"><select @change="setDebtFilter(\'room_id\',$event.target.value)">' + this.roomFilterOptions((this.debtFilters || {}).room_id) + '</select>'
        + '<select @change="setDebtFilter(\'status\',$event.target.value)"><option value="">Todos los estados</option>'
        + Object.keys(labels).map(function (st) {
          return '<option value="' + st + '"' + ((this.debtFilters || {}).status === st ? ' selected' : '') + '>' + F.escape(labels[st]) + '</option>';
        }.bind(this)).join('')
        + '</select>'
        + '<input type="datetime-local" title="Desde" @change="setDebtFilter(\'from\',$event.target.value)" value="' + F.escape(this.dtLocalValue((this.debtFilters || {}).from)) + '">'
        + '<input type="datetime-local" title="Hasta" @change="setDebtFilter(\'to\',$event.target.value)" value="' + F.escape(this.dtLocalValue((this.debtFilters || {}).to)) + '">'
        + '<button class="btn btn-o" @click="clearDebtFilters()">Limpiar</button>'
        + '<span class="small muted">Máx. 200 resultados</span></div>'
        + this.v2Table(['ID', 'Estancia', 'Sala', 'Exceso', 'Importe', 'Estado', 'Intentos', 'Creada', ''], rows, 'Sin deudas');
    };

    o.resyncDebt = function (id) {
      var that = this;
      this.api('/api/v1/debts/' + id + '/resync', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' })
        .then(function () { that.loadDebts(); that.toastOk('Deuda reencolada'); })
        .catch(function (e) { that.toastErr(e.message); });
    };

    o.copyText = function (text) {
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { }, function () { });
      this.toastOk('Copiado');
    };

    o.exportCsv = function () {
      var table = document.querySelector('.drawer .table-wrap table') || document.querySelector('.main table');
      if (!table) { this.toastErr('No hay tabla para exportar'); return; }
      var lines = [];
      table.querySelectorAll('tr').forEach(function (tr) {
        var cols = Array.prototype.slice.call(tr.querySelectorAll('th,td')).map(function (c) {
          return '"' + String(c.innerText || '').replace(/"/g, '""').replace(/\s+/g, ' ').trim() + '"';
        });
        if (cols.length) lines.push(cols.join(','));
      });
      if (!lines.length) { this.toastErr('La tabla está vacía'); return; }
      var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'panel-' + this.p + '-' + new Date().toISOString().slice(0, 10) + '.csv';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1500);
      this.toastOk('CSV exportado');
    };

    o.exportChartPng = function () {
      var svg = document.querySelector('.drawer svg.chart') || document.querySelector('.main svg.chart');
      if (!svg) { this.toastErr('No hay gráfica para exportar'); return; }
      var xml = new XMLSerializer().serializeToString(svg);
      var b64 = btoa(unescape(encodeURIComponent(xml)));
      var img = new Image();
      var that = this;
      img.onload = function () {
        var canvas = document.createElement('canvas');
        canvas.width = (img.width || 640) * 2;
        canvas.height = (img.height || 220) * 2;
        var ctx = canvas.getContext('2d');
        ctx.scale(2, 2);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0);
        var a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = 'grafica-' + that.p + '-' + Date.now() + '.png';
        document.body.appendChild(a); a.click(); a.remove();
        that.toastOk('PNG exportado');
      };
      img.onerror = function () { that.toastErr('No se pudo generar el PNG'); };
      img.src = 'data:image/svg+xml;base64,' + b64;
    };

    /* ═══════════════════════════════════════════════════════════════
       LLAVES / NFC
       ═══════════════════════════════════════════════════════════════ */
    o.keysPageV2 = function () {
      var keys = this.accessKeys || [];
      var ka = this.keysAnalytics;
      var rows = keys.map(function (k) {
        return '<tr><td><b>' + F.escape(k.label) + '</b><div class="small muted">' + F.escape(this.keyOwner(k)) + '</div></td>'
          + '<td>' + (k.key_type === 'QR' ? '🎫 QR' : '💳 NFC') + '</td><td>' + F.escape(this.keyPerms(k)) + '</td>'
          + '<td class="small">' + F.dateTime(k.valid_until) + '</td><td>' + this.keyStatusBadge(k) + '</td>'
          + '<td style="white-space:nowrap"><button class="btn btn-o btn-sm" @click="openKeyDetail(' + k.id + ')">Ver</button> '
          + '<button class="btn btn-o btn-sm" @click="openKeyForm(' + k.id + ')" ' + (k.status !== 'ACTIVE' ? 'disabled' : '') + '>Editar</button> '
          + '<button class="btn btn-d btn-sm" @click="revokeKey(' + k.id + ')" ' + (k.status !== 'ACTIVE' ? 'disabled' : '') + '>Revocar</button></td></tr>';
      }.bind(this)).join('');
      return '<div class="ph"><div><h1>Llaves</h1><p>' + keys.length + ' llaves QR y fichas NFC</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openKeyForm()">+ Nueva llave</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', ka ? ka.counts.total : keys.length, 'llaves', '#2563eb', '🔑')
        + this.v2Kpi('Activas', ka ? ka.counts.active : keys.filter(function (k) { return (k.effective_status || k.status) === 'ACTIVE'; }).length, 'vigentes', '#16a34a', '🟢')
        + this.v2Kpi('Caducadas', ka ? ka.counts.expired : 0, 'revisar', '#d97706', '🟡')
        + this.v2Kpi('Revocadas', ka ? ka.counts.revoked : 0, 'anuladas', '#dc2626', '⛔')
        + '</div>'
        + this.v2Card('Uso de llaves', 'Top por accesos', ka ? this.v2Rank((ka.top_keys || []).map(function (k) { return { id: k.id, label: k.label, uses: k.uses }; }), 'label', 'uses') : '<div class="skeleton skeleton-card"></div>')
        + '<div class="fbar" style="margin-top:16px">'
        + '<input class="grow" type="search" placeholder="Buscar etiqueta, titular, ficha…" @keydown.enter="setKeyFilter(\'q\',$event.target.value)">'
        + '<select @change="setKeyFilter(\'key_type\',$event.target.value)"><option value="">Todos los tipos</option>'
        + '<option value="QR"' + (this.keyFilters.key_type === 'QR' ? ' selected' : '') + '>🎫 QR</option>'
        + '<option value="NFC"' + (this.keyFilters.key_type === 'NFC' ? ' selected' : '') + '>💳 Ficha NFC</option></select>'
        + '<select @change="setKeyFilter(\'worker_id\',$event.target.value)"><option value="">Todos los trabajadores</option>'
        + (this.workers || []).map(function (w) {
          return '<option value="' + w.id + '"' + (String(this.keyFilters.worker_id) === String(w.id) ? ' selected' : '') + '>' + F.escape(w.name) + '</option>';
        }.bind(this)).join('') + '</select>'
        + '<select @change="setKeyFilter(\'status\',$event.target.value)"><option value="">Todos los estados</option>'
        + '<option value="ACTIVE"' + (this.keyFilters.status === 'ACTIVE' ? ' selected' : '') + '>Activas</option>'
        + '<option value="EXPIRED"' + (this.keyFilters.status === 'EXPIRED' ? ' selected' : '') + '>Caducadas</option>'
        + '<option value="REVOKED"' + (this.keyFilters.status === 'REVOKED' ? ' selected' : '') + '>Revocadas</option></select>'
        + '<button class="btn btn-o" @click="clearKeyFilters()">Limpiar</button></div>'
        + this.v2Table(['Etiqueta', 'Tipo', 'Permisos', 'Validez', 'Estado', ''], rows, 'Sin llaves');
    };

    o.nfcPageV2 = function () {
      var cards = this.nfcCards || [];
      var rows = cards.map(function (c) {
        var st = { AVAILABLE: ['Disponible', 'ACTIVE'], ASSIGNED: ['Asignada', 'OCCUPIED'], DISABLED: ['Desactivada', 'DISABLED'] }[c.status] || [c.status, 'DISABLED'];
        return '<tr><td class="mono"><b>' + F.escape(c.number) + '</b></td><td class="mono">' + F.escape(c.code_masked || '—') + '</td>'
          + '<td>' + F.badge(st[1], st[0]) + '</td><td>' + F.escape(c.current_key_label || '—') + '</td>'
          + '<td class="small muted">' + F.escape(c.notes || '') + '</td>'
          + '<td><button class="btn btn-o btn-sm" @click="openNfcForm(' + c.id + ')" ' + (c.status === 'ASSIGNED' ? 'disabled' : '') + '>Editar</button> '
          + '<button class="btn btn-d btn-sm" @click="disableNfcCard(' + c.id + ')" ' + (c.status !== 'AVAILABLE' ? 'disabled' : '') + '>Desactivar</button></td></tr>';
      });
      return '<div class="ph"><div><h1>Fichas NFC</h1><p>' + cards.length + ' fichas registradas</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openNfcForm()">+ Nueva ficha</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', cards.length, 'fichas', '#2563eb', '💳')
        + this.v2Kpi('Disponibles', cards.filter(function (c) { return c.status === 'AVAILABLE'; }).length, 'sin asignar', '#16a34a', '🟢')
        + this.v2Kpi('Asignadas', cards.filter(function (c) { return c.status === 'ASSIGNED'; }).length, 'en uso', '#0ea5e9', '🔗')
        + this.v2Kpi('Desactivadas', cards.filter(function (c) { return c.status === 'DISABLED'; }).length, 'fuera de servicio', '#64748b', '⛔')
        + '</div>'
        + '<div class="fbar"><input class="grow" type="search" placeholder="Buscar número, código, llave o notas…" x-model="nfcFilter.q" @keydown.enter="loadNfcCards()">'
        + '<select @change="setNfcFilter(\'status\',$event.target.value)"><option value="">Todos los estados</option>'
        + '<option value="AVAILABLE"' + (this.nfcFilter.status === 'AVAILABLE' ? ' selected' : '') + '>Disponibles</option>'
        + '<option value="ASSIGNED"' + (this.nfcFilter.status === 'ASSIGNED' ? ' selected' : '') + '>Asignadas</option>'
        + '<option value="DISABLED"' + (this.nfcFilter.status === 'DISABLED' ? ' selected' : '') + '>Desactivadas</option></select>'
        + '<button class="btn btn-o" @click="loadNfcCards()">Aplicar</button>'
        + '<button class="btn btn-o" @click="nfcFilter={status:\'\',q:\'\'};loadNfcCards()">Limpiar</button></div>'
        + this.v2Table(['Número', 'Código', 'Estado', 'Llave', 'Notas', ''], rows, 'Sin fichas');
    };

    /* ═══════════════════════════════════════════════════════════════
       ACCESOS
       ═══════════════════════════════════════════════════════════════ */
    o.accessesPageV2 = function () {
      var a = this.accessAnalytics;
      var f = this.accessFilters || {};
      var filtered = !!(f.worker_id || f.key_id || f.result || f.room_id || f.type || f.from || f.to);
      var source = a ? (a.recent || []) : (this.keyAccesses || []);
      var rows = source.map(function (e) {
        return '<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td>'
          + '<td>' + (e.room_code ? '<button class="link-cell" @click="openRoomDrawer(' + e.room_id + ')">' + F.escape(e.room_code) + '</button>' : '—') + '</td>'
          + '<td>' + F.escape(this.accessTypeLabel(e.type || e.credential_type)) + '</td>'
          + '<td>' + (e.worker_id ? '<button class="link-cell" @click="openWorkerDrawer(' + e.worker_id + ')">' + F.escape(e.worker_name || ('#' + e.worker_id)) + '</button>' : (e.owner_type === 'ROLE' ? 'Rol compartido' : '<span class="muted">—</span>')) + '</td>'
          + '<td>' + (e.key_label ? F.escape(e.key_label) : '<span class="muted">—</span>') + '</td>'
          + '<td>' + F.badge(e.result) + '</td><td class="small muted">' + F.escape(e.reason || '') + '</td></tr>';
      }.bind(this)).join('');
      var s = a ? a.summary : null;
      var workerOpts = '<option value="">Todos los trabajadores</option>' + (this.workers || []).map(function (w) {
        return '<option value="' + w.id + '"' + (String(f.worker_id) === String(w.id) ? ' selected' : '') + '>' + F.escape(w.name) + '</option>';
      }).join('');
      return '<div class="ph"><div><h1>Accesos</h1><p>Intentos concedidos y denegados' + (filtered ? ' · filtros activos' : '') + '</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', s ? F.number(s.total) : (this.keyAccesses || []).length, 'intentos', '#2563eb', '📜')
        + this.v2Kpi('Concedidos', s ? F.number(s.ok) : '—', s ? F.pct(s.success_rate) : '', '#16a34a', '✅')
        + this.v2Kpi('Denegados', s ? F.number(s.fail) : '—', 'revisar', '#dc2626', '⛔')
        + this.v2Kpi('Tasa de éxito', s ? F.pct(s.success_rate) : '—', 'global', '#0ea5e9', '📈')
        + '</div>'
        + (a && a.series && !filtered ? this.v2Card('Evolución', 'Accesos y llaves', C.bars(a.series.map(function (x) { return x.label; }), [
          { name: 'Accesos', values: a.series.map(function (x) { return x.accesses; }), color: '#2563eb' },
          { name: 'Llaves', values: a.series.map(function (x) { return x.keys; }), color: '#0d9488' }
        ], { height: 220 })) : '')
        + '<div class="fbar" style="margin-top:16px">'
        + '<select @change="setAccessFilterV2(\'room_id\',$event.target.value)">' + this.roomFilterOptions(f.room_id) + '</select>'
        + '<select @change="setAccessFilterV2(\'type\',$event.target.value)"><option value="">Todos los tipos</option>' + this.accessTypeOptions(f.type) + '</select>'
        + '<select id="ac_worker" @change="setAccessFilterV2(\'worker_id\',$event.target.value)">' + workerOpts + '</select>'
        + '<select @change="setAccessFilterV2(\'result\',$event.target.value)"><option value="">Todos</option><option value="OK"' + (f.result === 'OK' ? ' selected' : '') + '>Concedidos</option><option value="FAIL"' + (f.result === 'FAIL' ? ' selected' : '') + '>Denegados</option></select>'
        + '<input type="datetime-local" @change="setAccessFilterV2(\'from\',$event.target.value)" title="Desde" value="' + F.escape(this.dtLocalValue(f.from)) + '">'
        + '<input type="datetime-local" @change="setAccessFilterV2(\'to\',$event.target.value)" title="Hasta" value="' + F.escape(this.dtLocalValue(f.to)) + '">'
        + '<button class="btn btn-o btn-sm" @click="clearAccessFiltersV2()">Limpiar</button></div>'
        + this.v2Table(['Fecha', 'Sala', 'Tipo', 'Trabajador', 'Llave', 'Resultado', 'Motivo'], rows, 'Sin accesos');
    };

    /* ═══════════════════════════════════════════════════════════════
       F129 — REGISTRO DE EVENTOS UNIFICADO
       ═══════════════════════════════════════════════════════════════ */
    o.eventCategoryLabel = function (category) {
      var map = { door: 'Puerta', presence: 'Presencia', access: 'Accesos', key: 'Llaves / fichas', light: 'Luz' };
      return map[category] || (category || '—');
    };

    o.eventCategoryOptions = function (selected) {
      return '<option value="">Todas las categorías</option>'
        + [['door', 'Puerta'], ['presence', 'Presencia'], ['access', 'Accesos'], ['key', 'Llaves / fichas'], ['light', 'Luz']].map(function (x) {
          return '<option value="' + x[0] + '"' + (selected === x[0] ? ' selected' : '') + '>' + x[1] + '</option>';
        }).join('');
    };

    o.eventTypeOptions = function (selected) {
      var groups = [
        ['Puerta', [['OPEN', 'Apertura'], ['CLOSED', 'Cierre']]],
        ['Presencia', [['PRESENT', 'Presente']]],
        ['Accesos', [
          ['QR_VALIDATE', 'QR validado'], ['OPEN', 'Apertura'], ['AUTO_LOCK', 'Cierre automático'],
          ['MANUAL_LOCK', 'Cierre manual'], ['DENIED', 'Denegado'], ['WORKER_EXIT', 'Salida de empleado']
        ]],
        ['Llaves / fichas', [['QR', 'QR de llave'], ['NFC', 'Ficha NFC']]],
        ['Luz', [['on', 'Encendido'], ['off', 'Apagado']]]
      ];
      return '<option value="">Todos los tipos</option>' + groups.map(function (g) {
        return '<optgroup label="' + g[0] + '">' + g[1].map(function (x) {
          return '<option value="' + x[0] + '"' + (selected === x[0] ? ' selected' : '') + '>' + x[1] + '</option>';
        }).join('') + '</optgroup>';
      }).join('');
    };

    o.eventLabel = function (e) {
      var a = String(e.action || e.kind || '').toUpperCase();
      if (e.category === 'door') return a === 'OPEN' ? 'Puerta abierta' : 'Puerta cerrada';
      if (e.category === 'presence') return a === 'PRESENT' ? 'Presencia detectada' : 'Presencia ausente';
      if (e.category === 'light') return a === 'ON' ? 'Luz encendida' : 'Luz apagada';
      if (e.category === 'key') return (a === 'NFC' ? 'Ficha NFC' : 'QR de llave') + (e.result ? ' · ' + e.result : '');
      return this.accessTypeLabel(e.action || e.kind);
    };

    // F203 — textos únicos para la actividad física sin estancia.
    o.unattendedReasonLabel = function (reason) {
      var map = {
        repeat_open: 'Nueva apertura con la puerta ya abierta',
        no_close: 'Apertura sin cierre registrado',
        no_presence: 'Ciclo cerrado sin presencia',
        presence_brief: 'Presencia muy breve',
        cycle_without_stay: 'Ciclo completo sin estancia',
        closed_with_credential: 'Cerrada con credencial, sin estancia'
      };
      return map[String(reason || '')] || 'Actividad sin estancia';
    };

    o.unattendedBadge = function (level, reason) {
      var review = String(level) === 'review';
      return '<span class="badge ' + (review ? 'badge-warn' : 'badge-soft') + '" title="' + F.escape(this.unattendedReasonLabel(reason)) + '">'
        + (review ? '⚠ A revisar' : 'Sin estancia') + '</span>';
    };

    o.unattendedReasonCell = function (reason) {
      return '<span class="small">' + F.escape(this.unattendedReasonLabel(reason)) + '</span>';
    };

    o.eventQueryParams = function () {
      var f = this.eventFilters || {};
      var p = ['days=' + this.analyticsDays];
      if (f.room_id) p.push('room_id=' + encodeURIComponent(f.room_id));
      if (f.category) p.push('category=' + encodeURIComponent(f.category));
      if (f.type) p.push('type=' + encodeURIComponent(f.type));
      if (f.result) p.push('result=' + encodeURIComponent(f.result));
      if (f.applied !== '' && f.applied !== undefined) p.push('applied=' + encodeURIComponent(f.applied));
      if (f.worker_id) p.push('worker_id=' + encodeURIComponent(f.worker_id));
      if (f.q) p.push('q=' + encodeURIComponent(f.q));
      if (f.from) p.push('from=' + encodeURIComponent(f.from));
      if (f.to) p.push('to=' + encodeURIComponent(f.to));
      if (f.without_stay) p.push('without_stay=1');
      return p;
    };

    o.enterEventsV2 = async function () {
      if (!this.rooms || !this.rooms.length) { try { await this.loadDashboard(); } catch (e) { } }
      if (!this.workers || !this.workers.length) { try { await this.loadWorkers(); } catch (e) { } }
      this.loadEvents();
    };

    o.setEventFilterV2 = function (key, value) {
      this.eventFilters[key] = value;
      if (key === 'category' && value === '') this.eventFilters.type = '';
      this.loadEvents();
    };

    o.clearEventFiltersV2 = function () {
      this.eventFilters = { room_id: '', category: '', type: '', result: '', applied: '', worker_id: '', q: '', from: '', to: '', without_stay: false };
      this.loadEvents();
    };

    o.loadEvents = async function (more) {
      if (this.eventsLoading) return;
      this.eventsLoading = true;
      try {
        var p = this.eventQueryParams();
        p.push('limit=100');
        if (more === true && this.eventsMeta && this.eventsMeta.next_before_at) {
          p.push('before_at=' + encodeURIComponent(this.eventsMeta.next_before_at));
          p.push('before_source=' + encodeURIComponent(this.eventsMeta.next_before_source || ''));
          p.push('before_id=' + encodeURIComponent(this.eventsMeta.next_before_id || 0));
        }
        var d = await this.api('/api/v1/analytics/events?' + p.join('&'));
        var items = d.items || [];
        if (more === true) {
          var seen = {};
          this.events.forEach(function (e) { seen[e.key] = true; });
          this.events = this.events.concat(items.filter(function (e) { return !seen[e.key]; }));
        } else {
          this.events = items;
          this.eventSummary = d.summary || {};
        }
        this.eventsMeta = d.meta || null;
      } catch (e) {
        this.events = [];
        this.eventSummary = {};
        this.eventsMeta = null;
        this.toast = { show: true, type: 'error', msg: e.message || 'No se pudo cargar el registro' };
      } finally {
        this.eventsLoading = false;
      }
    };

    o.loadEventsNewer = async function () {
      if (!this.eventsLive || this.eventsLoading || !this.events.length) return;
      this.eventsLoading = true;
      try {
        var p = this.eventQueryParams();
        p.push('limit=200');
        p.push('since=' + encodeURIComponent(this.events[0].occurred_at));
        var d = await this.api('/api/v1/analytics/events?' + p.join('&'));
        var seen = {};
        this.events.forEach(function (e) { seen[e.key] = true; });
        var fresh = (d.items || []).filter(function (e) { return !seen[e.key]; });
        if (fresh.length) this.events = fresh.concat(this.events);
      } catch (e) {
        // El live tail es best-effort: no interrumpe la vista.
      } finally {
        this.eventsLoading = false;
      }
    };

    o.toggleEventsLive = function () {
      this.eventsLive = !this.eventsLive;
      if (this._eventsTimer) { clearInterval(this._eventsTimer); this._eventsTimer = null; }
      if (this.eventsLive) {
        this.loadEventsNewer();
        this._eventsTimer = setInterval(function () {
          if (document.hidden) return;
          this.loadEventsNewer();
        }.bind(this), 5000);
      }
    };

    o.eventDetailAt = function (index) {
      var e = this.events[index];
      if (!e) return;
      var detail = e.detail ? JSON.stringify(e.detail, null, 2) : '';
      var rows = [
        ['Categoría', this.eventCategoryLabel(e.category)],
        ['Evento', this.eventLabel(e)],
        ['Sala', e.room_code ? e.room_code : (e.room_id ? '#' + e.room_id : '—')],
        ['Actor', e.worker_name || e.key_label || e.device_id || '—'],
        ['Resultado', e.result || '—'],
        ['Aplicado', e.applied === null ? '—' : (e.applied ? 'Sí' : 'No')],
        ['Motivo', e.reason || '—'],
        ['Instante', F.dateTime(e.occurred_at)]
      ];
      var body = '<div class="card"><div class="card-head"><h3>Detalle</h3></div><div class="card-body"><div class="table-wrap"><table><tbody>'
        + rows.map(function (r) { return '<tr><th style="width:34%">' + F.escape(r[0]) + '</th><td>' + F.escape(String(r[1])) + '</td></tr>'; }).join('')
        + '</tbody></table></div></div></div>';
      if (detail) {
        body += '<div class="card"><div class="card-head"><h3>Datos técnicos</h3></div><div class="card-body">'
          + '<pre style="white-space:pre-wrap;word-break:break-word;font-size:11px;margin:0">' + F.escape(detail) + '</pre></div></div>';
      }
      var footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>';
      if (e.room_id) footer += '<button class="btn btn-o" @click="drawer.show=false;openRoomDrawer(' + e.room_id + ')">Ver sala</button>';
      if (e.worker_id) footer += '<button class="btn btn-o" @click="drawer.show=false;openWorkerDrawer(' + e.worker_id + ')">Ver trabajador</button>';
      this.drawer = {
        show: true,
        title: this.eventLabel(e),
        subtitle: (e.room_code ? e.room_code + ' · ' : '') + F.dateTime(e.occurred_at),
        content: body,
        footer: footer
      };
    };

    o.exportEventsCsv = function () {
      function cell(v) { return '"' + String(v === null || v === undefined ? '' : v).replace(/"/g, '""') + '"'; }
      var lines = [['fecha', 'sala', 'categoria', 'evento', 'actor', 'resultado', 'aplicado', 'motivo'].map(cell).join(',')];
      this.events.forEach(function (e) {
        lines.push([
          e.occurred_at, e.room_code || e.room_id, this.eventCategoryLabel(e.category), this.eventLabel(e),
          e.worker_name || e.key_label || e.device_id || '', e.result || '',
          e.applied === null ? '' : (e.applied ? 'si' : 'no'), e.reason || ''
        ].map(cell).join(','));
      }.bind(this));
      var blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'registro-eventos.csv';
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    };

    o.eventsPageV2 = function () {
      var f = this.eventFilters || {};
      var s = this.eventSummary || {};
      var cats = ['door', 'presence', 'access', 'key', 'light'];
      var workerOpts = '<option value="">Todos los trabajadores</option>' + (this.workers || []).map(function (w) {
        return '<option value="' + w.id + '"' + (String(f.worker_id) === String(w.id) ? ' selected' : '') + '>' + F.escape(w.name) + '</option>';
      }).join('');
      var rows = this.events.map(function (e, i) {
        var actor = e.worker_name || e.key_label || e.device_id || '—';
        return '<tr style="cursor:pointer" @click="eventDetailAt(' + i + ')">'
          + '<td class="small" style="white-space:nowrap">' + F.dateTime(e.occurred_at) + '</td>'
          + '<td>' + (e.room_code ? '<b>' + F.escape(e.room_code) + '</b>' : '<span class="muted">—</span>') + '</td>'
          + '<td><span class="badge badge-soft">' + F.escape(this.eventCategoryLabel(e.category)) + '</span></td>'
          + '<td>' + F.escape(this.eventLabel(e))
            + (e.category === 'door' && e.without_stay ? ' ' + this.unattendedBadge(e.activity_level, e.activity_reason) : '') + '</td>'
          + '<td class="small">' + F.escape(actor) + '</td>'
          + '<td>' + (e.result ? F.badge(e.result) : '<span class="muted">—</span>') + '</td>'
          + '<td>' + (e.applied === null ? '<span class="muted">—</span>' : (e.applied ? 'Sí' : '<span style="color:#dc2626">No</span>')) + '</td>'
          + '<td class="small muted">' + F.escape(e.reason || '') + '</td></tr>';
      }.bind(this)).join('');

      var filters = '<div class="fbar" style="margin-bottom:12px">'
        + '<select @change="setEventFilterV2(\'room_id\',$event.target.value)">' + this.roomFilterOptions(f.room_id) + '</select>'
        + '<select @change="setEventFilterV2(\'category\',$event.target.value)">' + this.eventCategoryOptions(f.category) + '</select>'
        + '<select @change="setEventFilterV2(\'type\',$event.target.value)">' + this.eventTypeOptions(f.type) + '</select>'
        + '<select @change="setEventFilterV2(\'result\',$event.target.value)"><option value="">Todos los resultados</option>'
        + '<option value="OK"' + (f.result === 'OK' ? ' selected' : '') + '>OK</option>'
        + '<option value="FAIL"' + (f.result === 'FAIL' ? ' selected' : '') + '>FAIL</option></select>'
        + '<select @change="setEventFilterV2(\'applied\',$event.target.value)"><option value="">Aplicados y descartados</option>'
        + '<option value="1"' + (String(f.applied) === '1' ? ' selected' : '') + '>Solo aplicados</option>'
        + '<option value="0"' + (String(f.applied) === '0' ? ' selected' : '') + '>Solo descartados</option></select>'
        + '<select @change="setEventFilterV2(\'worker_id\',$event.target.value)">' + workerOpts + '</select>'
        + '<input type="datetime-local" @change="setEventFilterV2(\'from\',$event.target.value)" title="Desde" value="' + F.escape(this.dtLocalValue(f.from)) + '">'
        + '<input type="datetime-local" @change="setEventFilterV2(\'to\',$event.target.value)" title="Hasta" value="' + F.escape(this.dtLocalValue(f.to)) + '">'
        + '<input type="search" placeholder="Buscar motivo, sala, actor…" value="' + F.escape(f.q || '') + '" @keydown.enter="setEventFilterV2(\'q\',$event.target.value)">'
        + '<label class="small" style="display:inline-flex;align-items:center;gap:6px"><input type="checkbox"'
        + (f.without_stay ? ' checked' : '') + ' @change="setEventFilterV2(\'without_stay\',$event.target.checked)"> Solo actividad sin estancia</label>'
        + '<button class="btn btn-o btn-sm" @click="loadEvents()">Buscar</button>'
        + '<button class="btn btn-o btn-sm" @click="clearEventFiltersV2()">Limpiar</button></div>';

      return '<div class="ph"><div><h1>Registro de eventos</h1><p>Cronología unificada · sensores, accesos y luz' + (this.eventsLive ? ' · <span style="color:#16a34a">en vivo</span>' : '') + '</p></div>'
        + '<div class="page-actions">'
        + '<button class="btn ' + (this.eventsLive ? 'btn-p' : 'btn-o') + ' btn-sm" @click="toggleEventsLive()">' + (this.eventsLive ? '● En vivo' : '○ En vivo') + '</button>'
        + '<button class="btn btn-o btn-sm" @click="exportEventsCsv()">CSV</button>'
        + '<button class="btn btn-o btn-sm" @click="loadEvents()">↻ Actualizar</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Sin estancia', F.number(this.events.filter(function (e) { return e.without_stay; }).length), 'aperturas en esta página', '#b45309', '⚠️')
        + cats.map(function (c) {
          return this.v2Kpi(this.eventCategoryLabel(c), F.number(s[c] || 0), 'eventos en el rango', '#2563eb', c === 'door' ? '🚪' : c === 'presence' ? '👤' : c === 'access' ? '📜' : c === 'key' ? '🔑' : '💡');
        }.bind(this)).join('')
        + '</div>'
        + this.v2Card('Eventos', 'Hasta 100 por página · pulse una fila para ver el detalle', filters
          + this.v2Table(['Fecha', 'Sala', 'Categoría', 'Evento', 'Actor', 'Resultado', 'Aplicado', 'Motivo'], rows, this.eventsLoading ? 'Cargando…' : 'Sin eventos para los filtros seleccionados')
          + (this.eventsMeta && this.eventsMeta.has_more ? '<div style="text-align:center;margin-top:12px"><button class="btn btn-o" @click="loadEvents(true)">Cargar más</button></div>' : ''));
    };

    /* ═══════════════════════════════════════════════════════════════
       FÁBRICA / ROLES / MONITOR / USUARIOS / API CLIENTS
       ═══════════════════════════════════════════════════════════════ */
    o.factoryPageV2 = function () {
      var items = this.factoryDevices || [];
      var rows = items.map(function (d) {
        return '<tr><td class="mono"><b>' + F.escape(d.chip_id) + '</b></td><td>' + F.badge(d.status) + '</td>'
          + '<td>' + (d.device_id ? '<span class="badge badge-soft">RPI #' + d.device_id + '</span>' : '<span class="muted">—</span>') + '</td>'
          + '<td class="small">' + F.dateTime(d.first_announced_at) + '</td><td class="small">' + F.dateTime(d.last_announced_at) + '</td>'
          + '<td>' + (d.status === 'PENDING' ? '<button class="btn btn-p btn-sm" @click="openFactoryClaim(' + d.id + ')">Reclamar</button>' : (d.device_id ? '<button class="btn btn-o btn-sm" @click="nav(\'dv\')">Asignar pack</button>' : '<span class="muted small">Reclamado por ' + F.escape(d.claimed_by || '—') + '</span>')) + '</td></tr>';
      });
      return '<div class="ph"><div><h1>Fábrica</h1><p>' + items.length + ' equipos anunciados</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Total', items.length, 'equipos', '#2563eb', '🏭')
        + this.v2Kpi('Pendientes', items.filter(function (d) { return d.status === 'PENDING'; }).length, 'por reclamar', '#d97706', '🟡')
        + this.v2Kpi('Reclamados', items.filter(function (d) { return d.status === 'CLAIMED'; }).length, 'asignados', '#16a34a', '✅')
        + '</div>'
        + this.v2Table(['chip_id', 'Estado', 'Dispositivo', 'Primer anuncio', 'Último anuncio', ''], rows, 'Sin equipos');
    };

    o.workerRolesPageV2 = function () {
      var roles = this.workerRoles || [];
      var rows = roles.map(function (r) {
        return '<tr><td><b>' + F.escape(r.name) + '</b></td><td class="small muted">' + F.escape(r.description || '—') + '</td>'
          + '<td>' + (r.room_type_ids || []).length + '</td><td>' + (r.workers_count || 0) + '</td>'
          + '<td><button class="btn btn-o btn-sm" @click="openWorkerRoleForm(' + r.id + ')">Editar</button> '
          + '<button class="btn btn-d btn-sm" @click="deleteWorkerRole(' + r.id + ')" ' + ((r.workers_count || 0) > 0 ? 'disabled' : '') + '>Eliminar</button></td></tr>';
      });
      return '<div class="ph"><div><h1>Roles</h1><p>' + roles.length + ' roles operativos</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openWorkerRoleForm()">+ Nuevo rol</button></div></div>'
        + this.v2Table(['Rol', 'Descripción', 'Tipos de sala', 'Trabajadores', ''], rows, 'Sin roles');
    };

    o.monitorPageV2 = function () {
      var events = (this.events || []).map(function (e) {
        return '<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td><td><b>' + F.escape(e.room_code || e.room_id) + '</b></td>'
          + '<td>' + F.escape(e.kind || '—') + '</td><td>' + F.badge(e.result) + '</td><td class="small muted">' + F.escape(e.reason || '') + '</td></tr>';
      });
      var w = this.warehouseAnalytics;
      var wRows = w ? (w.recent || []).slice(0, 20).map(function (v) {
        return '<tr><td>#' + v.id + '</td><td>' + F.escape(v.room_code || '—') + '</td><td>' + F.escape(v.worker_name || '—') + '</td><td>' + F.escape(v.entry_trigger) + '</td><td>' + F.badge(v.outcome) + '</td><td class="small">' + F.dateTime(v.created_at) + '</td></tr>';
      }) : [];
      var outbox = this.outbox || [];
      var mf = this.monitorFilters || {};
      var monitorBar = '<div class="fbar" style="margin-bottom:12px">'
        + '<select @change="monitorFilters.room_id=$event.target.value;loadMonitor()">' + this.roomFilterOptions(mf.room_id) + '</select>'
        + '<select @change="monitorFilters.kind=$event.target.value;loadMonitor()"><option value="">Todos los tipos</option>' + this.accessTypeOptions(mf.kind) + '</select>'
        + '<select @change="monitorFilters.result=$event.target.value;loadMonitor()"><option value="">Todos</option>'
        + '<option value="OK"' + (mf.result === 'OK' ? ' selected' : '') + '>OK</option>'
        + '<option value="FAIL"' + (mf.result === 'FAIL' ? ' selected' : '') + '>FAIL</option></select>'
        + '<button class="btn btn-o" @click="monitorFilters={room_id:\'\',kind:\'\',result:\'\'};loadMonitor()">Limpiar</button>'
        + '<span class="small muted">Máx. 200 eventos</span></div>';
      return '<div class="ph"><div><h1>Monitor</h1><p>Eventos recientes y cola VB6</p></div>'
        + '<div class="page-actions"><button class="btn btn-o btn-sm" @click="loadMonitor();loadAccessAnalyticsV2()">↻ Actualizar</button></div></div>'
        + '<div class="grid-2">'
        + this.v2Card('Accesos recientes', 'Últimos 200', monitorBar + this.v2Table(['Fecha', 'Sala', 'Tipo', 'Resultado', 'Motivo'], events, 'Sin eventos'))
        + this.v2Card('Cola VB6', outbox.length + ' elementos', this.v2Table(['ID', 'Estado', 'Tema', 'Intentos'], outbox.slice(0, 20).map(function (x) {
          return '<tr><td>#' + x.id + '</td><td>' + F.badge(x.status) + '</td><td class="mono small">' + F.escape(x.topic || '—') + '</td><td>' + (x.attempts || 0) + '</td></tr>';
        }), 'Cola vacía'))
        + '</div>'
        + '<div style="margin-top:16px">' + this.v2Card('Visitas de almacén', 'Últimas 20', this.v2Table(['ID', 'Sala', 'Trabajador', 'Disparador', 'Resultado', 'Fecha'], wRows, 'Sin visitas')) + '</div>';
    };

    o.crmUserPageV2 = function () {
      var users = this.crmUsers || [];
      var rows = users.map(function (u) {
        var actions = u.role === 'key_manager'
          ? '<a class="btn btn-o btn-sm" href="/llaves" target="_blank" rel="noopener">Ver panel llaves</a>'
          : '<span class="muted">—</span>';
        return '<tr><td><div class="row">' + this.v2Avatar(u.display_name || u.username) + '<div><strong>' + F.escape(u.display_name || u.username) + '</strong><div class="small muted">' + F.escape(u.username) + '</div></div></div></td>'
          + '<td><span class="badge badge-soft">' + F.escape(u.role) + '</span></td>'
          + '<td>' + (u.active ? '<span class="badge badge-ok">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>') + '</td>'
          + '<td class="small">' + F.relative(u.last_login_at) + '</td>'
          + '<td><div class="row-actions">' + actions + '</div></td></tr>';
      }.bind(this));
      return '<div class="ph"><div><h1>Usuarios</h1><p>' + users.length + ' cuentas CRM</p></div>'
        + '<div class="page-actions"><button class="btn btn-p" @click="openCrmUserForm()">+ Nuevo usuario</button></div></div>'
        + this.v2Table(['Usuario', 'Rol', 'Estado', 'Último acceso', ''], rows, 'Sin usuarios');
    };

    o.apiClientPageV2 = function () {
      var items = this.apiClients || [];
      var rows = items.map(function (c) {
        return '<tr><td class="mono"><b>' + F.escape(c.code) + '</b></td><td><span class="badge badge-soft">' + F.escape(c.kind) + '</span></td>'
          + '<td class="small">' + (c.scopes || []).length + ' scopes</td>'
          + '<td>' + (c.active ? '<span class="badge badge-ok">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>') + '</td></tr>';
      });
      return '<div class="ph"><div><h1>API Clients</h1><p>' + items.length + ' credenciales de integración</p></div></div>'
        + this.v2Table(['Código', 'Tipo', 'Permisos', 'Estado'], rows, 'Sin API clients');
    };

    /* ═══════════════════════════════════════════════════════════════
       ANOMALÍAS
       ═══════════════════════════════════════════════════════════════ */
    o.anomalyPageV2 = function () {
      var a = this.anomalyAnalytics;
      var f = this.anomalyFilters || { status: 'ACTIVE', type: '', severity: '', room_id: '' };
      var cat = AI.catalog;
      var rows = (this.anomalies || []).map(function (x) {
        var actions = '';
        if (x.status === 'OPEN') {
          actions = '<button class="btn btn-p btn-xs" title="Marcar como vista: sigue visible en «En seguimiento» y se cerrará sola cuando desaparezca la causa" @click="acknowledgeAnomaly(' + x.id + ')">Reconocer</button> '
            + '<button class="btn btn-o btn-xs" title="Cerrar la incidencia: sale de las vistas operativas; un humano puede reabrirla con motivo" @click="dismissAnomaly(' + x.id + ')">Descartar</button>';
        } else if (x.status === 'ACKNOWLEDGED') {
          actions = '<button class="btn btn-o btn-xs" title="Cerrar la incidencia: sale de las vistas operativas; un humano puede reabrirla con motivo" @click="dismissAnomaly(' + x.id + ')">Descartar</button>';
        } else if (x.status === 'DISMISSED' && x.dismissed_by !== 'system') {
          actions = '<button class="btn btn-o btn-xs" @click="reopenAnomaly(' + x.id + ')">Reabrir incidencia</button>';
        } else if (x.status === 'DISMISSED') {
          actions = '<span class="muted small">Resuelta automáticamente</span>';
        }
        return '<tr><td><button class="link-cell" @click="openAnomalyDrawer(' + x.id + ')">#' + x.id + '</button></td>'
          + '<td><button class="link-cell" @click="openRoomDrawer(' + x.room_id + ')"><strong>' + F.escape(x.room_code || this.roomCodeById(x.room_id)) + '</strong></button></td>'
          + '<td>' + AI.cell(x.anomaly_type) + '</td>'
          + '<td>' + F.badge(x.severity, AI.severityLabel(x.severity)) + '</td>'
          + '<td>' + F.badge(x.status, AI.stateLabel(x.status)) + '</td><td class="small">' + F.dateTime(x.detected_at) + '</td>'
          + '<td><div class="row-actions">' + actions + '</div></td></tr>';
      }.bind(this));
      var sevItems = a ? ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'].map(function (s) {
        var colors = { CRITICAL: '#b91c1c', HIGH: '#dc2626', MEDIUM: '#d97706', LOW: '#64748b' };
        return { label: AI.severityLabel(s), value: (a.by_severity || {})[s] || 0, color: colors[s] };
      }) : [];
      var roomOpts = '<option value="">Todas las salas</option>' + (this.rooms || []).map(function (r) {
        return '<option value="' + r.id + '"' + (String(f.room_id) === String(r.id) ? ' selected' : '') + '>' + F.escape(r.code) + '</option>';
      }).join('');
      return '<div class="ph"><div><h1>Anomalías</h1><p>' + (this.anomalies || []).length + ' en la vista · ' + (this.anomalyCount || 0) + ' pendientes</p></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Pendientes', (a ? (a.by_status || {}).OPEN : this.anomalyCount) || 0, 'abiertas', '#dc2626', '🔴')
        + this.v2Kpi('Críticas', a ? ((a.by_severity || {}).CRITICAL || 0) : 0, 'prioridad máxima', '#b91c1c', '🚨')
        + this.v2Kpi('En seguimiento', a ? ((a.by_status || {}).ACKNOWLEDGED || 0) : 0, 'reconocidas', '#d97706', '👁️')
        + this.v2Kpi('Tiempo medio', a && a.mtta_minutes != null ? F.duration(a.mtta_minutes) : '—', 'hasta reconocer', '#2563eb', '⏱️')
        + '</div>'
        + (a ? '<div class="grid-2">' + this.v2Card('Severidad', 'Distribución', '<div class="donut-wrap">' + C.donut(sevItems, { size: 170, stroke: 18, centerLabel: String((a.by_status || {}).OPEN || 0), centerSub: 'abiertas' }) + '</div>')
          + this.v2Card('Evolución', 'Anomalías por día', C.bars((a.series || []).map(function (x) { return x.label; }), [{ name: 'Anomalías', values: (a.series || []).map(function (x) { return x.value; }), color: '#dc2626' }], { height: 200, legend: false })) + '</div>' : '')
        + '<div class="fbar" style="margin-top:16px">'
        + '<select @change="anomalyFilters.type=$event.target.value;loadAnomalies()"><option value="">Todos los tipos</option>' + Object.keys(cat).map(function (code) { return '<option value="' + code + '"' + (f.type === code ? ' selected' : '') + '>' + F.escape(cat[code].title) + '</option>'; }).join('') + '</select>'
        + '<select @change="anomalyFilters.severity=$event.target.value;loadAnomalies()"><option value="">Todas las severidades</option>' + ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW'].map(function (s) { return '<option value="' + s + '"' + (f.severity === s ? ' selected' : '') + '>' + AI.severityLabel(s) + '</option>'; }).join('') + '</select>'
        + '<select @change="anomalyFilters.status=$event.target.value;loadAnomalies()"><option value="ACTIVE"' + (f.status === 'ACTIVE' ? ' selected' : '') + '>Pendientes y en seguimiento</option><option value="OPEN"' + (f.status === 'OPEN' ? ' selected' : '') + '>Solo pendientes</option><option value="ACKNOWLEDGED"' + (f.status === 'ACKNOWLEDGED' ? ' selected' : '') + '>Solo en seguimiento</option><option value="DISMISSED"' + (f.status === 'DISMISSED' ? ' selected' : '') + '>Resueltas/descartadas</option><option value="ALL"' + (f.status === 'ALL' ? ' selected' : '') + '>Todas</option></select>'
        + '<select @change="anomalyFilters.room_id=$event.target.value;loadAnomalies()">' + roomOpts + '</select>'
        + '<button class="btn btn-o" @click="anomalyFilters={status:\'ACTIVE\',type:\'\',severity:\'\',room_id:\'\'};loadAnomalies()">Limpiar</button>'
        + '</div>'
        + '<p class="small muted" style="margin:-4px 0 12px">'
        + '<b>Reconocer</b>: la incidencia sigue operativa y visible, queda «En seguimiento» y se cerrará sola cuando desaparezca la causa. '
        + '<b>Descartar</b>: cierra la incidencia (sale de esta vista); si la descartó una persona puede reabrirse con motivo.'
        + '</p>'
        + this.v2Table(['ID', 'Sala', 'Tipo', 'Severidad', 'Estado', 'Detectada', ''], rows, 'Sin anomalías');
    };

    o.openAnomalyDrawer = async function (id) {
      this.setHash('an', { anomaly: id });
      this.drawer = { show: true, title: 'Anomalía #' + id, subtitle: 'Cargando…', content: '<div class="skeleton skeleton-card"></div>', footer: '' };
      try {
        var a = await this.api('/api/v1/anomalies/' + id);
        var meta = AI.info(a.anomaly_type);
        this.drawer.title = meta.title;
        this.drawer.subtitle = 'Anomalía ' + a.anomaly_type + ' · ' + AI.severityLabel(a.severity) + ' · ' + AI.stateLabel(a.status);
        var ctx = a.context_data && Object.keys(a.context_data).length
          ? '<pre class="mono small" style="white-space:pre-wrap;background:#f7f9fc;border:1px solid var(--border);border-radius:8px;padding:10px">' + F.escape(JSON.stringify(a.context_data, null, 2)) + '</pre>'
          : '<p class="muted small">Sin contexto adicional.</p>';
        this.drawer.content = '<div class="card"><div class="card-head"><h3>Qué significa</h3></div><div class="card-body">'
          + '<p>' + F.escape(meta.desc) + '</p><p class="small muted" style="margin-top:6px">' + F.escape(meta.action) + '</p></div></div>'
          + '<div class="kpi-grid" style="margin-top:12px">'
          + this.v2Kpi('Sala', F.escape(a.room_code || a.room_id), 'origen', '#2563eb', '🚪')
          + this.v2Kpi('Detectada', F.dateTime(a.detected_at), 'UTC→local', '#d97706', '🕐')
          + this.v2Kpi('Estancia', a.stay_id ? ('#' + a.stay_id) : 'Sin vínculo', 'relación durable', '#7c3aed', '🔗')
          + this.v2Kpi('Estado', AI.stateLabel(a.status), a.reopened_at ? 'reabierta' : 'actual', '#0ea5e9', 'ℹ️')
          + '</div>'
          + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Auditoría</h3></div><div class="card-body">'
          + '<p class="small">Reconocida: <b>' + (a.acknowledged_at ? F.dateTime(a.acknowledged_at) + ' · ' + F.escape(a.acknowledged_by || '') : '—') + '</b></p>'
          + '<p class="small">Descartada: <b>' + (a.dismissed_at ? F.dateTime(a.dismissed_at) + ' · ' + F.escape(a.dismissed_by || '') : '—') + '</b></p>'
          + '<p class="small">Reabierta: <b>' + (a.reopened_at ? F.dateTime(a.reopened_at) + ' · ' + F.escape(a.reopened_by || '') + ' · ' + F.escape(a.reopen_reason || '') : '—') + '</b></p>'
          + '</div></div>'
          + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Contexto</h3></div><div class="card-body">' + ctx + '</div></div>';
        var footer = '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
          + '<button class="btn btn-o" @click="openRoomDrawer(' + a.room_id + ')">Ver sala</button>';
        if (a.stay_id) footer += '<button class="btn btn-o" @click="openOccupationDrawer(\'stay\',' + a.stay_id + ')">Ver estancia</button>';
        if (a.status === 'OPEN') footer += '<button class="btn btn-p" @click="acknowledgeAnomaly(' + a.id + ')">Reconocer</button>';
        if (a.status !== 'DISMISSED') footer += '<button class="btn btn-o" @click="dismissAnomaly(' + a.id + ')">Descartar</button>';
        if (a.status === 'DISMISSED' && a.dismissed_by !== 'system') footer += '<button class="btn btn-p" @click="reopenAnomaly(' + a.id + ')">Reabrir incidencia</button>';
        this.drawer.footer = footer;
      } catch (e) {
        this.drawer.content = '<div class="empty"><h2>No se pudo cargar</h2><p>' + F.escape(e.message) + '</p></div>';
      }
    };

    o.reopenAnomaly = function (id) {
      var reason = window.prompt('Motivo de la reapertura (obligatorio):', '');
      if (reason == null) return;
      reason = String(reason).trim();
      if (!reason) { this.toastErr('El motivo es obligatorio'); return; }
      var that = this;
      this.api('/api/v1/anomalies/' + id + '/reopen', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ reason: reason, actor: (this.user && (this.user.username || this.user.display_name)) || 'admin' })
      }).then(function () {
        that.toastOk('Incidencia reabierta');
        that.loadAnomalies(); that.loadAnomalySummary(); that.loadAnomalyAnalyticsV2();
        that.drawer.show = false;
      }).catch(function (e) { that.toastErr(e.message); });
    };

    /* ═══════════════════════════════════════════════════════════════
       SALUD / CONFIGURACIÓN
       ═══════════════════════════════════════════════════════════════ */
    o.healthPageV2 = function () {
      var h = this.health;
      if (!h) return '<div class="ph"><div><h1>Salud</h1><p>Cargando…</p></div></div><div class="skeleton skeleton-card"></div>';
      var checks = h.checks || {};
      var db = checks.database || {};
      var ws = checks.ws_vb6 || {};
      var dbOk = db.status === 'ok' || db.status === 'running' || db.status === 'reachable';
      var wsOk = ws === 'ok' || ws === 'connected' || ws === 'running' || ws === 'reachable';
      return '<div class="ph"><div><h1>Salud del sistema</h1><p>' + (h.status === 'healthy' ? '✅ Sistema saludable' : '⚠️ Sistema degradado') + '</p></div>'
        + '<div class="page-actions"><button class="btn btn-o btn-sm" @click="loadHealth()">↻ Actualizar</button></div></div>'
        + '<div class="kpi-grid">'
        + this.v2Kpi('Estado', h.status === 'healthy' ? 'OK' : 'Degradado', F.relative(h.time), h.status === 'healthy' ? '#16a34a' : '#dc2626', '❤️')
        + this.v2Kpi('Base de datos', dbOk ? 'OK' : 'Fallo', F.escape(db.status || '—'), dbOk ? '#16a34a' : '#dc2626', '🗄️')
        + this.v2Kpi('WS-VB6', wsOk ? 'OK' : 'Fallo', F.escape(String(ws)), wsOk ? '#16a34a' : '#dc2626', '🔗')
        + '</div>'
        + this.v2Card('Comprobaciones', 'Última verificación ' + F.dateTime(h.time), '<div class="stack">'
          + '<div class="stat-line"><span>Database</span><span>' + F.escape(String(db.status || '—')) + '</span></div>'
          + '<div class="stat-line"><span>WS-VB6</span><span>' + F.escape(String(ws)) + '</span></div>'
          + '</div>');
    };

    o.settingsPageV2 = function () {
      var data = this.cfgSettings || {};
      var cats = Object.keys(data);
      if (!cats.length) {
        return '<div class="ph"><div><h1>Configuración</h1><p>Parámetros en tiempo de ejecución</p></div>'
          + '<div class="page-actions"><button class="btn btn-p" @click="loadSettingsV2()">Cargar ajustes</button></div></div>'
          + '<div class="empty"><h2>Ajustes no cargados</h2><p>Carga los parámetros actuales del servicio API.</p><button class="btn btn-p" @click="loadSettingsV2()">Cargar</button></div>';
      }
      var html = cats.map(function (cat) {
        var items = data[cat] || [];
        return '<section class="card" style="margin-bottom:14px"><div class="card-head"><h3>' + F.escape(cat) + '</h3><p>' + items.length + ' parámetros</p></div><div class="card-body">'
          + items.map(function (s) {
            var sensitive = !!s.is_sensitive;
            return '<div class="field" style="margin-bottom:10px"><label>' + F.escape(s.key) + '</label>'
              + '<input data-setting-key="' + F.escape(s.key) + '" value="' + (sensitive ? '' : F.escape(s.value == null ? '' : s.value)) + '" placeholder="' + (sensitive ? '•••• valor protegido' : '') + '" ' + (sensitive ? 'disabled' : '') + '>'
              + (sensitive ? '<p class="field-hint">Valor protegido: no se muestra ni se modifica desde el panel.</p>' : '') + '</div>';
          }).join('') + '</div></section>';
      }).join('');
      return '<div class="ph"><div><h1>Configuración</h1><p>Parámetros del servicio API</p></div>'
        + '<div class="page-actions"><button class="btn btn-o" @click="loadSettingsV2()">↻ Recargar</button><button class="btn btn-p" @click="saveSettingsV2()">Guardar cambios</button></div></div>'
        + html;
    };

    o.loadSettingsV2 = async function () {
      try {
        var d = await this.api('/api/v1/admin/settings?service=api');
        this.cfgSettings = d.settings || {};
        this.loadSettings();
      } catch (e) { this.toastErr(e.message); }
    };

    o.saveSettingsV2 = function () {
      var values = [];
      document.querySelectorAll('[data-setting-key]').forEach(function (el) {
        if (el.disabled) return;
        values.push({ key: el.getAttribute('data-setting-key'), value: el.value });
      });
      if (!values.length) { this.toastErr('No hay cambios que guardar'); return; }
      var that = this;
      this.api('/api/v1/admin/settings', {
        method: 'PUT', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ service: 'api', settings: values })
      }).then(function () { that.toastOk('Configuración guardada'); that.loadSettingsV2(); })
        .catch(function (e) { that.toastErr(e.message); });
    };

    /* ═══════════════════════════════════════════════════════════════
       F141 — CÁMARAS DEL HOTEL
       ═══════════════════════════════════════════════════════════════ */
    o.loadHotelCamerasV2 = async function () {
      this.hotelCamerasLoading = true;
      try {
        var d = await this.api('/api/v1/hotel-cameras');
        this.hotelCameras = d.items || d || [];
      } catch (e) {
        this.hotelCameras = null;
        this.toastErr(e.message);
      } finally {
        this.hotelCamerasLoading = false;
      }
      await this.loadCameraSlotsV2();
    };

    // F152: los huecos del plano son la unidad de asignación.
    o.loadCameraSlotsV2 = async function () {
      try {
        var d = await this.api('/api/v1/map/layouts/viavalentia/slot-cameras');
        this.cameraSlots = d;
      } catch (e) {
        this.cameraSlots = null;
      }
    };

    o.cameraSlotLinks = function (cameraId) {
      var links = (this.cameraSlots && this.cameraSlots.links) || [];
      return links.filter(function (l) { return Number(l.camera_id) === Number(cameraId); });
    };

    o.cameraSlotChips = function (cameraId) {
      var links = this.cameraSlotLinks(cameraId);
      if (!links.length) return '<span class="muted">Sin huecos</span>';
      return links.map(function (l) {
        var title = (l.room_code ? 'ahora ' + l.room_code : 'vacío') + ' · ' + l.coverage;
        return '<span class="badge badge-soft" title="' + F.escape(title) + '" style="margin-right:4px">'
          + F.escape(l.label)
          + ' <button class="btn btn-o btn-xs" aria-label="Quitar la cámara del hueco ' + F.escape(l.label) + '"'
          + ' @click="unassignCameraSlot(' + l.camera_id + ',' + l.floor + ',\'' + F.escape(l.slot_key) + '\')">✕</button>'
          + '</span>';
      }).join('');
    };

    o.cameraSlotOptions = function (cameraId) {
      var links = this.cameraSlotLinks(cameraId);
      var taken = {};
      links.forEach(function (l) { taken[l.floor + '/' + l.slot_key] = true; });
      var slots = (this.cameraSlots && this.cameraSlots.slots) || [];
      return slots.filter(function (sl) { return !taken[sl.floor + '/' + sl.slot_key]; })
        .map(function (sl) {
          return '<option value="' + sl.floor + '/' + sl.slot_key + '">' + F.escape(sl.label)
            + (sl.room_code ? ' · ' + F.escape(sl.room_code) : ' · vacío') + '</option>';
        }).join('');
    };

    o.assignCameraSlotFromSelect = function (cameraId) {
      var sel = document.getElementById('camslot-' + cameraId);
      if (!sel || !sel.value) return;
      var parts = String(sel.value).split('/');
      this.assignCameraSlot(cameraId, parseInt(parts[0], 10), parts[1]);
    };

    o.assignCameraSlot = async function (cameraId, floor, slotKey) {
      try {
        await this.api('/api/v1/map/layouts/viavalentia/slots/' + floor + '/' + encodeURIComponent(slotKey)
          + '/cameras/' + cameraId, {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ coverage: 'manual' })
        });
        this.toastOk('Cámara vinculada al hueco');
        await this.loadHotelCamerasV2();
      } catch (e) { this.toastErr(e.message); }
    };

    o.unassignCameraSlot = async function (cameraId, floor, slotKey) {
      try {
        await this.api('/api/v1/map/layouts/viavalentia/slots/' + floor + '/' + encodeURIComponent(slotKey)
          + '/cameras/' + cameraId, { method: 'DELETE' });
        this.toastOk('Cámara desvinculada del hueco');
        await this.loadHotelCamerasV2();
      } catch (e) { this.toastErr(e.message); }
    };

    o.hotelProbeBadge = function (cam) {
      if (cam.archived) return '<span class="badge badge-soft">Archivada</span>';
      if (!cam.enabled) return F.badge('offline', 'Deshabilitada');
      var map = { ONLINE: 'online', OFFLINE: 'offline', UNKNOWN: 'unknown' };
      var label = { ONLINE: 'Online', OFFLINE: 'Offline', UNKNOWN: 'Sin verificar' };
      return F.badge(map[cam.last_probe_state] || 'unknown', label[cam.last_probe_state] || 'Sin verificar');
    };

    o.hotelCamerasPageV2 = function () {
      if (this.hotelCamerasLoading && !this.hotelCameras) return this.v2SkeletonDashboard();
      var list = this.hotelCameras || [];
      var that = this;
      var f = this.hotelCameraForm;
      var rows = list.map(function (c) {
        var busy = that.hotelCameraBusy[c.id];
        var slots = that.cameraSlotChips(c.id)
          + '<div class="row-actions" style="margin-top:6px">'
          + '<select id="camslot-' + c.id + '" aria-label="Hueco al que vincular la cámara" style="max-width:150px">'
          + that.cameraSlotOptions(c.id) + '</select>'
          + '<button class="btn btn-o btn-xs" @click="assignCameraSlotFromSelect(' + c.id + ')" ' + (busy ? 'disabled' : '') + '>Vincular</button>'
          + '</div>';
        return '<tr>'
          + '<td><b>' + F.escape(c.label) + '</b><div class="small muted">' + F.escape(c.code) + '</div></td>'
          + '<td class="small"><code>' + F.escape(c.endpoint) + '</code><div class="small muted">' + F.escape(c.source_kind) + '</div></td>'
          + '<td>' + that.hotelProbeBadge(c) + '<div class="small muted">' + (c.last_probe_at ? F.dateTime(c.last_probe_at) : '—') + (c.last_probe_error ? ' · ' + F.escape(c.last_probe_error) : '') + '</div></td>'
          + '<td class="small">' + slots + '</td>'
          + '<td><div class="row-actions">'
          + '<button class="btn btn-o btn-xs" @click="editHotelCamera(' + c.id + ')" ' + (busy ? 'disabled' : '') + '>Editar</button>'
          + '<button class="btn btn-o btn-xs" @click="probeHotelCamera(' + c.id + ')" ' + (busy ? 'disabled' : '') + '>Comprobar</button>'
          + '<button class="btn btn-o btn-xs" @click="openHotelLive(' + c.id + ')" '
            + (c.mjpeg_url ? '' : 'disabled title="Habilita la cámara para ver el directo"') + '>▶ Directo</button>'
          + (c.archived
            ? ''
            : '<button class="btn btn-o btn-xs" @click="toggleHotelCamera(' + c.id + ',' + (!c.enabled) + ')" ' + (busy ? 'disabled' : '') + '>' + (c.enabled ? 'Deshabilitar' : 'Habilitar') + '</button>'
              + '<button class="btn btn-d btn-xs" @click="archiveHotelCamera(' + c.id + ')" ' + (busy ? 'disabled' : '') + '>Archivar</button>')
          + '</div></td></tr>';
      });
      var formTitle = f.id ? 'Editar cámara #' + f.id : 'Nueva cámara del hotel';
      return '<div class="page-head"><div><h1>' + F.escape(this.pageTitle()) + '</h1><p>' + F.escape(this.pageSubtitle()) + '</p></div>'
        + '<div class="page-actions"><button class="btn btn-o" @click="loadHotelCamerasV2()">↻ Recargar</button></div></div>'
        + '<div class="card"><div class="card-head"><h3>' + F.escape(formTitle) + '</h3><p>La URL se guarda cifrada y nunca se devuelve completa</p></div>'
        + '<div class="card-body"><div class="form-grid">'
        + '<label class="field"><span>Nombre</span><input type="text" x-model="hotelCameraForm.label" maxlength="128" placeholder="Hotel canal 13"></label>'
        + '<label class="field" style="grid-column:1/-1"><span>URL de conexión</span><input type="password" autocomplete="new-password" x-model="hotelCameraForm.connection_url" placeholder="' + (f.id ? 'Dejar en blanco para conservar la actual' : 'rtsp://usuario:clave@host:556/cam/realmonitor?channel=13&subtype=0') + '"></label>'
        + '<label class="field"><span>Grabar audio si existe</span><select x-model="hotelCameraForm.audio_expected"><option :value="true">Sí</option><option :value="false">No</option></select></label>'
        + '<label class="field"><span>Habilitada</span><select x-model="hotelCameraForm.enabled"><option :value="true">Sí</option><option :value="false">No</option></select></label>'
        + '</div><div class="row-actions" style="margin-top:10px">'
        + '<button class="btn btn-p" @click="saveHotelCameraV2()">' + (f.id ? 'Guardar cambios' : 'Crear cámara') + '</button>'
        + '<button class="btn btn-o" @click="resetHotelCameraForm()">Limpiar</button>'
        + '</div><p class="small muted" style="margin-top:8px">Formatos admitidos: RTSP (<code>realmonitor</code>, <code>chID</code>) y HTTP/HTTPS MJPEG. Si la clave contiene <code>#</code>, debe ir codificada como <code>%23</code>.</p>'
        + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Inventario</h3><p>' + list.length + ' cámara(s) · las cámaras se vinculan a huecos del plano</p></div><div class="card-body">'
        + this.v2Table(['Cámara', 'Conexión', 'Estado', 'Huecos', ''], rows, 'Sin cámaras dadas de alta')
        + '</div></div>';
    };

    o.resetHotelCameraForm = function () {
      this.hotelCameraForm = { id: null, label: '', connection_url: '', enabled: true, audio_expected: true };
    };

    o.editHotelCamera = function (id) {
      var c = (this.hotelCameras || []).filter(function (x) { return Number(x.id) === Number(id); })[0];
      if (!c) return;
      this.hotelCameraForm = {
        id: c.id,
        label: c.label,
        connection_url: '',
        enabled: !!c.enabled,
        audio_expected: c.audio_expected !== false
      };
      window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    o.saveHotelCameraV2 = async function () {
      var f = this.hotelCameraForm;
      var body = {
        label: f.label,
        enabled: !!f.enabled,
        audio_expected: !!f.audio_expected
      };
      if (f.connection_url && String(f.connection_url).trim() !== '') {
        body.connection_url = String(f.connection_url).trim();
      }
      try {
        if (f.id) {
          await this.api('/api/v1/hotel-cameras/' + f.id, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
          });
          this.toastOk('Cámara actualizada');
        } else {
          if (!body.connection_url) { this.toastErr('La URL de conexión es obligatoria'); return; }
          await this.api('/api/v1/hotel-cameras', {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
          });
          this.toastOk('Cámara creada');
        }
        this.resetHotelCameraForm();
        this.loadHotelCamerasV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.setHotelBusy = function (id, on) {
      this.hotelCameraBusy = Object.assign({}, this.hotelCameraBusy, { [id]: on });
    };

    o.toggleHotelCamera = async function (id, enabled) {
      this.setHotelBusy(id, true);
      try {
        await this.api('/api/v1/hotel-cameras/' + id, {
          method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ enabled: !!enabled })
        });
        this.toastOk(enabled ? 'Cámara habilitada' : 'Cámara deshabilitada');
        await this.loadHotelCamerasV2();
      } catch (e) {
        this.toastErr(e.message);
      } finally { this.setHotelBusy(id, false); }
    };

    o.probeHotelCamera = async function (id) {
      this.setHotelBusy(id, true);
      try {
        var r = await this.api('/api/v1/hotel-cameras/' + id + '/probe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        var p = r.probe || {};
        this.toastOk('Sonda: ' + (p.state || 'UNKNOWN') + (p.audio === true ? ' · audio' : '') + (p.error ? ' · ' + p.error : ''));
        await this.loadHotelCamerasV2();
      } catch (e) {
        this.toastErr(e.message);
      } finally { this.setHotelBusy(id, false); }
    };

    /* F141.1 — directo MJPEG por el servidor del almacén (`?hc=<id>`) */
    o.openHotelLive = function (id) {
      var c = (this.hotelCameras || []).filter(function (x) { return Number(x.id) === Number(id); })[0];
      if (!c) return;
      if (!c.mjpeg_url) {
        this.toastErr('Esta cámara no tiene directo disponible');
        return;
      }
      var url = c.mjpeg_url + (c.mjpeg_url.indexOf('?') === -1 ? '?' : '&') + '_ts=' + Date.now();
      this.drawer = {
        show: true,
        title: 'Directo · ' + c.label,
        subtitle: F.escape(c.code) + ' · ' + F.escape(c.endpoint),
        content: '<div class="card"><div class="card-body">'
          + '<img alt="Directo de ' + F.escape(c.label) + '" style="width:100%;border-radius:8px;background:#0b1220" src="' + F.escape(url) + '">'
          + '<p class="small muted" style="margin-top:10px">Flujo MJPEG en directo. Se detiene al cerrar esta ventana.</p>'
          + '</div></div>',
        footer: '<button class="btn btn-o" @click="drawer.show=false">Detener</button>'
      };
    };

    o.archiveHotelCamera = async function (id) {
      if (!confirm('¿Archivar esta cámara? Los clips históricos se conservan.')) return;
      this.setHotelBusy(id, true);
      try {
        await this.api('/api/v1/hotel-cameras/' + id, { method: 'DELETE' });
        this.toastOk('Cámara archivada');
        await this.loadHotelCamerasV2();
      } catch (e) {
        this.toastErr(e.message);
      } finally { this.setHotelBusy(id, false); }
    };

    o.renderRoomHotelCameras = function (roomId) {
      var d = this.roomHotelCameras;
      if (!d) return '';
      var assigned = d.items || [];
      var slot = d.slot || null;
      var slotLabel = slot && slot.label ? String(slot.label) : null;
      var rows = assigned.map(function (c) {
        return '<tr><td><b>' + F.escape(c.label) + '</b><div class="small muted">' + F.escape(c.endpoint) + '</div></td>'
          + '<td>' + this.hotelProbeBadge(c) + '</td>'
          + '<td>' + F.escape((c.slots || []).map(function (sl) { return sl.label; }).join(', ') || '—') + '</td></tr>';
      }, this).join('');
      var es = (this.roomHotelEvents && this.roomHotelEvents.items) || [];
      var evRows = [];
      es.forEach(function (e) {
        var clips = (e.clips || []).map(function (cl) {
          if (cl.video_url) {
            return '<button class="btn btn-o btn-xs" @click="openHotelClip(' + cl.id + ')">▶ ' + F.escape(cl.camera_label || ('#' + cl.camera_id)) + '</button>';
          }
          return '<span class="badge badge-soft">' + F.escape(cl.camera_label || ('#' + cl.camera_id)) + ': ' + F.escape(cl.status) + '</span>';
        }).join(' ') || '<span class="muted small">sin clips</span>';
        evRows.push('<tr><td class="small">' + F.dateTime(e.occurred_at) + '</td>'
          + '<td>' + (e.event_type === 'ENTRY' ? 'Entrada' : (e.event_type === 'MOVEMENT' ? 'Movimiento' : 'Salida')) + '</td>'
          + '<td>' + F.badge(e.event_status) + '</td>'
          + '<td>' + F.escape(e.credential_type || '—') + '</td>'
          + '<td>' + clips + '</td></tr>');
      });
      var head = slotLabel
        ? 'Cámaras del hueco ' + F.escape(slotLabel)
        : 'Esta habitación no está en el plano';
      var sub = slotLabel
        ? (assigned.length ? assigned.length + ' cámara(s) del hueco · 15 s por entrada/salida' : 'El hueco no tiene cámaras')
        : 'Sin hueco asignado no se graba vídeo';
      return '<div class="card" style="margin-top:12px"><div class="card-head"><h3>' + head + '</h3><p>'
        + sub + '</p></div><div class="card-body">'
        + this.v2Table(['Cámara', 'Estado', 'Huecos'], rows, slotLabel ? 'El hueco no tiene cámaras' : 'Asigna la sala a un hueco del plano')
        + '<div class="row-actions" style="margin-top:10px"><a class="btn btn-o btn-sm" href="#hc" @click.prevent="nav(\'hc\')">Gestionar cámaras por hueco</a></div>'
        + '<div style="margin-top:14px"><h4 style="margin:0 0 6px">Últimos eventos</h4>'
        + this.v2Table(['Fecha', 'Tipo', 'Estado', 'Credencial', 'Clips'], evRows, 'Sin eventos de cámara todavía')
        + '</div></div></div>';
    };

    o.openHotelClip = async function (clipId) {
      try {
        var r = await this.api('/api/v1/hotel-camera-clips/' + clipId);
        var c = r.clip || r;
        var dur = c.duration_s != null ? c.duration_s + ' s' : '—';
        var audio = c.audio_present === true ? 'sí' : (c.audio_present === false ? 'no' : '—');
        this.drawer = {
          show: true,
          title: 'Clip de cámara',
          subtitle: F.escape(c.camera_label || '') + ' · ' + F.escape(String(c.event_type || '')) + ' · ' + dur,
          content: '<div class="card"><div class="card-body">'
            + (c.video_url
              ? '<video controls preload="metadata" style="width:100%;max-height:60vh;border-radius:8px" src="' + c.video_url + '"></video>'
                + '<div class="row-actions" style="margin-top:10px"><a class="btn btn-o btn-sm" href="' + c.video_url + '" download>Descargar MP4</a></div>'
              : '<div class="empty"><h3>Clip no reproducible</h3><p>Estado: ' + F.escape(c.status || '—') + (c.error ? ' · ' + F.escape(c.error) : '') + '</p></div>')
            + '<p class="small muted" style="margin-top:10px">Duración: ' + dur + ' · Audio: ' + audio + (c.size_bytes ? ' · ' + Math.round(c.size_bytes / 1024) + ' KB' : '') + '</p>'
            + '<div class="row-actions" style="margin-top:8px"><button class="btn btn-d btn-sm" @click="deleteHotelClip(' + clipId + ')">Borrar clip</button></div>'
            + '</div></div>',
          footer: '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
        };
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.deleteHotelClip = async function (clipId) {
      if (!confirm('¿Borrar este clip? Esta acción no se puede deshacer.')) return;
      try {
        await this.api('/api/v1/hotel-camera-clips/' + clipId, { method: 'DELETE' });
        this.toastOk('Clip borrado');
        this.drawer.show = false;
        if (this.p === 'hc') this.loadHotelCamerasV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    /* ═══════════════════════════════════════════════════════════════
       F147 — SERVIDORES Y ANTENAS ZIGBEE
       ═══════════════════════════════════════════════════════════════ */
    o.loadZigbeeServersV2 = async function () {
      this.zigbeeServersLoading = true;
      try {
        var d = await this.api('/api/v1/zigbee/servers');
        this.zigbeeServers = d.items || d || [];
      } catch (e) {
        this.zigbeeServers = null;
        this.toastErr(e.message);
      } finally {
        this.zigbeeServersLoading = false;
      }
    };

    o.serverEnvLabel = function (env) {
      return ({ production: 'Producción', development: 'Desarrollo', staging: 'Staging', other: 'Otro' })[env] || env || '—';
    };

    o.serversPageV2 = function () {
      if (this.zigbeeServersLoading && !this.zigbeeServers) return this.v2SkeletonDashboard();
      var list = this.zigbeeServers || [];
      var that = this;
      var f = this.serverForm;
      var rows = list.map(function (s) {
        var busy = that.serverBusy[s.id];
        return '<tr>'
          + '<td><b>' + F.escape(s.name) + '</b><div class="small muted mono">' + F.escape(s.code) + '</div></td>'
          + '<td class="small">' + F.escape(s.address || '—') + '<div class="small muted">' + F.escape(that.serverEnvLabel(s.environment)) + '</div></td>'
          + '<td class="small"><code>' + F.escape(s.access_command || '—') + '</code></td>'
          + '<td>' + s.antenna_count + '</td>'
          + '<td>' + (s.enabled ? F.badge('online', 'Habilitado') : F.badge('offline', 'Deshabilitado')) + '</td>'
          + '<td><div class="row-actions">'
          + '<button class="btn btn-o btn-xs" @click="editServer(' + s.id + ')" ' + (busy ? 'disabled' : '') + '>Editar</button>'
          + '<button class="btn btn-o btn-xs" @click="probeServer(' + s.id + ')" ' + (busy ? 'disabled' : '') + '>Comprobar</button>'
          + '<button class="btn btn-d btn-xs" @click="deleteServer(' + s.id + ')" ' + (busy ? 'disabled' : '') + '>Eliminar</button>'
          + '</div></td></tr>';
      });
      var title = f.id ? 'Editar servidor #' + f.id : 'Nuevo servidor Zigbee';
      return '<div class="page-head"><div><h1>' + F.escape(this.pageTitle()) + '</h1><p>' + F.escape(this.pageSubtitle()) + '</p></div>'
        + '<div class="page-actions"><button class="btn btn-o" @click="loadZigbeeServersV2()">↻ Recargar</button></div></div>'
        + '<div class="card"><div class="card-head"><h3>' + F.escape(title) + '</h3><p>IP, descripción y forma de acceso. La aplicación nunca ejecuta el comando SSH desde este formulario.</p></div>'
        + '<div class="card-body"><div class="form-grid">'
        + '<label class="field"><span>Código interno</span><input type="text" x-model="serverForm.code" maxlength="32" placeholder="hotel"></label>'
        + '<label class="field"><span>Nombre</span><input type="text" x-model="serverForm.name" maxlength="128" placeholder="Servidor Zigbee hotel"></label>'
        + '<label class="field" style="grid-column:1/-1"><span>Descripción</span><input type="text" x-model="serverForm.description" maxlength="255"></label>'
        + '<label class="field"><span>Dirección / IP</span><input type="text" x-model="serverForm.address" maxlength="128" placeholder="127.0.0.1"></label>'
        + '<label class="field"><span>Entorno</span><select x-model="serverForm.environment"><option value="production">Producción</option><option value="development">Desarrollo</option><option value="staging">Staging</option><option value="other">Otro</option></select></label>'
        + '<label class="field" style="grid-column:1/-1"><span>Forma de acceso</span><input type="text" x-model="serverForm.access_command" maxlength="255" placeholder="ssh -i /root/.ssh/id_ed25519_cerraduras -p 2222 lock@127.0.0.1"><small class="muted">Solo informativo. No incluyas contraseñas.</small></label>'
        + '<label class="field"><span>Habilitado</span><select x-model="serverForm.enabled"><option :value="true">Sí</option><option :value="false">No</option></select></label>'
        + '<label class="field" style="grid-column:1/-1"><span>Notas</span><textarea x-model="serverForm.notes" rows="2"></textarea></label>'
        + '</div><div class="row-actions" style="margin-top:10px">'
        + '<button class="btn btn-p" @click="saveServer()">' + (f.id ? 'Guardar cambios' : 'Crear servidor') + '</button>'
        + '<button class="btn btn-o" @click="resetServerForm()">Limpiar</button>'
        + '</div></div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Servidores</h3><p>' + list.length + ' servidor(es)</p></div><div class="card-body">'
        + this.v2Table(['Servidor', 'Dirección', 'Acceso', 'Antenas', 'Estado', ''], rows, 'Sin servidores dados de alta')
        + '</div></div>';
    };

    o.resetServerForm = function () {
      this.serverForm = { id: null, code: '', name: '', description: '', address: '', access_command: '', environment: 'other', enabled: true, notes: '' };
    };

    o.editServer = function (id) {
      var s = (this.zigbeeServers || []).filter(function (x) { return Number(x.id) === Number(id); })[0];
      if (!s) return;
      this.serverForm = {
        id: s.id,
        code: s.code,
        name: s.name,
        description: s.description || '',
        address: s.address || '',
        access_command: s.access_command || '',
        environment: s.environment || 'other',
        enabled: !!s.enabled,
        notes: s.notes || ''
      };
      window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    o.saveServer = async function () {
      var f = this.serverForm;
      var body = {
        code: f.code,
        name: f.name,
        description: f.description || null,
        address: f.address || null,
        access_command: f.access_command || null,
        environment: f.environment,
        enabled: !!f.enabled,
        notes: f.notes || null
      };
      try {
        if (f.id) {
          await this.api('/api/v1/zigbee/servers/' + f.id, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        } else {
          await this.api('/api/v1/zigbee/servers', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        }
        this.toastOk(f.id ? 'Servidor actualizado' : 'Servidor creado');
        this.resetServerForm();
        await this.loadZigbeeServersV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.deleteServer = async function (id) {
      if (!confirm('¿Eliminar este servidor? Debe no tener antenas.')) return;
      try {
        await this.api('/api/v1/zigbee/servers/' + id, { method: 'DELETE' });
        this.toastOk('Servidor eliminado');
        await this.loadZigbeeServersV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.probeServer = async function (id) {
      this.serverBusy[id] = true;
      try {
        var r = await this.api('/api/v1/zigbee/servers/' + id + '/probe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        var rows = (r.antennas || []).map(function (a) {
          return '<tr><td>' + F.escape(a.code) + '</td><td>' + (a.ok ? F.badge('online', 'OK') : F.badge('offline', 'Sin respuesta')) + '</td><td class="small">' + (a.ok ? (a.devices + ' dispositivos') : F.escape(a.error || '—')) + '</td></tr>';
        });
        this.drawer = {
          show: true,
          title: 'Sonda del servidor',
          subtitle: r.server ? r.server.name : '',
          content: this.v2Table(['Antena', 'Estado', 'Detalle'], rows, 'El servidor no tiene antenas'),
          footer: '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
        };
        await this.loadZigbeeAntennasV2();
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        this.serverBusy[id] = false;
      }
    };

    o.loadZigbeeAntennasV2 = async function () {
      this.antennasLoading = true;
      try {
        var d = await this.api('/api/v1/zigbee/antennas');
        this.antennas = d.items || d || [];
        if (!this.zigbeeServers) await this.loadZigbeeServersV2();
      } catch (e) {
        this.antennas = null;
        this.toastErr(e.message);
      } finally {
        this.antennasLoading = false;
      }
    };

    o.antennaPipelineBadge = function (a) {
      var p = (a && a.pipeline) || {};
      var state = String(p.state || 'unknown');
      var map = { ok: 'online', stopped: 'offline', disconnected: 'offline', stale: 'warning', unknown: 'unknown', disabled: 'soft' };
      var label = { ok: 'Ingesta OK', stopped: 'Ingesta parada', disconnected: 'Sin conexión', stale: 'Ingesta atrasada', unknown: 'Sin datos', disabled: 'Deshabilitada' };
      return F.badge(map[state] || 'unknown', label[state] || state);
    };

    o.antennaProbeBadge = function (a) {
      if (a.probe_state === 'ok') return F.badge('online', 'Broker OK');
      if (a.probe_state === 'unreachable') return F.badge('offline', 'Sin respuesta');
      return F.badge('unknown', 'Sin verificar');
    };

    o.antennasPageV2 = function () {
      if (this.antennasLoading && !this.antennas) return this.v2SkeletonDashboard();
      var list = this.antennas || [];
      var that = this;
      var f = this.antennaForm;
      var servers = this.zigbeeServers || [];
      var rows = list.map(function (a) {
        var busy = that.antennaBusy[a.id];
        return '<tr>'
          + '<td><b>' + F.escape(a.external_name) + '</b><div class="small muted mono">' + F.escape(a.code) + ' · ' + F.escape(a.pipeline_profile) + '</div></td>'
          + '<td class="small">' + F.escape(a.server_name || '—') + '</td>'
          + '<td class="small mono">' + F.escape(a.coordinator_ieee || '—') + '<div class="small muted">canal ' + (a.channel || '—') + ' · PAN ' + (a.pan_id || '—') + '</div></td>'
          + '<td class="small"><code>' + F.escape(a.mqtt_host + ':' + a.mqtt_port) + '</code><div class="small muted">' + F.escape(a.topic_prefix) + '</div></td>'
          + '<td class="small">' + a.pack_count + ' packs · ' + a.device_count + ' disp.</td>'
          + '<td>' + that.transferConnBadge(a.connectivity) + '<div class="small" style="margin-top:4px">' + that.antennaPipelineBadge(a) + '</div><div class="small" style="margin-top:4px">' + that.antennaProbeBadge(a) + (a.config_pending ? ' <span class="small muted">config pendiente</span>' : '') + '</div></td>'
          + '<td><div class="row-actions">'
          + '<button class="btn btn-o btn-xs" @click="refreshAntennaConnectivity()" ' + (busy ? 'disabled' : '') + '>Estado</button>'
          + '<button class="btn btn-o btn-xs" @click="editAntenna(' + a.id + ')" ' + (busy ? 'disabled' : '') + '>Editar</button>'
          + '<button class="btn btn-o btn-xs" @click="probeAntenna(' + a.id + ')" ' + (busy ? 'disabled' : '') + '>Probar</button>'
          + '<button class="btn btn-o btn-xs" @click="openAntennaDevices(' + a.id + ')">Dispositivos</button>'
          + '<button class="btn btn-o btn-xs" @click="pairAntenna(' + a.id + ')" ' + (busy ? 'disabled' : '') + '>Emparejar</button>'
          + '<button class="btn btn-o btn-xs" @click="applyAntennaPipeline(' + a.id + ')" ' + (busy ? 'disabled' : '') + '>Aplicar</button>'
          + '<button class="btn btn-d btn-xs" @click="deleteAntenna(' + a.id + ')" ' + (busy ? 'disabled' : '') + '>Eliminar</button>'
          + '</div></td></tr>';
      });
      var serverOpts = servers.map(function (s) {
        return '<option :value="' + s.id + '">' + F.escape(s.name) + '</option>';
      }).join('');
      var title = f.id ? 'Editar antena #' + f.id : 'Nueva antena Zigbee';
      return '<div class="page-head"><div><h1>' + F.escape(this.pageTitle()) + '</h1><p>' + F.escape(this.pageSubtitle()) + '</p></div>'
        + '<div class="page-actions"><button class="btn btn-o" @click="loadZigbeeAntennasV2()">↻ Recargar</button></div></div>'
        + '<div class="card"><div class="card-head"><h3>' + F.escape(title) + '</h3><p>La contraseña MQTT se guarda en un fichero 0600 y nunca se devuelve.</p></div>'
        + '<div class="card-body"><div class="form-grid">'
        + '<label class="field"><span>Nombre interno</span><input type="text" x-model="antennaForm.code" maxlength="32" placeholder="hotel-1"></label>'
        + '<label class="field"><span>Nombre externo</span><input type="text" x-model="antennaForm.external_name" maxlength="128" placeholder="Antena hotel · principal"></label>'
        + '<label class="field" style="grid-column:1/-1"><span>Descripción</span><input type="text" x-model="antennaForm.description" maxlength="255"></label>'
        + '<label class="field"><span>Servidor</span><select x-model="antennaForm.server_id"><option value="">—</option>' + serverOpts + '</select></label>'
        + '<label class="field"><span>Perfil de pipeline</span><input type="text" x-model="antennaForm.pipeline_profile" maxlength="32" placeholder="prod / dev / hotel-2"><small class="muted">Clave técnica única. Las dos actuales son prod y dev.</small></label>'
        + '<label class="field"><span>Host MQTT</span><input type="text" x-model="antennaForm.mqtt_host" maxlength="128"></label>'
        + '<label class="field"><span>Puerto MQTT</span><input type="number" min="1" max="65535" x-model.number="antennaForm.mqtt_port"></label>'
        + '<label class="field"><span>Usuario MQTT</span><input type="text" x-model="antennaForm.mqtt_username" maxlength="64"></label>'
        + '<label class="field"><span>Contraseña MQTT</span><input type="password" autocomplete="new-password" x-model="antennaForm.password" placeholder="Dejar en blanco para conservar"><small class="muted">Write-only.</small></label>'
        + '<label class="field"><span>Prefijo de topics</span><input type="text" x-model="antennaForm.topic_prefix" maxlength="64" placeholder="zigbee2mqtt"></label>'
        + '<label class="field"><span>Habilitada</span><select x-model="antennaForm.enabled"><option :value="true">Sí</option><option :value="false">No</option></select></label>'
        + '</div><div class="row-actions" style="margin-top:10px">'
        + '<button class="btn btn-p" @click="saveAntenna()">' + (f.id ? 'Guardar cambios' : 'Crear antena') + '</button>'
        + '<button class="btn btn-o" @click="resetAntennaForm()">Limpiar</button>'
        + '</div><p class="small muted" style="margin-top:8px">Al crear, el mapa, el spool y las unidades se derivan del código. Usa «Aplicar» para materializar el pipeline en el host.</p>'
        + '</div></div>'
        + '<div class="card" style="margin-top:12px"><div class="card-head"><h3>Antenas</h3><p>' + list.length + ' antena(s)</p></div><div class="card-body">'
        + this.v2Table(['Antena', 'Servidor', 'Coordinador', 'Broker', 'Carga', 'Estado', ''], rows, 'Sin antenas dadas de alta')
        + '</div></div>';
    };

    o.resetAntennaForm = function () {
      this.antennaForm = { id: null, code: '', external_name: '', description: '', server_id: '', enabled: true, pipeline_profile: '', topic_prefix: 'zigbee2mqtt', mqtt_host: '127.0.0.1', mqtt_port: 1883, mqtt_username: '', password: '' };
    };

    o.editAntenna = function (id) {
      var a = (this.antennas || []).filter(function (x) { return Number(x.id) === Number(id); })[0];
      if (!a) return;
      this.antennaForm = {
        id: a.id,
        code: a.code,
        external_name: a.external_name,
        description: a.description || '',
        server_id: a.server_id,
        enabled: !!a.enabled,
        pipeline_profile: a.pipeline_profile,
        topic_prefix: a.topic_prefix || 'zigbee2mqtt',
        mqtt_host: a.mqtt_host,
        mqtt_port: a.mqtt_port,
        mqtt_username: a.mqtt_username,
        password: ''
      };
      window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    o.saveAntenna = async function () {
      var f = this.antennaForm;
      if (!f.server_id) { this.toastErr('Selecciona un servidor'); return; }
      var body = {
        code: f.code,
        external_name: f.external_name,
        description: f.description || null,
        server_id: Number(f.server_id),
        enabled: !!f.enabled,
        pipeline_profile: f.pipeline_profile,
        topic_prefix: f.topic_prefix,
        mqtt_host: f.mqtt_host,
        mqtt_port: Number(f.mqtt_port),
        mqtt_username: f.mqtt_username
      };
      if (f.password) body.password = f.password;
      try {
        if (f.id) {
          await this.api('/api/v1/zigbee/antennas/' + f.id, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        } else {
          await this.api('/api/v1/zigbee/antennas', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        }
        this.toastOk(f.id ? 'Antena actualizada' : 'Antena creada');
        this.resetAntennaForm();
        await this.loadZigbeeAntennasV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.deleteAntenna = async function (id) {
      if (!confirm('¿Eliminar esta antena? No debe tener packs ni dispositivos.')) return;
      try {
        await this.api('/api/v1/zigbee/antennas/' + id, { method: 'DELETE' });
        this.toastOk('Antena eliminada');
        await this.loadZigbeeAntennasV2();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.probeAntenna = async function (id) {
      this.antennaBusy[id] = true;
      try {
        var r = await this.api('/api/v1/zigbee/antennas/' + id + '/probe', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        var a = r.antenna || {};
        var info = r.info || {};
        var net = info.network || {};
        var coord = info.coordinator || {};
        var rows = (r.devices || []).map(function (d) {
          return '<tr><td class="mono small">' + F.escape(d.ieee) + '</td><td>' + F.escape(d.friendly_name || '—') + '</td>'
            + '<td class="small">' + F.escape(d.model_id || '—') + '<div class="small muted">' + F.escape(d.manufacturer || '') + '</div></td>'
            + '<td>' + (d.interview_completed ? F.badge('online', 'OK') : F.badge('warning', d.interview_state || 'pendiente')) + '</td>'
            + '<td class="small">' + (d.linked ? (F.escape((d.device && d.device.pack_code) || '—') + ' · ' + F.escape((d.device && d.device.room_code) || '')) : '<span class="muted">sin alta en BD</span>') + '</td></tr>';
        });
        this.drawer = {
          show: true,
          title: 'Antena ' + (a.external_name || ''),
          subtitle: 'Coordinador ' + (coord.ieee_address || a.coordinator_ieee || '—') + ' · canal ' + (net.channel || a.channel || '—') + ' · PAN ' + (net.pan_id || a.pan_id || '—') + ' · Z2M ' + (info.version || a.z2m_version || '—'),
          content: this.v2Table(['IEEE', 'Nombre Z2M', 'Modelo', 'Entrevista', 'Vinculación'], rows, 'La antena no publica dispositivos'),
          footer: '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
        };
        await this.loadZigbeeAntennasV2();
        if (this.p === 'pk') await this.loadPacks();
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        this.antennaBusy[id] = false;
      }
    };

    o.openAntennaDevices = async function (id) {
      try {
        var r = await this.api('/api/v1/zigbee/antennas/' + id + '/devices');
        var rows = (r.items || []).map(function (d) {
          return '<tr><td class="mono small">' + F.escape(d.ieee) + '</td><td>' + F.escape(d.friendly_name || '—') + '</td>'
            + '<td class="small">' + F.escape(d.model_id || '—') + '</td>'
            + '<td>' + (d.interview_completed ? F.badge('online', 'OK') : F.badge('warning', d.interview_state || 'pendiente')) + '</td>'
            + '<td class="small">' + (d.linked ? (F.escape((d.device && d.device.pack_code) || '—') + ' · ' + F.escape((d.device && d.device.room_code) || '')) : '<span class="muted">sin alta en BD</span>') + '</td></tr>';
        });
        this.drawer = {
          show: true,
          title: 'Dispositivos en la antena',
          subtitle: 'Lectura de bridge/devices; verde = entrevista completada',
          content: this.v2Table(['IEEE', 'Nombre Z2M', 'Modelo', 'Entrevista', 'Pack / sala'], rows, 'Sin dispositivos'),
          footer: '<button class="btn btn-o" @click="drawer.show=false">Cerrar</button>'
        };
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.pairAntenna = async function (id) {
      if (!confirm('Se abrirá el emparejamiento 240 s en esta antena. ¿Continuar?')) return;
      this.antennaBusy[id] = true;
      try {
        var r = await this.api('/api/v1/zigbee/antennas/' + id + '/pairing', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ seconds: 240 }) });
        this.toastOk('Emparejamiento abierto 240 s');
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        this.antennaBusy[id] = false;
      }
    };

    o.applyAntennaPipeline = async function (id) {
      if (!confirm('Esto escribe la configuración de la antena en el host y puede arrancar sus unidades. ¿Continuar?')) return;
      this.antennaBusy[id] = true;
      try {
        var r = await this.api('/api/v1/zigbee/antennas/' + id + '/pipeline/apply', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ confirm: true }) });
        this.toastOk('Pipeline aplicado: ' + (r.steps || []).join(', '));
        await this.loadZigbeeAntennasV2();
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        this.antennaBusy[id] = false;
      }
    };

    /* ── Cambio de antena de un pack (F147 + F150) ─────────────────── */
    o.transferKindLabel = function (kind) {
      return ({ PROXIMITY: 'Puerta', PRESENCE: 'Radar', SWITCH: 'Luz' })[String(kind || '').toUpperCase()] || kind || '—';
    };

    o.transferStatusLabel = function (status) {
      return ({
        PENDING: 'en cola', DETECTED: 'detectado', ADOPTED: 'vinculado', SKIPPED: 'ya estaba',
        FAILED: 'falló', NOT_SEEN: 'no apareció',
        pending: 'pendiente', already: 'ya estaba', wait: 'esperando', error: 'error'
      })[status] || status || '—';
    };

    /* F153: la verificación dice la verdad: listado ≠ con datos ≠ perdido. */
    o.transferVerifyLabel = function (state) {
      return ({
        VERIFIED_LIVE: { text: '✔ datos reales', color: '#4caf93' },
        VERIFIED: { text: '✔ verificado', color: '#4caf93' },
        LISTED: { text: '· listado, sin datos', color: '#8b8fa3' },
        AWAITING_PHYSICAL: { text: '⚠ abre y cierra el sensor', color: '#e0a33a' },
        UNVERIFIED: { text: 'sin datos aún', color: '#e0a33a' },
        LOST: { text: '✖ perdido', color: '#d05c5c' },
        PENDING: { text: '', color: '#8b8fa3' }
      })[state] || { text: '', color: '#8b8fa3' };
    };

    o.transferOutcomeLabel = function (status) {
      return ({
        IN_PROGRESS: 'En curso', COMPLETED: 'Completada',
        PENDING_VERIFICATION: 'Pendiente de verificar', PARTIAL: 'Parcial',
        DEGRADED: 'Degradada (dispositivo perdido)', FAILED: 'Fallida', CANCELLED: 'Cancelada'
      })[status] || status || '—';
    };

    o.transferPhaseLabel = function (phase) {
      return ({
        PREFLIGHT: 'Preparando', WINDOW_OPENING: 'Abriendo emparejamiento',
        WAITING_DEVICES: 'Esperando dispositivos', ADOPTING: 'Vinculando',
        VERIFYING: 'Verificando', SOURCE_CLEANUP: 'Limpiando antena anterior',
        WINDOW_CLOSING: 'Cerrando ventana', DONE: 'Terminado',
        PENDING: 'en cola', WAITING: 'esperando', JOINED: 'unido',
        INTERVIEW: 'entrevista', READY: 'listo', RENAMED: 'renombrado',
        ADOPTED: 'vinculado', VERIFIED: 'verificado', CLEANED: 'retirado del origen',
        FAILED: 'falló', NOT_SEEN: 'no apareció'
      })[phase] || phase || '—';
    };

    o.transferConnBadge = function (conn) {
      var c = conn || {};
      if (c.online) {
        var extra = c.permit_join ? ' · ventana abierta' : '';
        return F.badge('online', 'Conectada' + extra);
      }
      var label = ({
        disabled: 'Deshabilitada', ingress_stopped: 'Ingesta parada',
        ingress_stale: 'Ingesta atrasada', ingress_missing: 'Sin datos de ingesta',
        disconnected: 'Sin broker', broker_unreachable: 'Sin broker',
        z2m_offline: 'Z2M apagado', bridge_unknown: 'Sin estado de Z2M',
        coordinator_mismatch: 'Coordinador distinto', unknown: 'Sin comprobar'
      })[c.state] || 'No conectada';
      return F.badge('offline', label);
    };

    o.antennaConn = function (a) {
      return (a && a.connectivity) || {};
    };

    o.refreshAntennaConnectivity = async function () {
      try {
        var d = await this.api('/api/v1/zigbee/antennas/connectivity');
        var map = {};
        (d.items || []).forEach(function (i) { map[i.id] = i.connectivity; });
        (this.antennas || []).forEach(function (a) { if (map[a.id]) a.connectivity = map[a.id]; });
        if (this.transfer && this.transfer.open && this.transfer.stage === 'choose') this.renderTransfer();
        this.toastOk('Conectividad de antenas actualizada');
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.openAntennaTransfer = async function (packId) {
      this.stopTransferPolling();
      var pack = (this.packs || []).filter(function (p) { return Number(p.id) === Number(packId); })[0] || null;
      if (!this.antennas) await this.loadZigbeeAntennasV2();
      this.transfer = {
        packId: packId, pack: pack, antennaId: '', stage: 'choose', preview: null,
        data: null, busy: false, error: null, confirmed: false, open: true
      };
      // F150/F153.2: si el pack ya tiene una transferencia abierta, degradada o
      // pendiente de verificar, se retoma en vez de empezar otra.
      try {
        var active = await this.api('/api/v1/device-packs/' + packId + '/antenna-transfer/resumable');
        if (active && active.transfer) {
          this.transfer.data = active;
          this.transfer.antennaId = active.transfer.to_antenna_id;
          this.transfer.stage = 'progress';
          this.renderTransfer();
          if (active.transfer.status === 'IN_PROGRESS') this.startTransferPolling();
          return;
        }
      } catch (e) {
        if (e.code !== 'not_found') this.toastErr(e.message);
      }
      this.renderTransfer();
    };

    o.renderTransfer = function () {
      var t = this.transfer || {};
      var list = (this.antennas || []).filter(function (a) { return a.enabled; });
      var pack = t.pack || {};
      var content = '';
      var footer = '';
      var subtitle = pack.code ? (pack.code + ' · ' + (pack.name || '')) : '';

      if (t.stage === 'choose') {
        var packAntenna = Number(pack.antenna_id || 0);
        var opts = list.map(function (a) {
          var selected = Number(t.antennaId) === Number(a.id);
          var conn = o.antennaConn(a);
          var isCurrent = Number(a.id) === packAntenna;
          var offline = !conn.online;
          // F153.2: la antena actual se puede elegir para reparar los
          // dispositivos que la antena no tiene. Solo se bloquea si está caída.
          var disabled = offline;
          var reason = isCurrent ? 'Antena actual del pack · se puede reparar aquí'
            : (offline ? (conn.detail || 'Antena no conectada') : (a.server_name || ''));
          return '<button type="button" class="btn ' + (selected ? 'btn-p' : 'btn-o') + '" style="margin:4px 6px 4px 0;display:block;width:100%;text-align:left" '
            + (disabled ? 'disabled ' : '') + '@click="selectTransferAntenna(' + a.id + ')">'
            + '📡 ' + F.escape(a.external_name)
            + ' <span class="small muted">· ' + F.escape(a.server_name || '') + '</span><br>'
            + '<span class="small">' + o.transferConnBadge(conn) + ' <span class="muted">' + F.escape(reason) + '</span></span>'
            + '</button>';
        }).join('');
        var offlineCount = list.filter(function (a) { return !o.antennaConn(a).online; }).length;
        content = '<div class="card"><div class="card-body">'
          + '<p>Antena actual: <b>' + F.escape(pack.antenna_name || 'sin antena') + '</b>'
          + (pack.pending_antenna_name ? ' · pendiente: <b>' + F.escape(pack.pending_antenna_name) + '</b>' : '')
          + (pack.antenna_state && pack.antenna_state !== 'STABLE' ? ' · estado <b>' + F.escape(pack.antenna_state) + '</b>' : '') + '</p>'
          + '<div class="field"><span>Antena destino <button class="btn btn-o btn-xs" @click="refreshAntennaConnectivity()">↻ Comprobar ahora</button></span><div>' + opts + '</div></div>'
          + (offlineCount
            ? '<div class="alert warning"><span>⚠️</span><span>Solo se pueden elegir antenas conectadas. ' + offlineCount + ' antena(s) sin conexión quedan deshabilitadas con su motivo.</span></div>'
            : '')
          + '<p class="small muted">Solo se mueven los dispositivos Zigbee del pack (puerta, radar y luz). El lector, la cerradura y las cámaras no cambian de antena.</p>'
          + '</div></div>';
        footer = '<button class="btn btn-o" @click="closeAntennaTransfer()">Cancelar</button>'
          + '<button class="btn btn-p" @click="previewAntennaTransfer()" ' + (t.antennaId ? '' : 'disabled') + '>Continuar</button>';
        if (!list.length) content += '<div class="alert danger">No hay antenas habilitadas.</div>';
      } else if (t.stage === 'preview') {
        var p = t.preview || {};
        var devs = p.devices || [];
        var rows = devs.map(function (d) {
          return '<tr><td>' + F.escape(o.transferKindLabel(d.kind)) + '</td><td class="mono small">' + F.escape(d.ieee) + '</td>'
            + '<td>' + F.escape(d.friendly_name || '—') + '</td>'
            + '<td class="small">' + F.escape(d.current_antenna_name || 'sin antena') + '</td>'
            + '<td>' + (d.status === 'already' ? F.badge('online', 'ya estaba')
              : (d.status === 'error' ? F.badge('offline', 'error')
                : (d.listed_in_target === false ? F.badge('offline', 'sin antena') : F.badge('warning', 'pendiente')))) + '</td></tr>';
        });
        var instructions = (p.pairing_instructions || []).map(function (i) {
          return '<li><b>' + F.escape(i.label) + '</b>: ' + F.escape(i.instruction) + '</li>';
        }).join('');
        var blocked = (p.blocked || []).map(function (b) {
          return '<div class="alert danger"><span>⛔</span><span>' + F.escape(b.message) + '</span></div>';
        }).join('');
        content = '<div class="alert"><span>⚠️</span><span><b>Vas a mover ' + F.escape(pack.code || '') + '</b> de <b>'
          + F.escape((p.from_antenna && p.from_antenna.external_name) || pack.antenna_name || 'sin antena') + '</b> a <b>'
          + F.escape((p.to_antenna && p.to_antenna.external_name) || '') + '</b>.</span></div>'
          + (p.assign_only ? '<div class="alert info">El pack no tiene dispositivos Zigbee: se asignará la antena sin emparejar.</div>' : '')
          + (p.repair
            ? '<div class="alert info"><span>🔧</span><span><b>Modo reparar.</b> Esta ya es la antena del pack. Solo hay que emparejar de nuevo <b>'
              + (p.counts && p.counts.repair ? p.counts.repair : 0) + ' dispositivo(s)</b>: '
              + devs.filter(function (d) { return d.status !== 'already'; }).map(function (d) { return F.escape(d.label || d.kind); }).join(', ')
              + '. Los que ya funcionan no se tocan.</span></div>'
            : '')
          + (p.nothing_to_repair
            ? '<div class="alert warning"><span>✅</span><span>Todos los dispositivos del pack están en esta antena: no hay nada que reparar.</span></div>'
            : '')
          + (p.repair
            ? ''
            : '<div class="alert danger"><span>📣</span><span><b>Requisito imprescindible:</b> los <b>' + devs.length + ' dispositivos Zigbee</b> del pack deben estar <b>todos en modo emparejamiento</b> y cerca de la antena destino <b>antes de continuar</b>. Si alguno no está en emparejamiento, no se vinculará y el pack quedará PARCIAL.</span></div>')
          + (instructions ? '<div class="card"><div class="card-head"><h3>Cómo poner cada dispositivo en emparejamiento</h3></div><div class="card-body"><ul class="small">' + instructions + '</ul></div></div>' : '')
          + blocked
          + (p.warnings || []).map(function (w) { return '<div class="alert warning">' + F.escape(w) + '</div>'; }).join('')
          + this.v2Table(['Tipo', 'IEEE', 'Nombre destino', 'Antena actual', 'Estado'], rows, 'Sin dispositivos')
          + (p.requires_confirmation
            ? '<label class="small" style="display:flex;gap:8px;align-items:flex-start;margin-top:10px"><input type="checkbox" ' + (t.confirmed ? 'checked ' : '')
              + '@change="toggleTransferConfirm($event.target.checked)"><span>' + (p.repair ? 'Los dispositivos que faltan están en modo emparejamiento y junto a la antena.' : 'Todos los dispositivos del pack (<b>' + devs.length + '</b>) están en modo emparejamiento y junto a la antena destino.') + '</span></label>'
            : '')
          + (p.requires_recent_confirmation
            ? '<label class="small" style="display:flex;gap:8px;align-items:flex-start;margin-top:10px"><input type="checkbox" ' + (t.recentConfirm ? 'checked ' : '')
              + '@change="toggleTransferRecent($event.target.checked)"><span>Confirmo el cambio aunque este pack cambió de antena hace menos de 5 minutos. Dos cambios seguidos pueden dejar un dispositivo sin red.</span></label>'
            : '')
          + '<p class="small muted">La ventana estará abierta <b>' + (p.pairing_seconds || 240) + ' s</b>. Si alguno no se vincula, el pack quedará <b>PARCIAL</b> y podrás reintentar solo ese.</p>';
        footer = '<button class="btn btn-o" @click="backToChooseAntenna()">Volver</button>'
          + '<button class="btn btn-p" @click="startAntennaTransfer()" '
          + (p.can_start
            && (!p.requires_confirmation || t.confirmed)
            && (!p.requires_recent_confirmation || t.recentConfirm) ? '' : 'disabled') + '>'
          + (p.assign_only ? 'Asignar antena' : (p.repair ? 'Reparar los que faltan' : 'Abrir emparejamiento y vincular')) + '</button>';
      } else {
        var d2 = t.data || {};
        var tr = d2.transfer || {};
        var sum = d2.summary || {};
        var result = tr.result || null;
        var phases = ['WINDOW_OPENING', 'WAITING_DEVICES', 'ADOPTING', 'VERIFYING', 'SOURCE_CLEANUP', 'WINDOW_CLOSING', 'DONE'];
        var phaseIdx = phases.indexOf(tr.phase);
        if (phaseIdx < 0) phaseIdx = (tr.status === 'COMPLETED' || tr.status === 'PARTIAL') ? phases.length - 1 : 1;
        var stepList = phases.map(function (ph, i) {
          var cls = i < phaseIdx ? 'ok' : (i === phaseIdx ? 'on' : 'dim');
          var icon = i < phaseIdx ? '✔' : (i === phaseIdx ? '●' : '○');
          return '<span class="tchip" style="--tc:' + (cls === 'ok' ? '#4caf93' : (cls === 'on' ? '#6c8ee0' : '#8b8fa3'))
            + ';--tcbg:rgba(108,142,224,.10)">' + icon + ' ' + F.escape(o.transferPhaseLabel(ph)) + '</span>';
        }).join(' ');
        var secs = d2.seconds_left || 0;
        var total = (d2.to_antenna && d2.to_antenna.connectivity && d2.to_antenna.connectivity.permit_join_end) ? (t.preview && t.preview.pairing_seconds) || 240 : 240;
        var pct = Math.max(0, Math.min(100, Math.round((1 - (secs / Math.max(1, total))) * 100)));
        var rows2 = (tr.devices || []).map(function (d) {
          var color = d.status === 'ADOPTED' || d.status === 'SKIPPED' ? 'online' : (d.status === 'FAILED' || d.status === 'NOT_SEEN' ? 'offline' : 'warning');
          if (d.verify_state === 'LOST') color = 'offline';
          var v = o.transferVerifyLabel(d.verify_state);
          var verify = v.text ? ' <span class="small" style="color:' + v.color + '">' + F.escape(v.text) + '</span>' : '';
          var cleanup = d.source_cleanup_state === 'DONE' ? ' <span class="small muted">origen limpio</span>'
            : (d.source_cleanup_state === 'UNCONFIRMED' ? ' <span class="small" style="color:#e0a33a">origen SIN confirmar</span>'
              : (d.source_cleanup_state === 'AWAITING_SOURCE' ? ' <span class="small" style="color:#e0a33a">origen desconectado · retirada pendiente</span>'
                : (d.source_cleanup_state === 'DEFERRED' ? ' <span class="small muted">origen pendiente</span>' : '')));
          var when = d.left_at ? ' <span class="small muted">salió ' + F.escape(String(d.left_at).slice(11, 19)) + '</span>' : '';
          return '<tr><td>' + F.escape(o.transferKindLabel(d.kind)) + '</td><td class="mono small">' + F.escape(d.ieee) + '</td>'
            + '<td>' + F.escape(d.label || d.target_friendly || '—') + '</td>'
            + '<td>' + F.badge(color, o.transferStatusLabel(d.status)) + '<div class="small muted">' + F.escape(o.transferPhaseLabel(d.phase)) + verify + cleanup + when + '</div></td>'
            + '<td class="small">' + F.escape(d.error_message || d.error_code || '—') + '</td></tr>';
        });
        var events = (d2.events || []).slice(-12).map(function (ev) {
          var color = ev.level === 'error' ? '#d05c5c' : (ev.level === 'warn' ? '#e0a33a' : (ev.level === 'ok' ? '#4caf93' : '#8b8fa3'));
          var when = ev.event_at ? String(ev.event_at).slice(11, 19) : '';
          return '<div class="small" style="color:' + color + '"><span class="mono muted">' + F.escape(when) + '</span> ' + F.escape(ev.message || ev.code) + '</div>';
        }).join('');

        var banner = '';
        if (tr.from_antenna_id && Number(tr.from_antenna_id) === Number(tr.to_antenna_id)
          && tr.status === 'IN_PROGRESS') {
          banner = '<div class="alert info"><span>🔧</span><span><b>Reparando en la misma antena.</b> Solo se piden los dispositivos que faltan; el resto sigue como estaba. Quedan <b>' + secs + ' s</b>.</span></div>';
        } else if (tr.status === 'COMPLETED' && result) {
          banner = '<div class="alert" style="border-left:4px solid #4caf93"><span>✅</span><span>'
            + '<b>Pack vinculado a ' + F.escape(result.to_antenna_name || '') + '.</b><br>'
            + '<b>' + (result.adopted + result.skipped) + ' de ' + (result.adopted + result.skipped + result.failed) + '</b> dispositivos vinculados'
            + (result.skipped ? ' (' + result.skipped + ' ya estaban)' : '') + '.'
            + '<br>Ventana de emparejamiento: <b>' + (result.window_closed_confirmed_at ? 'cerrada y confirmada por la antena' : 'cerrada') + '</b>.'
            + '<br>Antena anterior: <b>' + (result.source_cleanup ? result.source_cleanup.done : 0) + ' retirados</b>'
            + ((result.source_cleanup && result.source_cleanup.pending) ? ', <b>' + result.source_cleanup.pending + ' pendientes</b> (se reintentará solo)' : '') + '.'
            + ((result.source_cleanup && result.source_cleanup.unconfirmed) ? '<br><b>' + result.source_cleanup.unconfirmed + '</b> retirada(s) del origen <b>sin confirmar</b> por la antena anterior.' : '')
            + ((result.source_cleanup && result.source_cleanup.awaiting_source) ? '<br><b>' + result.source_cleanup.awaiting_source + '</b> dispositivo(s) pendientes de retirar de la antena anterior: estaba <b>desconectada</b>. Se retirarán solos cuando vuelva.' : '')
            + (result.unverified ? '<br><b>' + result.unverified + '</b> vinculado(s) sin tráfico confirmado todavía; revisa que el dispositivo siga encendido.' : '')
            + ((result.awaiting_physical) ? '<br><b>' + result.awaiting_physical + '</b> sensor(es) esperando prueba física: abre y cierra la puerta.' : '')
            + '</span></div>';
        } else if (tr.status === 'PENDING_VERIFICATION' && result) {
          banner = '<div class="alert warning"><span>⏳</span><span>'
            + '<b>Vinculado, pero pendiente de confirmar.</b> La antena lo lista; falta un dato real del dispositivo'
            + (result.awaiting_physical ? ' (abre y cierra el sensor)' : '') + '. '
            + 'Si en 3 minutos no llega, el pack quedará PARCIAL.'
            + '</span></div>';
        } else if (tr.status === 'DEGRADED' && result) {
          banner = '<div class="alert danger"><span>📡</span><span>'
            + '<b>Dispositivo perdido después de vincularlo.</b> '
            + (result.lost ? result.lost + ' dispositivo(s) ya no están en la antena. ' : '')
            + 'La base de datos se había quedado con el estado anterior; ahora el pack figura <b>PARCIAL</b>. '
            + 'Reinicia el dispositivo y vuelve a emparejarlo.'
            + '</span></div>';
        } else if ((tr.status === 'PARTIAL' || tr.status === 'FAILED') && result) {
          banner = '<div class="alert danger"><span>⚠️</span><span>'
            + '<b>' + (result.adopted + result.skipped) + ' de ' + (result.adopted + result.skipped + result.failed) + ' dispositivos vinculados.</b> '
            + 'Los que faltan siguen en su antena anterior y el pack queda <b>PARCIAL</b>.'
            + '<br>Ventana: <b>' + (result.window_closed_confirmed_at ? 'cerrada y confirmada' : 'cerrada') + '</b>.'
            + '</span></div>';
        } else if (tr.status === 'CANCELLED') {
          banner = '<div class="alert warning"><span>⛔</span><span>Transferencia cancelada. El pack sigue en su antena anterior.</span></div>';
        } else {
          banner = '<div class="alert info"><span>⏳</span><span><b>Vinculando…</b> quedan <b>' + secs + ' s</b> de ventana. '
            + 'Pon cada dispositivo en modo emparejamiento si aún no lo has hecho.</span></div>';
        }

        content = banner
          + '<div class="small" style="margin:8px 0">' + stepList + '</div>'
          + (secs > 0 && tr.status === 'IN_PROGRESS'
            ? '<div style="height:8px;background:rgba(139,143,163,.18);border-radius:4px;overflow:hidden;margin-bottom:10px">'
              + '<div style="height:8px;width:' + pct + '%;background:#6c8ee0;transition:width .4s"></div></div>'
            : '')
          + this.v2Table(['Tipo', 'IEEE', 'Etiqueta', 'Estado', 'Motivo'], rows2, 'Sin dispositivos')
          + '<p class="small muted">Resumen: ' + (sum.adopted || 0) + ' vinculados · ' + (sum.skipped || 0) + ' ya estaban · '
          + (sum.pending || 0) + ' pendientes · ' + (sum.failed || 0) + ' con fallo · ' + (sum.verified_live || 0) + ' con datos reales · '
          + (sum.awaiting_physical || 0) + ' esperando prueba física · ' + (sum.lost || 0) + ' perdidos · '
          + (sum.cleanup_pending || 0) + ' con limpieza pendiente · ' + (sum.cleanup_unconfirmed || 0) + ' sin confirmar · '
          + (sum.cleanup_awaiting_source || 0) + ' esperando a la antena de origen.</p>'
          + (events ? '<details ' + (tr.status === 'IN_PROGRESS' ? '' : '') + '><summary class="small"><b>Registro de la transferencia</b></summary><div style="max-height:220px;overflow:auto;margin-top:6px">' + events + '</div></details>' : '');

        footer = '<button class="btn btn-o" @click="closeAntennaTransfer()">' + (tr.status === 'IN_PROGRESS' ? 'Seguir en segundo plano' : 'Cerrar') + '</button>';
        if (d2.actions && d2.actions.can_view_report) footer += '<button class="btn btn-o" @click="copyTransferReport()">Copiar informe</button>';
        if (d2.actions && d2.actions.can_cancel) footer += '<button class="btn btn-d" @click="cancelAntennaTransfer()">Cancelar</button>';
        if (d2.actions && d2.actions.can_finish) footer += '<button class="btn btn-o" @click="finishAntennaTransfer()">Cerrar ventana ya</button>';
        if (d2.actions && d2.actions.can_retry) footer += '<button class="btn btn-p" @click="retryAntennaTransfer()">Reintentar los que faltan</button>';
        if (d2.actions && d2.actions.can_recheck) footer += '<button class="btn btn-o" @click="recheckAntennaTransfer()">Comprobar ahora</button>';
      }

      this.drawer = {
        show: true,
        title: 'Cambiar de antena',
        subtitle: subtitle,
        content: content,
        footer: footer
      };
    };

    o.toggleTransferConfirm = function (value) {
      if (!this.transfer) return;
      this.transfer.confirmed = value === true;
      this.renderTransfer();
    };

    o.toggleTransferRecent = function (value) {
      if (!this.transfer) return;
      this.transfer.recentConfirm = value === true;
      this.renderTransfer();
    };

    o.recheckAntennaTransfer = async function () {
      var t = this.transfer || {};
      if (!t.data || !t.data.transfer) return;
      try {
        t.data = await this.api('/api/v1/zigbee/transfers/' + t.data.transfer.id + '/recheck', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        this.renderTransfer();
        await this.loadPacks();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.selectTransferAntenna = function (id) {
      this.transfer.antennaId = Number(id);
      this.renderTransfer();
    };

    o.backToChooseAntenna = function () {
      this.transfer.stage = 'choose';
      this.transfer.preview = null;
      this.transfer.confirmed = false;
      this.renderTransfer();
    };

    o.previewAntennaTransfer = async function () {
      var t = this.transfer;
      if (!t.antennaId) { this.toastErr('Selecciona una antena'); return; }
      t.busy = true;
      try {
        t.preview = await this.api('/api/v1/device-packs/' + t.packId + '/antenna-preview', {
          method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ antenna_id: Number(t.antennaId) })
        });
        t.stage = 'preview';
        t.confirmed = false;
        this.renderTransfer();
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        t.busy = false;
      }
    };

    o.startAntennaTransfer = async function () {
      var t = this.transfer;
      t.busy = true;
      try {
        var res = await this.api('/api/v1/device-packs/' + t.packId + '/antenna-transfer', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ antenna_id: Number(t.antennaId), pairing_confirmed: t.confirmed === true, confirm_recent: t.recentConfirm === true })
        });
        if (res.assigned) {
          this.toastOk('Antena asignada');
          this.stopTransferPolling();
          this.drawer.show = false;
          await this.loadPacks();
          return;
        }
        t.data = res;
        t.stage = 'progress';
        this.renderTransfer();
        this.startTransferPolling();
        this.toastOk('Ventana abierta: pon todos los dispositivos en emparejamiento');
      } catch (e) {
        this.toastErr(e.message);
      } finally {
        t.busy = false;
      }
    };

    o.startTransferPolling = function () {
      var that = this;
      this.stopTransferPolling();
      this._transferTimer = setInterval(function () { that.pollAntennaTransfer(); }, 1000);
    };

    o.stopTransferPolling = function () {
      if (this._transferTimer) {
        clearInterval(this._transferTimer);
        this._transferTimer = null;
      }
    };

    o.pollAntennaTransfer = async function () {
      var t = this.transfer || {};
      if (!this.drawer.show || !t.open || this.drawer.title !== 'Cambiar de antena' || !t.data || !t.data.transfer) {
        this.stopTransferPolling();
        return;
      }
      if (this._transferBusy) return;
      this._transferBusy = true;
      try {
        var res = await this.api('/api/v1/zigbee/transfers/' + t.data.transfer.id);
        t.data = res;
        this.renderTransfer();
        var st = res.transfer ? res.transfer.status : '';
        if (st === 'COMPLETED' || st === 'PARTIAL' || st === 'FAILED' || st === 'CANCELLED'
          || st === 'DEGRADED' || st === 'PENDING_VERIFICATION') {
          this.stopTransferPolling();
          await this.loadPacks();
          if (this.p === 'at') await this.loadZigbeeAntennasV2();
          if (st === 'COMPLETED') this.toastOk('Pack vinculado y verificado con datos reales');
          else if (st === 'PENDING_VERIFICATION') this.toastErr('Vinculado, pendiente de confirmar: abre y cierra el sensor');
          else if (st === 'DEGRADED') this.toastErr('Dispositivo perdido tras vincularlo: el pack queda PARCIAL');
          else if (st === 'PARTIAL') this.toastErr('Pack PARCIAL: algunos dispositivos no se vincularon');
        }
      } catch (e) {
        if (e.code === 'transfer_busy') return;
        this.stopTransferPolling();
        this.toastErr(e.message);
      } finally {
        this._transferBusy = false;
      }
    };

    o.retryAntennaTransfer = async function () {
      var t = this.transfer || {};
      if (!t.data || !t.data.transfer) return;
      try {
        t.data = await this.api('/api/v1/zigbee/transfers/' + t.data.transfer.id + '/retry', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        t.stage = 'progress';
        this.renderTransfer();
        this.startTransferPolling();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.finishAntennaTransfer = async function () {
      var t = this.transfer || {};
      if (!t.data || !t.data.transfer) return;
      try {
        t.data = await this.api('/api/v1/zigbee/transfers/' + t.data.transfer.id + '/finish', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        this.renderTransfer();
        this.stopTransferPolling();
        await this.loadPacks();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.cancelAntennaTransfer = async function () {
      var t = this.transfer || {};
      if (!t.data || !t.data.transfer) return;
      if (!confirm('¿Cancelar la ventana? Solo es posible si aún no se ha vinculado ningún dispositivo.')) return;
      try {
        t.data = await this.api('/api/v1/zigbee/transfers/' + t.data.transfer.id + '/cancel', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        this.renderTransfer();
        this.stopTransferPolling();
        await this.loadPacks();
      } catch (e) {
        this.toastErr(e.message);
      }
    };

    o.copyTransferReport = function () {
      var t = this.transfer || {};
      var d = t.data || {};
      var tr = d.transfer || {};
      var result = tr.result || null;
      var lines = ['Cambio de antena — ' + ((t.pack && t.pack.code) || '')];
      lines.push('Estado: ' + (tr.status || ''));
      if (result) {
        lines.push('Destino: ' + (result.to_antenna_name || ''));
        lines.push('Vinculados: ' + (result.adopted + result.skipped) + ' · Fallos: ' + result.failed + ' · Sin tráfico confirmado: ' + result.unverified);
        lines.push('Ventana: ' + (result.window_closed_confirmed_at ? 'cerrada y confirmada' : 'cerrada sin confirmación de la antena'));
        lines.push('Origen: ' + (result.source_cleanup ? result.source_cleanup.done : 0) + ' retirados · ' + (result.source_cleanup ? result.source_cleanup.pending : 0) + ' pendientes'
          + ((result.source_cleanup && result.source_cleanup.awaiting_source) ? ' · ' + result.source_cleanup.awaiting_source + ' esperando a que vuelva la antena de origen' : ''));
      }
      (tr.devices || []).forEach(function (device) {
        lines.push('- ' + device.kind + ' ' + device.ieee + ': ' + device.status + (device.verify_state ? ' / ' + device.verify_state : '') + (device.error_message ? ' — ' + device.error_message : ''));
      });
      (d.events || []).forEach(function (ev) {
        lines.push('  ' + (ev.event_at || '') + ' [' + ev.level + '] ' + (ev.message || ev.code));
      });
      var text = lines.join('\n');
      try {
        navigator.clipboard.writeText(text);
        this.toastOk('Informe copiado al portapapeles');
      } catch (e) {
        this.toastErr('No se pudo copiar: ' + e.message);
      }
    };

    o.closeAntennaTransfer = function () {
      this.stopTransferPolling();
      if (this.transfer) this.transfer.open = false;
      this.drawer.show = false;
    };

    return o;
  };
})();
