import { permissions } from '@/Helpers/PermissionsHelper'
import PrincipalLayout from '@/Layouts/PrincipalLayout.vue'

const routes = [
    {
        path: '/login',
        name: 'login',
        component: () => import('../views/Login.vue'),
        meta: {
            permission: permissions.NOTHING
        }
    },
    {
        path: '/',
        component: PrincipalLayout,
        children: [
            {
                path: '/',
                name: 'dashboard',
                component: () => import('../views/Dashboard.vue'),
                meta: {
                    permission: permissions.USER
                }
            },
            {
                path: 'puntoVenta',
                name: 'puntoVenta',
                component: () => import('../views/PuntoVenta.vue'),
                meta: {
                    permission: permissions.VENTAS
                }
            },
            {
                path: 'turnos',
                name: 'turnos',
                component: () => import('../views/Turnos.vue'),
                meta: {
                    permission: permissions.VENTAS
                }
            },
            {
                path: 'productos',
                name: 'productos',
                component: () => import('../views/Productos.vue'),
                meta: {
                    permission: permissions.PRODUCTOS
                }
            },
            {
                path: 'movimientos',
                name: 'movimientos',
                component: () => import('../views/Movimientos.vue'),
                meta: {
                    permission: permissions.MOVIMIENTOS
                }
            },
            {
                path: 'ventas',
                name: 'ventas',
                component: () => import('../views/Ventas.vue'),
                meta: {
                    permission: permissions.VENTAS
                }
            },
            {
                path: 'categorias',
                name: 'categorias',
                component: () => import('../views/Categorias.vue'),
                meta: {
                    permission: permissions.PRODUCTOS
                }
            },
            {
                path: 'reportes',
                name: 'reportes',
                component: () => import('../views/Reportes.vue'),
                meta: {
                    permission: permissions.REPORTES
                }
            },
            {
                path: 'estaciones',
                name: 'estaciones',
                component: () => import('../views/Estaciones.vue'),
                meta: {
                    permission: permissions.ESTACIONES
                }
            },
            {
                path: 'almacenes',
                name: 'almacenes',
                component: () => import('../views/Almacenes.vue'),
                meta: {
                    permission: permissions.ALMACENES
                }
            },
            {
                path: 'conceptos',
                name: 'conceptos',
                component: () => import('../views/Conceptos.vue'),
                meta: {
                    permission: permissions.CONCEPTOS
                }
            },
            {
                path: 'usuarios',
                name: 'usuarios',
                component: () => import('../views/Usuarios.vue'),
                meta: {
                    permission: permissions.USUARIOS
                }
            }
        ]
    }
]

export default routes
