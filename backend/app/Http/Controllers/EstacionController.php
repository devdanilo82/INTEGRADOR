<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\Estacion;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class EstacionController extends Controller
{
    /*
     * Endpoint público usado por la pantalla de login: solo estaciones activas.
     */
    public function get()
    {
        try {
            $data = Estacion::where('activo', true)
                ->orderBy('nombre')
                ->get(['estacion_id', 'estacion_hash', 'nombre', 'activo']);

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Administración: todas las estaciones, activas e inactivas.
     */
    public function listar()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::ESTACIONES)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            return ApiResponse::response(data: Estacion::orderBy('estacion_id')->get());
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Crea o edita una estación. Al crearla se genera su hash, que se configura en el ESP32.
     * Con "regenerar_hash" se emite uno nuevo (el lector anterior deja de funcionar).
     */
    public function post_or_put(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'estacion_id' => 'nullable|integer|exists:estaciones,estacion_id',
            'nombre' => 'required|string|max:100',
            'activo' => 'nullable|boolean',
            'regenerar_hash' => 'nullable|boolean',
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::ESTACIONES)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $datos = [
                'nombre' => trim($params['nombre']),
                'activo' => (bool) ($params['activo'] ?? true),
            ];

            if (!empty($params['estacion_id'])) {
                $estacion = Estacion::find($params['estacion_id']);

                if (!empty($params['regenerar_hash'])) {
                    $datos['estacion_hash'] = $this->nuevoHash();
                }

                $estacion->update($datos);
            } else {
                $estacion = Estacion::create($datos + ['estacion_hash' => $this->nuevoHash()]);
            }

            return ApiResponse::response(status: StatusResponse::CREATED, data: $estacion->fresh());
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
            'estacion_id' => 'required|integer|exists:estaciones,estacion_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::ESTACIONES)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            Estacion::where('estacion_id', $params['estacion_id'])->delete();

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    private function nuevoHash(): string
    {
        do {
            $hash = bin2hex(random_bytes(32));
        } while (Estacion::where('estacion_hash', $hash)->exists());

        return $hash;
    }
}
