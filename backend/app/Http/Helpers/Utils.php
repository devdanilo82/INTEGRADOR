<?php

namespace App\Http\Helpers;

use Illuminate\Support\Facades\DB;

class Utils
{
    public static function setDatabaseConfig($server, $username, $password, $db)
    {
        config([
            'database.connections.firebird' => [
                'driver' => 'firebird',
                'host' => $server,
                'database' => $db,
                'username' => $username,
                'password' => $password,
                'charset' => 'ISO8859_1',
                'role' => 'USUARIO_MICROSIP'
            ],
        ]);
    }

    public static function convert_from_latin1_to_utf8_recursively($dat)
    {
        try {
            if (is_string($dat)) {
                // Solo convierte textos que no sean UTF-8 válido (p. ej. datos de Firebird);
                // así no se corrompen acentos que ya vienen en UTF-8 desde MySQL
                return mb_check_encoding($dat, 'UTF-8') ? $dat : mb_convert_encoding($dat, 'UTF-8', 'ISO-8859-1');
            } elseif (is_array($dat)) {
                $ret = [];
                foreach ($dat as $i => $d)
                    $ret[$i] = self::convert_from_latin1_to_utf8_recursively($d);
                return $ret;
            } elseif (is_object($dat)) {
                foreach ($dat as $i => $d)
                    $dat->$i = self::convert_from_latin1_to_utf8_recursively($d);
                return $dat;
            } else {
                return $dat;
            }
        } catch (\Exception $ex) {
            return $ex;
        }
    }

    /*
     * Función para formatear los errores de los parametros
     */
    public static function formatParameterErrors($errors)
    {
        $str = '';

        foreach ($errors as $e) {
            $str .= implode(' | ', $e) . ', ';
        }

        return $str;
    }

    /*
     * Función para obtener la fecha actual de la base de datos
     */
    public static function getCurrentDate()
    {
        return DB::selectOne("SELECT NOW() - INTERVAL 6 HOUR as now")->now;
    }
}
