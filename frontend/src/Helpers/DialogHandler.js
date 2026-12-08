import { responseMessages } from './ResponseHandler'
import { getInstance } from '@/Helpers/ToastHelper'

/*
* Clase manejadora de mensajes de la aplicación
*/
class DialogHandler {
  is(e, type) {
    return e.response?.data?.status === type
  }

  async showError(message, duration = 3000) {
    const toast = getInstance()

    toast.add({ severity: 'error', summary: 'Error', detail: message, life: duration })
  }

  async showSuccess(message, duration = 3000) {
    const toast = getInstance()

    toast.add({ severity: 'success', summary: 'Correcto', detail: message, life: duration })
  }

  handleError(e, handlers) {
    if (handlers) {
      for (const handler of handlers) {
        if (this.is(e, handler.status)) {
          if (handler.message) this.showError(handler.message)

          if (handler.callback) {
            handler.callback()
          }

          return
        }
      }
    }

    // Los errores de negocio (stock insuficiente, pago incompleto...) traen su propio mensaje
    const data = e.response?.data
    const message = (data?.status === 'bad_request' && data?.message)
      ? data.message
      : responseMessages[data?.status] || 'Ocurrió un error'
    this.showError(message)
  }
}

export default DialogHandler