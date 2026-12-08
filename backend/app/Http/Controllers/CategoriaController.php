<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\Categoria;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CategoriaController extends Controller
{
    /*
     * Categorías activas con el número de productos activos de cada una.
     */
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::PRODUCTOS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = Categoria::where('categorias.activo', 1)
                ->select(
                    'categorias.*',
                    DB::raw('(SELECT COUNT(*) FROM productos WHERE productos.categoria_id = categorias.categoria_id AND productos.activo = 1) as productos')
                )
                ->orderBy('nombre')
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
            'categoria_id' => 'nullable|integer|exists:categorias,categoria_id',
            'nombre' => 'required|string|max:100',
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::PRODUCTOS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $nombre = trim($params['nombre']);
            $existente = Categoria::where('nombre', $nombre)->first();
            $categoriaId = $params['categoria_id'] ?? null;

            if ($existente && (int) $existente->categoria_id !== (int) $categoriaId) {
                // Si la categoría con ese nombre fue eliminada antes, se reactiva en lugar de duplicarla
                if (!$existente->activo && !$categoriaId) {
                    $existente->update(['activo' => true, 'color' => $params['color'] ?? $existente->color]);
                    return ApiResponse::response(status: StatusResponse::CREATED, data: $existente);
                }

                return ApiResponse::errorResponse(e: 'Ya existe una categoría con ese nombre', class: $this, code: 400);
            }

            $categoria = Categoria::updateOrCreate(
                ['categoria_id' => $categoriaId],
                ['nombre' => $nombre, 'color' => $params['color'] ?? null, 'activo' => true]
            );

            return ApiResponse::response(status: StatusResponse::CREATED, data: $categoria);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Desactiva la categoría y deja sus productos sin categoría.
     */
    public function delete(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'categoria_id' => 'required|integer|exists:categorias,categoria_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::PRODUCTOS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            DB::transaction(function () use ($params) {
                DB::table('productos')->where('categoria_id', $params['categoria_id'])->update(['categoria_id' => null]);
                Categoria::where('categoria_id', $params['categoria_id'])->update(['activo' => false]);
            });

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
