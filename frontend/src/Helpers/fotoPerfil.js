import env from '@/env.js'

const BASE_URL = env.API_URL
    .replace(/\/(?:backend\/)?api\/?$/i, '')
    .replace(/\/+$/, '')

export function getFotoPerfilUrl(fotoPerfil) {
    if (!fotoPerfil) return null
    if (fotoPerfil.startsWith('http://') || fotoPerfil.startsWith('https://')) {
        return fotoPerfil
    }
    const limpio = fotoPerfil
        .split('#')[0]
        .replace(/^\/?(?:storage\/perfiles|pp)\//i, '')
        .replace(/^\/+/, '')

    return `${BASE_URL}/pp/${limpio}`
}