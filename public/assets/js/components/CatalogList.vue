<template>
  <main class="container py-4 py-lg-5">
    <h1 class="display-6 mb-4">Matériel à louer</h1>
    <form class="card card-body mb-4" @submit.prevent="search">
      <div class="row g-3 align-items-end">
        <div class="col-sm-6 col-lg">
          <label class="form-label" for="catalog-location">Lieu de retrait</label>
          <input id="catalog-location" v-model.trim="filters.location" class="form-control" placeholder="Ville ou secteur" maxlength="160">
        </div>
        <div class="col-sm-6 col-lg">
          <label class="form-label" for="catalog-category">Catégorie</label>
          <select id="catalog-category" v-model="filters.category" class="form-select">
            <option value="">Toutes les catégories</option>
            <option v-for="category in categories" :key="category.slug" :value="category.slug">{{ category.name }}</option>
          </select>
        </div>
        <div class="col-6 col-lg">
          <label class="form-label" for="catalog-start">Retrait</label>
          <input id="catalog-start" v-model="filters.start_date" class="form-control" type="date" :required="!!filters.end_date">
        </div>
        <div class="col-6 col-lg">
          <label class="form-label" for="catalog-end">Retour</label>
          <input id="catalog-end" v-model="filters.end_date" class="form-control" type="date"
                 :min="filters.start_date || undefined" :required="!!filters.start_date">
        </div>
        <div class="col-auto">
          <button class="btn btn-primary" type="submit">Rechercher</button>
        </div>
      </div>
    </form>

    <p v-if="loading" role="status">Chargement des annonces…</p>
    <p v-else-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-else-if="items.length === 0" class="border rounded p-4">Aucun matériel pour cette recherche.</p>
    <div v-else class="row g-4">
      <div v-for="item in items" :key="item.id" class="col-sm-6 col-lg-4">
        <article class="card h-100 position-relative overflow-hidden">
          <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="listing-photo" loading="lazy">
          <div v-else class="photo-placeholder d-grid place-content-center" aria-hidden="true">
            <i class="bi bi-tools m-auto fs-2"></i>
          </div>
          <div class="card-body">
            <p class="small text-muted mb-1">{{ item.category_label }}</p>
            <h2 class="h5 mb-2">
              <router-link class="stretched-link text-dark text-decoration-none"
                           :to="{ name: 'catalog.show', params: { id: item.id }, query: route.query }">
                {{ item.name }}
              </router-link>
            </h2>
            <p class="mb-2"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ item.pickup_location }}</p>
            <p class="mb-0"><strong>{{ formatMoney(item.daily_rate, item.currency) }}</strong> / jour</p>
          </div>
        </article>
      </div>
    </div>
    <nav v-if="!loading && !error && (offset > 0 || hasMore)" aria-label="Pages du catalogue" class="d-flex gap-2 mt-4">
      <router-link v-if="offset > 0" :to="pageLink(Math.max(0, offset - pageSize))" class="btn btn-outline-secondary">Précédent</router-link>
      <router-link v-if="hasMore" :to="pageLink(offset + pageSize)" class="btn btn-outline-secondary">Suivant</router-link>
    </nav>
  </main>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { catalogApi } from '../api/catalog'
import { formatMoney } from '../money'

const route = useRoute()
const router = useRouter()
const filterKeys = ['location', 'category', 'start_date', 'end_date']
const queryFilters = () => Object.fromEntries(filterKeys.map(key => [key, typeof route.query[key] === 'string' ? route.query[key] : '']))
const filters = ref(queryFilters())
const items = ref([])
const categories = ref([])
const loading = ref(true)
const error = ref('')
const hasMore = ref(false)
const pageSize = ref(24)
const offset = computed(() => Math.max(0, Number(route.query.offset) || 0))

function pageLink(nextOffset) {
  return { name: 'catalog', query: { ...route.query, offset: nextOffset || undefined } }
}

function search() {
  const query = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value))
  router.push({ name: 'catalog', query })
}

watch(() => route.query, async (_, previous, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
  filters.value = queryFilters()
  loading.value = true
  error.value = ''
  try {
    const result = await catalogApi.list({ ...filters.value, offset: offset.value })
    if (!current) return
    items.value = result.items
    categories.value = result.categories
    hasMore.value = result.has_more
    pageSize.value = result.page_size
  } catch (failure) {
    if (current) error.value = failure.response?.data?.error || 'Impossible de charger le catalogue.'
  } finally {
    if (current) loading.value = false
  }
}, { immediate: true })
</script>

<style scoped>
.listing-photo, .photo-placeholder {
  width: 100%;
  aspect-ratio: 16 / 9;
}
.listing-photo { object-fit: cover; }
.photo-placeholder { background: var(--bs-light); color: var(--bs-secondary); }
</style>
