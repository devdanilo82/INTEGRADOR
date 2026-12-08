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
use Illuminate\Support\Str;

class ProductoController extends Controller
{
    private function resolveDirectorioFotos(): string
    {
        $directorio = '/var/www/Integrador/productos';

        if (!is_dir($directorio)) {
            mkdir($directorio, 0775, true);
        }

        return rtrim($directorio, '/');
    }

    private function guardarFotoProducto(Request $request, ?string $fotoAnterior = null): ?string
    {
        if (!$request->hasFile('foto')) {
            return $fotoAnterior;
        }

        $archivo = $request->file('foto');
        $directorio = $this->resolveDirectorioFotos();
        $extension = strtolower($archivo->getClientOriginalExtension() ?: 'jpg');
        $nombreArchivo = 'prod_' . time() . '_' . Str::random(10) . '.' . $extension;

        $archivo->move($directorio, $nombreArchivo);

        if ($fotoAnterior) {
            $rutaAnterior = $directorio . '/' . basename($fotoAnterior);
            if (is_file($rutaAnterior)) {
                @unlink($rutaAnterior);
            }
        }

        return $nombreArchivo;
    }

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
                'productos.foto',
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
                    'productos.foto',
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
        $raw = $request->getContent();
        $params = !empty($raw) ? json_decode($raw, true) : $request->except(['foto']);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'producto_id' => 'nullable|integer|exists:productos,producto_id',
            'codigo_barras' => 'nullable|string|max:100',
            'nombre' => 'required|string|max:150',
            'precio' => 'required|numeric|min:0',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048'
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
                $producto = Producto::find($params->producto_id);
                $fotoGuardada = $this->guardarFotoProducto($request, $producto->foto);

                $producto->update([
                    'codigo_barras' => $params->codigo_barras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio,
                    'foto' => $fotoGuardada
                ]);

                $productoId = $producto->producto_id;
            } else {
                $fotoGuardada = $this->guardarFotoProducto($request, null);

                $productoId = Producto::insertGetId([
                    'codigo_barras' => $params->codigo_barras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio,
                    'foto' => $fotoGuardada,
                    'activo' => 1
                ]);
            }

            return ApiResponse::response(
                status: StatusResponse::CREATED,
                data: [
                    'producto_id' => $productoId,
                    'foto' => $fotoGuardada
                ]
            );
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

            $producto = Producto::find($params->producto_id);

            if ($producto?->foto) {
                $rutaFoto = $this->resolveDirectorioFotos() . '/' . basename($producto->foto);
                if (is_file($rutaFoto)) {
                    @unlink($rutaFoto);
                }
            }

            $producto->update([
                'activo' => 0
            ]);

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
