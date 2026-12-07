<template>
  <div v-if="authStore.loading && !route.meta.public" class="d-flex justify-content-center align-items-center" style="min-height: 100vh;">
    <div class="text-center">
      <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
        <span class="visually-hidden">Chargement...</span>
      </div>
      <p class="mt-3 text-muted">Chargement...</p>
    </div>
  </div>

  <div v-else-if="usesCatalogLayout" :class="{ 'catalog-list-layout': route.name === 'catalog' }">
    <header id="catalog-top" class="catalog-topbar">
      <nav class="container catalog-nav" aria-label="Navigation principale">
        <router-link :to="{ name: 'catalog' }" class="catalog-brand">
          <span class="catalog-brand-icon" aria-hidden="true"><i class="bi bi-tools"></i></span>
          Location Chantier
        </router-link>
        <div class="catalog-nav-links">
          <template v-if="authStore.isAuthenticated">
            <router-link v-if="!route.meta.catalog || !authStore.managesEquipment" :to="{ name: 'catalog' }">Catalogue</router-link>
            <router-link v-if="authStore.managesEquipment" :to="{ name: 'equipment' }">Mes équipements</router-link>
            <router-link :to="{ name: 'rentals' }">{{ authStore.managesEquipment ? 'Locations' : 'Mes locations' }}</router-link>
            <router-link :to="{ name: 'account' }">Mon compte</router-link>
            <button type="button" class="catalog-sign-out" @click="handleLogout">Déconnexion</button>
          </template>
          <template v-else>
            <router-link :to="{ name: 'login', query: { redirect: $route.fullPath } }">Connexion</router-link>
            <router-link :to="{ name: 'register', query: { redirect: $route.fullPath } }" class="catalog-register">Inscription</router-link>
          </template>
        </div>
      </nav>
    </header>
    <router-view />
  </div>

  <div v-else-if="route.meta.public || !authStore.isAuthenticated">
    <router-view></router-view>
  </div>

  <div v-else>
    <div class="d-flex" id="wrapper" :class="{ 'management-shell': usesManagementStyle }" @keydown.esc="closeMobileNavigation">
      <!-- Sidebar -->
      <div id="sidebar-wrapper" class="bg-dark text-white" :class="{ toggled: mobileNavigationOpen }">
        <div class="sidebar-heading text-center py-4 fs-4 fw-bold text-uppercase border-bottom">
          <i class="bi bi-tools me-2" aria-hidden="true"></i>{{ usesManagementStyle ? 'Location Chantier' : 'Location' }}
        </div>
        <nav ref="managementNav" class="list-group list-group-flush my-3"
             :aria-label="authStore.managesEquipment ? 'Navigation de gestion' : 'Navigation du compte'" @click="closeMobileNavigation">
          <router-link
              v-if="authStore.isAdmin"
              to="/dashboard"
              class="list-group-item list-group-item-action bg-transparent text-white"
              active-class="active"
          >
            <i class="bi bi-speedometer2 me-2" aria-hidden="true"></i>Tableau de bord
          </router-link>
          <router-link
              v-if="authStore.managesEquipment"
              to="/equipment"
              class="list-group-item list-group-item-action bg-transparent text-white"
              :class="{ active: route.name === 'equipment.create' || route.name === 'equipment.edit' }"
              active-class="active"
          >
            <i class="bi bi-tools me-2" aria-hidden="true"></i>Mes équipements
          </router-link>
          <router-link
              v-if="authStore.isAdmin"
              :to="{ name: 'owners' }"
              class="list-group-item list-group-item-action bg-transparent text-white"
              active-class="active"
          >
            <i class="bi bi-person-badge me-2" aria-hidden="true"></i>Propriétaires
          </router-link>
          <router-link
              v-if="authStore.isAdmin"
              to="/clients"
              class="list-group-item list-group-item-action bg-transparent text-white"
              :class="{ active: route.name?.startsWith('client.') }"
              active-class="active"
          >
            <i class="bi bi-people me-2" aria-hidden="true"></i>Clients
          </router-link>
          <router-link
              v-if="authStore.isAdmin"
              :to="{ name: 'home-support.settings' }"
              class="list-group-item list-group-item-action bg-transparent text-white"
              active-class="active"
          >
            <i class="bi bi-life-preserver me-2" aria-hidden="true"></i>Aide sur l’accueil
          </router-link>
          <router-link
              to="/rentals"
              class="list-group-item list-group-item-action bg-transparent text-white"
              :class="{ active: route.name?.startsWith('rental.') || route.name?.startsWith('rentals.') }"
              active-class="active"
          >
            <i class="bi bi-clock-history me-2" aria-hidden="true"></i>{{ authStore.managesEquipment ? 'Locations' : 'Mes locations' }}
          </router-link>
          <router-link
              :to="{ name: 'account' }"
              class="list-group-item list-group-item-action bg-transparent text-white"
          >
            <i class="bi bi-person-circle me-2" aria-hidden="true"></i>Mon compte
          </router-link>
          <router-link
              to="/catalog"
              class="list-group-item list-group-item-action bg-transparent text-white"
              active-class="active"
          >
            <i class="bi bi-search me-2" aria-hidden="true"></i>Catalogue public
          </router-link>
          <a href="#" class="list-group-item list-group-item-action bg-transparent text-warning"
             @click.prevent="handleLogout">
            <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Déconnexion
          </a>
        </nav>

        <div class="sidebar-account position-absolute bottom-0 w-100 p-3 border-top">
          <div class="d-flex align-items-center">
            <div class="bg-success rounded-circle p-1 me-2"></div>
            <div class="small">
              <div class="fw-bold">{{ authStore.username }}</div>
              <div class="text-white-50">{{ authStore.email }}</div>
            </div>
          </div>
        </div>
      </div>
      <div v-if="usesManagementStyle && mobileNavigationOpen" class="management-menu-backdrop" aria-hidden="true" @click="closeMobileNavigation"></div>

      <!-- Page Content -->
      <div id="page-content-wrapper" class="w-100">
        <header class="navbar navbar-expand-lg navbar-light bg-light border-bottom">
          <div class="container-fluid">
            <button id="menu-toggle" ref="menuButton" class="btn" type="button"
                    :aria-label="authStore.managesEquipment ? 'Menu de gestion' : 'Menu du compte'"
                    aria-controls="sidebar-wrapper" :aria-expanded="mobileNavigationOpen" @click="toggleMobileNavigation">
              <i class="bi bi-list fs-4" aria-hidden="true"></i>
            </button>
            <span class="navbar-text ms-3">
              <i class="bi bi-calendar3 me-1" aria-hidden="true"></i> {{ usesManagementStyle ? managementDate : currentDate }}
            </span>
            <div v-if="!usesManagementStyle" class="ms-auto">
              <span class="badge bg-success">En ligne</span>
            </div>
          </div>
        </header>
        <div class="container-fluid" :class="usesManagementStyle ? 'management-content' : 'px-4 py-4'">
          <router-view></router-view>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from './stores/auth'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const usesCatalogLayout = computed(() => route.meta.catalog || (
  authStore.isAuthenticated && !authStore.managesEquipment && !route.meta.public
))
const usesManagementStyle = computed(() => route.meta.requiresAuth)
const mobileNavigationOpen = ref(false)
const menuButton = ref(null)
const managementNav = ref(null)

