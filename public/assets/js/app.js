import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'
import '../css/management.css'

// Composants
import App from './App.vue'
import Login from './components/Login.vue'
import Register from './components/Register.vue'
import Account from './components/Account.vue'
import Dashboard from './components/Dashboard.vue'
import CatalogList from './components/CatalogList.vue'
import CatalogListing from './components/CatalogListing.vue'
import CatalogCheckout from './components/CatalogCheckout.vue'
import EquipmentList from './components/EquipmentList.vue'
import EquipmentForm from './components/EquipmentForm.vue'
import ClientList from './components/ClientList.vue'
import OwnerList from './components/OwnerList.vue'
import ClientForm from './components/ClientForm.vue'
import RentalList from './components/RentalList.vue'
import RentalForm from './components/RentalForm.vue'

// Stores
import { useAuthStore } from './stores/auth'
import { authDestination } from './authNavigation'

// Routes
const router = createRouter({
    history: createWebHistory(),
    scrollBehavior(to, from, savedPosition) {
        if (savedPosition) return savedPosition
        if (to.name === 'catalog' && to.hash) return { el: to.hash }
        if ((to.meta.requiresAuth || to.meta.public) && to.path !== from.path) return { top: 0 }
    },
    routes: [
        // Routes publiques
        { path: '/login', component: Login, name: 'login', meta: { public: true } },
        { path: '/register', component: Register, name: 'register', meta: { public: true } },
        { path: '/', alias: '/catalog', component: CatalogList, name: 'catalog', meta: { catalog: true } },
        { path: '/catalog/:id', component: CatalogListing, name: 'catalog.show', meta: { catalog: true } },

        // Routes protégées
        { path: '/catalog/paiement/:id', component: CatalogCheckout, name: 'catalog.checkout', meta: { catalog: true, requiresAuth: true } },
        { path: '/account', component: Account, name: 'account', meta: { requiresAuth: true, title: 'Mon compte' } },
        { path: '/dashboard', component: Dashboard, name: 'dashboard', meta: { requiresAuth: true, admin: true, title: 'Tableau de bord' } },
        { path: '/settings/home-support', component: () => import('./components/HomeSupportSettings.vue'), name: 'home-support.settings',
            meta: { requiresAuth: true, admin: true, title: 'Aide sur l’accueil' } },
        { path: '/equipment', component: EquipmentList, name: 'equipment', meta: { requiresAuth: true, management: true } },
        { path: '/equipment/create', component: EquipmentForm, name: 'equipment.create', meta: { requiresAuth: true } },
        { path: '/equipment/:id/edit', component: EquipmentForm, name: 'equipment.edit', meta: { requiresAuth: true, management: true } },
        { path: '/owners', component: OwnerList, name: 'owners', meta: { requiresAuth: true, admin: true } },
        { path: '/clients', component: ClientList, name: 'clients', meta: { requiresAuth: true, admin: true } },
        { path: '/clients/create', component: ClientForm, name: 'client.create', meta: { requiresAuth: true, admin: true } },
        { path: '/clients/:id/edit', component: ClientForm, name: 'client.edit', meta: { requiresAuth: true, admin: true } },
        { path: '/rentals', component: RentalList, name: 'rentals', meta: { requiresAuth: true } },
        { path: '/rentals/create', component: RentalForm, name: 'rental.create', meta: { requiresAuth: true } },
        { path: '/rentals/:id', component: RentalForm, name: 'rental.show', meta: { requiresAuth: true } }
    ]
})

// ✅ Navigation guard pour l'authentification
router.beforeEach(async (to, from, next) => {
    const authStore = useAuthStore()

    // Vérifier l'authentification
    await authStore.checkAuth()

    if (to.meta.requiresAuth && !authStore.isAuthenticated) {
        // Rediriger vers login avec le paramètre redirect
        next({ name: 'login', query: { redirect: to.fullPath } })
    } else if (to.meta.admin && !authStore.isAdmin) {
        next(authDestination(null, authStore))
    } else if (to.meta.management && !authStore.managesEquipment) {
        next({ name: 'account' })
    } else if (to.name === 'rental.create' && !authStore.managesEquipment) {
        next({ name: 'catalog' })
    } else if ((to.name === 'login' || to.name === 'register') && authStore.isAuthenticated) {
        next(authDestination(to.query.redirect, authStore))
    } else {
        next()
    }
})

const siteTitle = document.title
router.afterEach((to, _, failure) => {
    if (!failure) document.title = to.meta.title ? `${to.meta.title} | Location Chantier` : siteTitle
})

// Pinia
const pinia = createPinia()

// App
const app = createApp(App)
app.use(pinia)
app.use(router)
app.mount('#app')
