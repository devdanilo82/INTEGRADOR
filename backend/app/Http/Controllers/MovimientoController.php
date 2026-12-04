<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\Almacen;
use App\Models\ConceptoMovimiento;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MovimientoController extends Controller
{
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::MOVIMIENTOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = MovimientoInventario::select(
                'movimientos_inventario.movimiento_id',
                'movimientos_inventario.producto_id',
                'productos.nombre as producto',
                'movimientos_inventario.almacen_id',
                'almacenes.nombre as almacen',
                'movimientos_inventario.concepto_id',
                'conceptos_movimiento.nombre as concepto',
                'movimientos_inventario.tipo',
                'movimientos_inventario.cantidad',
                'movimientos_inventario.usuario_id',
                'usuarios.nombre_usuario as usuario',
                'movimientos_inventario.venta_id',
                'movimientos_inventario.movimiento_relacionado_id',
                'movimientos_inventario.observaciones',
                'movimientos_inventario.fecha'
            )
                ->join('productos', 'movimientos_inventario.producto_id', '=', 'productos.producto_id')
                ->join('almacenes', 'movimientos_inventario.almacen_id', '=', 'almacenes.almacen_id')
                ->join('conceptos_movimiento', 'movimientos_inventario.concepto_id', '=', 'conceptos_movimiento.concepto_id')
                ->join('usuarios', 'movimientos_inventario.usuario_id', '=', 'usuarios.usuario_id')
                ->orderBy('movimientos_inventario.fecha', 'desc')
                ->orderBy('movimientos_inventario.movimiento_id', 'desc')
                ->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function stock(Request $request)
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::MOVIMIENTOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $query = DB::table('v_stock_almacen');

            if ($request->filled('almacen_id')) {
                $query->where('almacen_id', $request->almacen_id);
            }

            if ($request->filled('producto_id')) {
                $query->where('producto_id', $request->producto_id);
            }

            $data = $query->orderBy('almacen')->orderBy('producto')->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function conceptos()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::MOVIMIENTOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = ConceptoMovimiento::where('activo', 1)
                ->where(function ($q) {
                    $q->where('es_traspaso', 0)
                        ->orWhere('tipo', 'SALIDA');
                })
                ->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function registrar(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'almacen_origen_id' => 'required|integer|exists:almacenes,almacen_id',
            'almacen_destino_id' => 'nullable|integer|exists:almacenes,almacen_id|different:almacen_origen_id',
            'concepto_id' => 'required|integer|exists:conceptos_movimiento,concepto_id',
            'venta_id' => 'nullable|integer|exists:ventas,venta_id',
            'observaciones' => 'nullable|string|max:255',
            'productos' => 'required|array|min:1',
            'productos.*.producto_id' => 'required|integer|exists:productos,producto_id',
            'productos.*.cantidad' => 'required|integer|min:1'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::MOVIMIENTOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            $concepto = ConceptoMovimiento::find($params->concepto_id);
            $almacenOrigen = Almacen::find($params->almacen_origen_id);
            $requiereStockOrigen = $concepto && ($concepto->tipo === 'SALIDA' || (int) $concepto->es_traspaso === 1);

            if ($requiereStockOrigen) {
                $cantidadesPorProducto = [];
                foreach ($params->productos as $item) {
                    $cantidadesPorProducto[$item->producto_id] = ($cantidadesPorProducto[$item->producto_id] ?? 0) + (int) $item->cantidad;
                }

                foreach ($cantidadesPorProducto as $productoId => $cantidadRequerida) {
                    $stockRow = DB::table('v_stock_almacen')
                        ->where('almacen_id', $params->almacen_origen_id)
                        ->where('producto_id', $productoId)
                        ->first();

                    $stockDisponible = $stockRow ? (int) $stockRow->stock_actual : 0;

                    if ($stockDisponible < $cantidadRequerida) {
                        $producto = Producto::find($productoId);
                        $nombreProd = $producto ? $producto->nombre : "Producto #{$productoId}";
                        $nombreAlm = $almacenOrigen ? $almacenOrigen->nombre : "Almacén #{$params->almacen_origen_id}";
                        $accion = ((int) $concepto->es_traspaso === 1) ? 'el traspaso' : 'la salida';

                        return ApiResponse::errorResponse(
                            e: "Stock insuficiente en {$nombreAlm} para {$accion} de {$nombreProd} (disponible: {$stockDisponible}, solicitado: {$cantidadRequerida})",
                            class: $this,
                            code: 400
                        );
                    }
                }
            }

            foreach ($params->productos as $item) {
                DB::statement('CALL sp_registrar_movimiento(?, ?, ?, ?, ?, ?, ?, ?)', [
                    $item->producto_id,
                    $params->almacen_origen_id,
                    $params->almacen_destino_id,
                    $params->concepto_id,
                    $item->cantidad,
                    $actualUser->usuario_id,
                    $params->venta_id,
                    $params->observaciones
                ]);
            }

            return ApiResponse::response(status: StatusResponse::CREATED);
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
