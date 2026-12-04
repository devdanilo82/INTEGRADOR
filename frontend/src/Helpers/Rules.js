export const required = [
    value => {
        if (value) return true

        return 'Este campo es requerido'
    }
]

export const password = [
    value => {
        if(!value) return true
        if (value.length >= 8) return true

        return 'La contraseña requiere al menos ocho carácteres'
    }
]

export const rfc = [
    value => {
        if(!value) return true
        const rfcPattern = /^([A-ZÑ&]{3,4})?(?:-?\d{2})(?:\d{2})(?:\d{2})(?:-?[A-Z\d]{2})(?:[A\d])?$/
        if (rfcPattern.test(value)) return true

        return 'El RFC no tiene una estructura válida'
    }
]

export const birthDate = [
    value => {
        const today = new Date()
        const bDate = new Date(value)
        let age = today.getFullYear() - bDate.getFullYear()
        const monthDiff = today.getMonth() - bDate.getMonth()

        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < bDate.getDate())) {
            age--
        }

        if (age >= 18) return true

        return 'Debes tener al menos 18 años'
    }
]

export const beforeToday = [
    value => {
        if (!value) return true

        const today = new Date()
        const inputDate = new Date(value)

        inputDate.setUTCHours(0, 0, 0, 0)
        today.setUTCHours(0, 0, 0, 0)

        if (inputDate < today) return true

        return 'Introduce una fecha válida'
    }
]

export const maxLength = (len) => {
    return [
        value => {
            if(!value) return true
            if (value.length <= len) return true

            return 'La longitud no puede superar los ' + len + ' caracteres'
        }
    ]
}

export const minLength = (len) => {
    return [
        value => {
            if(!value) return true
            if (value.length >= len) return true

            return 'La longitud debe ser al menos ' + len + ' caracteres'
        }
    ]
}

export const email = [
    value => {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

        return emailRegex.test(value) || 'Introduce un email válido'
    }
]

export const phoneNumber = [
    value => {
        const phoneRegex = /^\d{10}$/

        return phoneRegex.test(value) || 'Introduce un número de teléfono válido de 10 dígitos'
    }
]

export const imageSize = [
    (value) => {
        if (!value[0]) return true
        if (value[0].size < 500000) return true

        return 'La imagen no puede sobrepasar los 500KB'
    }
]

export const imageSizeRequired = [
    (value) => {
        if (!value[0]) return 'La imagen es requerida'
        if (value[0].size < 500000) return true

        return 'La imagen no puede sobrepasar los 500KB'
    }
]

export const siteImageSizeRequired = [
    (value) => {
        if (value[0]) return true

        return 'La imagen es requerida'
    }
]

export const username = [
    (value) => {
        if (!value) return 'El nombre de usuario es requerido'
        const regex = /^[a-zA-Z0-9_]+$/
        if (regex.test(value)) return true

        return 'El nombre de usuario solo puede contener letras, números y guiones bajos, sin espacios en blanco'
    }
]

export const number = [
    (value) => {
        const regex = /^-?\d*\.?\d+$/
        if (regex.test(value) && value > 0) return true

        return 'Sólo valores numéricos'
    }
]

export const intNumber = [
    (value) => {
        const regex = /^[1-9]\d*$/
        if (regex.test(value)) return true

        return 'Sólo valores numéricos enteros positivos'
    }
]

export const minNumber = (min) => [
    (value) => {
        if (value >= min) return true

        return 'Sólo valores numéricos mayores o iguales a ' + min
    }
]

export const maxNumber = (max) => [
    (value) => {
        if (value <= max) return true

        return 'Sólo valores numéricos menores o iguales a ' + max
    }
]

export const requiredPdf = [
    (value) => {
        if(value[0]?.isLabel) return true
        if (!value[0]) return 'Este campo es requerido'

        const file = value[0]
        
        if (file.size > 300 * 1024) return 'El tamaño del archivo no debe exceder los 300Kb'
        
        if (file.type !== 'application/pdf') return 'El archivo debe ser un PDF'

        return true
    }
]
