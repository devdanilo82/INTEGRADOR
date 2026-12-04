<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProductoController extends Controller
{
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::PRODUCTOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = Producto::select(
                'productos.producto_id',
                'productos.codigo_barras',
                'productos.nombre',
                'productos.precio',
                'productos.activo',
                DB::raw('COALESCE(SUM(v_stock_almacen.stock_actual), 0) as stock')
            )
                ->leftJoin('v_stock_almacen', 'productos.producto_id', '=', 'v_stock_almacen.producto_id')
                ->where('productos.activo', 1)
                ->groupBy(
                    'productos.producto_id',
                    'productos.codigo_barras',
                    'productos.nombre',
                    'productos.precio',
                    'productos.activo'
                )
                ->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function post_or_put(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'producto_id' => 'nullable|integer|exists:productos,producto_id',
            'codigo_barras' => 'nullable|string|max:100',
            'nombre' => 'required|string|max:150',
            'precio' => 'required|numeric|min:0'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::PRODUCTOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            if (isset($params->producto_id)) {
                Producto::find($params->producto_id)->update([
                    'codigo_barras' => $params->codigo_barras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio
                ]);
            } else {
                Producto::insert([
                    'codigo_barras' => $params->codigo_barras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio,
                    'activo' => 1
                ]);
            }

            return ApiResponse::response(status: StatusResponse::CREATED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function delete(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'producto_id' => 'required|integer|exists:productos,producto_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::PRODUCTOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            Producto::find($params->producto_id)->update([
                'activo' => 0
            ]);

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
