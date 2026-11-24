# ESP-cerradura — OTA y flasheo directo (F100)

Variante `CERRADURA`, versión `2.9-ota-r2` (F151.1). `sketch.yaml` fija
`PartitionScheme=min_spiffs` (`ota_0` + `ota_1` + `otadata`).

## Compilar

```bash
arduino-cli compile --profile esp32s3usbotg .
```

Verificar la tabla de particiones:

```bash
arduino-cli compile --profile esp32s3usbotg --show-properties . | grep partitions
```

## Flasheo directo (primera vez o recuperación)

`firmware/flash-variant.sh` compila, hace backup del flash actual y escribe
`bootloader + partitions + boot_app0 + app` sin tocar la NVS (WiFi y
`device-cred` se conservan):

```bash
ARDUINO_DIRECTORIES_DATA=/home/oficina/.arduino15 \
ARDUINO_DIRECTORIES_USER=/home/oficina/Arduino \
  ./firmware/flash-variant.sh --variant=CERRADURA --port=/dev/ttyACM0
```

El script imprime la ruta y el SHA-256 del `.bin`. Publica **ese mismo**
binario para que la confirmación OTA coincida con la versión compilada:

```bash
php api/bin/firmware-publish.php --variant=CERRADURA --version=2.9-ota-r2 \
  --file=<ruta-del-bin> --commit=$(git rev-parse --short HEAD)
```

## OTA desde el panel

Con el equipo ya en `2.9-ota-r2` y `ota_capable=true`, el panel puede cambiar la
variante a `IMAN` (y volver a `CERRADURA`) sin cable. **No hace falta reiniciar
el ESP a mano**: el firmware se reinicia solo tras escribir la imagen y confirma
en el arranque. El reinicio interrumpe brevemente la secuencia de la cerradura;
hacerlo sin un QR en curso. El cambio conserva WiFi y `device-cred` en NVS.

### Binario con pack: no publicarlo como release OTA

Si el `.bin` se compiló con `--pack=HOTEL1`, ese pack queda grabado en el
firmware. **No** lo publiques en el catálogo OTA: una actualización lo impondría
a placas de otros packs. Para OTA hace falta una release por pack (pendiente).

## Reset de WiFi (F151.1)

El borrado de credenciales exige **mantener el pulsador GPIO21 unos 3 s al
arrancar**. Una sola lectura LOW ya no borra nada: si se suelta antes, el equipo
arranca normal y conserva el WiFi. La espera de liberación tiene un tope de
10 s, así que un pin atascado no cuelga el arranque.

Si no hay credenciales o no conectan, se intentan **3 veces** (~45 s) antes de
abrir el AP de recuperación. El motivo (`no_ssid`, `wifi_fail`, `button`), el
contador y el estado WiFi quedan en NVS y viajan en el heartbeat; la API los
guarda en `meta_json.provisioning` del dispositivo.

El firmware solo limpia la operación pendiente si `firmware-confirm` responde
JSON de la API. Un HTML del panel-gate se reintenta en el siguiente heartbeat.
