<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\StatusResponse;
use App\Events\SensorPresenciaEvent;
use App\Models\Estacion;
use Illuminate\Support\Facades\Validator;

class PresenciaController extends Controller
{
    public function actualizar(Request $request)
    {
        $params = json_decode($request->getContent());

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make((array) $params, [
            'presencia' => 'required|boolean',
            'token' => 'required|string|max:200',
            'estacion_hash' => 'required|string|max:128',
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            if ($params->token !== config('app.LOGIN_UID_TOKEN'))
                return ApiResponse::response(status: StatusResponse::INVALID);

            $estacion = Estacion::where('estacion_hash', $params->estacion_hash)
                ->where('activo', true)
                ->first();

            if (!$estacion) {
                return ApiResponse::errorResponse(
                    e: 'Estación no válida o inactiva',
                    class: $this,
                    code: 400
                );
            }

            $presencia = filter_var($params->presencia, FILTER_VALIDATE_BOOLEAN);

            event(new SensorPresenciaEvent($presencia, $estacion->estacion_hash));

            return ApiResponse::response(data: [
                'estacion_hash' => $estacion->estacion_hash,
                'presencia' => $presencia,
            ]);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
