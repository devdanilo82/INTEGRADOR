<?php

namespace App\Http\Controllers;

use Exception;
use App\Exceptions\VentaException;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaPago;
use App\Models\Producto;
use App\Models\Almacen;
use App\Models\ConceptoMovimiento;
use App\Models\MovimientoInventario;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Http\Helpers\Utils;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VentaController extends Controller
{
    private const CONCEPTO_VENTA = 'Venta POS';
    private const CONCEPTO_CANCELACION = 'Cancelación de venta';

    public function get(Request $request)
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::VENTAS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $query = Venta::with(['detalles', 'pagos'])
                ->leftJoin('usuarios', 'ventas.usuario_id', '=', 'usuarios.usuario_id')
                ->leftJoin('usuarios as canc', 'ventas.cancelado_por', '=', 'canc.usuario_id')
                ->leftJoin('turnos_caja', 'ventas.turno_id', '=', 'turnos_caja.turno_id')
                ->select(
                    'ventas.*',
                    'usuarios.nombre_usuario as cajero',
                    'canc.nombre_usuario as cancelado_por_nombre',
                    'turnos_caja.estado as turno_estado'
                );

            if ($request->filled('desde')) {
                $query->whereDate('ventas.fecha', '>=', $request->query('desde'));
            }
            if ($request->filled('hasta')) {
                $query->whereDate('ventas.fecha', '<=', $request->query('hasta'));
            }
            if ($request->filled('estado')) {
                $query->where('ventas.estado', $request->query('estado'));
            }

            $data = $query->orderBy('ventas.venta_id', 'desc')->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Registra una venta. Todo ocurre en una sola transacción: si falla cualquier paso
     * (stock, pagos, inventario) no queda nada a medias.
     *
     * - El precio del producto incluye IVA; el impuesto se desglosa por línea.
     * - Descuentos: por línea (monto) y/o global (monto) prorrateado entre las líneas.
     * - Pagos: lista de {metodo, monto}. Tarjeta y transferencia no pueden exceder el total;
     *   el efectivo puede exceder lo que falta y se devuelve como cambio.
     */
    public function post(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        // Compatibilidad con clientes anteriores que solo enviaban "pago_con" en efectivo
        if (empty($params['pagos']) && isset($params['pago_con'])) {
            $params['pagos'] = [['metodo' => VentaPago::EFECTIVO, 'monto' => $params['pago_con']]];
        }

        $validator = Validator::make($params, [
            'items' => 'required|array|min:1',
            'items.*.producto_id' => 'required|integer|exists:productos,producto_id',
            'items.*.cantidad' => 'required|integer|min:1',
            'items.*.descuento' => 'nullable|numeric|min:0',
            'descuento_global' => 'nullable|numeric|min:0',
            'pagos' => 'required|array|min:1',
            'pagos.*.metodo' => 'required|string|in:' . implode(',', VentaPago::METODOS),
            'pagos.*.monto' => 'required|numeric|min:0',
            'pagos.*.referencia' => 'nullable|string|max:100',
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::VENTAS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $ventaId = DB::transaction(function () use ($params, $actualUser) {
                $turnoActivo = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                    ->where('estado', 'ABIERTO')
                    ->orderBy('turno_id', 'desc')
                    ->lockForUpdate()
                    ->first();

                if (!$turnoActivo)
                    throw new VentaException('Debes abrir un turno de caja antes de registrar ventas');

                $almacenVenta = Almacen::where('activo', 1)->where('es_venta', 1)->first();
                if (!$almacenVenta)
                    throw new VentaException('No hay un almacén configurado para ventas (POS)');

                $conceptoVenta = $this->conceptoSalidaVenta();
                if (!$conceptoVenta)
                    throw new VentaException('No hay un concepto de salida activo configurado para ventas');

                $lineas = $this->calcularLineas($params['items'], (float) ($params['descuento_global'] ?? 0));
                $this->validarStock($lineas, $almacenVenta);

                $subtotal = round(array_sum(array_column($lineas, 'bruto')), 2);
                $total = round(array_sum(array_column($lineas, 'subtotal')), 2);
                $descuento = round($subtotal - $total, 2);
                $impuestos = round(array_sum(array_column($lineas, 'impuesto')), 2);
                $costoTotal = round(array_sum(array_map(fn($l) => $l['costo_unitario'] * $l['cantidad'], $lineas)), 2);

                [$pagosAplicados, $pagoCon, $cambio] = $this->calcularPagos($params['pagos'], $total);

                $venta = Venta::create([
                    'usuario_id' => $actualUser->usuario_id,
                    'turno_id' => $turnoActivo->turno_id,
                    'subtotal' => $subtotal,
                    'descuento' => $descuento,
                    'impuestos' => $impuestos,
                    'total' => $total,
                    'costo_total' => $costoTotal,
                    'pago_con' => $pagoCon,
                    'cambio' => $cambio,
                    'estado' => Venta::COMPLETADA,
                ]);

                VentaDetalle::insert(array_map(fn($l) => [
                    'venta_id' => $venta->venta_id,
                    'producto_id' => $l['producto_id'],
                    'nombre_producto' => $l['nombre_producto'],
                    'cantidad' => $l['cantidad'],
                    'precio_unitario' => $l['precio_unitario'],
                    'descuento' => $l['descuento'],
                    'iva_porcentaje' => $l['iva_porcentaje'],
                    'impuesto' => $l['impuesto'],
                    'costo_unitario' => $l['costo_unitario'],
                    'subtotal' => $l['subtotal'],
                ], $lineas));

                VentaPago::insert(array_map(fn($p) => $p + ['venta_id' => $venta->venta_id], $pagosAplicados));

                foreach ($lineas as $l) {
                    MovimientoInventario::create([
                        'producto_id' => $l['producto_id'],
                        'almacen_id' => $almacenVenta->almacen_id,
                        'concepto_id' => $conceptoVenta->concepto_id,
                        'tipo' => 'SALIDA',
                        'cantidad' => $l['cantidad'],
                        'usuario_id' => $actualUser->usuario_id,
                        'venta_id' => $venta->venta_id,
                        'observaciones' => "Venta #{$venta->venta_id} - {$almacenVenta->nombre}",
                    ]);
                }

                return $venta->venta_id;
            });

            $ventaCompleta = Venta::with(['detalles', 'pagos'])->find($ventaId);

            return ApiResponse::response(data: $ventaCompleta, status: StatusResponse::CREATED);
        } catch (VentaException $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this, code: 400);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Cancela una venta: devuelve el stock al almacén de donde salió y la excluye de los totales.
     * Solo se permite mientras el turno de la venta siga abierto, para no alterar cortes ya cerrados.
     */
    public function cancelar(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'venta_id' => 'required|integer|exists:ventas,venta_id',
            'motivo' => 'required|string|min:3|max:255',
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::CANCELACIONES)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            DB::transaction(function () use ($params, $actualUser) {
                $venta = Venta::where('venta_id', $params['venta_id'])->lockForUpdate()->first();

                if ($venta->estado === Venta::CANCELADA)
                    throw new VentaException('La venta ya estaba cancelada');

                $turno = $venta->turno_id ? TurnoCaja::find($venta->turno_id) : null;
                if (!$turno || $turno->estado !== 'ABIERTO')
                    throw new VentaException('Solo se pueden cancelar ventas de un turno de caja abierto');

                $concepto = ConceptoMovimiento::where('nombre', self::CONCEPTO_CANCELACION)
                    ->where('tipo', 'ENTRADA')
                    ->first();
                if (!$concepto)
                    throw new VentaException('Falta el concepto "' . self::CONCEPTO_CANCELACION . '"; ejecuta las migraciones');

                $salidas = MovimientoInventario::where('venta_id', $venta->venta_id)
                    ->where('tipo', 'SALIDA')
                    ->get();

                foreach ($salidas as $salida) {
                    MovimientoInventario::create([
                        'producto_id' => $salida->producto_id,
                        'almacen_id' => $salida->almacen_id,
                        'concepto_id' => $concepto->concepto_id,
                        'tipo' => 'ENTRADA',
                        'cantidad' => $salida->cantidad,
                        'usuario_id' => $actualUser->usuario_id,
                        'venta_id' => $venta->venta_id,
                        'movimiento_relacionado_id' => $salida->movimiento_id,
                        'observaciones' => mb_substr("Cancelación venta #{$venta->venta_id}: {$params['motivo']}", 0, 255),
                    ]);
                }

                $venta->update([
                    'estado' => Venta::CANCELADA,
                    'fecha_cancelacion' => now(),
                    'cancelado_por' => $actualUser->usuario_id,
                    'motivo_cancelacion' => trim($params['motivo']),
                ]);
            });

            return ApiResponse::response(data: Venta::with(['detalles', 'pagos'])->find($params['venta_id']));
        } catch (VentaException $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this, code: 400);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Ticket de venta en PDF (80 mm de ancho) listo para imprimir.
     */
    public function ticket($venta_id)
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::VENTAS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $venta = Venta::with(['detalles', 'pagos'])->find($venta_id);
            if (!$venta)
                return ApiResponse::errorResponse(e: 'Venta no encontrada', class: $this, code: 400);

            $cajero = User::find($venta->usuario_id)?->nombre_usuario;

            // 80 mm = 226.77 pt; el alto crece con el número de líneas para evitar cortes de página
            $alto = 240 + (count($venta->detalles) * 34) + (count($venta->pagos) * 14);
            if ((float) $venta->descuento > 0) $alto += 14;
            if ($venta->estado === Venta::CANCELADA) $alto += 40;

            $pdf = Pdf::loadView('tickets.venta', [
                'venta' => $venta,
                'cajero' => $cajero,
                'negocio' => config('app.ticket'),
            ])->setPaper([0, 0, 226.77, $alto]);

            return $pdf->stream("ticket_{$venta->venta_id}.pdf");
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    private function conceptoSalidaVenta(): ?ConceptoMovimiento
    {
        return ConceptoMovimiento::where('activo', 1)
            ->where('nombre', self::CONCEPTO_VENTA)
            ->where('tipo', 'SALIDA')
            ->first()
            ?? ConceptoMovimiento::where('activo', 1)
                ->where('es_traspaso', 0)
                ->where('tipo', 'SALIDA')
                ->orderBy('concepto_id')
                ->first();
    }

    /*
     * Calcula cada línea: importe bruto, descuento (propio + parte proporcional del global),
     * subtotal final, IVA contenido y costo.
     */
    private function calcularLineas(array $items, float $descuentoGlobal): array
    {
        $lineas = [];

        foreach ($items as $item) {
            $producto = Producto::find($item['producto_id']);

            if (!$producto || !(int) $producto->activo)
                throw new VentaException('Producto no encontrado o inactivo');

            $cantidad = (int) $item['cantidad'];
            $precio = round((float) $producto->precio, 2);
            $bruto = round($precio * $cantidad, 2);
            $descuentoLinea = round((float) ($item['descuento'] ?? 0), 2);

            if ($descuentoLinea > $bruto)
                throw new VentaException("El descuento de {$producto->nombre} es mayor que su importe");

            $lineas[] = [
                'producto_id' => (int) $producto->producto_id,
                'nombre_producto' => $producto->nombre,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'costo_unitario' => round((float) ($producto->costo ?? 0), 2),
                'iva_porcentaje' => (float) ($producto->iva_porcentaje ?? 0),
                'bruto' => $bruto,
                'neto' => round($bruto - $descuentoLinea, 2),
            ];
        }

        $sumaNeto = round(array_sum(array_column($lineas, 'neto')), 2);
        $descuentoGlobal = round($descuentoGlobal, 2);

        if ($descuentoGlobal > $sumaNeto)
            throw new VentaException('El descuento general es mayor que el total de la venta');

        // Prorrateo del descuento global; el redondeo sobrante se asigna a la última línea
        $restante = $descuentoGlobal;
        $ultima = count($lineas) - 1;

        foreach ($lineas as $i => &$l) {
            $parte = $i === $ultima
                ? $restante
                : ($sumaNeto > 0 ? round($descuentoGlobal * $l['neto'] / $sumaNeto, 2) : 0);
            $parte = min($parte, $l['neto']);
            $restante = round($restante - $parte, 2);

            $l['subtotal'] = round($l['neto'] - $parte, 2);
            $l['descuento'] = round($l['bruto'] - $l['subtotal'], 2);
            $l['impuesto'] = $l['iva_porcentaje'] > 0
                ? round($l['subtotal'] - ($l['subtotal'] / (1 + $l['iva_porcentaje'] / 100)), 2)
                : 0;
        }
        unset($l);

        return $lineas;
    }

    /*
     * Bloquea los movimientos del producto en el almacén y comprueba existencias,
     * sumando cantidades si el mismo producto aparece en varias líneas.
     */
    private function validarStock(array $lineas, Almacen $almacen): void
    {
        $requerido = [];
        $nombres = [];
        foreach ($lineas as $l) {
            $requerido[$l['producto_id']] = ($requerido[$l['producto_id']] ?? 0) + $l['cantidad'];
            $nombres[$l['producto_id']] = $l['nombre_producto'];
        }

        foreach ($requerido as $productoId => $cantidad) {
            $movs = DB::table('movimientos_inventario')
                ->where('producto_id', $productoId)
                ->where('almacen_id', $almacen->almacen_id)
                ->lockForUpdate()
                ->get(['tipo', 'cantidad']);

            $stock = 0;
            foreach ($movs as $m) {
                $stock += $m->tipo === 'ENTRADA' ? (int) $m->cantidad : -(int) $m->cantidad;
            }

            if ($stock < $cantidad)
                throw new VentaException("Stock insuficiente en {$almacen->nombre} para {$nombres[$productoId]} (disponible: {$stock})");
        }
    }

    /*
     * Devuelve [pagos a guardar, total recibido, cambio]. El efectivo se guarda por el monto
     * aplicado a la venta (sin el cambio) para que el corte de caja cuadre.
     */
    private function calcularPagos(array $pagos, float $total): array
    {
        $porMetodo = array_fill_keys(VentaPago::METODOS, 0.0);
        $referencias = [];

        foreach ($pagos as $p) {
            $porMetodo[$p['metodo']] += round((float) $p['monto'], 2);
            if (!empty($p['referencia'])) {
                $referencias[$p['metodo']] = mb_substr(trim($p['referencia']), 0, 100);
            }
        }

        $noEfectivo = round($porMetodo[VentaPago::TARJETA] + $porMetodo[VentaPago::TRANSFERENCIA], 2);
        if ($noEfectivo > $total)
            throw new VentaException('Los pagos con tarjeta o transferencia no pueden superar el total de la venta');

        $faltaEnEfectivo = round($total - $noEfectivo, 2);
        $efectivoRecibido = round($porMetodo[VentaPago::EFECTIVO], 2);

        if ($efectivoRecibido < $faltaEnEfectivo)
            throw new VentaException('El pago es menor al total de la venta');

        $aplicados = [];
        foreach ([VentaPago::TARJETA, VentaPago::TRANSFERENCIA] as $metodo) {
            if ($porMetodo[$metodo] > 0) {
                $aplicados[] = ['metodo' => $metodo, 'monto' => $porMetodo[$metodo], 'referencia' => $referencias[$metodo] ?? null];
            }
        }
        if ($faltaEnEfectivo > 0 || empty($aplicados)) {
            $aplicados[] = ['metodo' => VentaPago::EFECTIVO, 'monto' => $faltaEnEfectivo, 'referencia' => null];
        }

        $cambio = round($efectivoRecibido - $faltaEnEfectivo, 2);
        $pagoCon = round($efectivoRecibido + $noEfectivo, 2);

        return [$aplicados, $pagoCon, $cambio];
    }
}
