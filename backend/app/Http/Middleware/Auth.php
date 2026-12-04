<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\StatusResponse;
use App\Http\Helpers\TokenUserHandler;
use Symfony\Component\HttpFoundation\Response;

/*
 * Middleware para la verificación del token del usuario/administrador.
 * Verifica que el token sea válido, el email esté verificado y los permisos necesarios.
 *
 * EDIT: LOS PERMISOS DE USUARIO SE MANEJAN DIRECTAMENTE DENTRO DEL CONTROLADOR PARA EVITAR CÓDIGO EXTRAÑO
 */
class Auth
{
    /**
     * Maneja la solicitud entrante.
     *
     * @param Request $request
     * @param Closure $next
     * @param int $PERMISSIONS
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Obtiene la API Key del encabezado de la solicitud
        $token = $request->header('Token');

        // Verifica que la API Key esté presente
        if (!isset($token)) {
            return ApiResponse::response(StatusResponse::INVALID_JSON);
        }

        // Decodifica el token del usuario
        $user = TokenUserHandler::decode($token);

        // Verifica que el token sea válido
        if ($user === TokenUserHandler::INVALID_TOKEN) {
            return ApiResponse::response(StatusResponse::INVALID);
        }

        // Establece el usuario autenticado en la aplicación
        \Illuminate\Support\Facades\Auth::setUser($user);

        return $next($request);
    }
}
