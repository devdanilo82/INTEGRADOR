<?php

namespace App\Exceptions;

use Exception;

/*
 * Error de negocio (stock, pagos, turno...) que se devuelve al cliente como 400 con su mensaje.
 */
class VentaException extends Exception
{
}
