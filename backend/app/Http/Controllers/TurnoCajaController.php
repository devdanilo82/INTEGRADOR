<?php

namespace App\Http\Controllers;

use Exception;
use App\Models\Almacen;
use App\Models\MovimientoCaja;
use App\Services\CajaService;
use Illuminate\Support\Facades\DB;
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

            $data = array_merge([
                'turno_id' => $turno->turno_id,
                'usuario_id' => $turno->usuario_id,
                'almacen_id' => $turno->almacen_id,
                'fecha_apertura' => $turno->fecha_apertura,
                'estado' => $turno->estado,
            ], CajaService::resumenTurno($turno));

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

            $turno = $turno->fresh();
            $data = array_merge([
                'turno_id' => $turno->turno_id,
                'usuario_id' => $turno->usuario_id,
                'almacen_id' => $turno->almacen_id,
                'fecha_apertura' => $turno->fecha_apertura,
                'estado' => $turno->estado,
            ], CajaService::resumenTurno($turno));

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

            $resumen = CajaService::resumenTurno($turno);
            $montoContado = (float) $params->monto_contado;
            $diferencia = round($montoContado - $resumen['monto_esperado'], 2);

            $turno->update([
                'fecha_cierre' => now(),
                'cantidad_ventas' => $resumen['cantidad_ventas'],
                'cantidad_canceladas' => $resumen['cantidad_canceladas'],
                'ventas_totales' => $resumen['ventas_totales'],
                'efectivo_ventas' => $resumen['efectivo_ventas'],
                'tarjeta_ventas' => $resumen['tarjeta_ventas'],
                'transferencia_ventas' => $resumen['transferencia_ventas'],
                'entradas_efectivo' => $resumen['entradas_efectivo'],
                'salidas_efectivo' => $resumen['salidas_efectivo'],
                'monto_esperado' => $resumen['monto_esperado'],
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

    /*
     * Registra una entrada (p. ej. cambio extra) o salida de efectivo (retiro, gasto)
     * en el turno abierto del usuario.
     */
    public function movimiento(Request $request)
    {
        $params = json_decode($request->getContent(), true);

        if (empty($params))
            return ApiResponse::response(status: StatusResponse::INVALID_JSON);

        $validator = Validator::make($params, [
            'tipo' => 'required|in:ENTRADA,SALIDA',
            'monto' => 'required|numeric|min:0.01|max:99999999',
            'concepto' => 'required|string|min:3|max:150'
        ]);

        if ($validator->fails())
            return ApiResponse::errorResponse(e: Utils::formatParameterErrors($validator->errors()->toArray()), class: $this, code: 400);

        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::VENTAS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $resultado = DB::transaction(function () use ($params, $actualUser) {
                $turno = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                    ->where('estado', 'ABIERTO')
                    ->lockForUpdate()
                    ->first();

                if (!$turno)
                    return 'No tienes un turno de caja abierto';

                $monto = round((float) $params['monto'], 2);

                if ($params['tipo'] === 'SALIDA') {
                    $disponible = CajaService::resumenTurno($turno)['monto_esperado'];
                    if ($monto > $disponible)
                        return 'No hay suficiente efectivo en caja (disponible: $' . number_format($disponible, 2) . ')';
                }

                MovimientoCaja::create([
                    'turno_id' => $turno->turno_id,
                    'usuario_id' => $actualUser->usuario_id,
                    'tipo' => $params['tipo'],
                    'monto' => $monto,
                    'concepto' => trim($params['concepto']),
                ]);

                return null;
            });

            if (is_string($resultado))
                return ApiResponse::errorResponse(e: $resultado, class: $this, code: 400);

            return ApiResponse::response(status: StatusResponse::CREATED);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }

    /*
     * Lista las entradas y salidas de efectivo de un turno (por defecto, el abierto del usuario).
     */
    public function movimientos(Request $request)
    {
        try {
            $actualUser = \Illuminate\Support\Facades\Auth::getUser();

            if (!User::verificarPermiso($actualUser->usuario_id, PermissionsConstants::VENTAS)) {
                return ApiResponse::response(status: StatusResponse::NO_PERMISSION);
            }

            $turnoId = $request->query('turno_id');

            if (!$turnoId) {
                $turnoId = TurnoCaja::where('usuario_id', $actualUser->usuario_id)
                    ->where('estado', 'ABIERTO')
                    ->value('turno_id');
            }

            if (!$turnoId)
                return ApiResponse::response(data: []);

            $data = MovimientoCaja::leftJoin('usuarios', 'movimientos_caja.usuario_id', '=', 'usuarios.usuario_id')
                ->where('movimientos_caja.turno_id', $turnoId)
                ->orderBy('movimientos_caja.fecha', 'desc')
                ->get(['movimientos_caja.*', 'usuarios.nombre_usuario as usuario']);

            return ApiResponse::response(data: $data);
        } catch (Exception $e) {
            return ApiResponse::errorResponse(e: $e->getMessage(), class: $this);
        }
    }
}
