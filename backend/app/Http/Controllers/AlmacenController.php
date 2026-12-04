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
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AlmacenController extends Controller
{
    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::ALMACENES;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = Almacen::where('activo', 1)->get();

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
            'almacen_id' => 'nullable|integer|exists:almacenes,almacen_id',
            'nombre' => 'required|string|max:100',
            'ubicacion' => 'nullable|string|max:200',
            'es_venta' => 'nullable|boolean'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::ALMACENES;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            $esVenta = !empty($params->es_venta) ? 1 : 0;

            DB::beginTransaction();

            if ($esVenta === 1) {
                $query = Almacen::where('activo', 1);
                if (isset($params->almacen_id)) {
                    $query->where('almacen_id', '!=', $params->almacen_id);
                }
                $query->update(['es_venta' => 0]);
            }

            if (isset($params->almacen_id)) {
                Almacen::find($params->almacen_id)->update([
                    'nombre' => $params->nombre,
                    'ubicacion' => $params->ubicacion,
                    'es_venta' => $esVenta
                ]);
            } else {
                Almacen::insert([
                    'nombre' => $params->nombre,
                    'ubicacion' => $params->ubicacion,
                    'es_venta' => $esVenta,
                    'activo' => 1
                ]);
            }

            DB::commit();

            return ApiResponse::response(status: StatusResponse::CREATED);
        } catch (Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function delete(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'almacen_id' => 'required|integer|exists:almacenes,almacen_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::ALMACENES;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            Almacen::find($params->almacen_id)->update([
                'activo' => 0,
                'es_venta' => 0
            ]);

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
