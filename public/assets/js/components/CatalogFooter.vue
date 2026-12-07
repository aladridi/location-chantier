<template>
  <footer class="catalog-footer">
    <div class="container footer-container">
      <div class="footer-grid">
        <div class="footer-intro">
          <p class="footer-brand">
            <span class="footer-brand-icon" aria-hidden="true"><i class="bi bi-tools"></i></span>
            Location Chantier
          </p>
          <p class="footer-description">Trouvez le matériel à louer près de votre chantier.</p>
          <router-link :to="catalogSection('#catalog-location')" aria-current-value="false" class="footer-search">
            Rechercher du matériel
            <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
          </router-link>
        </div>

        <nav aria-labelledby="footer-catalog-title">
          <h2 id="footer-catalog-title">Catalogue</h2>
          <ul>
            <li>
              <router-link :to="{ path: route.path, hash: '#catalog-results-title' }" aria-current-value="false">
                Tout le matériel
              </router-link>
            </li>
            <li v-for="category in categories.slice(0, 6)" :key="category.slug">
              <router-link :to="{ path: route.path, query: { category: category.slug }, hash: '#catalog-results-title' }"
                           :aria-current-value="route.query.category === category.slug ? 'true' : 'false'">
                {{ category.name }}
              </router-link>
            </li>
          </ul>
        </nav>

        <nav aria-labelledby="footer-account-title">
          <h2 id="footer-account-title">Espace client</h2>
          <ul v-if="authStore.isAuthenticated">
            <li><router-link :to="{ name: 'account' }">Mon compte</router-link></li>
            <li><router-link :to="{ name: 'rentals' }">{{ authStore.managesEquipment ? 'Locations' : 'Mes locations' }}</router-link></li>
            <li v-if="authStore.managesEquipment"><router-link :to="{ name: 'equipment' }">Mes équipements</router-link></li>
          </ul>
          <ul v-else>
            <li><router-link :to="{ name: 'login', query: { redirect: route.fullPath } }">Se connecter</router-link></li>
            <li><router-link :to="{ name: 'register', query: { redirect: route.fullPath } }">Créer un compte</router-link></li>
          </ul>
        </nav>
      </div>

      <div class="footer-bottom">
        <small>© {{ year }} Location Chantier</small>
        <router-link :to="catalogSection('#catalog-top')" aria-current-value="false">
          Haut de page <i class="bi bi-arrow-up" aria-hidden="true"></i>
        </router-link>
      </div>
    </div>
  </footer>
</template>

<script setup>
import { useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'

defineProps({
  categories: { type: Array, required: true }
})

const route = useRoute()
const authStore = useAuthStore()
const year = new Date().getFullYear()

function catalogSection(hash) {
  return { path: route.path, query: route.query, hash }
}
</script>

<style scoped>
.catalog-footer {
  border-top: 3px solid #ffd34e;
  background: #22261f;
  color: #fff;
}

.footer-container { --bs-gutter-x: clamp(1.5rem, 5vw, 3rem); }

.footer-grid {
  display: grid;
  gap: 1.75rem clamp(1.5rem, 5vw, 4rem);
  grid-template-columns: repeat(2, minmax(0, 1fr));
  padding-block: clamp(1.75rem, 5vw, 3rem);
}

.footer-intro { grid-column: 1 / -1; }
.footer-brand { display: flex; align-items: center; gap: .65rem; margin-bottom: .65rem; font-size: 1.15rem; font-weight: 850; letter-spacing: -.035em; }
.footer-brand-icon { display: grid; width: 2.25rem; height: 2.25rem; place-items: center; border-radius: .55rem; background: #ffd34e; color: #211b0d; }
.footer-description { margin-bottom: 1rem; color: #cdd0c5; }

.catalog-footer h2 { margin-bottom: .55rem; font-size: .95rem; font-weight: 750; }
.catalog-footer ul { margin: 0; padding: 0; list-style: none; }
.catalog-footer a {
  display: inline-flex;
  align-items: center;
  gap: .5rem;
  min-height: 2rem;
  color: #cdd0c5;
  font-size: .9rem;
  overflow-wrap: anywhere;
  text-decoration: none;
}
.catalog-footer a:hover { color: #fff; text-decoration: underline; text-underline-offset: .2em; }
.catalog-footer a[aria-current='true'] { color: #ffd34e; }
.catalog-footer a:focus-visible { outline: 2px solid #ffd34e; outline-offset: 3px; }
.catalog-footer .footer-search {
  min-height: 2.75rem;
  padding: .5rem .85rem;
  border-radius: .55rem;
  background: #ffd34e;
  color: #211b0d;
  font-weight: 750;
}
.catalog-footer .footer-search:hover { background: #f2bf2b; color: #211b0d; }

.footer-bottom {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: .25rem 1rem;
  padding-block: .65rem;
  border-top: 1px solid #494e42;
  color: #cdd0c5;
}

@media (min-width: 768px) {
  .footer-grid { grid-template-columns: minmax(0, 1.5fr) repeat(2, minmax(0, 1fr)); }
  .footer-intro { grid-column: auto; }
}
</style>
