import { createRouter, createWebHashHistory } from 'vue-router'
import routes from './routes'
import { useUserStore } from '@/stores/UserStore'
import { permissions, checkPermissions } from '@/Helpers/PermissionsHelper'
import ResponseHandler from '@/Helpers/ResponseHandler'
import axios from 'axios'

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  routes: routes,
})

router.beforeEach(async (to, from, next) => {
  const permission = to.meta.permission
  const userStore = useUserStore()

  if (permission === permissions.NOTHING) {
    if (userStore.user.isLogged && ['login'].includes(to.name)) {
      return next({ name: 'dashboard' })
    }

    return next()
  } else {
    if (!userStore.user.isLogged)
      return next({ name: 'login' })

    try {
      await axios.get(checkPermissions[permission])

      return next()
    } catch (e) {      
      return handleErrors(e, next)
    }
  }
})

const handleErrors = (e, next) => {
  const userStore = useUserStore()
  const { no_auth, invalid, no_permission } = ResponseHandler

  switch (e.response?.data?.status) {
    case no_auth:
      return next({ name: 'login' }) 

    case invalid:
      userStore.destroy()
      return next({ name: 'login' })

    case no_permission:
      return next({ name: 'dashboard' })

    default:
      document.body.innerHTML = 
      `
      <div class="ma-2">
        <h1>500 Internal Server Error</h1>
        <p>Sorry, something went wrong on our server. Please try again later.</p>
      </div>  
      `
      return next(false) // Detener la navegación actual
  }
}

export default router
