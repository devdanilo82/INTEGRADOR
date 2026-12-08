<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\Utils;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use App\Models\Usuarios_Permisos;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class UsuarioController extends Controller
{
    private function resolveDirectorioFotos(): string
    {
        $directorio = '/var/www/Integrador/pp';

        if (!is_dir($directorio)) {
            mkdir($directorio, 0775, true);
        }

        return rtrim($directorio, '/');
    }

    private function guardarFotoPerfil(Request $request, ?string $fotoAnterior = null): ?string
    {
        if (!$request->hasFile('foto_perfil')) {
            return $fotoAnterior;
        }

        $archivo = $request->file('foto_perfil');
        $directorio = $this->resolveDirectorioFotos();
        $extension = strtolower($archivo->getClientOriginalExtension() ?: 'jpg');
        $nombreArchivo = 'user_' . time() . '_' . Str::random(10) . '.' . $extension;

        $archivo->move($directorio, $nombreArchivo);

        if ($fotoAnterior) {
            $rutaAnterior = $directorio . '/' . basename($fotoAnterior);
            if (is_file($rutaAnterior)) {
                @unlink($rutaAnterior);
            }
        }

        return $nombreArchivo;
    }

    public function get_UID()
    {
        try {
            $users = User::all();

            $data = $users->map(function ($user) {
                return [
                    'nombre_usuario' => $user->nombre_usuario,
                    'uid' => $user->uid,
                    'foto_perfil' => $user->foto_perfil,
                ];
            });

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function get()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::USUARIOS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $users = User::all();

            $data = $users->map(function ($user) {
                $permisos = Usuarios_Permisos::where('usuario_id', $user->usuario_id)
                    ->pluck('permiso')
                    ->toArray();

                return [
                    'usuario_id' => $user->usuario_id,
                    'nombre_usuario' => $user->nombre_usuario,
                    'uid' => $user->uid,
                    'foto_perfil' => $user->foto_perfil,
                    'permisos' => $permisos
                ];
            });

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function post_or_put(Request $request)
    {
        $raw = $request->getContent();
        $params = !empty($raw) ? json_decode($raw, true) : $request->except(['foto_perfil']);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        if (isset($params['permisos']) && is_string($params['permisos'])) {
            $decodedPermisos = json_decode($params['permisos'], true);
            if (is_array($decodedPermisos)) {
                $params['permisos'] = $decodedPermisos;
            }
        }

        $validator = Validator::make($params, [
            'usuario_id' => 'nullable|integer|exists:usuarios,usuario_id',
            'nombre_usuario' => 'required|string|max:255',
            'uid' => 'required|string|max:100',
            'password' => 'nullable|string|max:255',
            'permisos' => 'nullable|array',
            'foto_perfil' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::USUARIOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            $permisosLista = is_array($params->permisos ?? null) ? $params->permisos : [];

            if (isset($params->usuario_id)) {
                $username_in_use = User::where('nombre_usuario', $params->nombre_usuario)->first();

                $user = User::find($params->usuario_id);

                if ($user->nombre_usuario !== $params->nombre_usuario && isset($username_in_use))
                    return ApiResponse::response(status: StatusResponse::USERNAME_IN_USE);

                $fotoPerfil = $this->guardarFotoPerfil($request, $user->foto_perfil);

                $user->update([
                    'nombre_usuario' => $params->nombre_usuario,
                    'uid' => $params->uid,
                    'foto_perfil' => $fotoPerfil,
                ]);

                if (isset($params->password)) {
                    $user->update([
                        'password' => bcrypt($params->password)
                    ]);
                }

                Usuarios_Permisos::where('usuario_id', $user->usuario_id)->delete();

                foreach ($permisosLista as $p) {
                    Usuarios_Permisos::insert([
                        'usuario_id' => $user->usuario_id,
                        'permiso' => $p,
                    ]);
                }
            } else {
                $username_in_use = User::where('nombre_usuario', $params->nombre_usuario)->first();

                if (isset($username_in_use))
                    return ApiResponse::response(status: StatusResponse::USERNAME_IN_USE);

                $fotoPerfil = $this->guardarFotoPerfil($request, null);

                $user = User::create([
                    'nombre_usuario' => $params->nombre_usuario,
                    'uid' => $params->uid,
                    'foto_perfil' => $fotoPerfil,
                    'password' => bcrypt($params->password ?? 'passs')
                ]);

                foreach ($permisosLista as $p) {
                    Usuarios_Permisos::insert([
                        'usuario_id' => $user->usuario_id,
                        'permiso' => $p,
                    ]);
                }
            }

            return ApiResponse::response(
                status: StatusResponse::CREATED,
                data: [
                    'usuario_id' => $user->usuario_id,
                    'foto_perfil' => $user->foto_perfil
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
            'usuario_id' => 'required|integer|exists:usuarios,usuario_id'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params)); // USE PARAMS AS AN OBJECT

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::USUARIOS;
            if (!User::verificarPermiso($actualUser->usuario_id, $permiso))
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);

            if ($actualUser->usuario_id === $params->usuario_id)
                return ApiResponse::response(status: StatusResponse::DELETED);

            $user = User::find($params->usuario_id);

            if ($user?->foto_perfil) {
                $rutaFoto = $this->resolveDirectorioFotos() . '/' . basename($user->foto_perfil);
                if (is_file($rutaFoto)) {
                    @unlink($rutaFoto);
                }
            }

            Usuarios_Permisos::where('usuario_id', $user->usuario_id)->delete();

            $user->delete();

            return ApiResponse::response(status: StatusResponse::DELETED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
