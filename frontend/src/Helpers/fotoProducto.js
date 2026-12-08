import env from '@/env.js'

const BASE_URL = env.API_URL
    .replace(/\/(?:backend\/)?api\/?$/i, '')
    .replace(/\/+$/, '')

export function getFotoProductoUrl(fotoProducto) {
    if (!fotoProducto) return null
    if (fotoProducto.startsWith('http://') || fotoProducto.startsWith('https://')) {
        return fotoProducto
    }
    const limpio = fotoProducto
        .split('#')[0]
        .replace(/^\/?(?:storage\/productos|productos|pp)\//i, '')
        .replace(/^\/+/, '')

    return `${BASE_URL}/productos/${limpio}`
}