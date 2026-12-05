<?php
/** Registro de acciones en la tabla `bitacora` (procedimiento registrar_bitacora). */

require_once __DIR__ . '/ModeloSP.php';

class Bitacora extends ModeloSP
{
    /**
     * Anota una acción. Nunca debe romper la operación principal: si falla, solo se escribe en el log.
     * $accion máx. 30 caracteres, $detalle máx. 255 (se recortan).
     */
    public static function registrar(?int $idUsuario, string $accion, string $detalle, string $ip): void
    {
        try {
            self::ejecutar('CALL registrar_bitacora(?, ?, ?, ?)', [
                $idUsuario,
                mb_substr($accion, 0, 30, 'UTF-8'),
                mb_substr($detalle, 0, 255, 'UTF-8'),
                mb_substr($ip, 0, 45, 'UTF-8'),
            ]);
        } catch (Throwable $e) {
            error_log('[Bitacora] ' . $e->getMessage());
        }
    }
}
