<?php
declare(strict_types=1);

namespace App\Domain\Stays;

/**
 * TestStaySignature — F192.
 *
 * Firma canónica de las estancias que el runner de regresión creaba en
 * habitaciones reales. Es la única fuente de verdad para `bin/purge-test-stays.php`
 * y para su test unitario, de forma que el criterio no se duplique.
 *
 * Dos firmas, ambas dentro de las salas indicadas:
 *   a) sin ninguna referencia VB6 (emisión de QR de pruebas);
 *   b) `vb6_codtic=1` + `vb6_codcli=1` + `vb6_codalq IS NULL` (INSERT directo
 *      del runner en los bloques 21, 22, F41 y F42);
 *   c) F193: `vb6_codhab_raw = 'DEMO_F120'` (estancia creada por el fixture
 *      demo). Solo se aplica con `--demo-and-test-rooms`.
 *
 * Una estancia con `vb6_codalq` informado (reserva con datos reales) nunca
 * coincide: queda fuera de la purga automática.
 */
final class TestStaySignature
{
    /** Marca de las estancias del fixture `panel-demo-fixture.php`. */
    public const DEMO_ROOM_MARK = 'DEMO_F120';

    /** Alias obligatorio de la tabla `stays`: `s`. */
    public const SQL = "(
    (s.vb6_codalq IS NULL AND s.vb6_codtic IS NULL AND s.vb6_codcli IS NULL
     AND s.vb6_codhab_raw IS NULL AND s.vb6_temporada IS NULL
     AND s.vb6_empresa IS NULL AND s.vb6_departamento IS NULL)
    OR (s.vb6_codtic = 1 AND s.vb6_codcli = 1 AND s.vb6_codalq IS NULL)
    OR (s.vb6_codhab_raw = 'DEMO_F120' AND s.vb6_codalq IS NULL)
)";

    /**
     * Evalúa una fila de `stays` con las mismas reglas que {@see self::SQL}.
     *
     * @param array<string,mixed> $row
     */
    public static function matches(array $row): bool
    {
        $codtic = self::intOrNull($row['vb6_codtic'] ?? null);
        $codalq = self::intOrNull($row['vb6_codalq'] ?? null);
        $codcli = self::intOrNull($row['vb6_codcli'] ?? null);

        $sinReferencias = $codalq === null
            && $codtic === null
            && $codcli === null
            && self::isNull($row['vb6_codhab_raw'] ?? null)
            && self::isNull($row['vb6_temporada'] ?? null)
            && self::isNull($row['vb6_empresa'] ?? null)
            && self::isNull($row['vb6_departamento'] ?? null);

        if ($sinReferencias) {
            return true;
        }

        if ($codtic === 1 && $codcli === 1 && $codalq === null) {
            return true;
        }

        // F193: estancia del fixture demo (marca propia, sin reserva real).
        return $codalq === null
            && (string) ($row['vb6_codhab_raw'] ?? '') === self::DEMO_ROOM_MARK;
    }

    /**
     * Trocea una lista de ids para no exceder el límite de parámetros.
     *
     * @param list<int> $ids
     * @return list<list<int>>
     */
    public static function chunkIds(array $ids, int $size = 500): array
    {
        if ($size < 1) {
            $size = 1;
        }
        $ids = array_values(array_map('intval', $ids));
        return array_chunk($ids, $size);
    }

    /**
     * Prefijos de idempotencia que solo genera la regresión.
     *
     * Fuente única: la ayuda de `bin/purge-test-stays.php` y el test unitario
     * se generan desde esta lista para que no vuelvan a divergir.
     *
     * @return list<string>
     */
    public static function idempotencyPrefixes(): array
    {
        return [
            'test-qr-r2',
            'test-validate-r1',
            'tsk235',
            'f59-real',
            'sim-qr',
            'e2e-f54',
            'f127-code',
            'test-close',
        ];
    }

    /**
     * ¿La clave de idempotencia pertenece a la regresión o a los simuladores?
     */
    public static function matchesIdempotencyKey(string $key): bool
    {
        foreach (self::idempotencyPrefixes() as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private static function isNull(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (int) $value;
    }
}
