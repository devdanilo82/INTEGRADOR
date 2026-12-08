/*
 * Utilidades para archivos que llegan del API como Blob (PDF de tickets, Excel de reportes).
 */

// Abre un PDF en una pestaña nueva para verlo o imprimirlo
export function abrirPdf(blob) {
    const url = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }))
    const win = window.open(url, '_blank')
    if (!win) {
        // Si el navegador bloquea la ventana emergente, se descarga el archivo
        descargarArchivo(blob, 'ticket.pdf')
    }
    setTimeout(() => URL.revokeObjectURL(url), 60000)
}

export function descargarArchivo(blob, nombre) {
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = nombre
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 10000)
}

/*
 * Cuando una petición con responseType 'blob' falla, el JSON de error también llega como Blob.
 * Esto lo convierte de nuevo a objeto para que DialogHandler pueda mostrar el mensaje.
 */
export async function normalizarErrorBlob(e) {
    const data = e?.response?.data
    if (data instanceof Blob) {
        try {
            e.response.data = JSON.parse(await data.text())
        } catch {
            // Se deja tal cual si no es JSON
        }
    }
    return e
}
