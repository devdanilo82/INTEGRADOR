<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Funciones de negocio del punto de venta:
 *  - Categorías de productos, costo, IVA y stock mínimo
 *  - Descuentos, impuestos, utilidad y cancelación de ventas
 *  - Pagos por método (efectivo, tarjeta, transferencia, mixto)
 *  - Entradas y salidas de efectivo durante el turno
 *  - Concepto de inventario para devolver stock al cancelar una venta
 *  - Nuevos permisos: CANCELACIONES, REPORTES y ESTACIONES
 *
 * Ejecutar solo esta migración:
 *   php artisan migrate --path=database/migrations/2026_12_08_000001_funciones_negocio_pos.php
 */
return new class extends Migration
{
    private const PERMISOS_ANTERIORES = ['USUARIOS', 'PRODUCTOS', 'VENTAS', 'ALMACENES', 'CONCEPTOS', 'MOVIMIENTOS'];
    private const PERMISOS_NUEVOS = ['CANCELACIONES', 'REPORTES', 'ESTACIONES'];
    private const CONCEPTO_CANCELACION = 'Cancelación de venta';

    public function up(): void
    {
        if (!Schema::hasTable('categorias')) {
            Schema::create('categorias', function (Blueprint $table) {
                $table->bigIncrements('categoria_id');
                $table->string('nombre', 100)->unique();
                $table->string('color', 20)->nullable();
                $table->boolean('activo')->default(true);
            });
        }

        Schema::table('productos', function (Blueprint $table) {
            if (!Schema::hasColumn('productos', 'categoria_id')) {
                $table->unsignedBigInteger('categoria_id')->nullable()->after('nombre');
                $table->foreign('categoria_id', 'fk_producto_categoria')
                    ->references('categoria_id')->on('categorias')->nullOnDelete();
            }
            if (!Schema::hasColumn('productos', 'costo')) {
                $table->decimal('costo', 10, 2)->default(0)->after('precio');
            }
            if (!Schema::hasColumn('productos', 'iva_porcentaje')) {
                // El precio de venta se captura con IVA incluido; este porcentaje permite desglosarlo
                $table->decimal('iva_porcentaje', 5, 2)->default(16)->after('costo');
            }
            if (!Schema::hasColumn('productos', 'stock_minimo')) {
                $table->unsignedInteger('stock_minimo')->default(0)->after('iva_porcentaje');
            }
        });

        Schema::table('ventas', function (Blueprint $table) {
            if (!Schema::hasColumn('ventas', 'subtotal')) {
                $table->decimal('subtotal', 10, 2)->default(0)->after('fecha');
            }
            if (!Schema::hasColumn('ventas', 'descuento')) {
                $table->decimal('descuento', 10, 2)->default(0)->after('subtotal');
            }
            if (!Schema::hasColumn('ventas', 'impuestos')) {
                $table->decimal('impuestos', 10, 2)->default(0)->after('descuento');
            }
            if (!Schema::hasColumn('ventas', 'costo_total')) {
                $table->decimal('costo_total', 10, 2)->default(0)->after('total');
            }
            if (!Schema::hasColumn('ventas', 'estado')) {
                $table->enum('estado', ['COMPLETADA', 'CANCELADA'])->default('COMPLETADA')->after('cambio');
            }
            if (!Schema::hasColumn('ventas', 'fecha_cancelacion')) {
                $table->timestamp('fecha_cancelacion')->nullable()->after('estado');
            }
            if (!Schema::hasColumn('ventas', 'cancelado_por')) {
                $table->bigInteger('cancelado_por')->nullable()->after('fecha_cancelacion');
            }
            if (!Schema::hasColumn('ventas', 'motivo_cancelacion')) {
                $table->string('motivo_cancelacion', 255)->nullable()->after('cancelado_por');
            }
        });

        Schema::table('venta_detalles', function (Blueprint $table) {
            if (!Schema::hasColumn('venta_detalles', 'descuento')) {
                $table->decimal('descuento', 10, 2)->default(0)->after('precio_unitario');
            }
            if (!Schema::hasColumn('venta_detalles', 'iva_porcentaje')) {
                $table->decimal('iva_porcentaje', 5, 2)->default(0)->after('descuento');
            }
            if (!Schema::hasColumn('venta_detalles', 'impuesto')) {
                $table->decimal('impuesto', 10, 2)->default(0)->after('iva_porcentaje');
            }
            if (!Schema::hasColumn('venta_detalles', 'costo_unitario')) {
                $table->decimal('costo_unitario', 10, 2)->default(0)->after('impuesto');
            }
        });

        // Ventas anteriores: el subtotal era igual al total y no había descuentos
        DB::table('ventas')->where('subtotal', 0)->update(['subtotal' => DB::raw('total')]);

        if (!Schema::hasTable('venta_pagos')) {
            Schema::create('venta_pagos', function (Blueprint $table) {
                $table->bigIncrements('pago_id');
                $table->unsignedBigInteger('venta_id');
                $table->enum('metodo', ['EFECTIVO', 'TARJETA', 'TRANSFERENCIA']);
                $table->decimal('monto', 10, 2);
                $table->string('referencia', 100)->nullable();

                $table->index(['venta_id', 'metodo'], 'idx_pago_venta_metodo');
                $table->foreign('venta_id', 'fk_pago_venta')
                    ->references('venta_id')->on('ventas')->cascadeOnDelete();
            });

            // Ventas anteriores: todas fueron en efectivo
            DB::statement("
                INSERT INTO venta_pagos (venta_id, metodo, monto)
                SELECT venta_id, 'EFECTIVO', total FROM ventas
            ");
        }

        if (!Schema::hasTable('movimientos_caja')) {
            Schema::create('movimientos_caja', function (Blueprint $table) {
                $table->bigIncrements('movimiento_caja_id');
                $table->unsignedBigInteger('turno_id');
                $table->bigInteger('usuario_id');
                $table->enum('tipo', ['ENTRADA', 'SALIDA']);
                $table->decimal('monto', 10, 2);
                $table->string('concepto', 150);
                $table->timestamp('fecha')->useCurrent();

                $table->index('turno_id', 'idx_movcaja_turno');
                $table->foreign('turno_id', 'fk_movcaja_turno')
                    ->references('turno_id')->on('turnos_caja');
                $table->foreign('usuario_id', 'fk_movcaja_usuario')
                    ->references('usuario_id')->on('usuarios');
            });
        }

        Schema::table('turnos_caja', function (Blueprint $table) {
            $columnas = [
                'efectivo_ventas', 'tarjeta_ventas', 'transferencia_ventas',
                'entradas_efectivo', 'salidas_efectivo',
            ];
            $anterior = 'ventas_totales';
            foreach ($columnas as $col) {
                if (!Schema::hasColumn('turnos_caja', $col)) {
                    $table->decimal($col, 10, 2)->default(0)->after($anterior);
                }
                $anterior = $col;
            }
            if (!Schema::hasColumn('turnos_caja', 'cantidad_canceladas')) {
                $table->unsignedInteger('cantidad_canceladas')->default(0)->after('cantidad_ventas');
            }
        });

        // Turnos cerrados anteriores: todo lo vendido fue en efectivo
        DB::table('turnos_caja')
            ->where('estado', 'CERRADO')
            ->where('efectivo_ventas', 0)
            ->update(['efectivo_ventas' => DB::raw('ventas_totales')]);

        $existeConcepto = DB::table('conceptos_movimiento')->where('nombre', self::CONCEPTO_CANCELACION)->exists();
        if (!$existeConcepto) {
            DB::table('conceptos_movimiento')->insert([
                'nombre' => self::CONCEPTO_CANCELACION,
                'tipo' => 'ENTRADA',
                'es_traspaso' => 0,
                'activo' => 1,
            ]);
        }

        $this->cambiarEnumPermisos(array_merge(self::PERMISOS_ANTERIORES, self::PERMISOS_NUEVOS));

        // Quien ya administra usuarios recibe los permisos nuevos para no quedar bloqueado
        $admins = DB::table('usuarios_permisos')->where('permiso', 'USUARIOS')->pluck('usuario_id')->unique();
        foreach ($admins as $usuarioId) {
            foreach (self::PERMISOS_NUEVOS as $permiso) {
                $existe = DB::table('usuarios_permisos')
                    ->where('usuario_id', $usuarioId)
                    ->where('permiso', $permiso)
                    ->exists();
                if (!$existe) {
                    DB::table('usuarios_permisos')->insert(['usuario_id' => $usuarioId, 'permiso' => $permiso]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('usuarios_permisos')->whereIn('permiso', self::PERMISOS_NUEVOS)->delete();
        $this->cambiarEnumPermisos(self::PERMISOS_ANTERIORES);

        $concepto = DB::table('conceptos_movimiento')->where('nombre', self::CONCEPTO_CANCELACION)->first();
        if ($concepto && !DB::table('movimientos_inventario')->where('concepto_id', $concepto->concepto_id)->exists()) {
            DB::table('conceptos_movimiento')->where('concepto_id', $concepto->concepto_id)->delete();
        }

        Schema::table('turnos_caja', function (Blueprint $table) {
            $table->dropColumn([
                'efectivo_ventas', 'tarjeta_ventas', 'transferencia_ventas',
                'entradas_efectivo', 'salidas_efectivo', 'cantidad_canceladas',
            ]);
        });

        Schema::dropIfExists('movimientos_caja');
        Schema::dropIfExists('venta_pagos');

        Schema::table('venta_detalles', function (Blueprint $table) {
            $table->dropColumn(['descuento', 'iva_porcentaje', 'impuesto', 'costo_unitario']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn([
                'subtotal', 'descuento', 'impuestos', 'costo_total',
                'estado', 'fecha_cancelacion', 'cancelado_por', 'motivo_cancelacion',
            ]);
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropForeign('fk_producto_categoria');
            $table->dropColumn(['categoria_id', 'costo', 'iva_porcentaje', 'stock_minimo']);
        });

        Schema::dropIfExists('categorias');
    }

    private function cambiarEnumPermisos(array $permisos): void
    {
        $valores = implode(',', array_map(fn($p) => "'{$p}'", $permisos));
        DB::statement("ALTER TABLE usuarios_permisos MODIFY permiso ENUM({$valores}) DEFAULT NULL");
    }
};
