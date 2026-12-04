<?php

namespace App\Http\Helpers;

use Illuminate\Http\JsonResponse;

/*
* Clase utilizada para manejar los responses de cada uno de los controladores de la aplicación
*/
class ApiResponse
{
    /*
    * Response general
    */
    public static function response($status = StatusResponse::OK, $data = [], $msg = '') : JsonResponse
    {
        return response()->json([
            'status' => $status['status'],
            'dataset' => Utils::convert_from_latin1_to_utf8_recursively($data),
            'message' => $msg
        ], $status['code']);
    }

    /*
    * Response de error formateado
    */
    public static function errorResponse($e, $class, $code = 500) : JsonResponse
    {
        if($code === 500) {
            \Log::channel('error')->debug('Message: ' . $e . ' | Controller: ' . get_class($class));

            return response()->json([
                'status' => 'error'
            ], $code);
        } else {
            return response()->json([
                'status' => 'bad_request',
                'message' => $e
            ], $code);
        }
    }
}
