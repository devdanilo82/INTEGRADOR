<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\Producto;
use App\Models\Almacen;
use App\Models\ConceptoMovimiento;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Http\Helpers\Utils;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VentaController extends Controller
{
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = Venta::with('detalles')->orderBy('venta_id', 'desc')->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function post(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'pago_con' => 'required|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.producto_id' => 'required|integer|exists:productos,producto_id',
            'items.*.cantidad' => 'required|integer|min:1'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params));

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $turnoActivo = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                ->where('estado', 'ABIERTO')
                ->orderBy('turno_id', 'desc')
                ->first();

            if (!$turnoActivo) {
                return ApiResponse::errorResponse(
                    e: 'Debes abrir un turno de caja antes de registrar ventas',
                    class: $this,
                    code: 400
                );
            }

            $almacenVenta = Almacen::where('activo', 1)
                ->where('es_venta', 1)
                ->first();

            if (!$almacenVenta) {
                return ApiResponse::errorResponse(
                    e: 'No hay un almacén configurado para ventas (POS)',
                    class: $this,
                    code: 400
                );
            }

            $conceptoVenta = ConceptoMovimiento::where('activo', 1)
                ->where('es_traspaso', 0)
                ->where('tipo', 'SALIDA')
                ->orderBy('concepto_id', 'asc')
                ->first();

            if (!$conceptoVenta) {
                return ApiResponse::errorResponse(
                    e: 'No hay un concepto de salida activo configurado para ventas',
                    class: $this,
                    code: 400
                );
            }

            $total = 0;
            $detalles = [];
            $productosMap = [];

            foreach ($params->items as $item) {
                $producto = Producto::find($item->producto_id);

                if (!$producto) {
                    return ApiResponse::errorResponse(
                        e: 'Producto no encontrado',
                        class: $this,
                        code: 400
                    );
                }

                $stockFila = DB::table('v_stock_almacen')
                    ->where('almacen_id', $almacenVenta->almacen_id)
                    ->where('producto_id', $producto->producto_id)
                    ->first();

                $stockDisponible = $stockFila ? (int) $stockFila->stock_actual : 0;

                if ($stockDisponible < $item->cantidad) {
                    return ApiResponse::errorResponse(
                        e: "Stock insuficiente en {$almacenVenta->nombre} para {$producto->nombre} (disponible: {$stockDisponible})",
                        class: $this,
                        code: 400
                    );
                }

                $subtotal = (float) $producto->precio * (int) $item->cantidad;
                $total += $subtotal;

                $productosMap[$producto->producto_id] = $producto;
                $detalles[] = [
                    'producto_id' => $producto->producto_id,
                    'nombre_producto' => $producto->nombre,
                    'cantidad' => (int) $item->cantidad,
                    'precio_unitario' => (float) $producto->precio,
                    'subtotal' => $subtotal
                ];
            }

            if ((float) $params->pago_con < $total) {
                return ApiResponse::errorResponse(
                    e: 'El pago es menor al total de la venta',
                    class: $this,
                    code: 400
                );
            }

            $venta = Venta::create([
                'usuario_id' => $actualUser->usuario_id,
                'turno_id' => $turnoActivo->turno_id,
                'total' => $total,
                'pago_con' => (float) $params->pago_con,
                'cambio' => (float) $params->pago_con - $total
            ]);

            $detallesInsert = array_map(function ($detalle) use ($venta) {
                $detalle['venta_id'] = $venta->venta_id;
                return $detalle;
            }, $detalles);

            VentaDetalle::insert($detallesInsert);

            foreach ($detalles as $detalle) {
                DB::statement('CALL sp_registrar_movimiento(?, ?, ?, ?, ?, ?, ?, ?)', [
                    $detalle['producto_id'],
                    $almacenVenta->almacen_id,
                    null,
                    $conceptoVenta->concepto_id,
                    $detalle['cantidad'],
                    $actualUser->usuario_id,
                    $venta->venta_id,
                    "Venta #{$venta->venta_id} - {$almacenVenta->nombre}"
                ]);
            }

            $ventaCompleta = Venta::with('detalles')->find($venta->venta_id);

            return ApiResponse::response(data: $ventaCompleta, status: StatusResponse::CREATED);
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;
            $message = $e->errorInfo[2] ?? $e->getMessage();

            if ($sqlState === '45000') {
                return ApiResponse::errorResponse(e: $message, class: $this, code: 400);
            }

            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
