export const permissions = {
    NOTHING: -1,
    USUARIOS: 0,
    PRODUCTOS: 1,
    USER: 2,
    VENTAS: 3,
    ALMACENES: 4,
    CONCEPTOS: 5,
    MOVIMIENTOS: 6,
    REPORTES: 7,
    ESTACIONES: 8,
}

export const checkPermissions = [
    '/checkUsuarios',
    '/checkProductos',
    '/checkUser',
    '/checkVentas',
    '/checkAlmacenes',
    '/checkConceptos',
    '/checkMovimientos',
    '/checkReportes',
    '/checkEstaciones',
]