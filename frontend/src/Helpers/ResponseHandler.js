export const responseMessages = {
    // 200
    ok: 'Operación exitosa',
    deleted: 'Elemento eliminado correctamente',
    created: 'Elemento creado correctamente',
  
    // 400
    invalid_json: 'JSON inválido',
    bad_request: 'Solicitud incorrecta',
    wrong_user: 'Usuario no encontrado',
    username_in_use: 'Este nombre de usuario ya está en uso',
    no_permission: 'No tienes los permisos para esta acción',
  
    // 401
    invalid: 'Sesión inválida',
    no_auth: 'No autorizado',
  }

const ResponseHandler = {
    // 200
    ok: 'ok',
    deleted: 'deleted',
    created: 'created',

    // 400
    invalid_json: 'invalid_json',
    bad_request: 'bad_request',
    wrong_user: 'wrong_user',
    username_in_use: 'username_in_use',
    
    // 401
    no_permission: 'no_permission',
    invalid: 'invalid',
    no_auth: 'no_auth',
}

export default ResponseHandler
