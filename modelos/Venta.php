<?php
/**
 * Modelo de Cuentas y Ventas (solo lectura). TODO pasa por procedimientos almacenados
 * (ver database/procedimientos_ventas.sql):
 *   listar_ventas, resumen_ventas, ventas_semana, obtener_ticket,
 *   listar_detalle_ticket, listar_metodos_pago.
 */

require_once __DIR__ . '/ModeloSP.php';

class Venta extends ModeloSP
{
    /** Meta de ticket promedio que muestra la tarjeta (por ahora fija; no hay tabla de configuración). */
    public const META_TICKET = 300.00;

    /** El precio del producto ya trae el IVA incluido; el ticket lo desglosa. */
    public const TASA_IVA = 0.16;

    public const DIAS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    // ---------------------------------------------------------------
    // Validación de lo que llega por GET (nunca se confía en el navegador)
    // ---------------------------------------------------------------

    /** Fecha 'Y-m-d' válida (y real: 2026-02-31 no pasa) o, si no, la de hoy. */
    public static function fechaValida(?string $texto): string
    {
        if (is_string($texto) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            $d = DateTime::createFromFormat('Y-m-d', $texto);
            if ($d && $d->format('Y-m-d') === $texto) {
                return $texto;
            }
        }
        return date('Y-m-d');
    }

    /** Id positivo o 0 (0 = "todos"). */
    public static function idFiltro($valor): int
    {
        return (is_string($valor) && ctype_digit($valor) && strlen($valor) <= 9) ? (int) $valor : 0;
    }

    // ---------------------------------------------------------------
    // Consultas
    // ---------------------------------------------------------------

    public static function listar(string $fecha, int $idMesero = 0, int $idMetodo = 0): array
    {
        return self::consultar('CALL listar_ventas(?, ?, ?)', [$fecha, $idMesero, $idMetodo]);
    }

    public static function metodosPago(): array
    {
        return self::consultar('CALL listar_metodos_pago()');
    }

    /** Valores de las 4 tarjetas, ya calculados. */
    public static function resumen(string $fecha): array
    {
        $r = self::consultarUno('CALL resumen_ventas(?)', [$fecha]) ?? [];

        $totalDia    = (float) ($r['total_dia'] ?? 0);
        $cuentasDia  = (int) ($r['cuentas_dia'] ?? 0);
        $semana      = (float) ($r['total_semana'] ?? 0);
        $semanaPasada = (float) ($r['total_semana_pasada'] ?? 0);

        // null = no hay semana pasada con qué comparar (evita dividir entre 0)
        $cambio = $semanaPasada > 0 ? (($semana - $semanaPasada) / $semanaPasada) * 100 : null;

        return [
            'total_dia'        => $totalDia,
            'cuentas_dia'      => $cuentasDia,
            'total_semana'     => $semana,
            'cambio_semana'    => $cambio,
            'ticket_promedio'  => $cuentasDia > 0 ? $totalDia / $cuentasDia : 0.0,
            'sin_motivo'       => (int) ($r['cancelaciones_sin_motivo'] ?? 0),
        ];
    }

    /** Siete totales (lunes a domingo) de la semana de $fecha, con 0 en los días sin ventas. */
    public static function semana(string $fecha): array
    {
        $lunes = new DateTime($fecha);
        $lunes->modify('-' . ((int) $lunes->format('N') - 1) . ' days');

        $porDia = [];
        foreach (self::consultar('CALL ventas_semana(?)', [$fecha]) as $f) {
            $porDia[$f['fecha']] = (float) $f['total'];
        }

        $totales = [];
        for ($i = 0; $i < 7; $i++) {
            $dia = (clone $lunes)->modify("+$i days")->format('Y-m-d');
            $totales[] = $porDia[$dia] ?? 0.0;
        }
        return $totales;
    }

    /**
     * Ticket completo, o null si no existe. Incluye la verificación: la suma de los
     * renglones debe ser igual al total cobrado (se compara en centavos, sin decimales flotantes).
     */
    public static function ticket(int $idVenta): ?array
    {
        $enc = self::consultarUno('CALL obtener_ticket(?)', [$idVenta]);
        if ($enc === null) {
            return null;
        }

        $renglones   = [];
        $sumaCentavos = 0;
        foreach (self::consultar('CALL listar_detalle_ticket(?)', [$idVenta]) as $r) {
            $importe = (int) round(((float) $r['importe']) * 100);
            $sumaCentavos += $importe;
            $renglones[] = [
                'producto' => (string) $r['producto'],
                'cantidad' => (int) $r['cantidad'],
                'precio'   => (float) $r['precio_unitario'],
                'importe'  => $importe / 100,
            ];
        }

        $totalCentavos = (int) round(((float) $enc['total']) * 100);
        $total    = $totalCentavos / 100;
        $subtotal = round($total / (1 + self::TASA_IVA), 2);

        return [
            'id'        => (int) $enc['pk_venta'],
            'pedido'    => (string) $enc['cod_pedido'],
            'mesa'      => (string) $enc['cod_mesa'],
            'mesero'    => (string) $enc['mesero'],
            'cajero'    => (string) $enc['cajero'],
            'metodo'    => (string) $enc['metodo'],
            'fecha'     => date('d/m/Y', strtotime($enc['fecha'])),
            'hora'      => substr((string) $enc['hora'], 0, 5),
            'renglones' => $renglones,
            'subtotal'  => $subtotal,
            'iva'       => round($total - $subtotal, 2),
            'total'     => $total,
            'verificado' => $sumaCentavos === $totalCentavos && $renglones !== [],
            'suma_renglones' => $sumaCentavos / 100,
        ];
    }
}
