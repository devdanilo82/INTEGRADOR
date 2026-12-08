<?php

namespace App\Http\Controllers;

use Exception;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Estacion;

class EstacionController extends Controller
{
    public function get()
    {
        try {
            $data = Estacion::all();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
