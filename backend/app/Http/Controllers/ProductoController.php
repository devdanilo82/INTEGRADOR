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
                'productos.categoria_id',
                'productos.costo',
                'productos.iva_porcentaje',
                'productos.stock_minimo',
                'categorias.nombre as categoria',
                'categorias.color as categoria_color',
                DB::raw('COALESCE(SUM(v_stock_almacen.stock_actual), 0) as stock')
            )
                ->leftJoin('v_stock_almacen', 'productos.producto_id', '=', 'v_stock_almacen.producto_id')
                ->leftJoin('categorias', 'productos.categoria_id', '=', 'categorias.categoria_id')
                ->where('productos.activo', 1)
                ->groupBy(
                    'productos.producto_id',
                    'productos.codigo_barras',
                    'productos.nombre',
                    'productos.precio',
                    'productos.foto',
                    'productos.activo',
                    'productos.categoria_id',
                    'productos.costo',
                    'productos.iva_porcentaje',
                    'productos.stock_minimo',
                    'categorias.nombre',
                    'categorias.color'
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
            'costo' => 'nullable|numeric|min:0',
            'iva_porcentaje' => 'nullable|numeric|in:0,8,16',
            'stock_minimo' => 'nullable|integer|min:0',
            'categoria_id' => 'nullable|integer|exists:categorias,categoria_id',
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

            // FormData envía todo como texto: los campos vacíos llegan como "" o "null"
            $vacio = fn($v) => $v === null || $v === '' || $v === 'null';
            $codigoBarras = $vacio($params->codigo_barras ?? null) ? null : trim($params->codigo_barras);

            if ($codigoBarras !== null) {
                $duplicado = Producto::where('codigo_barras', $codigoBarras)
                    ->when(isset($params->producto_id), fn($q) => $q->where('producto_id', '!=', $params->producto_id))
                    ->first();
                if ($duplicado)
                    return ApiResponse::errorResponse(e: "El código de barras ya pertenece a {$duplicado->nombre}", class: $this, code: 400);
            }

            $extra = [
                'costo' => $vacio($params->costo ?? null) ? 0 : (float) $params->costo,
                'iva_porcentaje' => $vacio($params->iva_porcentaje ?? null) ? 16 : (float) $params->iva_porcentaje,
                'stock_minimo' => $vacio($params->stock_minimo ?? null) ? 0 : (int) $params->stock_minimo,
                'categoria_id' => $vacio($params->categoria_id ?? null) ? null : (int) $params->categoria_id,
            ];

            if (isset($params->producto_id)) {
                $producto = Producto::find($params->producto_id);
                $fotoGuardada = $this->guardarFotoProducto($request, $producto->foto);

                $producto->update([
                    'codigo_barras' => $codigoBarras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio,
                    'foto' => $fotoGuardada
                ] + $extra);

                $productoId = $producto->producto_id;
            } else {
                $fotoGuardada = $this->guardarFotoProducto($request, null);

                $productoId = Producto::insertGetId([
                    'codigo_barras' => $codigoBarras,
                    'nombre' => $params->nombre,
                    'precio' => $params->precio,
                    'foto' => $fotoGuardada,
                    'activo' => 1
                ] + $extra);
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
