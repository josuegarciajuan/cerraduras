<?php
declare(strict_types=1);

namespace App\Support\Errors;

/**
 * GoneException — 410: el recurso existió pero el contrato cambió de sitio.
 *
 * F152: la asignación de cámaras del hotel pasó de la habitación al hueco del
 * plano; las rutas por habitación se conservan solo como señal de error.
 */
final class GoneException extends ApiException
{
    /** @param array<string,mixed>|null $details */
    public function __construct(string $code, string $message, ?array $details = null)
    {
        parent::__construct(410, $code, $message, $details);
    }
}
