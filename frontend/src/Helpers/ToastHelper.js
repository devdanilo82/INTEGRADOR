let toastInstance = null

export function setToastInstance(toast) {
  toastInstance = toast
}

export function getInstance() {
  if (!toastInstance) {
    console.error('Toast no ha sido inicializado')
    return
  }

  return toastInstance
}