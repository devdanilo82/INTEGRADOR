<?php

namespace App\Http\Controllers;

use App\Events\RfidLoginEvent;
use Exception;
use App\Models\User;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\StatusResponse;
use App\Http\Helpers\TokenUserHandler;
use App\Models\AccesoUid;
use App\Models\Estacion;
use App\Models\Usuarios_Permisos;
use Illuminate\Support\Facades\Validator;

class LoginController extends Controller
{
    /*
     * Método principal para realizar la acción del login, se encarga de recibir el usuario y la contraseña, verifica si el usuario es correcto
     * y retorna el token junto con el nombre de usuario y los permisos
     */

    public function login_uid(Request $request)
    {
        $params = json_decode($request->getContent());

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make((array) $params, [
            'uid' => 'required|string|max:100',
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

            $user = User::where('uid', $params->uid)
                ->first();

            if (!isset($user) || $user->status === 0) {
                AccesoUid::create([
                    'usuario_id' => $user->usuario_id ?? null,
                    'uid' => $params->uid,
                    'autorizado' => false,
                    'created_at' => now(),
                ]);

                event(new RfidLoginEvent(false, $estacion->estacion_hash));
                return ApiResponse::response(status: StatusResponse::WRONG_USER);
            }

            $token = TokenUserHandler::encode($user);

            $user->update([
                'token' => hash('sha256', $token),
                'ultimo_acceso' => now(),
            ]);

            $data = [
                'token' => $token,
                'nombre_usuario' => $user->nombre_usuario,
                'uid' => $user->uid,
                'foto_perfil' => $user->foto_perfil,
                'estacion_hash' => $estacion->estacion_hash,
                'permisos' => Usuarios_Permisos::where('usuario_id', $user->usuario_id)->pluck('permiso')
            ];

            AccesoUid::create([
                'usuario_id' => $user->usuario_id,
                'uid' => $user->uid,
                'autorizado' => true,
                'created_at' => now(),
            ]);

            event(new RfidLoginEvent(true, $estacion->estacion_hash, $data));

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function login(Request $request)
    {
        $params = json_decode($request->getContent());

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make((array) $params, [
            'usuario' => 'required|string|max:255',
            'password' => 'required|string|max:128'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            //se busca en la db el usuario por medio del nombre de usuario o email
            $user = User::where('nombre_usuario', $params->usuario)
                ->first();

            // si no existe el usuario o está inactivo, o su contraseña es incorrecta
            if (!isset($user) || !password_verify($params->password, $user->password) || $user->status === 0)
                return ApiResponse::response(status: StatusResponse::WRONG_USER);

            // si todo sale bien, se crea un token nuevo para el usuario
            $token = TokenUserHandler::encode($user);

            // Actualizamos el token
            $user->update([
                'token' => hash('sha256', $token),
                'ultimo_acceso' => now(),
            ]);

            // Formateamos los datos de salida
            $data = [
                'token' => $token,
                'nombre_usuario' => $user->nombre_usuario,
                'uid' => $user->uid,
                'permisos' => Usuarios_Permisos::where('usuario_id', $user->usuario_id)->pluck('permiso')
            ];

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