const currentDate = computed(() => {
  return new Date().toLocaleString('fr-FR')
})
const managementDate = computed(() => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' }).format(new Date()))

watch(() => route.fullPath, () => { mobileNavigationOpen.value = false })

async function toggleMobileNavigation() {
  if (mobileNavigationOpen.value) {
    closeMobileNavigation()
    return
  }

  mobileNavigationOpen.value = true
  await nextTick()
  managementNav.value?.querySelector('a')?.focus()
}

function closeMobileNavigation() {
  if (!mobileNavigationOpen.value) return
  mobileNavigationOpen.value = false
  menuButton.value?.focus()
}

const handleLogout = async () => {
  await authStore.logout()
  router.push('/login')
}

</script>

<style scoped>
.catalog-list-layout { display: flex; flex-direction: column; min-height: 100dvh; }
.catalog-topbar { border-bottom: 1px solid #dedfd5; background: #fff; }
.catalog-nav, .catalog-nav-links, .catalog-brand { display: flex; align-items: center; }
.catalog-nav {
  --bs-gutter-x: clamp(1.5rem, 5vw, 3rem);
  flex-wrap: wrap;
  justify-content: space-between;
  gap: .55rem 1rem;
  min-height: 4.25rem;
  padding-block: .7rem;
}

.catalog-nav :is(a, button) { color: #20231f; text-decoration: none; }
.catalog-nav :is(a, button):focus-visible { outline: 2px solid #6e5305; outline-offset: 3px; }
.catalog-sign-out { padding: .3rem 0; border: 0; background: transparent; font: inherit; }
.catalog-brand { gap: .6rem; font-size: 1.05rem; font-weight: 850; letter-spacing: -.035em; }
.catalog-brand-icon { display: grid; width: 2.25rem; height: 2.25rem; place-items: center; border-radius: .55rem; background: #ffd34e; }
.catalog-nav-links { flex-wrap: wrap; gap: .35rem clamp(.8rem, 2vw, 1.5rem); font-size: .9rem; font-weight: 650; }
.catalog-nav-links :is(a:hover, button:hover, a[aria-current='page']) { text-decoration: underline; text-underline-offset: .2em; }
.catalog-register { padding: .5rem .85rem; border: 1px solid #dedfd5; border-radius: .55rem; }

@media (max-width: 575.98px) {
  .catalog-nav { column-gap: .65rem; }
  .catalog-brand { gap: .45rem; font-size: 1rem; }
  .catalog-nav-links { gap: .35rem .65rem; font-size: .85rem; }
  .catalog-register { padding-inline: .55rem; }
}

#sidebar-wrapper {
  position: fixed;
  left: 0;
  top: 0;
  height: 100vh;
  z-index: 1000;
  width: 250px;
  transition: margin-left 0.3s ease;
}

#sidebar-wrapper .list-group-item {
  border: none;
  padding: 12px 24px;
}

#sidebar-wrapper .list-group-item:hover {
  background-color: rgba(255,255,255,0.1) !important;
}

#sidebar-wrapper .list-group-item.active {
  background-color: #0d6efd !important;
  color: white !important;
}

#page-content-wrapper {
  margin-left: 250px;
  min-width: 0;
  min-height: 100vh;
}

#menu-toggle {
  background-color: transparent;
  border: none;
  color: #0d6efd;
  font-size: 1.5rem;
}

