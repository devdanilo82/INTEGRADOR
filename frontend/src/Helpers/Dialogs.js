import Swal from 'sweetalert2'

const background = '#111827'
const foreground = '#f8fafc'

export const showConfirmDialog = async (title, text, confirmBtnText = 'Continuar', cancelBtnText = 'Cancelar') => {
    const confirm = await Swal.fire({
        color: foreground,
        background: background,
        title: title,
        text: text,
        icon: 'info',
        iconColor: '#10b981',
        showCancelButton: true,
        confirmButtonText: confirmBtnText,
        cancelButtonText: cancelBtnText,
        confirmButtonColor: '#059669',
        cancelButtonColor: '#1e293b',
        customClass: {
            container: '!z-[9999]',
            popup: 'border border-slate-800 rounded-2xl shadow-2xl',
            confirmButton: 'rounded-lg font-semibold',
            cancelButton: 'rounded-lg font-semibold'
        }
    })

    return confirm.isConfirmed
}

export const showDialog = async (type, text, duration = 7000) => {
    const isError = type === 'error'

    return await Swal.fire({
        position: isError ? 'center' : 'top-end',
        toast: !isError,
        background: background,
        color: foreground,
        icon: type,
        iconColor: isError ? '#f43f5e' : '#10b981',
        html: `<p class="text-sm text-slate-200">${text}</p>`,
        showConfirmButton: isError,
        confirmButtonText: 'Entendido',
        confirmButtonColor: isError ? '#e11d48' : '#059669',
        timer: isError ? undefined : duration,
        timerProgressBar: !isError,
        customClass: {
            container: '!z-[9999]',
            popup: 'border border-slate-800 rounded-2xl shadow-2xl',
            confirmButton: 'rounded-lg font-semibold'
        }
    })
}