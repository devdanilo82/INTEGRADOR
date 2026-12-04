<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Almacen;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Models\Venta;
use App\Http\Helpers\Utils;
use App\Http\Helpers\ApiResponse;
use App\Http\Helpers\PermissionsConstants;
use App\Http\Helpers\StatusResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TurnoCajaController extends Controller
{
    public function actual()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $turno = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                ->where('estado', 'ABIERTO')
                ->orderBy('turno_id', 'desc')
                ->first();

            if (!$turno) {
                return ApiResponse::response(data: null);
            }

            $stats = Venta::where('turno_id', $turno->turno_id)
                ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as ventas_totales')
                ->first();

            $montoInicial = (float) $turno->monto_inicial;
            $ventasTotales = (float) ($stats->ventas_totales ?? 0);
            $cantidadVentas = (int) ($stats->cantidad_ventas ?? 0);
            $montoEsperado = $montoInicial + $ventasTotales;

            $data = [
                'turno_id' => $turno->turno_id,
                'usuario_id' => $turno->usuario_id,
                'almacen_id' => $turno->almacen_id,
                'monto_inicial' => $montoInicial,
                'fecha_apertura' => $turno->fecha_apertura,
                'estado' => $turno->estado,
                'cantidad_ventas' => $cantidadVentas,
                'ventas_totales' => $ventasTotales,
                'monto_esperado' => $montoEsperado
            ];

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function abrir(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'monto_inicial' => 'required|numeric|min:0'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params));

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $turnoAbierto = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                ->where('estado', 'ABIERTO')
                ->first();

            if ($turnoAbierto) {
                return ApiResponse::errorResponse(
                    e: 'Ya tienes un turno de caja abierto',
                    class: $this,
                    code: 400
                );
            }

            $almacenVenta = Almacen::where('activo', 1)
                ->where('es_venta', 1)
                ->first();

            if (!$almacenVenta) {
                return ApiResponse::errorResponse(
                    e: 'No hay un almacén configurado para ventas (POS)',
                    class: $this,
                    code: 400
                );
            }

            $turno = TurnoCaja::create([
                'usuario_id' => $actualUser->usuario_id,
                'almacen_id' => $almacenVenta->almacen_id,
                'monto_inicial' => (float) $params->monto_inicial,
                'estado' => 'ABIERTO'
            ]);

            $data = [
                'turno_id' => $turno->turno_id,
                'usuario_id' => $turno->usuario_id,
                'almacen_id' => $turno->almacen_id,
                'monto_inicial' => (float) $turno->monto_inicial,
                'fecha_apertura' => $turno->fecha_apertura,
                'estado' => $turno->estado,
                'cantidad_ventas' => 0,
                'ventas_totales' => 0.0,
                'monto_esperado' => (float) $turno->monto_inicial
            ];

            return ApiResponse::response(data: $data, status: StatusResponse::CREATED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function cerrar(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'turno_id' => 'required|integer|exists:turnos_caja,turno_id',
            'monto_contado' => 'required|numeric|min:0',
            'observaciones_cierre' => 'nullable|string|max:255'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        $params = json_decode(json_encode($params));

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $turno = TurnoCaja::where('turno_id', $params->turno_id)
                ->where('estado', 'ABIERTO')
                ->first();

            if (!$turno) {
                return ApiResponse::errorResponse(
                    e: 'El turno no está abierto o ya fue cerrado',
                    class: $this,
                    code: 400
                );
            }

            if ((int) $turno->usuario_id !== (int) $actualUser->usuario_id) {
                return ApiResponse::errorResponse(
                    e: 'Solo el usuario que abrió el turno puede realizar su corte',
                    class: $this,
                    code: 400
                );
            }

            $stats = Venta::where('turno_id', $turno->turno_id)
                ->selectRaw('COUNT(*) as cantidad_ventas, COALESCE(SUM(total), 0) as ventas_totales')
                ->first();

            $montoInicial = (float) $turno->monto_inicial;
            $ventasTotales = (float) ($stats->ventas_totales ?? 0);
            $cantidadVentas = (int) ($stats->cantidad_ventas ?? 0);
            $montoEsperado = $montoInicial + $ventasTotales;
            $montoContado = (float) $params->monto_contado;
            $diferencia = $montoContado - $montoEsperado;

            $turno->update([
                'fecha_cierre' => now(),
                'cantidad_ventas' => $cantidadVentas,
                'ventas_totales' => $ventasTotales,
                'monto_esperado' => $montoEsperado,
                'monto_contado' => $montoContado,
                'diferencia' => $diferencia,
                'observaciones_cierre' => isset($params->observaciones_cierre) ? trim($params->observaciones_cierre) : null,
                'estado' => 'CERRADO'
            ]);

            return ApiResponse::response(data: $turno->fresh());
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    public function historial()
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();
            $permiso = PermissionsConstants::VENTAS;

            if (!User::verificarPermiso($actualUser->usuario_id, $permiso)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $data = TurnoCaja::select(
                'turnos_caja.*',
                'usuarios.nombre_usuario as usuario',
                'almacenes.nombre as almacen'
            )
                ->join('usuarios', 'turnos_caja.usuario_id', '=', 'usuarios.usuario_id')
                ->join('almacenes', 'turnos_caja.almacen_id', '=', 'almacenes.almacen_id')
                ->where('turnos_caja.estado', 'CERRADO')
                ->orderBy('turnos_caja.fecha_cierre', 'desc')
                ->orderBy('turnos_caja.turno_id', 'desc')
                ->get();

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