.management-shell { background: #f7f7f2; }
.management-shell #sidebar-wrapper {
  display: flex;
  flex-direction: column;
  background: #22261f !important;
}
.management-shell .sidebar-heading {
  flex: none;
  border-color: #494e42 !important;
  font-size: 1.06rem !important;
  letter-spacing: -.025em;
  text-transform: none !important;
}
.management-shell .sidebar-heading i { color: #ffd34e; }
.management-shell #sidebar-wrapper nav { min-height: 0; padding: 0 .65rem; overflow-y: auto; }
.management-shell #sidebar-wrapper .list-group-item {
  padding: .7rem .75rem;
  border-radius: .55rem;
  font-size: .9rem;
  font-weight: 650;
}
.management-shell #sidebar-wrapper .list-group-item i { margin-right: .55rem; }
.management-shell #sidebar-wrapper .list-group-item.active { background: #ffd34e !important; color: #211b0d !important; }
.management-shell #sidebar-wrapper .list-group-item:focus-visible { z-index: 1; outline: 2px solid #fff0b8; outline-offset: -2px; }
.management-shell .sidebar-account {
  position: static !important;
  margin-top: auto;
  border-color: #494e42 !important;
  overflow-wrap: anywhere;
}
.management-shell .navbar { background: #fff !important; }
.management-shell .navbar > div { min-height: 3.25rem; justify-content: flex-end; padding-inline: clamp(1rem, 3vw, 2rem); }
.management-shell .navbar-text { color: #505448; font-size: .86rem; }
.management-shell .management-content { padding: clamp(1rem, 3vw, 2rem); }
.management-shell #menu-toggle { display: none; color: #20231f; }
.management-shell #menu-toggle:focus-visible { outline: 2px solid #735709; outline-offset: 2px; }
.management-menu-backdrop { display: none; }

@media (max-width: 768px) {
  #sidebar-wrapper {
    margin-left: -250px;
    visibility: hidden;
  }

  #sidebar-wrapper.toggled {
    margin-left: 0;
    visibility: visible;
  }

  #page-content-wrapper {
    margin-left: 0;
  }

  .management-shell .navbar { position: sticky; top: 0; z-index: 1001; min-height: 3.75rem; padding-block: .25rem; }
  .management-shell .navbar > div { min-height: 3.15rem; justify-content: space-between; }
  .management-shell #menu-toggle { display: inline-flex; align-items: center; padding: .3rem .55rem; }
  .management-shell #sidebar-wrapper { top: 3.75rem; height: calc(100dvh - 3.75rem); }
  .management-menu-backdrop { position: fixed; inset: 3.75rem 0 0; z-index: 999; display: block; background: #20231f66; }
}

@media (prefers-reduced-motion: reduce) {
  #sidebar-wrapper { transition: none; }
}
</style>
