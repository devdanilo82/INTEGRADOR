<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\ConceptoMovimiento;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ConceptoMovimientoController extends Controller
{
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::CONCEPTOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = ConceptoMovimiento::where('activo', 1)->get();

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
            'concepto_id' => 'nullable|integer|exists:conceptos_movimiento,concepto_id',
            'nombre' => 'required|string|max:100',
            'tipo' => 'required|in:ENTRADA,SALIDA',
            'es_traspaso' => 'required|boolean'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::CONCEPTOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            if (isset($params->concepto_id)) {
                ConceptoMovimiento::find($params->concepto_id)->update([
                    'nombre' => $params->nombre,
                    'tipo' => $params->tipo,
                    'es_traspaso' => $params->es_traspaso
                ]);
            } else {
                ConceptoMovimiento::insert([
                    'nombre' => $params->nombre,
                    'tipo' => $params->tipo,
                    'es_traspaso' => $params->es_traspaso,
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
            'concepto_id' => 'required|integer|exists:conceptos_movimiento,concepto_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::CONCEPTOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            ConceptoMovimiento::find($params->concepto_id)->update([
                'activo' => 0
            ]);

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
