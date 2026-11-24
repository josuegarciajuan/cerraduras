/**
 * scanner-relay-prod-r35d.ino — SKETCH PRODUCTIVO (BASE NUEVA R35D-B)
 * Producción QR + cerradura 12V sobre ESP32-S3-USB-OTG.
 *
 * Nace del sketch productivo de la base prototipo:
 *   scanner-relay-prod-12v-robusto-lowpower.ino
 * y conserva TODA su lógica de producción:
 *   WiFiManager/NVS, credenciales de fábrica, TLS/CA, /api/v1/qr/validate,
 *   health, heartbeat, command-queue (check), identify, announce, watchdog,
 *   mitigaciones de brownout, prioridad del QR y cooldown.
 *
 * Cambios de hardware respecto a la base prototipo:
 *   - Lector: GM65 USB-HID → R35D-B por RS-485 (UART1 9600 8N1).
 *     RX=GPIO18, TX=GPIO17, DIR=GPIO16 (LOW=lectura, HIGH=escritura).
 *     Texto ASCII plano terminado en CRLF; NO es MODBUS.
 *   - Cerradura: GPIO16 activo-bajo tri-state → GPIO15 activo-alto con la
 *     secuencia del proveedor validada (≈800 ms).
 *   - LEDs externos: rojo GPIO1, verde GPIO2. Rojo ON = cerrado; verde ON
 *     durante 3 s tras una apertura. El LED verde integrado de la placa está
 *     en GPIO15 (macro LED_GREEN del variant): parpadea con el relé y NO es el
 *     LED verde externo de GPIO2.
 *   - Pulsador: GPIO4 → GPIO21 (INPUT_PULLUP, LOW = pulsado).
 *   - Sin host USB: no se incluye ni inicializa el host USB. El variant
 *     esp32s3usbotg deja GPIO17/18 en LOW en initVariant(); Serial1 se
 *     inicializa en setup(), después de ese arranque.
 *
 * Secuencia de apertura (validada en la placa nueva):
 *   250 ms HIGH +
 *   125 × (1 ms HIGH / 1 ms LOW) +
 *   30 × (5 ms HIGH / 5 ms LOW) +
 *   LOW final.
 * Se ejecuta en una tarea FreeRTOS dedicada para no bloquear loop()/TLS y
 * para que el watchdog siga alimentado. El relé nunca se queda energizado:
 * el reposo es LOW (activo-alto).
 *
 * Flujo normal:
 *   1. Lee una trama del R35D-B por UART1.
 *   2. Pre-filtra solo ruido (no vacío, ASCII imprimible, longitud mínima).
 *      No exige puntos ni un formato JWT concreto: el backend valida.
 *   3. Encola el texto y hace POST /api/v1/qr/validate con device_id=chipId.
 *   4. Solo con HTTP 200 inicia la secuencia de GPIO15 y los LEDs de apertura.
 *   5. Botón GPIO21: identify; mantenido al arrancar: factory reset de WiFi.
 *   6. Heartbeat cada 30 s + command-queue + announce de fábrica.
 *
 * Provisioning:
 *   - Credenciales WiFi en NVS (Preferences).
 *   - Cada build nuevo borra solo las claves WiFi y fuerza provisioning.
 *   - Portal cautivo "Cerraduras-<PACK>-<chipId>".
 *   - GPIO21 mantenido durante el arranque: borra WiFi y reabre el portal.
 *
 * TLS:
 *   - CA embebida, NTP obligatorio, handshake acotado, keep-alive con
 *     salvaguardas y sin reuso si falla.
 *
 * Monitor serie: 115200, DTR/RTS off (el puerto COM/CH343 puede retener la
 * placa en reset si se activan).
 *
 * Placa: esp32:esp32:esp32s3usbotg (ESP32-S3-USB-OTG).
 * Librerías: WiFiManager (tzapu) + Preferences (core ESP32).
 * No flashear este sketch en la placa prototipo antigua.
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <Preferences.h>
#include <Update.h>
#include <WiFiManager.h>
#include "esp_task_wdt.h"  // Fase 1: watchdog timer
#include "esp_system.h"
#include "esp_attr.h"      // RTC_NOINIT_ATTR (contador de reinicios en RTC)
#include "soc/soc.h"             // último recurso: registro del brownout detector
#include "soc/rtc_cntl_reg.h"    // RTC_CNTL_BROWN_OUT_REG
#include <freertos/FreeRTOS.h>
#include <freertos/task.h>

#define CERRADURAS_API_CA_PEM \
  "-----BEGIN CERTIFICATE-----\n" \
  "MIIFazCCA1OgAwIBAgIRAIIQz7DSQONZRGPgu2OCiwAwDQYJKoZIhvcNAQELBQAw\n" \
  "TzELMAkGA1UEBhMCVVMxKTAnBgNVBAoTIEludGVybmV0IFNlY3VyaXR5IFJlc2Vh\n" \
  "cmNoIEdyb3VwMRUwEwYDVQQDEwxJU1JHIFJvb3QgWDEwHhcNMTUwNjA0MTEwNDM4\n" \
  "WhcNMzUwNjA0MTEwNDM4WjBPMQswCQYDVQQGEwJVUzEpMCcGA1UEChMgSW50ZXJu\n" \
  "ZXQgU2VjdXJpdHkgUmVzZWFyY2ggR3JvdXAxFTATBgNVBAMTDElTUkcgUm9vdCBY\n" \
  "MTCCAiIwDQYJKoZIhvcNAQEBBQADggIPADCCAgoCggIBAK3oJHP0FDfzm54rVygc\n" \
  "h77ct984kIxuPOZXoHj3dcKi/vVqbvYATyjb3miGbESTtrFj/RQSa78f0uoxmyF+\n" \
  "0TM8ukj13Xnfs7j/EvEhmkvBioZxaUpmZmyPfjxwv60pIgbz5MDmgK7iS4+3mX6U\n" \
  "A5/TR5d8mUgjU+g4rk8Kb4Mu0UlXjIB0ttov0DiNewNwIRt18jA8+o+u3dpjq+sW\n" \
  "T8KOEUt+zwvo/7V3LvSye0rgTBIlDHCNAymg4VMk7BPZ7hm/ELNKjD+Jo2FR3qyH\n" \
  "B5T0Y3HsLuJvW5iB4YlcNHlsdu87kGJ55tukmi8mxdAQ4Q7e2RCOFvu396j3x+UC\n" \
  "B5iPNgiV5+I3lg02dZ77DnKxHZu8A/lJBdiB3QW0KtZB6awBdpUKD9jf1b0SHzUv\n" \
  "KBds0pjBqAlkd25HN7rOrFleaJ1/ctaJxQZBKT5ZPt0m9STJEadao0xAH0ahmbWn\n" \
  "OlFuhjuefXKnEgV4We0+UXgVCwOPjdAvBbI+e0ocS3MFEvzG6uBQE3xDk3SzynTn\n" \
  "jh8BCNAw1FtxNrQHusEwMFxIt4I7mKZ9YIqioymCzLq9gwQbooMDQaHWBfEbwrbw\n" \
  "qHyGO0aoSCqI3Haadr8faqU9GY/rOPNk3sgrDQoo//fb4hVC1CLQJ13hef4Y53CI\n" \
  "rU7m2Ys6xt0nUW7/vGT1M0NPAgMBAAGjQjBAMA4GA1UdDwEB/wQEAwIBBjAPBgNV\n" \
  "HRMBAf8EBTADAQH/MB0GA1UdDgQWBBR5tFnme7bl5AFzgAiIyBpY9umbbjANBgkq\n" \
  "hkiG9w0BAQsFAAOCAgEAVR9YqbyyqFDQDLHYGmkgJykIrGF1XIpu+ILlaS/V9lZL\n" \
  "ubhzEFnTIZd+50xx+7LSYK05qAvqFyFWhfFQDlnrzuBZ6brJFe+GnY+EgPbk6ZGQ\n" \
  "3BebYhtF8GaV0nxvwuo77x/Py9auJ/GpsMiu/X1+mvoiBOv/2X/qkSsisRcOj/KK\n" \
  "NFtY2PwByVS5uCbMiogziUwthDyC3+6WVwW6LLv3xLfHTjuCvjHIInNzktHCgKQ5\n" \
  "ORAzI4JMPJ+GslWYHb4phowim57iaztXOoJwTdwJx4nLCgdNbOhdjsnvzqvHu7Ur\n" \
  "TkXWStAmzOVyyghqpZXjFaH3pO3JLF+l+/+sKAIuvtd7u+Nxe5AW0wdeRlN8NwdC\n" \
  "jNPElpzVmbUq4JUagEiuTDkHzsxHpFKVK7q4+63SM1N95R1NbdWhscdCb+ZAJzVc\n" \
  "oyi3B43njTOQ5yOf+1CceWxG1bQVs5ZufpsMljq4Ui0/1lvh+wjChP4kqKOJ2qxq\n" \
  "4RgqsahDYVvTH9w7jXbyLeiNdd8XM2w9U/t7y0Ff/9yi0GE44Za4rF2LN9d11TPA\n" \
  "mRGunUHBcnWEvgJBQl9nJEiU0Zsnvgc/ubhPgXRR4Xq37Z0j4r7g1SgEEzwxA57d\n" \
  "emyPxgcYxn/eR44/KJ4EBs+lVDR3veyJm+kXQ99b21/+jh5Xos1AnX5iItreGCc=\n" \
  "-----END CERTIFICATE-----\n"

#ifndef CERRADURAS_API_CA_PEM
#error "Define CERRADURAS_API_CA_PEM with the deployed API CA/certificate before building"
#endif

// ── F100: variante/version para OTA ───────────────────────────────────────
// F144 (RF-518): el pack de instalación es obligatorio. Se inyecta en
// compilación con -DINSTALLATION_PACK=\"HOTEL1\" desde flash-variant.sh.
#ifndef INSTALLATION_PACK
#error "INSTALLATION_PACK is required (ej: -DINSTALLATION_PACK=\"HOTEL1\")"
#endif

#define OTA_FW_VARIANT               "CERRADURA"
// F151.1 (RF-646…RF-650): r2 corrige el borrado accidental de WiFi y añade
// motivo de provisioning al latido. Cambia la versión para distinguir el
// binario que ya lleva la pulsación larga de 3 s.
#define OTA_FW_VERSION               "2.9-ota-r2"

// ── Configuración de la API (hardcodeada, no depende de WiFi) ───────────────
const char* API_BASE_URL = "https://cerraduras.josue.ink";

// ── Cerradura (GPIO15, ACTIVO-ALTO) ────────────────────────────────────────
// Base nueva: HIGH = activado, LOW = reposo. NO usar la lógica activo-bajo
// tri-state del prototipo. La secuencia del proveedor está validada en la placa.
#define LOCK_PIN                 15
#define LOCK_ACTIVE_HIGH         1
#define LOCK_SEQ_HOLD_MS         250   // 250 ms HIGH
#define LOCK_SEQ_FAST_CYCLES     125   // 125 × (1 ms ON / 1 ms OFF)
#define LOCK_SEQ_FAST_MS         1
#define LOCK_SEQ_SLOW_CYCLES     30    // 30 × (5 ms ON / 5 ms OFF)
#define LOCK_SEQ_SLOW_MS         5
#define LOCK_CHECK_US            5000  // F33: 5 ms (no acciona el solenoide)

// Ventana de apertura visible: verde ON / rojo OFF durante 3 s.
#define OPEN_LED_MS              3000

// ── Lector R35D-B por RS-485 (UART1, texto ASCII + CRLF) ───────────────────
// El variant esp32s3usbotg usa GPIO17/18 para el host USB y los deja LOW en
// initVariant(). Este sketch NO habilita el host USB e inicializa Serial1 en
// setup(), después de ese arranque. En operación normal solo se lee.
#define R35D_BAUD                9600
#define R35D_RX_PIN              18
#define R35D_TX_PIN              17
#define R35D_DIR_PIN             16    // LOW = lectura, HIGH = escritura
#define R35D_BUF_MAX             512
#define R35D_GAP_MS              120   // fin de trama si no llega CRLF
#define R35D_RX_BUFFER           1024  // el driver debe aguantar un JWT de ~200 B

// Pre-filtro: el R35D-B entrega el texto tal cual. No exigir puntos ni un
// formato JWT: el backend es la autoridad. Solo se descarta ruido/vacío/short.
// 8 permite que un token corto llegue a la API y quede auditado como 403.
#define QR_MIN_LEN               8

// Cooldown/debounce del mismo token (el lector tiene ~1 s entre lecturas).
#define SAME_TOKEN_COOLDOWN_MS   2000

// ── LEDs externos (rojo GPIO1 / verde GPIO2) ───────────────────────────────
// Rojo ON/verde OFF = cerrado. Verde ON/rojo OFF = apertura (3 s).
// El LED verde integrado de la placa (GPIO15) NO se usa como indicador: es el
// pin de la cerradura y parpadea con la secuencia.
#define LED_RED_PIN              1
#define LED_GREEN_PIN            2

// ── Identify button ("mírame") + factory reset de provisioning ─────────────
// GPIO21, pulsador N.O. a GND con INPUT_PULLUP: LOW = pulsado.
// F151.1: al arrancar hay que MANTENERLO 3 s para borrar el WiFi. Una sola
// lectura LOW ya no borra nada: un pin flotante o un contacto accidental
// dejaba la placa sin red y sin forma de saberlo (incidente HOTEL1 2026-11-24).
#define IDENTIFY_PIN             21
#define IDENTIFY_DEBOUNCE_MS     50
#define FACTORY_RESET_HOLD_MS    3000UL   // pulsación larga para borrar WiFi
#define FACTORY_RESET_RELEASE_MS 10000UL  // tope de espera de liberación (no colgar)
#define FACTORY_RESET_BLINK_MS   200UL    // parpadeo de aviso durante la cuenta

// ── F151.1: motivo del provisioning (diagnóstico sin monitor serie) ─────────
// Se guarda en NVS y se envía en el heartbeat. El servidor lo copia a
// meta_json del dispositivo; es informativo y no cambia el comportamiento.
#define WIFI_CONNECT_ATTEMPTS    3        // intentos antes de abrir el AP
#define WIFI_CONNECT_TRIES       30       // 30 × 500 ms = 15 s por intento

// ── Fase 39: anuncio de inventario de fábrica ───────────────────────────────
// El backend conserva el estado autoritativo; estos valores solo viven en RAM.
#define FACTORY_ANNOUNCE_RETRY_MS   30000UL
#define FACTORY_ANNOUNCE_TIMEOUT_MS 1000

// ── LOW-POWER / ANTI-BROWNOUT (solo software) ───────────────────────────────
// El pico de corriente dominante es el TX de WiFi a máxima potencia (~19.5 dBm).
// Bajarlo + escalonar cargas + no solapar el relé con TLS es la mejor defensa sin
// tocar hardware. WIFI_TX_POWER se usa en arranque normal; SAFE_TX_POWER si el
// arranque anterior terminó en BROWNOUT (auto-throttle).
#define WIFI_TX_POWER          WIFI_POWER_8_5dBm
#define SAFE_TX_POWER          WIFI_POWER_2dBm
#define BOOT_SETTLE_MS         4000          // quiet time con la radio apagada
#define HTTP_GAP_MS            200           // separación entre peticiones TLS
#define WIFI_RETRY_MS          30000         // reintento de conexión (sin reinicio)

// v2 (bisect): los dos ajustes que se sospechan culpables del cuelgue/TASK_WDT
// quedan APAGADOS por defecto. Poner a 1 solo para probar en aislamiento.
//   LOWPOWER_CPU_80MHZ=1 → setCpuFrequencyMhz(80)  (puede romper timing WiFi/TLS)
//   LOWPOWER_WIFI_SLEEP=1 → WiFi.setSleep(true)    (modem-sleep puede colgar TLS)
// Con 0 se usa CPU por defecto y WiFi.setSleep(false) por estabilidad.
#define LOWPOWER_CPU_80MHZ     0
#define LOWPOWER_WIFI_SLEEP    0
#define CPU_FREQ_MHZ           80            // solo se aplica si LOWPOWER_CPU_80MHZ

// 1 = desactivar el brownout detector (ÚLTIMO RECURSO: riesgo de corrupción de
// NVS/flash si la rail cae). 0 = dejarlo activo (recomendado).
#define DISABLE_BROWNOUT       0

// ── Globales ──────────────────────────────────────────────────────────────
String     pendingQr;
bool       hasPending = false;
// F47 (RF-56.1): instante (millis) en que se encoló el QR, para medir el tramo
// encolado→POST e identificar espera de bucle vs. handshake TLS.
unsigned long qrEnqueuedAt = 0;
unsigned long lastBeat = 0;
// El R35D-B va soldado a la placa: UART1 lista = SCANNER disponible. No hay
// detección hot-plug como en el lector USB anterior.
bool       scannerConnected = false;
volatile bool scannerBeatPending = false;

// FIX #1: telemetría de rechazos QR diferida. Nunca se hace HTTP desde el
// parser de UART; se marca el flag y loop() envía con el cliente TLS compartido.
volatile bool qrRejectPending = false;
volatile int  qrRejectLen     = 0;
volatile int  qrRejectDots    = 0;
String        qrRejectText;

// ── Lector R35D-B: buffer de trama ──
uint8_t       r35dBuf[R35D_BUF_MAX];
size_t        r35dLen = 0;
unsigned long r35dLastByteAt = 0;

// ── Cooldown/debounce del mismo token ──
String        lastQrText;
unsigned long lastQrAt = 0;

// ── Cerradura: secuencia no bloqueante en tarea FreeRTOS ──
// relayPulsing = secuencia en curso; se usa para no solapar TLS con la bobina.
volatile bool relayPulsing = false;
volatile bool lockSequenceBusy = false;
TaskHandle_t  lockTaskHandle = nullptr;
unsigned long greenUntil = 0;   // fin de la ventana verde/rojo de apertura

// ── LOW-POWER: LOCK heartbeat diferido (no solapar TLS con el relé) ──
volatile bool lockHeartbeatPending = false;

// ── LOW-POWER: motivo del arranque (auto-throttle) ──
esp_reset_reason_t bootResetReason = ESP_RST_UNKNOWN;
bool               bootFromBrownout = false;
bool               bootFromWdt = false;   // v2: cuelgue SW (TASK_WDT/PANIC/WDT)
// Contador de reinicios en RTC (sobrevive reinicios; se limpia en power-on).
RTC_NOINIT_ATTR uint32_t rtcBootCount;

// ── Fase 1: Non-blocking LED + WiFi watchdog state ──
unsigned long wifiDownSince = 0;

// ── Fase 39: scheduler de anuncio integrado (efímero por arranque) ─────────
bool          factoryAnnouncementEnabled = true;
bool          factoryAnnouncementInFlight = false;
unsigned long factoryNextAttemptAt = 0;
String        deviceFactoryKey;

// ── LOW-POWER: helpers de arranque ─────────────────────────────────────────
const char* resetReasonName(esp_reset_reason_t r) {
  switch (r) {
    case ESP_RST_POWERON:   return "POWERON";
    case ESP_RST_EXT:       return "EXT_RESET";
    case ESP_RST_SW:        return "SW_RESET";
    case ESP_RST_PANIC:     return "PANIC";
    case ESP_RST_INT_WDT:   return "INT_WDT";
    case ESP_RST_TASK_WDT:  return "TASK_WDT";
    case ESP_RST_WDT:       return "WDT";
    case ESP_RST_BROWNOUT:  return "BROWNOUT";
    case ESP_RST_DEEPSLEEP: return "DEEPSLEEP";
    case ESP_RST_SDIO:      return "SDIO";
    default:                return "UNKNOWN";
  }
}

// Radio de bajo consumo. Llamar SIEMPRE tras WiFi.mode() y antes de begin()/AP.
// Si el arranque anterior fue BROWNOUT, usa la potencia segura (2 dBm).
void configureRadio() {
  WiFi.setTxPower(bootFromBrownout ? SAFE_TX_POWER : WIFI_TX_POWER);
#if LOWPOWER_WIFI_SLEEP
  WiFi.setSleep(true);
#else
  WiFi.setSleep(false);  // v2: modem-sleep OFF → handshakes TLS estables
#endif
}

// v2: código de LED según el motivo del arranque anterior, para diagnóstico sin
// monitor serie (crítico cuando la placa va a la fuente).
//   1 = normal | 2 = cuelgue software (WDT/PANIC) | 3 = brownout (eléctrico)
int ledCodeForResetReason(esp_reset_reason_t r) {
  switch (r) {
    case ESP_RST_BROWNOUT:  return 3;
    case ESP_RST_TASK_WDT:
    case ESP_RST_INT_WDT:
    case ESP_RST_WDT:
    case ESP_RST_PANIC:     return 2;
    default:                return 1;
  }
}

// ── LEDs externos ──────────────────────────────────────────────────────────
// Rojo ON / verde OFF = cerrado (estado por defecto). Verde ON / rojo OFF =
// apertura durante OPEN_LED_MS. El verde integrado de GPIO15 no se toca aquí:
// pertenece a la cerradura y parpadea con la secuencia.
void setLockedLeds() {
  digitalWrite(LED_GREEN_PIN, LOW);
  digitalWrite(LED_RED_PIN, HIGH);
}

void setOpenLeds() {
  digitalWrite(LED_RED_PIN, LOW);
  digitalWrite(LED_GREEN_PIN, HIGH);
}

void initLeds() {
  pinMode(LED_RED_PIN, OUTPUT);
  pinMode(LED_GREEN_PIN, OUTPUT);
  setLockedLeds();
}

// Diagnóstico sin monitor serie. Usa el LED rojo externo (el verde significa
// apertura): N parpadeos y vuelve a rojo fijo = cerrado. No confundir con la
// ventana de apertura.
//   1 = normal | 2 = cuelgue software (WDT/PANIC) | 3 = brownout (eléctrico)
void ledBlinkDiagnostic(int times) {
  pinMode(LED_RED_PIN, OUTPUT);
  digitalWrite(LED_RED_PIN, LOW);
  for (int i = 0; i < times; i++) {
    digitalWrite(LED_RED_PIN, HIGH);
    delay(250);
    digitalWrite(LED_RED_PIN, LOW);
    delay(250);
  }
  setLockedLeds();
}

// ── F47: keep-alive TLS con salvaguardas ──────────────────────────────────
// El handshake completo cuesta ~1,8 s en cada petición (medido 2026-09-17). Con
// reutilización de conexión baja a ~0,1-0,2 s. Salvaguardas anti-cuelgue:
//   - timeout corto (4 s) → nunca espera indefinida.
//   - hueco > HTTP_IDLE_RESET_MS → conexión nueva (evita reutilizar socket muerto).
//   - tras HTTP_REUSE_FAIL_LIMIT fallos → reuse OFF automático (modo seguro).
// El cliente SOLO se usa desde loop() (nunca desde la tarea de la cerradura).
bool          httpReuseEnabled  = true;
int           httpReuseFailures = 0;
unsigned long lastHttpAt        = 0;
const unsigned long HTTP_IDLE_RESET_MS   = 60000;  // > keep-alive del servidor
const int           HTTP_REUSE_FAIL_LIMIT = 3;

WiFiClientSecure &apiTlsClient() {
  static WiFiClientSecure client;
  static bool configured = false;
  if (!configured) {
    client.setCACert(CERRADURAS_API_CA_PEM);
    // v2: el handshake por defecto puede bloquear hasta ~120 s (>> TWDT) y
    // provocar el reinicio por watchdog. Se acota a 10 s para fallar/retentar.
    client.setHandshakeTimeout(10);
    client.setTimeout(4);   // F47: timeout de socket corto (anti-bloqueo)
    configured = true;
  }
  return client;
}

// F47: el destructor de un HTTPClient LOCAL llama _client->stop() y cierra
// nuestro WiFiClientSecure compartido, rompiendo el keep-alive. Una sesión
// persistente (static, nunca destruida en runtime) evita ese stop.
HTTPClient &apiHttpSession() {
  static HTTPClient s_httpSession;
  return s_httpSession;
}

void beginApiRequest(HTTPClient &http, const String &url) {
  WiFiClientSecure &cli = apiTlsClient();
  // F47: si el hueco es grande, el socket puede estar cerrado por el servidor o
  // por NAT; cerrar evita reutilizar una conexión muerta.
  if (lastHttpAt != 0 && (millis() - lastHttpAt) > HTTP_IDLE_RESET_MS) {
    cli.stop();
  }
  http.setReuse(httpReuseEnabled);
  http.begin(cli, url);
}

// F47: registra el resultado de una petición. Ante fallos repetidos con
// keep-alive, lo desactiva en caliente (vuelve al modo seguro anterior).
void noteHttpResult(bool ok) {
  lastHttpAt = millis();
  if (ok) {
    httpReuseFailures = 0;
    return;
  }
  if (!httpReuseEnabled) return;
  httpReuseFailures++;
  if (httpReuseFailures >= HTTP_REUSE_FAIL_LIMIT) {
    httpReuseEnabled = false;
    Serial.println("[HTTP] ⚠ fallos con keep-alive → reuse DESACTIVADO (modo seguro)");
    apiTlsClient().stop();
  }
}

// v2.1: detecta respuestas que NO son JSON. Un 200 con HTML significa que hay
// un gate/proxy/página de login delante de la API (p. ej. panel-gate): el HTTP
// es 200 pero el cuerpo no es la API, así que NO debe darse por bueno.
bool isJsonResponse(const String &body) {
  int i = 0;
  while (i < (int)body.length() &&
         (body[i] == ' ' || body[i] == '\t' || body[i] == '\r' || body[i] == '\n')) {
    i++;
  }
  return i < (int)body.length() && body[i] == '{';
}

// Identify button state
bool       lastIdentifyState = HIGH;
bool       identifyPending   = false;
bool       pendingState      = false;
unsigned long identifyDebounce  = 0;
unsigned long lastIdentifyPrint = 0;

// ── chipId: eFuse MAC en hex (sin ':', lowercase) ─────────────────────────
String chipId() {
  uint64_t mac = ESP.getEfuseMac();
  char buf[13];
  snprintf(buf, sizeof(buf), "%02x%02x%02x%02x%02x%02x",
           (uint8_t)(mac >> 40), (uint8_t)(mac >> 32), (uint8_t)(mac >> 24),
           (uint8_t)(mac >> 16), (uint8_t)(mac >> 8),  (uint8_t)(mac));
  return String(buf);
}

// F144 (RF-519): el AP identifica el pack de instalación.
String provisioningApName() {
  String ssid = "Cerraduras-" + String(INSTALLATION_PACK) + "-" + chipId();
  if (ssid.length() > 32) ssid = ssid.substring(0, 32);
  return ssid;
}

String loadOrCreateFactoryKey() {
  Preferences prefs;
  prefs.begin("device-cred", false);
  String key = prefs.getString("factory_key", "");
  if (key.length() == 0) {
    uint8_t randomBytes[24];
    for (size_t i = 0; i < sizeof(randomBytes); i += 4) {
      uint32_t value = esp_random();
      memcpy(randomBytes + i, &value, (sizeof(randomBytes) - i) < 4 ? (sizeof(randomBytes) - i) : 4);
    }
    char encoded[49];
    for (size_t i = 0; i < sizeof(randomBytes); ++i) snprintf(encoded + (i * 2), 3, "%02x", randomBytes[i]);
    encoded[48] = '\0';
    key = String(encoded);
    prefs.putString("factory_key", key);
    Serial.println("[CRED] Credencial individual generada y guardada en NVS device-cred");
  }
  prefs.end();
  return key;
}

void factoryResetProvisioning() {
  Preferences prefs;
  prefs.begin("cerraduras", false);
  prefs.remove("ssid");
  prefs.remove("pass");
  prefs.remove("last_ssid");
  prefs.remove("build_marker");
  prefs.end();
  Serial.println("[FACTORY-RESET] WiFi reiniciado; credencial individual conservada y portal reabierto");
}

// ── F151.1: diagnóstico del provisioning sin monitor serie ──────────────────
// Motivo por el que se abrió el portal (o por el que se borró el WiFi), estado
// WiFi en ese momento y número de veces acumulado. Se envía en el heartbeat.
static String provReason = "none";
static int    provWifiStatus = 255;
static int    provCount = 0;

void loadProvisioningInfo() {
  Preferences prefs;
  prefs.begin("cerraduras", true);
  provReason     = prefs.getString("prov_reason", "none");
  provWifiStatus = prefs.getInt("prov_status", 255);
  provCount      = prefs.getInt("prov_count", 0);
  prefs.end();
}

void recordProvisioningReason(const char *reason, int wifiStatus) {
  provReason     = String(reason);
  provWifiStatus = wifiStatus;
  provCount++;
  Preferences prefs;
  prefs.begin("cerraduras", false);
  prefs.putString("prov_reason", provReason);
  prefs.putInt("prov_status", provWifiStatus);
  prefs.putInt("prov_count", provCount);
  prefs.end();
  Serial.printf("[PROV] motivo=%s wifi_status=%d total=%d\n",
                provReason.c_str(), provWifiStatus, provCount);
}

// ── F151.1: pulsación larga al arrancar ─────────────────────────────────────
// Devuelve true SOLO si el pulsador se mantiene en LOW FACTORY_RESET_HOLD_MS
// seguidos. Si se suelta antes, se conserva el WiFi y el arranque continúa.
bool factoryResetHeldAtBoot() {
  if (digitalRead(IDENTIFY_PIN) != LOW) return false;

  Serial.printf("[FACTORY-RESET] Pulsador en LOW — mantén %lu ms para borrar el WiFi\n",
                (unsigned long) FACTORY_RESET_HOLD_MS);
  unsigned long start = millis();
  unsigned long lastBlink = start;
  while (millis() - start < FACTORY_RESET_HOLD_MS) {
    if (digitalRead(IDENTIFY_PIN) != LOW) {
      digitalWrite(LED_GREEN_PIN, LOW);
      Serial.println("[FACTORY-RESET] Soltado antes de tiempo — se conserva el WiFi");
      return false;
    }
    if (millis() - lastBlink >= FACTORY_RESET_BLINK_MS) {
      lastBlink = millis();
      digitalWrite(LED_GREEN_PIN, !digitalRead(LED_GREEN_PIN));
    }
    delay(20);
  }
  digitalWrite(LED_GREEN_PIN, HIGH);
  Serial.println("[FACTORY-RESET] Pulsación larga confirmada");
  return true;
}

void addDeviceAuth(HTTPClient &http) {
  if (deviceFactoryKey.length() > 0) http.addHeader("X-API-Key", deviceFactoryKey);
}

// ── Fase 39: anunciar identidad eFuse sin afectar la operación productiva ──
void announceFactoryDevice(unsigned long now) {
  if (!factoryAnnouncementEnabled || factoryAnnouncementInFlight ||
      WiFi.status() != WL_CONNECTED || now < factoryNextAttemptAt ||
      hasPending) {   // F47 (RF-56.2): no iniciar TLS de anuncio con un QR pendiente
    return;
  }

  factoryAnnouncementInFlight = true;
  factoryNextAttemptAt = now + FACTORY_ANNOUNCE_RETRY_MS;

  String body;
  body.reserve(140);
  body = "{\"chip_id\":\"" + chipId() + "\",\"factory_key\":\"" + deviceFactoryKey + "\",\"declared_pack\":\"" INSTALLATION_PACK "\",\"firmware_variant\":\"" OTA_FW_VARIANT "\",\"firmware_version\":\"" OTA_FW_VERSION "\"}";

  HTTPClient &http = apiHttpSession();
  beginApiRequest(http, String(API_BASE_URL) + "/api/v1/factory-devices/announce");
  http.addHeader("Content-Type", "application/json");
  http.setTimeout(FACTORY_ANNOUNCE_TIMEOUT_MS);

  unsigned long startedAt = millis();
  int code = http.POST(body);
  String response = http.getString();
  http.end();
  factoryAnnouncementInFlight = false;

  // v2.1: un 2xx con HTML no es la API (gate/proxy delante). No interpretar como
  // válido; se reintenta.
  if (code >= 200 && code < 300 && !isJsonResponse(response)) {
    Serial.printf("[FACTORY] ⚠ HTTP %d pero NO-JSON (¿gate/proxy delante de la API?); reintento\n", code);
    return;
  }

  if (code >= 200 && code < 300 && response.indexOf("\"status\":\"CLAIMED\"") >= 0) {
    factoryAnnouncementEnabled = false;
    Serial.printf("[FACTORY] chip_id=%s CLAIMED (%lu ms); anuncios pausados hasta reinicio\n",
                  chipId().c_str(), millis() - startedAt);
  } else if (code >= 200 && code < 300 && response.indexOf("\"status\":\"PENDING\"") >= 0) {
    Serial.printf("[FACTORY] chip_id=%s PENDING (%lu ms); reintento en %lu ms\n",
                  chipId().c_str(), millis() - startedAt, FACTORY_ANNOUNCE_RETRY_MS);
  } else if (code >= 400 && code < 500 && code != 429) {
    // Credencial rechazada (p.ej. 403 invalid_factory_credential) o petición inválida:
    // es terminal para este arranque. Parar el bucle de reintento cada 30 s hasta
    // re-enrolar la placa o reiniciarla; un PENDING genuino nunca cae aquí.
    factoryAnnouncementEnabled = false;
    Serial.printf("[FACTORY] credencial rechazada (HTTP %d); anuncio detenido hasta re-enrolar/reiniciar\n", code);
  } else {
    Serial.printf("[FACTORY] anuncio HTTP %d (%lu ms); reintento en %lu ms\n",
                  code, millis() - startedAt, FACTORY_ANNOUNCE_RETRY_MS);
  }
}

// ── Feedback visual en conexión WiFi OK ───────────────────────────────────
// NO se acciona la cerradura en el arranque/conexión. El LED verde externo
// significa apertura, así que WiFi no lo usa: se mantiene rojo fijo (cerrado).
void wifiConnectedFeedback() {
  Serial.println("[OK] ¡WiFi conectado! IP: " + WiFi.localIP().toString());
  setLockedLeds();
}

// ── Limpiar NVS si el firmware es nuevo (wipe WiFi para provisioning fresco) ─
// Compara MD5 del sketch actual con el almacenado en NVS.
// Si difieren → wipe NVS + guardar nuevo MD5 + restart.
// No requiere cambiar ninguna variable manualmente: cada reflash limpia solo.
bool clearNvsIfNewFirmware() {
  // F97/F100: el fingerprint detecta un build nuevo, pero NO borra WiFi ni
  // credenciales. Un OTA debe dejar el equipo conectado para confirmar la
  // operación. El reset de provisioning sigue disponible en GPIO21 al arrancar.
  String currentMd5 = ESP.getSketchMD5();
  String fingerprint = currentMd5 + "-" + __DATE__ + "-" + __TIME__;
  Preferences prefs;
  prefs.begin("cerraduras", false);
  String storedFp = prefs.getString("build_marker", "");

  if (storedFp != fingerprint) {
    Serial.printf("[FW] Fingerprint cambiado (%s) — conservando WiFi/NVS\n", fingerprint.c_str());
    prefs.putString("build_marker", fingerprint);
    prefs.end();
    return false;
  }

  prefs.end();
  Serial.printf("[FW] Fingerprint sin cambios (MD5: %s)\n", currentMd5.c_str());
  return false;
}

// ── Cerradura: secuencia del proveedor en GPIO15 (activo-alto) ─────────────
// Se ejecuta en una tarea dedicada y espera una notificación. Así el pulso de
// 1 ms no depende de que loop() esté libre (TLS/NTP/health pueden bloquear
// segundos) y el watchdog del loopTask sigue alimentándose.
static void lockSequenceTask(void *arg) {
  (void) arg;
  for (;;) {
    ulTaskNotifyTake(pdTRUE, portMAX_DELAY);

    Serial.println("[LOCK] secuencia de apertura (GPIO15 HIGH)");
    digitalWrite(LOCK_PIN, HIGH);
    vTaskDelay(pdMS_TO_TICKS(LOCK_SEQ_HOLD_MS));

    for (int i = 0; i < LOCK_SEQ_FAST_CYCLES; i++) {
      digitalWrite(LOCK_PIN, HIGH);
      vTaskDelay(pdMS_TO_TICKS(LOCK_SEQ_FAST_MS));
      digitalWrite(LOCK_PIN, LOW);
      vTaskDelay(pdMS_TO_TICKS(LOCK_SEQ_FAST_MS));
    }

    for (int i = 0; i < LOCK_SEQ_SLOW_CYCLES; i++) {
      digitalWrite(LOCK_PIN, HIGH);
      vTaskDelay(pdMS_TO_TICKS(LOCK_SEQ_SLOW_MS));
      digitalWrite(LOCK_PIN, LOW);
      vTaskDelay(pdMS_TO_TICKS(LOCK_SEQ_SLOW_MS));
    }

    digitalWrite(LOCK_PIN, LOW);   // reposo garantizado
    lockSequenceBusy = false;
    relayPulsing = false;
    Serial.println("[LOCK] secuencia terminada (GPIO15 LOW)");
  }
}

void startLockTask() {
  // Núcleo 1 (loopTask) con prioridad 2: el patrón de 1 ms no compite con las
  // tareas de WiFi de núcleo 0 y, al ceder con vTaskDelay, no ahoga loop()/TLS.
  xTaskCreatePinnedToCore(lockSequenceTask, "lock-seq", 4096, nullptr, 2,
                          &lockTaskHandle, 1);
  if (lockTaskHandle == nullptr) {
    Serial.println("[LOCK] ⚠ no se pudo crear la tarea de la cerradura");
  }
}

// Devuelve false si ya hay una secuencia en curso (no se solapan aperturas).
bool startLockSequence() {
  if (relayPulsing || lockSequenceBusy) {
    Serial.println("[LOCK] secuencia ya en curso — ignorando apertura solapada");
    return false;
  }
  lockSequenceBusy = true;
  relayPulsing = true;
  setOpenLeds();
  greenUntil = millis() + OPEN_LED_MS;
  Serial.printf("[LOCK] abriendo (verde %d ms)\n", OPEN_LED_MS);

  if (lockTaskHandle == nullptr) {
    digitalWrite(LOCK_PIN, LOW);
    lockSequenceBusy = false;
    relayPulsing = false;
    setLockedLeds();
    Serial.println("[LOCK] ⚠ tarea no disponible; apertura cancelada");
    return false;
  }
  xTaskNotifyGive(lockTaskHandle);
  return true;
}

// F33: Test seguro de cerradura — 5 ms HIGH (no acciona el solenoide).
// Verifica GPIO → transistor → relé → bobina. Nunca se solapa con una apertura.
bool checkLock() {
  if (relayPulsing || lockSequenceBusy) {
    Serial.println("[LOCK-CHECK] omitido: apertura en curso");
    return false;
  }
  digitalWrite(LOCK_PIN, HIGH);
  delayMicroseconds(LOCK_CHECK_US);   // 5 ms
  digitalWrite(LOCK_PIN, LOW);
  Serial.printf("[LOCK-CHECK] pulso %dµs en GPIO%d — OK\n", LOCK_CHECK_US, LOCK_PIN);
  return true;  // si llegamos aquí, el circuito responde
}

// ── R35D-B: lectura de tramas ASCII + CRLF por UART1 ──────────────────────
// No hay callbacks: todo corre en loop(). El driver guarda hasta R35D_RX_BUFFER
// bytes mientras una petición TLS bloquea el loop.
static bool r35dIsTrim(uint8_t b) {
  return b == ' ' || b == '\r' || b == '\n' || b == '\t';
}

static void processQrFrame(const uint8_t *data, size_t n) {
  size_t start = 0, end = n;
  while (start < end && r35dIsTrim(data[start])) start++;
  while (end > start && r35dIsTrim(data[end - 1])) end--;
  // El arranque del lector puede dejar un NUL residual delante de la trama.
  while (start < end && data[start] < 0x20) start++;

  int dots = 0;
  bool printable = true;
  for (size_t i = start; i < end; i++) {
    uint8_t b = data[i];
    if (b < 0x20 || b > 0x7E) printable = false;
    if (b == '.') dots++;
  }
  size_t cleanLen = end - start;

  Serial.printf("\n[QR-R35D] frame=%u clean=%u dots=%d\n",
                (unsigned) n, (unsigned) cleanLen, dots);
  if (cleanLen == 0) {
    Serial.println("[QR-R35D] NOISE: trama vacía");
    return;
  }

  String text;
  text.reserve(cleanLen);
  for (size_t i = start; i < end; i++) text += (char) data[i];

  // El texto puede ser un JWT de ~200 bytes; no se exigen 2 puntos. Solo se
  // descarta ruido no imprimible o demasiado corto. La API decide.
  if (!printable || cleanLen < QR_MIN_LEN) {
    Serial.printf("[QR-R35D] RECHAZADO — printable=%d len=%u (min %d)\n",
                  printable ? 1 : 0, (unsigned) cleanLen, QR_MIN_LEN);
    qrRejectText    = text;
    qrRejectLen     = (int) cleanLen;
    qrRejectDots    = dots;
    qrRejectPending = true;
    return;
  }

  // Cooldown/debounce del mismo token: el lector puede reenviar en ~1 s.
  if (lastQrText == text && lastQrAt != 0 &&
      (millis() - lastQrAt) < SAME_TOKEN_COOLDOWN_MS) {
    Serial.printf("[QR-R35D] DUP mismo token (%lu ms) — ignorado\n",
                  (unsigned long)(millis() - lastQrAt));
    return;
  }

  if (hasPending) {
    Serial.println("[QR-R35D] ya hay un QR pendiente — lectura ignorada");
    return;
  }

  lastQrText = text;
  lastQrAt   = millis();
  pendingQr  = text;
  hasPending = true;
  qrEnqueuedAt = millis();

  Serial.printf("[QR-R35D] len=%u dots=%d → encolado para /api/v1/qr/validate\n",
                (unsigned) cleanLen, dots);
  // Volcado corto para diagnóstico (sin imprimir un JWT completo).
  Serial.print("[QR-R35D] HEX: ");
  size_t dumpLen = cleanLen < 40 ? cleanLen : 40;
  for (size_t i = 0; i < dumpLen; i++) Serial.printf("%02X ", data[start + i]);
  if (cleanLen > dumpLen) Serial.print("...");
  Serial.println();
}

// Lee bytes disponibles y cierra la trama con LF o por silencio (GAP).
void pollR35d() {
  while (Serial1.available()) {
    uint8_t b = (uint8_t) Serial1.read();
    r35dLastByteAt = millis();
    if (b == '\n') {
      if (r35dLen > 0) processQrFrame(r35dBuf, r35dLen);
      r35dLen = 0;
    } else {
      if (r35dLen < sizeof(r35dBuf)) {
        r35dBuf[r35dLen++] = b;
      } else {
        Serial.println("[QR-R35D] WARN buffer lleno; se procesa y reinicia");
        processQrFrame(r35dBuf, r35dLen);
        r35dLen = 0;
      }
    }
  }
  if (r35dLen > 0 && (millis() - r35dLastByteAt) >= R35D_GAP_MS) {
    processQrFrame(r35dBuf, r35dLen);
    r35dLen = 0;
  }
}

// ── Conectar WiFi leyendo credenciales de NVS ──────────────────────────────
// Devuelve true si conectó, false si hay que pasar a WiFiManager.
bool connectWithNvs() {
  Preferences prefs;
  prefs.begin("cerraduras", true);  // read-only
  String ssid = prefs.getString("ssid", "");
  String pass = prefs.getString("pass", "");
  prefs.end();

  if (ssid.length() == 0) {
    Serial.println("[WIFI] NVS vacío — se necesita provisioning.");
    recordProvisioningReason("no_ssid", (int) WiFi.status());
    return false;
  }

  // F151.1: un solo intento de 15 s mandaba la placa al portal por un corte
  // momentáneo del router. Se reintenta sin borrar nunca las credenciales.
  for (int attempt = 1; attempt <= WIFI_CONNECT_ATTEMPTS; attempt++) {
    Serial.printf("[WIFI] Conectando con NVS → SSID=%s (intento %d/%d)...\n",
                  ssid.c_str(), attempt, (int) WIFI_CONNECT_ATTEMPTS);
    WiFi.mode(WIFI_STA);
    configureRadio();   // LOW-POWER: TX reducido antes de asociar
    WiFi.begin(ssid.c_str(), pass.c_str());

    int tries = 0;
    while (WiFi.status() != WL_CONNECTED && tries < WIFI_CONNECT_TRIES) {
      delay(500);
      Serial.print(".");
      tries++;
    }

    if (WiFi.status() == WL_CONNECTED) {
      wifiConnectedFeedback();
      return true;
    }

    Serial.printf("\n[WIFI] Intento %d fallido (status=%d).\n",
                  attempt, (int) WiFi.status());
    if (attempt < WIFI_CONNECT_ATTEMPTS) {
      // Sin borrar credenciales ni AP: solo reinicia la asociación STA.
      WiFi.disconnect(false, false);
      delay(1000);
    }
  }

  Serial.println("[WIFI] Falló conexión con NVS tras todos los intentos.");
  recordProvisioningReason("wifi_fail", (int) WiFi.status());
  return false;
}

bool hasStoredWifi() {
  Preferences prefs;
  prefs.begin("cerraduras", true);
  bool present = prefs.getString("ssid", "").length() > 0;
  prefs.end();
  return present;
}

// ── WiFiManager provisioning ────────────────────────────────────────────────
void startWiFiManager() {
  String apSsid = provisioningApName();
  Serial.printf("\n[WiFiManager] Iniciando AP: %s\n", apSsid.c_str());
  Serial.println("[WiFiManager] Conectate a esta red con un movil y configura el WiFi.");

  WiFiManager wm;
  wm.setConfigPortalTimeout(300); // 5 minutos de timeout
  configureRadio();  // LOW-POWER: también baja la potencia en modo AP
  // autoConnect: si no hay credenciales guardadas, inicia AP
  // Si hay credenciales guardadas pero fallaron, las usa y reinicia automáticamente.
  bool connected = wm.autoConnect(apSsid.c_str());

  if (!connected) {
    Serial.println("[WiFiManager] Timeout. Reiniciando...");
    delay(1000);
    ESP.restart();
  }

  wifiConnectedFeedback();

  // Guardar credenciales en NVS desde WiFiManager
  Preferences prefs;
  prefs.begin("cerraduras", false);
  prefs.putString("ssid", WiFi.SSID());
  prefs.putString("pass", WiFi.psk());
  prefs.end();
  Serial.printf("[WiFiManager] NVS guardado: SSID=%s\n", WiFi.SSID().c_str());
}

// ── ensureWiFi: garantiza conexión WiFi usando NVS ──────────────────────────
bool ensureWiFi() {
  if (WiFi.status() == WL_CONNECTED) return true;

  Preferences prefs;
  prefs.begin("cerraduras", true);
  String ssid = prefs.getString("ssid", "");
  String pass = prefs.getString("pass", "");
  prefs.end();

  if (ssid.length() == 0) return false;  // sin credenciales

  WiFi.disconnect();
  delay(500);
  WiFi.mode(WIFI_STA);
  configureRadio();   // LOW-POWER: TX reducido también en reconexión
  WiFi.begin(ssid.c_str(), pass.c_str());
  for (int i = 0; i < 20 && WiFi.status() != WL_CONNECTED; i++) delay(500);
  return WiFi.status() == WL_CONNECTED;
}

// ── Sincronizar reloj vía NTP (OBLIGATORIO para TLS) ─────────────────────
// WiFiClientSecure valida la ventana de validez del certificado contra el
// reloj local. Sin hora (1970) mbedTLS rechaza el cert como "not yet valid"
// y TODAS las llamadas HTTPS fallan (health, heartbeat, announce,
// qr/validate, command-result). Se sincroniza una vez tras conectar WiFi.
void syncSystemTime() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[TIME] Sin WiFi — no se puede sincronizar la hora");
    return;
  }
  configTime(0, 0, "pool.ntp.org", "time.google.com", "time.nist.gov");
  Serial.print("[TIME] Sincronizando hora vía NTP");
  time_t now = time(nullptr);
  int tries = 0;
  while (now < 1700000000 && tries < 20) {   // umbral > Nov 2023; hasta ~20s
    delay(1000);
    now = time(nullptr);
    tries++;
    Serial.print(".");
  }
  Serial.println();
  if (now < 1700000000) {
    Serial.println("[TIME] ⚠ NTP no respondió — el TLS HTTPS fallará (reloj incorrecto)");
  } else {
    struct tm tmi;
    gmtime_r(&now, &tmi);
    Serial.printf("[TIME] OK: %04d-%02d-%02d %02d:%02d:%02d UTC\n",
                  1900 + tmi.tm_year, tmi.tm_mon + 1, tmi.tm_mday,
                  tmi.tm_hour, tmi.tm_min, tmi.tm_sec);
  }
}

// ── Identify: notificar estado del botón a la API ─────────────────────────
void sendIdentify(bool state) {
  if (!ensureWiFi()) {
    Serial.println("[IDENTIFY] Sin WiFi — no se puede enviar");
    return;
  }
  String id   = chipId();
  String body;
  body.reserve(200);  // Fase 1: pre-allocate to prevent heap fragmentation
  body = "{\"external_id\":\"" + id + "\",\"state\":" + (state ? "true" : "false") + "}";
  HTTPClient &http = apiHttpSession();
  beginApiRequest(http, String(API_BASE_URL) + "/api/v1/devices/identify");
  http.addHeader("Content-Type", "application/json");
  addDeviceAuth(http);
  http.setTimeout(1500);
  int code = http.POST(body);
  String resp = http.getString();
  http.end();
  Serial.printf("[IDENTIFY] state=%s → HTTP %d %s\n", state ? "true" : "false", code, resp.c_str());

  if (code == 200) {
    HTTPClient &hb = apiHttpSession();
    beginApiRequest(hb, String(API_BASE_URL) + "/dashboard-api/device-heartbeat");
    hb.addHeader("Content-Type", "application/json");
    addDeviceAuth(hb);
    hb.setTimeout(2000);
    hb.POST("{\"external_id\":\"" + id + "\",\"sub_kind\":\"RPI\"}");
    hb.end();
  }
}

// ── FIX #1: telemetría de lecturas QR rechazadas por el pre-filtro ────────
// Sin monitor serie, una lectura descartada es invisible: la API nunca recibe
// la petición. Enviamos len/dots/hex para diagnosticar truncamiento, ruido o
// basura desde el servidor. En la base R35D-B el texto llega ASCII + CRLF.
void reportQrRejected(int qrLen, int qrDots, const String &text) {
  if (!ensureWiFi()) return;

  char buf[4];
  String hexHead;
  hexHead.reserve(220);
  int headLen = text.length() < 60 ? text.length() : 60;
  for (int i = 0; i < headLen; i++) {
    snprintf(buf, sizeof(buf), "%02X ", (uint8_t) text[i]);
    hexHead += buf;
  }
  String hexTail;
  if (text.length() > 60) {
    hexTail.reserve(80);
    for (int i = text.length() - 20; i < (int) text.length(); i++) {
      snprintf(buf, sizeof(buf), "%02X ", (uint8_t) text[i]);
      hexTail += buf;
    }
  }

  String id = chipId();
  String body;
  body.reserve(500);
  body = "{\"external_id\":\"" + id + "\",\"len\":" + String(qrLen) +
         ",\"dots\":" + String(qrDots) +
         ",\"hex_head\":\"" + hexHead + "\",\"hex_tail\":\"" + hexTail +
         "\",\"fw\":\"r35d-prod\"}";

  HTTPClient &http = apiHttpSession();
  beginApiRequest(http, String(API_BASE_URL) + "/api/v1/devices/qr-rejected");
  http.addHeader("Content-Type", "application/json");
  addDeviceAuth(http);
  http.setTimeout(2500);
  int code = http.POST(body);
  http.getString();
  http.end();
  Serial.printf("[QR] telemetría rechazo → HTTP %d (len=%d dots=%d)\n", code, qrLen, qrDots);
}

// ── setup ─────────────────────────────────────────────────────────────────

// ── F100: cliente OTA (descarga HTTPS + confirmación tras reinicio) ─────────
// Requiere una tabla de particiones con dos slots de aplicación (ota_0/ota_1)
// y otadata. El binario se escribe en el slot inactivo y solo se selecciona
// si supera la verificación de imagen. La confirmación se envía DESPUÉS de
// reiniciar; mientras no llega, el panel muestra "Sin confirmación".
#include <Update.h>
#include "esp_ota_ops.h"

#define OTA_PROTOCOL          "ota-v1"
#define OTA_CHUNK_BYTES       2048
#define OTA_PROGRESS_STEP     5

static bool otaInProgress = false;

static int otaJsonInt(const String &json, const char *key, int fallback) {
  int k = json.indexOf(key);
  if (k < 0) return fallback;
  int c = json.indexOf(':', k + strlen(key));
  if (c < 0) return fallback;
  int e = c + 1;
  while (e < (int) json.length() && (json[e] == ' ' || json[e] == '"')) e++;
  int start = e;
  while (e < (int) json.length() && isDigit(json[e])) e++;
  if (e <= start) return fallback;
  return json.substring(start, e).toInt();
}

static String otaJsonString(const String &json, const char *key, const String &fallback) {
  int k = json.indexOf(key);
  if (k < 0) return fallback;
  int c = json.indexOf(':', k + strlen(key));
  if (c < 0) return fallback;
  int q1 = json.indexOf('"', c + 1);
  if (q1 < 0) return fallback;
  int q2 = json.indexOf('"', q1 + 1);
  if (q2 < 0) return fallback;
  return json.substring(q1 + 1, q2);
}

static void otaSavePending(int opId, const String &variant, const String &version) {
  Preferences prefs;
  prefs.begin("cerraduras", false);
  prefs.putInt("ota_op", opId);
  prefs.putString("ota_variant", variant);
  prefs.putString("ota_version", version);
  prefs.end();
}

static void otaClearPending() {
  Preferences prefs;
  prefs.begin("cerraduras", false);
  prefs.remove("ota_op");
  prefs.remove("ota_variant");
  prefs.remove("ota_version");
  prefs.end();
}

static bool otaReadPending(int &opId, String &variant, String &version) {
  Preferences prefs;
  prefs.begin("cerraduras", false);
  opId = prefs.getInt("ota_op", 0);
  variant = prefs.getString("ota_variant", "");
  version = prefs.getString("ota_version", "");
  prefs.end();
  return opId > 0;
}

static void otaReport(int opId, const char *status, int pct,
                      const char *errorCode = nullptr,
                      const char *errorMessage = nullptr) {
  if (!ensureWiFi()) return;
  String body;
  body.reserve(260);
  body = "{\"external_id\":\"" + chipId() + "\",\"operation_id\":" + String(opId) +
         ",\"status\":\"" + String(status) + "\",\"progress_pct\":" + String(pct);
  if (errorCode != nullptr) {
    body += ",\"error_code\":\"" + String(errorCode) + "\"";
  }
  if (errorMessage != nullptr) {
    String msg = String(errorMessage);
    msg.replace("\"", "'");
    body += ",\"error_message\":\"" + msg + "\"";
  }
  body += "}";
  HTTPClient &http = apiHttpSession();
  beginApiRequest(http, String(API_BASE_URL) + "/dashboard-api/firmware-progress");
  http.addHeader("Content-Type", "application/json");
  addDeviceAuth(http);
  http.setTimeout(4000);
  int code = http.POST(body);
  Serial.printf("[OTA] progress %s %d%% → HTTP %d\n", status, pct, code);
  http.end();
  esp_task_wdt_reset();
}

// Confirma el resultado en el arranque. Se ejecuta una sola vez por operación.
static void otaConfirmBoot() {
  int opId = 0;
  String targetVariant, targetVersion;
  if (!otaReadPending(opId, targetVariant, targetVersion)) {
    return;
  }
  if (!ensureWiFi()) return;

  bool matches = targetVariant.equalsIgnoreCase(OTA_FW_VARIANT)
              && targetVersion == OTA_FW_VERSION;
  String body;
  body.reserve(300);
  body = "{\"external_id\":\"" + chipId() + "\",\"operation_id\":" + String(opId) +
         ",\"ok\":" + String(matches ? "true" : "false") +
         ",\"variant\":\"" OTA_FW_VARIANT "\",\"version\":\"" OTA_FW_VERSION "\"";
  if (!matches) {
    body += ",\"error_code\":\"firmware_version_mismatch\"";
  }
  body += "}";

  HTTPClient &http = apiHttpSession();
  beginApiRequest(http, String(API_BASE_URL) + "/dashboard-api/firmware-confirm");
  http.addHeader("Content-Type", "application/json");
  addDeviceAuth(http);
  http.setTimeout(5000);
  int code = http.POST(body);
  String resp = http.getString();
  http.end();
  Serial.printf("[OTA] confirm op=%d match=%d → HTTP %d %s\n",
                opId, matches ? 1 : 0, code, resp.c_str());

  // Solo se da por confirmada si la respuesta es la API (JSON). Un 200 con
  // HTML es el panel-gate/proxy: la operación sigue pendiente y se reintenta
  // en el siguiente heartbeat (no se pierde la confirmación).
  if (code == 200 && isJsonResponse(resp)) {
    otaClearPending();
  } else if (code == 200) {
    Serial.println("[OTA] confirm: respuesta no-JSON (gate/proxy) — se reintentará");
  }
  if (!matches) {
    const esp_partition_t *running = esp_ota_get_running_partition();
    esp_ota_img_states_t st;
    if (running != nullptr && esp_ota_get_state_partition(running, &st) == ESP_OK
        && st == ESP_OTA_IMG_PENDING_VERIFY) {
      Serial.println("[OTA] nueva imagen no coincide — rollback");
      esp_ota_mark_app_invalid_rollback_and_reboot();
    }
  }
}

// Marca la imagen en ejecución como válida tras un arranque comprobado.
static void otaMarkRunningValid() {
  const esp_partition_t *running = esp_ota_get_running_partition();
  if (running == nullptr) return;
  esp_ota_img_states_t st;
  if (esp_ota_get_state_partition(running, &st) == ESP_OK
      && st == ESP_OTA_IMG_PENDING_VERIFY) {
    esp_ota_mark_app_valid_cancel_rollback();
    Serial.println("[OTA] imagen en ejecución confirmada como válida");
  }
}

// Descarga e instala la operación pendiente. Se llama desde el heartbeat,
// cuando no hay QR pendiente ni secuencia eléctrica activa.
static bool otaPerformUpdate() {
  if (otaInProgress || WiFi.status() != WL_CONNECTED) return false;
  otaInProgress = true;
  esp_task_wdt_reset();

  HTTPClient &man = apiHttpSession();
  beginApiRequest(man, String(API_BASE_URL) + "/dashboard-api/firmware-update?external_id=" + chipId());
  addDeviceAuth(man);
  man.setTimeout(5000);
  int mc = man.GET();
  String mresp = man.getString();
  man.end();
  esp_task_wdt_reset();
  if (mc != 200 || !isJsonResponse(mresp)) {
    // Un 200 con HTML es el panel-gate/proxy. No se marca FAILED: la operación
    // sigue WAITING y se reintenta en el siguiente heartbeat.
    if (mc == 200) Serial.println("[OTA] manifest: respuesta no-JSON (gate/proxy) — se reintentará");
    otaInProgress = false;
    return false;
  }
  if (mresp.indexOf("\"operation\":null") >= 0) {
    otaInProgress = false;
    return false;
  }

  int opId = otaJsonInt(mresp, "\"id\"", 0);
  String variant = otaJsonString(mresp, "\"variant\"", "");
  String version = otaJsonString(mresp, "\"version\"", "");
  String path = otaJsonString(mresp, "\"download_path\"", "");
  String sha = otaJsonString(mresp, "\"sha256\"", "");
  int size = otaJsonInt(mresp, "\"size_bytes\"", 0);
  if (opId <= 0 || path.length() == 0 || size <= 0) {
    otaReport(opId, "FAILED", 0, "bad_manifest", "Invalid firmware manifest");
    otaInProgress = false;
    return false;
  }
  Serial.printf("[OTA] op=%d %s %s (%d bytes)\n", opId, variant.c_str(), version.c_str(), size);
  otaReport(opId, "PREPARING", 0);

  HTTPClient &dl = apiHttpSession();
  beginApiRequest(dl, String(API_BASE_URL) + path + "&external_id=" + chipId());
  addDeviceAuth(dl);
  dl.setTimeout(20000);
  // HTTPClient solo expone los headers registrados con collectHeaders();
  // sin esto header() devuelve "" (el Body sí se lee igual).
  static const char *fwDlHeaders[] = {"Content-Type", "X-Firmware-SHA256"};
  dl.collectHeaders(fwDlHeaders, 2);
  int dc = dl.GET();
  if (dc != 200) {
    dl.end();
    apiTlsClient().stop();
    delay(100);
    otaReport(opId, "FAILED", 0, "download_http", "Firmware download failed");
    otaInProgress = false;
    return false;
  }

  // Defensa contra el panel-gate/proxy y descargas corruptas: la respuesta
  // debe ser el binario anunciado (octet-stream, tamaño y SHA-256).
  int contentLen = dl.getSize();
  String contentType = dl.header("Content-Type");
  String headerSha = dl.header("X-Firmware-SHA256");
  contentType.trim();
  headerSha.trim();
  bool typeOk = contentType.indexOf("octet-stream") >= 0;
  bool lenOk = contentLen <= 0 || contentLen == size;
  bool shaOk = sha.length() == 0 || headerSha.length() == 0
      || headerSha.equalsIgnoreCase(sha);
  Serial.printf("[OTA] dl type='%s' len=%d size=%d shaHdr='%s' shaMan='%s'\n",
                contentType.c_str(), contentLen, size, headerSha.c_str(), sha.c_str());
  if (!typeOk || !lenOk || !shaOk) {
    Serial.printf("[OTA] download invalid: type=%d len=%d sha=%d\n", typeOk, lenOk, shaOk);
    dl.end();
    apiTlsClient().stop();   // el cliente compartido puede quedar muerto tras el GET
    delay(100);
    otaReport(opId, "FAILED", 0, "download_invalid", "Unexpected firmware download");
    otaInProgress = false;
    return false;
  }
  if (!Update.begin((size_t) size, U_FLASH)) {
    dl.end();
    otaReport(opId, "FAILED", 0, "ota_begin", "Not enough space or no OTA partition");
    otaInProgress = false;
    return false;
  }

  WiFiClient *stream = dl.getStreamPtr();
  uint8_t buf[OTA_CHUNK_BYTES];
  int written = 0;
  bool ok = true;
  // No se envían reportes HTTP durante la descarga: apiHttpSession() comparte
  // el cliente TLS con la descarga y una petición intermedia la cortaría.
  // El panel muestra la etapa; el porcentaje real se reserva a fases cortas.
  // Leer hasta completar el tamaño anunciado. No cortar solo porque
  // dl.connected() pase a false: el cuerpo puede quedar en el buffer TLS.
  while (written < size) {
    size_t avail = stream->available();
    if (!avail) {
      if (!dl.connected()) break;
      delay(10);
      esp_task_wdt_reset();
      continue;
    }
    size_t n = stream->readBytes(buf, avail > sizeof(buf) ? sizeof(buf) : avail);
    if (!n) {
      if (!dl.connected()) break;
      continue;
    }
    if (Update.write(buf, n) != n) {
      ok = false;
      break;
    }
    written += (int) n;
    esp_task_wdt_reset();
  }
  dl.end();

  if (!ok || written != size || !Update.end(true)) {
    Serial.printf("[OTA] write fail ok=%d written=%d size=%d fin=%d err='%s'\n",
                  ok ? 1 : 0, written, size, Update.isFinished() ? 1 : 0,
                  Update.errorString());
    Update.abort();
    otaReport(opId, "FAILED", 0, "ota_write", Update.errorString());
    otaInProgress = false;
    return false;
  }

  if (!Update.isFinished()) {
    otaReport(opId, "FAILED", 100, "ota_verify", "Image verification failed");
    otaInProgress = false;
    return false;
  }

  // Guardar la operación ANTES de cualquier reporte HTTP bloqueante: si se
  // corta la luz tras seleccionar la imagen, el nuevo arranque aún sabe qué
  // operación debe confirmar.
  otaSavePending(opId, variant, version);
  otaReport(opId, "VERIFYING", 100);
  otaReport(opId, "REBOOTING", 100);
  Serial.println("[OTA] imagen escrita y verificada — reiniciando");
  delay(1200);
  ESP.restart();
  return true;  // no se alcanza
}

// Comprueba al arrancar si venimos de una actualización OTA.
static void otaBootCheck() {
  otaConfirmBoot();
  otaMarkRunningValid();
}


// ── F116: comandos remotos (check/open) ───────────────────────────────────
// El panel encola `open`; el ESP32 lo recoge en este poll para que el timbre
// pueda abrir en menos de 8 s. El QR siempre tiene prioridad. Si la API falla,
// el intervalo crece con backoff para no martillear el servidor.
#define FAST_CMD_POLL_MS       2000UL
#define FAST_CMD_POLL_MAX_MS  30000UL

static unsigned long lastFastCmdPollAt = 0;
static unsigned long fastCmdPollInterval = FAST_CMD_POLL_MS;
static bool commandResultPending = false;
static int commandResultId = 0;
static bool commandResultOpenOk = false;
static char commandResultAction[12] = "";

static void sendCommandResult(int cmdId, bool lockOk, const char *action) {
  String resultBody;
  resultBody.reserve(380);
  resultBody = "{\"command_id\":" + String(cmdId) +
               ",\"external_id\":\"" + chipId() + "\"" +
               ",\"results\":{" +
               "\"RPI\":true," +
               "\"SCANNER\":" + String(scannerConnected ? "true" : "false") + "," +
               "\"LOCK\":" + String(lockOk ? "true" : "false") + "," +
               "\"action\":\"" + String(action) + "\"," +
               "\"accepted\":" + String(lockOk ? "true" : "false") +
               "}}";

  HTTPClient &cmdResult = apiHttpSession();
  beginApiRequest(cmdResult, String(API_BASE_URL) + "/dashboard-api/command-result");
  cmdResult.addHeader("Content-Type", "application/json");
  addDeviceAuth(cmdResult);
  cmdResult.setTimeout(3000);
  int resCode = cmdResult.POST(resultBody);
  String resResp = cmdResult.getString();
  cmdResult.end();
  esp_task_wdt_reset();
  yield();
  Serial.printf("[F116] Command result #%d (%s) → HTTP %d %s\n",
                cmdId, action, resCode, resResp.c_str());
}

static bool executeDeviceCommand(int cmdId, const String &cmdName) {
  if (cmdName == "check") {
    bool scannerOk = scannerConnected;
    bool lockOk = checkLock();
    Serial.printf("[F33] SCANNER=%s LOCK=%s RPI=true\n",
                  scannerOk ? "ok" : "offline", lockOk ? "ok" : "offline");
    sendCommandResult(cmdId, lockOk, "check");
    return true;
  }
  if (cmdName == "open") {
    // La secuencia corre en su tarea; el resultado se difiere hasta que el
    // relé vuelva a reposo para no solapar TLS con la bobina.
    bool accepted = startLockSequence();
    commandResultPending = true;
    commandResultId = cmdId;
    commandResultOpenOk = accepted;
    strncpy(commandResultAction, "open", sizeof(commandResultAction) - 1);
    commandResultAction[sizeof(commandResultAction) - 1] = '\0';
    Serial.printf("[F116] open cmd #%d accepted=%d\n", cmdId, accepted ? 1 : 0);
    return true;
  }
  Serial.printf("[F33] Unknown command: %s — skipping\n", cmdName.c_str());
  return false;
}

// Una sola consulta a la cola. Devuelve true si la petición HTTP fue válida
// (aunque no hubiera comando) y false si hay que aplicar backoff.
static bool pollPendingCommandOnce() {
  if (!ensureWiFi()) return false;
  esp_task_wdt_reset();
  delay(HTTP_GAP_MS);
  HTTPClient &cmdPoll = apiHttpSession();
  beginApiRequest(cmdPoll, String(API_BASE_URL) + "/dashboard-api/pending-command?external_id=" + chipId());
  cmdPoll.setTimeout(3000);
  addDeviceAuth(cmdPoll);
  int cmdCode = cmdPoll.GET();
  String cmdResp = cmdPoll.getString();
  cmdPoll.end();
  esp_task_wdt_reset();
  yield();
  if (cmdCode != 200) {
    Serial.printf("[F33] Poll failed (HTTP %d)\n", cmdCode);
    return false;
  }

  int cmdNameStart = cmdResp.indexOf("\"command_name\":");
  if (cmdNameStart < 0) {
    return true;  // no hay comando pendiente
  }
  int cmdIdStart = cmdResp.indexOf("\"id\":");
  if (cmdIdStart < 0) {
    return true;
  }
  int cmdIdValStart = cmdResp.indexOf(":", cmdIdStart) + 1;
  int cmdIdEnd = cmdResp.indexOf(",", cmdIdValStart);
  if (cmdIdEnd < 0) cmdIdEnd = cmdResp.indexOf("}", cmdIdValStart);
  String cmdIdStr = cmdResp.substring(cmdIdValStart, cmdIdEnd);
  cmdIdStr.trim();
  int cmdId = cmdIdStr.toInt();

  int cmdValStart = cmdNameStart + 16;
  int cmdValEnd = cmdResp.indexOf("\"", cmdValStart);
  String cmdName = (cmdValEnd > cmdValStart) ? cmdResp.substring(cmdValStart, cmdValEnd) : String("");

  Serial.printf("[F33] Executing command #%d: %s\n", cmdId, cmdName.c_str());
  return executeDeviceCommand(cmdId, cmdName);
}

static void flushCommandResultIfIdle() {
  if (!commandResultPending || relayPulsing || hasPending) return;
  commandResultPending = false;
  sendCommandResult(commandResultId, commandResultOpenOk, commandResultAction);
}

static void pollFastCommand() {
  if (WiFi.status() != WL_CONNECTED) return;
#ifdef OTA_FW_VARIANT
  if (otaInProgress) return;
#endif
  if (relayPulsing || hasPending || commandResultPending) return;
  unsigned long now = millis();
  if (lastFastCmdPollAt != 0 && (now - lastFastCmdPollAt) < fastCmdPollInterval) return;
  lastFastCmdPollAt = now;
  bool ok = pollPendingCommandOnce();
  if (ok) {
    fastCmdPollInterval = FAST_CMD_POLL_MS;
  } else {
    fastCmdPollInterval *= 2;
    if (fastCmdPollInterval > FAST_CMD_POLL_MAX_MS) fastCmdPollInterval = FAST_CMD_POLL_MAX_MS;
    apiTlsClient().stop();
  }
}

void setup() {
  // F151: la dirección del R35D-B queda en lectura desde el arranque.
  pinMode(R35D_DIR_PIN, OUTPUT);
  digitalWrite(R35D_DIR_PIN, LOW);

  // Cerradura en reposo desde el PRIMER instante: GPIO15 activo-alto, LOW = off.
  // Los LEDs también se fijan de inmediato (rojo ON = cerrado).
  pinMode(LOCK_PIN, OUTPUT);
  digitalWrite(LOCK_PIN, LOW);
  initLeds();

#if DISABLE_BROWNOUT
  // ÚLTIMO RECURSO (ver DISABLE_BROWNOUT arriba): desactivar el detector de
  // brownout evita el reinicio, pero si la rail realmente cae puede corromper
  // NVS/flash. Solo tiene sentido si 1..5 no bastan.
  WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0);
#endif

  Serial.begin(115200);
  delay(3000);

  // ── LOW-POWER: motivo del arranque + auto-throttle ──
  bootResetReason  = esp_reset_reason();
  bootFromBrownout = (bootResetReason == ESP_RST_BROWNOUT);
  bootFromWdt = (bootResetReason == ESP_RST_TASK_WDT) ||
                (bootResetReason == ESP_RST_INT_WDT)  ||
                (bootResetReason == ESP_RST_WDT)      ||
                (bootResetReason == ESP_RST_PANIC);
  if (bootResetReason == ESP_RST_POWERON) rtcBootCount = 0;  // nuevo power-on
  rtcBootCount++;
#if LOWPOWER_CPU_80MHZ
  setCpuFrequencyMhz(CPU_FREQ_MHZ);  // v2: apagado por defecto (ver define)
#endif

  Serial.println();
  Serial.printf("[BOOT] reset_reason=%s (%d)  boot_count=%lu  CPU=%u MHz%s\n",
                resetReasonName(bootResetReason), (int)bootResetReason,
                (unsigned long)rtcBootCount, (unsigned)getCpuFrequencyMhz(),
                bootFromBrownout ? "  → MODO SEGURO (TX 2 dBm)"
                                 : (bootFromWdt ? "  → cuelgue SW previo" : ""));
  // Diagnóstico sin monitor serie (clave en la fuente): 1 = normal,
  // 2 = cuelgue software (WDT/PANIC), 3 = brownout.
  ledBlinkDiagnostic(ledCodeForResetReason(bootResetReason));

  deviceFactoryKey = loadOrCreateFactoryKey();

  pinMode(IDENTIFY_PIN, INPUT_PULLUP);
  loadProvisioningInfo();
  // F151.1: una sola lectura LOW ya NO borra el WiFi. Hay que mantener el
  // pulsador 3 s; si se suelta antes, el arranque sigue normal.
  if (factoryResetHeldAtBoot()) {
    recordProvisioningReason("button", -1);
    factoryResetProvisioning();
    // La espera de liberación tiene tope: un pin atascado en LOW no debe
    // colgar el arranque (antes era un bucle infinito).
    unsigned long releaseStart = millis();
    while (digitalRead(IDENTIFY_PIN) == LOW &&
           millis() - releaseStart < FACTORY_RESET_RELEASE_MS) delay(20);
    delay(250);
    ESP.restart();
  }
  lastIdentifyState = digitalRead(IDENTIFY_PIN);

  String id = chipId();
  Serial.println("\n==============================================");
  Serial.println(" ESP32-S3 QR Reader R35D-B + Cerradura 12V");
  Serial.println(" Device ID: " + id);
  Serial.printf(" Lector: UART1 %d 8N1 RX=%d TX=%d DIR=%d (LOW=lectura)\n",
                R35D_BAUD, R35D_RX_PIN, R35D_TX_PIN, R35D_DIR_PIN);
  Serial.println(" Cerradura: GPIO" + String(LOCK_PIN) + " (ACTIVO-ALTO, secuencia proveedor)");
  Serial.println(" LEDs: rojo GPIO" + String(LED_RED_PIN) + " / verde GPIO" + String(LED_GREEN_PIN));
  Serial.println(" Boton: GPIO" + String(IDENTIFY_PIN) + " (identify + factory reset al arrancar)");
  Serial.println("==============================================");
  Serial.println("");
  Serial.println("  🔧 PRIMER INICIO: si no hay WiFi guardada,");
  Serial.println("     este dispositivo creara la red:");
  Serial.println("     >> " + provisioningApName() + " <<");
  Serial.println("");
  Serial.println("  🏷️  PEGATINA: " + provisioningApName());
  Serial.println("");

  pendingQr.reserve(512);
  lastQrText.reserve(512);

  // ── R35D-B por RS-485: inicializar DESPUÉS del initVariant del variant ──
  // El variant esp32s3usbotg deja GPIO17/18 LOW para el host USB. Aquí no hay
  // host USB: se reutilizan como UART1. DIR LOW = escucha (nunca se escribe en
  // operación normal). El buffer del driver cubre un JWT de ~200 B.
  pinMode(R35D_DIR_PIN, OUTPUT);
  digitalWrite(R35D_DIR_PIN, LOW);
  Serial1.setRxBufferSize(R35D_RX_BUFFER);
  Serial1.begin(R35D_BAUD, SERIAL_8N1, R35D_RX_PIN, R35D_TX_PIN);
  scannerConnected = true;      // UART lista: SCANNER disponible para F33
  scannerBeatPending = true;    // primer latido de SCANNER diferido a loop()
  r35dLen = 0;
  r35dLastByteAt = millis();
  Serial.println("[R35D] UART1 lista (9600 8N1, ASCII + CRLF, sin MODBUS)");

  // ── Tarea dedicada de la secuencia de cerradura ──
  startLockTask();

  // ── WiFi: wipe NVS si firmware nuevo → NVS → connect → WiFiManager ───
  clearNvsIfNewFirmware();    // marca el build sin borrar WiFi/NVS
  WiFi.setAutoReconnect(true);
  WiFi.persistent(false);

  // Fase 1: TWDT con timeout 60s (RF-1.1). loopTask NO se vigila hasta el 1er
  // loop(), por lo que el provisioning largo en setup() (WiFiManager, hasta 5 min)
  // ya es seguro sin pausar ni borrar la suscripción. No usar
  // esp_task_wdt_delete(NULL): loopTask aún no está suscrito aquí y generaría un
  // `task_wdt: delete_entry: task not found` benigno en cada arranque.
  //
  // API del watchdog según core: Arduino-ESP32 core 3.x (IDF 5.x) cambió la firma
  // de esp_task_wdt_init() a un config-struct. Guard para mantener compilable el
  // sketch también en core 2.x (IDF 4.x), donde la firma era (timeout_sec, panic).
  //
  // v2: en core 3.x el TWDT ya viene inicializado por el core, así que
  // esp_task_wdt_init() devuelve ESP_ERR_INVALID_STATE ("already initialized") y
  // el timeout de 60 s NUNCA se aplicaba. Si falla, se usa esp_task_wdt_reconfigure
  // para fijar de verdad el timeout y evitar reinicios por stalls transitorios.
#if ESP_ARDUINO_VERSION_MAJOR >= 3
  esp_task_wdt_config_t wdt_cfg = {
      .timeout_ms     = 60000,   // RF-1.1: 60s
      .idle_core_mask = 0,       // no vigilar idle tasks
      .trigger_panic  = true,    // panic/reinicio al expirar
  };
  esp_err_t wdtErr = esp_task_wdt_init(&wdt_cfg);
  if (wdtErr != ESP_OK) {
    esp_task_wdt_reconfigure(&wdt_cfg);  // ya inicializado: reconfigurar
  }
#else
  esp_task_wdt_init(60, true);   // Arduino core 2.x (IDF 4.x)
#endif

  // ── LOW-POWER: asentamiento de la rail SIN radio antes de encender WiFi ──
  // Deja que los condensadores de entrada se carguen y evita que el pico de
  // asociación WiFi coincida con el inrush de arranque.
  Serial.printf("[BOOT] Asentando alimentación %d ms (radio apagada)...\n", BOOT_SETTLE_MS);
  delay(BOOT_SETTLE_MS);

  bool nvsConnected = connectWithNvs();

  // Provisioning robusto: si no se pudo conectar a la red guardada (o no hay
  // credenciales), SIEMPRE abrimos el portal. La placa nunca debe quedarse en
  // un estado invisible ("credenciales que no conectan → sin AP y sin red").
  // Con timeout de 5 min el portal reinicia y reintenta la red guardada; si
  // vuelve a fallar, portal de nuevo → siempre recuperable desde el AP.
  if (!nvsConnected) {
    // connectWithNvs() ya anotó el motivo (no_ssid / wifi_fail) y el estado
    // WiFi real en ese momento; queda en NVS y viaja en el heartbeat.
    Serial.printf("[PROV] Abriendo portal AP (motivo=%s, wifi_status=%d)\n",
                  provReason.c_str(), provWifiStatus);
    startWiFiManager();
  }

  // ── Sincronizar reloj antes de cualquier HTTPS (crítico para TLS) ──
  if (ensureWiFi()) {
    syncSystemTime();
    otaBootCheck();
  }

  // ── Health check + blink (solo en WiFi NUEVA) ──────────────────────
  if (ensureWiFi()) {
    HTTPClient &h = apiHttpSession();
    beginApiRequest(h, String(API_BASE_URL) + "/api/v1/health");
    h.setTimeout(4000);
    int c = h.GET();
    String healthResp = h.getString();
    h.end();
    Serial.printf("[BOOT] API health: HTTP %d — %s\n", c, healthResp.c_str());
    // v2.1: detecta 200 con HTML (gate/proxy delante de la API).
    if (c == 200 && !isJsonResponse(healthResp)) {
      Serial.println("[BOOT] ⚠ health 200 NO-JSON → hay un gate/proxy delante de la API");
    }

    // Solo parpadea el switch si la red WiFi es NUEVA (no reconexión a red conocida)
    Preferences prefs;
    prefs.begin("cerraduras", false);
    String currentSsid = WiFi.SSID();
    String lastSsid    = prefs.getString("last_ssid", "");
    prefs.end();

    // LOW-POWER: si venimos de brownout, no disparamos el blink-light (evita
    // una petición TLS con timeout de 15 s en pleno arranque marginal).
    if (currentSsid.length() > 0 && currentSsid != lastSsid && !bootFromBrownout) {
      Serial.printf("[BOOT] WiFi NUEVA: '%s' (anterior: '%s') → parpadeo\n",
                    currentSsid.c_str(),
                    lastSsid.length() ? lastSsid.c_str() : "ninguna");

      String blinkBody;
      blinkBody.reserve(120);  // Fase 1: pre-allocate
      blinkBody = "{\"external_id\":\"" + chipId() + "\"}";
      HTTPClient &h2 = apiHttpSession();
      beginApiRequest(h2, String(API_BASE_URL) + "/dashboard-api/blink-light");
      h2.addHeader("Content-Type", "application/json");
      addDeviceAuth(h2);
      h2.setTimeout(15000);
      int bc = h2.POST(blinkBody);
      String blinkResp = h2.getString();
      h2.end();
      Serial.printf("[BOOT] Blink light: HTTP %d — %s\n", bc, blinkResp.c_str());

      // Guardar nuevo SSID tras parpadeo para no repetir en próximos arranques
      prefs.begin("cerraduras", false);
      prefs.putString("last_ssid", currentSsid);
      prefs.end();
    } else {
      Serial.printf("[BOOT] WiFi conocida '%s' — sin parpadeo\n", currentSsid.c_str());
    }
  }

  Serial.println("[BOOT] listo: R35D-B escuchando, cerradura en reposo");
}

// ── loop ──────────────────────────────────────────────────────────────────
void loop() {
  // Fase 1: Watchdog — suscribir loopTask al TWDT recién en la 1ª iteración.
  // setup() corrió con TWDT global init a 60s pero sin loopTask suscrito, de modo
  // que el provisioning largo jamás quedó vigilado con timeout corto.
  static bool wdt_ready = false;
  if (!wdt_ready) {
    esp_task_wdt_add(NULL);
    wdt_ready = true;
  }
  esp_task_wdt_reset();  // Fase 1: feed the watchdog cada iteración

  // Leer el R35D-B lo antes posible. El driver acumula hasta R35D_RX_BUFFER
  // bytes mientras una petición TLS bloquea este loop.
  pollR35d();

  // Procesar QR pendiente. Si la cerradura está en secuencia, se espera a que
  // termine: no se solapa el POST/TLS con la bobina (prioridad QR intacta).
  if (hasPending && !relayPulsing) {
    if (!ensureWiFi()) {
      static unsigned long lastWifiWarn = 0;
      if (millis() - lastWifiWarn > 5000) {
        Serial.println("[QR] Pendiente pero sin WiFi — esperando reconexión...");
        lastWifiWarn = millis();
      }
      hasPending = true;  // Fase 1: reencolar para siguiente iteración (no bloqueante)
      return;
    }

    hasPending = false;
    String qr = pendingQr;
    String id = chipId();

    // F47 (RF-56.1): separa espera de bucle (maintenance TLS en curso) del POST.
    Serial.printf("[QR] Encolado→POST: %lu ms\n",
                  qrEnqueuedAt ? (millis() - qrEnqueuedAt) : 0);

    Serial.printf("\n══════════════════════════════════════════\n");
    Serial.printf("[QR-POST] device_id=%s\n", id.c_str());
    Serial.printf("[QR-POST] QR len=%d\n", qr.length());
    Serial.printf("[QR-POST] WiFi RSSI=%d dBm\n", WiFi.RSSI());

    // ── Escape manual del QR text para JSON (solo " y \ son peligrosos) ──
    // Base64url no contiene " ni \, pero si el scanner introduce basura
    // por error de lectura, esto evita JSON inválido.
    String qrEscaped = qr;
    qrEscaped.replace("\\", "\\\\");
    qrEscaped.replace("\"", "\\\"");

    String body;
    body.reserve(600);  // Fase 1: pre-allocate for qr_text (~400 chars) + device_id + JSON
    body = "{\"qr_text\":\"" + qrEscaped + "\",\"device_id\":\"" + id + "\"}";

    Serial.printf("[QR-POST] Body JSON (%d bytes): %s\n", body.length(), body.c_str());
    Serial.printf("══════════════════════════════════════════\n");

    // F47: una sola pasada + reintento con conexión nueva si la reutilizada falló.
    int code = -1;
    unsigned long qrElapsed = 0;
    String resp;
    for (int attempt = 1; attempt <= 2; attempt++) {
      bool reused = apiTlsClient().connected();
      esp_task_wdt_reset();  // defensa: feed antes de HTTP bloqueante
      HTTPClient &http = apiHttpSession();
      beginApiRequest(http, String(API_BASE_URL) + "/api/v1/qr/validate");
      http.addHeader("Content-Type", "application/json");
      addDeviceAuth(http);
      http.setTimeout(4000);

      unsigned long qrStart = millis();
      code = http.POST(body);
      qrElapsed = millis() - qrStart;
      resp = http.getString();
      http.end();
      esp_task_wdt_reset();  // defensa: feed tras HTTP bloqueante
      yield();

      Serial.printf("[QR] Validación HTTP %d (%lu ms, reuse=%d) → %s\n",
                    code, qrElapsed, reused ? 1 : 0, resp.c_str());
      noteHttpResult(code > 0);

      if (code > 0 || attempt == 2) break;
      Serial.println("[QR] fallo de conexión → reintento con conexión nueva");
      apiTlsClient().stop();
    }
    // Cooldown desde el fin del POST: una relectura del mismo token que llegue
    // durante el TLS (1-4 s) tampoco genera una segunda apertura.
    lastQrAt = millis();

    if (code == 200) {
      Serial.println(">> ACCESO PERMITIDO — iniciando secuencia de cerradura...");
      startLockSequence();
      // LOW-POWER: NO hacer el heartbeat LOCK aquí. El POST TLS con la bobina
      // aún energizada sumaría pico WiFi TX + inrush del solenoide. loop() lo
      // enviará cuando relayPulsing vuelva a false.
      lockHeartbeatPending = true;
    } else {
      Serial.println(">> ACCESO DENEGADO");
    }
  }

  // ── FIX #1: telemetría de rechazo QR diferida (nunca HTTP en el parser) ──
  // LOW-POWER: no enviar con la cerradura activa (no solapar TLS con la bobina).
  if (qrRejectPending && !relayPulsing) {
    qrRejectPending = false;
    esp_task_wdt_reset();
    delay(HTTP_GAP_MS);          // respiro de rail antes de la petición TLS
    reportQrRejected(qrRejectLen, qrRejectDots, qrRejectText);
    esp_task_wdt_reset();
  }

  // ── F33: heartbeat de SCANNER diferido ─────────────────────────────
  // La UART del R35D-B marca scannerBeatPending al inicializarse; aquí se
  // envía con el cliente TLS compartido (secuencial).
  // LOW-POWER: saltar si la cerradura está activa (no solapar TLS con la bobina).
  if (scannerBeatPending && !relayPulsing && !hasPending) {   // F47: no competir con el QR
    if (ensureWiFi()) {
      scannerBeatPending = false;
      esp_task_wdt_reset();  // feed antes de HTTP bloqueante
      HTTPClient &hScan = apiHttpSession();
      beginApiRequest(hScan, String(API_BASE_URL) + "/dashboard-api/device-heartbeat");
      hScan.addHeader("Content-Type", "application/json");
      addDeviceAuth(hScan);
      hScan.setTimeout(3000);
      int sc = hScan.POST("{\"external_id\":\"" + chipId() + "\",\"sub_kind\":\"SCANNER\"}");
      String sr = hScan.getString();
      hScan.end();
      esp_task_wdt_reset();  // feed tras HTTP bloqueante
      Serial.printf("[R35D] SCANNER heartbeat → HTTP %d %s\n", sc, sr.c_str());
    } else {
      static unsigned long lastScannerWarn = 0;
      if (millis() - lastScannerWarn > 5000) {
        Serial.println("[R35D] SCANNER pendiente de heartbeat pero sin WiFi — reintentando...");
        lastScannerWarn = millis();
      }
    }
  }

  // Heartbeat cada 30s + F33 command-check
  // LOW-POWER: si el relé está activo, NO se envía nada por red en esta vuelta;
  // se pospone (lastBeat no se actualiza) hasta que la bobina vuelva a reposo.
  unsigned long now = millis();
  if (now - lastBeat > 30000 && !relayPulsing && !hasPending) {   // F47: prioriza el QR
    lastBeat = now;

    // F100: si quedó pendiente la confirmación (p. ej. WiFi aún no lista al
    // arrancar), se reintenta en cada heartbeat hasta limpiarla.
    {
      int otaPendingId = 0;
      String otaPendingVariant, otaPendingVersion;
      if (otaReadPending(otaPendingId, otaPendingVariant, otaPendingVersion)) {
        otaConfirmBoot();
      }
    }

    // ── Fase 1: Heap monitor ──
    unsigned long heap = ESP.getFreeHeap();
    Serial.printf("[HB] Free heap: %lu bytes\n", heap);
    if (heap < 20480) {
      Serial.printf("[HB] ⚠️ ADVERTENCIA: heap bajo (%lu bytes) — posible fuga de memoria\n", heap);
    }

    if (ensureWiFi()) {
      esp_task_wdt_reset();  // defensa: feed antes de cadena HTTP bloqueante
      HTTPClient &h = apiHttpSession();
      beginApiRequest(h, String(API_BASE_URL) + "/api/v1/health");
      h.setTimeout(4000);
      int hc = h.GET();
      String hr = h.getString();
      h.end();
      noteHttpResult(hc > 0);   // F47: alimenta la autoprotección del keep-alive
      esp_task_wdt_reset();  // defensa: feed entre HTTP
      yield();
      Serial.printf("[HB] Health check: HTTP %d — %s\n", hc, hr.c_str());
      // v2.1: detecta 200 con HTML (gate/proxy delante de la API).
      if (hc == 200 && !isJsonResponse(hr)) {
        Serial.println("[HB] ⚠ health 200 NO-JSON → hay un gate/proxy delante de la API");
      }

      if (hasPending) return;   // F47 (RF-56.2): cede el turno al QR pendiente
      delay(HTTP_GAP_MS);  // LOW-POWER: respiro de rail entre peticiones TLS

      // F33: send heartbeat with batch sub_kinds for all ESP32 sub-devices
      String hbBody;
      hbBody.reserve(400);  // Fase 1: pre-allocate (F151.1 añade diagnóstico)
      hbBody = "{\"external_id\":\"" + chipId() + "\",\"sub_kinds\":[\"RPI\",\"SCANNER\",\"LOCK\"]"
                 ",\"installation_pack\":\"" INSTALLATION_PACK "\""
                 ",\"firmware_variant\":\"" OTA_FW_VARIANT "\",\"firmware_version\":\"" OTA_FW_VERSION "\""
                 ",\"ota_capable\":true,\"ota_protocol\":\"" OTA_PROTOCOL "\",\"ota_state\":\"idle\""
                 ",\"remote_open_capable\":true"
                 ",\"provisioning_reason\":\"" + provReason + "\""
                 ",\"provisioning_count\":" + String(provCount) +
                 ",\"provisioning_wifi_status\":" + String(provWifiStatus) + "}";
      HTTPClient &hb = apiHttpSession();
      beginApiRequest(hb, String(API_BASE_URL) + "/dashboard-api/device-heartbeat");
      hb.addHeader("Content-Type", "application/json");
      addDeviceAuth(hb);
      hb.setTimeout(3000);
      int hbCode = hb.POST(hbBody);
      String hbResp = hb.getString();
      hb.end();
      noteHttpResult(hbCode > 0);   // F47: alimenta la autoprotección del keep-alive
      esp_task_wdt_reset();  // defensa: feed entre HTTP
      yield();
      Serial.printf("[HB] Heartbeat [HTTP %d] %s\n", hbCode, hbResp.c_str());
      if (hbCode == 200 && hbResp.indexOf("\"firmware_update_pending\":true") > 0 && !hasPending) {
        Serial.println("[OTA] actualización solicitada por el panel");
        otaPerformUpdate();
        return;
      }
      // v2.1: un 200 con HTML no confirma el latido en la API.
      if (hbCode == 200 && !isJsonResponse(hbResp)) {
        Serial.println("[HB] ⚠ heartbeat 200 NO-JSON → el latido NO llegó a la API");
      }

      // F33/F116: poll de comandos (check/open). El `open` ejecuta la
      // secuencia de la cerradura y difiere el resultado hasta que el relé
      // vuelve a reposo.
      if (hbCode == 200 && hbResp.indexOf("\"has_pending_commands\":true") > 0) {
        if (hasPending) return;
        pollPendingCommandOnce();
      }
    }
  }

  // F116: resultado diferido de la cerradura + poll de baja latencia.
  flushCommandResultIfIdle();
  pollFastCommand();

  // ── Identify button ─────────────────────────────────────────────────
  bool raw = digitalRead(IDENTIFY_PIN);
  if (raw != lastIdentifyState) {
    if (now - identifyDebounce > IDENTIFY_DEBOUNCE_MS) {
      lastIdentifyState = raw;
      identifyPending   = true;
      pendingState      = (raw == LOW);
      Serial.printf("\n[IDENTIFY] flanco → state=%s\n", pendingState ? "true (pulsado)" : "false (suelto)");
    }
    identifyDebounce = now;
  }

  if (lastIdentifyState == LOW && now - lastIdentifyPrint > 500) {
    lastIdentifyPrint = now;
    Serial.printf("[IDENTIFY] PULSANDO... (%s)\n", chipId().c_str());
  }

  // Diferir identify mientras la cerradura está activa: evita solapar el pico
  // de WiFi TX con la bobina/solenoide (la secuencia corre en su propia tarea).
  if (identifyPending && !relayPulsing && !hasPending) {
    identifyPending = false;
    sendIdentify(pendingState);
  }

  // ── LOW-POWER: LOCK heartbeat diferido ──
  // Se envía SOLO con el relé ya en reposo, para que el pico de WiFi TX no
  // coincida con la bobina/solenoide energizada.
  if (lockHeartbeatPending && !relayPulsing && !hasPending) {   // F47: prioriza el QR
    lockHeartbeatPending = false;
    if (ensureWiFi()) {
      if (hasPending) return;   // F47 (RF-56.2): cede el turno al QR pendiente
      esp_task_wdt_reset();
      delay(HTTP_GAP_MS);  // respiro de rail antes de la petición TLS
      HTTPClient &hLock = apiHttpSession();
      beginApiRequest(hLock, String(API_BASE_URL) + "/dashboard-api/device-heartbeat");
      hLock.addHeader("Content-Type", "application/json");
      addDeviceAuth(hLock);
      hLock.setTimeout(3000);
      int lc = hLock.POST("{\"external_id\":\"" + chipId() + "\",\"sub_kind\":\"LOCK\"}");
      String lr = hLock.getString();
      hLock.end();
      esp_task_wdt_reset();
      yield();
      Serial.printf("[QR] LOCK heartbeat (diferido) → HTTP %d %s\n", lc, lr.c_str());
    } else {
      lockHeartbeatPending = true;  // reintentar cuando haya WiFi
    }
  }

  // ── LEDs: fin de la ventana de apertura (verde → rojo) ──
  // La secuencia de la cerradura dura ~800 ms; el verde se mantiene OPEN_LED_MS.
  if (greenUntil != 0 && (int32_t)(millis() - greenUntil) >= 0) {
    greenUntil = 0;
    setLockedLeds();
    Serial.println("[LED] ventana de apertura terminada: rojo ON, verde OFF");
  }

  // ── LOW-POWER: WiFi watchdog SIN reinicio ──
  // Antes: ESP.restart() a los 120 s. En una placa marginal cada arranque es un
  // pico de inrush + asociación WiFi que realimenta el brownout (bucle). Ahora se
  // reintenta la conexión; si la red vuelve, la placa se recupera sin reiniciar.
  if (WiFi.status() != WL_CONNECTED) {
    if (wifiDownSince == 0) {
      wifiDownSince = millis();
      Serial.println("[WIFI] Conexión perdida — reintentando sin ESP.restart");
    } else if (millis() - wifiDownSince > WIFI_RETRY_MS) {
      wifiDownSince = millis();
      Serial.println("[WIFI] Reintento de conexión (sin reinicio)");
      WiFi.disconnect();
      delay(200);
      WiFi.reconnect();
    }
  } else {
    wifiDownSince = 0;
  }

  // ── Fase 39: inventario auxiliar, después de QR/UART/heartbeat/identify ──
  // HTTPClient usa el timeout corto mínimo disponible; no hay delay ni bucle de espera.
  // LOW-POWER: no anunciar con el relé activo; y dejar respiro de rail SOLO cuando
  // el announce realmente va a emitir (no delay por vuelta, para no ralentizar loop).
  esp_task_wdt_reset();  // defensa: feed antes del posible HTTP de announce
  if (!relayPulsing) {
    bool announceDue = factoryAnnouncementEnabled && !factoryAnnouncementInFlight &&
                       (now >= factoryNextAttemptAt) && (WiFi.status() == WL_CONNECTED);
    if (announceDue) {
      delay(HTTP_GAP_MS);
    }
    announceFactoryDevice(now);
  }
  esp_task_wdt_reset();  // defensa: feed tras el posible HTTP de announce
  yield();
}
