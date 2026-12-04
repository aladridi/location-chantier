<template>
  <main class="management-page">
    <header class="management-heading">
      <h1>Mes équipements</h1>
      <router-link :to="{ name: 'equipment.create' }" class="management-action">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter un équipement
      </router-link>
    </header>

    <form class="management-panel management-section equipment-filters" aria-label="Filtrer les équipements" @submit.prevent="applyFilters">
      <div class="equipment-search">
        <label for="equipment-search" class="form-label">Recherche</label>
        <div class="equipment-search-input">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input id="equipment-search" v-model.trim="filters.search" class="form-control" type="search" placeholder="Nom ou catégorie">
        </div>
      </div>
      <div>
        <label for="equipment-category" class="form-label">Catégorie</label>
        <select id="equipment-category" v-model="filters.category" class="form-select">
          <option value="">Toutes</option>
          <option v-for="category in categories" :key="category" :value="category">{{ categoryLabel(category) }}</option>
        </select>
      </div>
      <div>
        <label for="equipment-availability" class="form-label">Disponibilité</label>
        <select id="equipment-availability" v-model="filters.available" class="form-select">
          <option value="">Tous</option>
          <option value="1">Disponible</option>
          <option value="0">Loué</option>
        </select>
      </div>
      <div class="filter-actions">
        <button type="submit" class="management-action" :disabled="loading">Filtrer</button>
        <button type="button" class="management-button" :disabled="loading" @click="resetFilters">Réinitialiser</button>
      </div>
    </form>

    <section aria-labelledby="equipment-results-title" :aria-busy="loading">
      <div class="equipment-results-heading">
        <h2 id="equipment-results-title" ref="resultsHeading" tabindex="-1">Parc de matériel</h2>
        <p v-if="!loading && !listError" role="status">{{ resultCount }}</p>
      </div>

      <div v-if="loading" class="management-panel equipment-state" role="status">
        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        Chargement des équipements…
      </div>
      <div v-else-if="listError" class="alert alert-danger">
        <p role="alert">{{ listError }}</p>
        <button type="button" class="management-button" @click="loadEquipment">Réessayer</button>
      </div>
      <div v-else-if="!filteredEquipment.length" class="management-panel equipment-state">
        <i class="bi bi-inbox" aria-hidden="true"></i>
        <p>{{ hasFilters ? 'Aucun équipement ne correspond aux filtres.' : 'Aucun équipement dans votre parc.' }}</p>
      </div>
      <ul v-else class="equipment-grid">
        <li v-for="item in paginatedEquipment" :key="item.id" class="management-panel equipment-card">
          <div class="equipment-media">
            <img v-if="item.thumbnail_url && failedPhotos[item.id] !== item.thumbnail_url"
                 :src="item.thumbnail_url" :alt="item.name" loading="lazy"
                 @error="failedPhotos[item.id] = item.thumbnail_url">
            <span v-else class="equipment-placeholder" role="img" aria-label="Photo indisponible">
              <i class="bi bi-tools" aria-hidden="true"></i>
            </span>
            <span class="availability-chip" :class="{ rented: !item.available }">
              <i class="bi" :class="item.available ? 'bi-check-circle' : 'bi-clock'" aria-hidden="true"></i>
              {{ item.available ? 'Disponible' : 'Loué' }}
            </span>
          </div>
          <div class="equipment-card-body">
            <p class="equipment-category">{{ categoryLabel(item.category) }}</p>
            <h3>{{ item.name }}</h3>
            <p class="equipment-maintenance" :class="{ 'needs-maintenance': item.needs_maintenance }">
              <i class="bi" :class="item.needs_maintenance ? 'bi-exclamation-triangle' : 'bi-check2-circle'" aria-hidden="true"></i>
              {{ item.needs_maintenance ? 'Maintenance nécessaire' : 'Maintenance à jour' }}
            </p>
            <div class="equipment-card-footer">
              <p class="equipment-rate">
                <strong>{{ formatMoney(item.effective_daily_rate ?? item.daily_rate, item.currency) }}</strong> / jour
              </p>
              <div class="equipment-card-actions">
                <router-link :to="{ name: 'equipment.edit', params: { id: item.id } }" :aria-label="'Modifier ' + item.name"
                             title="Modifier" class="equipment-icon-button">
                  <i class="bi bi-pencil" aria-hidden="true"></i>
                </router-link>
                <button v-if="item.can_delete" type="button" :aria-label="'Supprimer ' + item.name" title="Supprimer"
                        class="equipment-icon-button danger" @click="confirmDelete(item)">
                  <i class="bi bi-trash" aria-hidden="true"></i>
                </button>
              </div>
            </div>
            <p v-if="item.can_delete === false" class="equipment-delete-note">Suppression bloquée par l’historique de location.</p>
          </div>
        </li>
      </ul>

      <nav v-if="!loading && !listError && totalPages > 1" class="equipment-pagination" aria-label="Pages des équipements">
        <button type="button" class="management-button" :disabled="currentPage === 1" @click="changePage(currentPage - 1)">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> Précédent
        </button>
        <select class="form-select" aria-label="Aller à la page" :value="currentPage" @change="changePage(Number($event.target.value))">
          <option v-for="page in totalPages" :key="page" :value="page">Page {{ page }} sur {{ totalPages }}</option>
        </select>
        <button type="button" class="management-button" :disabled="currentPage === totalPages" @click="changePage(currentPage + 1)">
          Suivant <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
      </nav>
    </section>

    <dialog ref="deleteDialog" class="management-panel management-dialog" aria-labelledby="equipment-delete-title"
            @cancel="preventCloseWhileDeleting" @close="itemToDelete = null">
      <h2 id="equipment-delete-title" class="management-section-title">Supprimer cet équipement ?</h2>
      <p>La suppression de <strong>{{ itemToDelete?.name }}</strong> est définitive.</p>
      <p v-if="deleteError" class="alert alert-danger" role="alert">{{ deleteError }}</p>
      <div class="management-form-actions">
        <button type="button" class="management-button" autofocus :disabled="deleting" @click="deleteDialog.close()">Annuler</button>
        <button type="button" class="btn btn-danger" :disabled="deleting" @click="deleteEquipment">
          {{ deleting ? 'Suppression…' : 'Supprimer' }}
        </button>
      </div>
    </dialog>
  </main>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { formatMoney } from '../money'
import { useCategoryStore } from '../stores/category'
import { useEquipmentStore } from '../stores/equipment'
import { useAuthStore } from '../stores/auth'

const categoryStore = useCategoryStore()
const equipmentStore = useEquipmentStore()
const authStore = useAuthStore()
const router = useRouter()
const emptyFilters = () => ({ search: '', category: '', available: '' })
const filters = ref(emptyFilters())
const appliedFilters = ref(emptyFilters())
const loading = ref(true)
const listError = ref('')
const failedPhotos = ref({})
const resultsHeading = ref(null)
const currentPage = ref(1)
const itemsPerPage = 10

const itemToDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteDialog = ref(null)

const categoryLabels = computed(() => new Map(categoryStore.categories.map(category => [category.slug, category.name])))
const categoryLabel = slug => categoryLabels.value.get(slug) || slug || ''
const categories = computed(() => [...new Set([
  ...categoryLabels.value.keys(),
  ...equipmentStore.equipment.map(item => item.category).filter(Boolean)
])].sort((a, b) => categoryLabel(a).localeCompare(categoryLabel(b), 'fr')))

const hasFilters = computed(() => Object.values(appliedFilters.value).some(Boolean))
const filteredEquipment = computed(() => {
  const { search, category, available } = appliedFilters.value
  const term = search.toLocaleLowerCase('fr')
  return equipmentStore.equipment.filter(item =>
    (!term || [item.name, item.category, categoryLabel(item.category)].some(value => value?.toLocaleLowerCase('fr').includes(term))) &&
    (!category || item.category === category) &&
    (available === '' || item.available === (available === '1'))
  )
})

const totalPages = computed(() => Math.max(1, Math.ceil(filteredEquipment.value.length / itemsPerPage)))
const paginatedEquipment = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage
  return filteredEquipment.value.slice(start, start + itemsPerPage)
})
const resultCount = computed(() => {
  const count = filteredEquipment.value.length
  return `${count.toLocaleString('fr-FR')} ${count === 1 ? 'équipement' : 'équipements'}`
})

async function loadEquipment() {
  loading.value = true
  try {
    await equipmentStore.fetchAll()
    listError.value = equipmentStore.error
    failedPhotos.value = {}
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  loadEquipment()
  categoryStore.fetchActive()
})

function applyFilters() {
  appliedFilters.value = { ...filters.value }
  currentPage.value = 1
}

function resetFilters() {
  filters.value = emptyFilters()
  applyFilters()
}

async function changePage(page) {
  currentPage.value = page
  await nextTick()
  resultsHeading.value?.focus()
}

async function confirmDelete(item) {
  itemToDelete.value = item
  deleteError.value = ''
  await nextTick()
  deleteDialog.value.showModal()
}

function preventCloseWhileDeleting(event) {
  if (deleting.value) event.preventDefault()
}

async function deleteEquipment() {
  if (!itemToDelete.value || deleting.value) return

  deleting.value = true
  deleteError.value = ''
  try {
    await equipmentStore.delete(itemToDelete.value.id)
    currentPage.value = Math.min(currentPage.value, totalPages.value)
    deleteDialog.value?.close()
    if (!authStore.isAdmin && equipmentStore.equipment.length === 0) {
      await router.replace({ name: 'account' })
      return
    }
    await nextTick()
    resultsHeading.value?.focus()
  } catch {
    deleteError.value = equipmentStore.error || 'Impossible de supprimer cet équipement.'
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.equipment-filters {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr) auto;
  align-items: end;
  gap: .85rem;
}
.equipment-search-input { position: relative; }
.equipment-search-input i { position: absolute; top: 50%; left: .85rem; transform: translateY(-50%); color: var(--muted); pointer-events: none; }
.equipment-search-input input { padding-left: 2.2rem; }
.filter-actions { display: flex; flex-wrap: wrap; gap: .55rem; }
.equipment-results-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: .35rem 1rem; margin-bottom: .85rem; }
.equipment-results-heading h2 { margin: 0; font-size: clamp(1.3rem, 2.5vw, 1.7rem); font-weight: 780; letter-spacing: -.03em; }
.equipment-results-heading p { margin: 0; color: var(--muted); font-size: .88rem; }
.equipment-state { display: grid; min-height: 10rem; place-content: center; justify-items: center; gap: .4rem; padding: 1.25rem; color: var(--muted); text-align: center; }
.equipment-state i { font-size: 1.4rem; }
.equipment-state p { margin: 0; }
.equipment-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: clamp(.85rem, 2vw, 1.25rem); margin: 0; padding: 0; list-style: none; }
.equipment-card { display: flex; flex-direction: column; }
.equipment-media { position: relative; display: grid; aspect-ratio: 2 / 1; place-items: center; overflow: hidden; border-radius: calc(1rem - 1px) calc(1rem - 1px) 0 0; background: #f1f1ea; }
.equipment-media img { display: block; width: 100%; height: 100%; min-height: 0; padding: .5rem; object-fit: contain; }
.equipment-placeholder { display: grid; width: 100%; height: 100%; place-items: center; background: repeating-linear-gradient(135deg, #f8f8f2 0 1px, transparent 1px 12px); color: #707462; font-size: 2rem; }
.availability-chip { position: absolute; top: .7rem; left: .7rem; display: inline-flex; align-items: center; gap: .35rem; padding: .28rem .55rem; border-radius: .45rem; background: #e5eee1; color: #345240; font-size: .76rem; font-weight: 750; }
.availability-chip.rented { background: #fff0bd; color: #634a00; }
.equipment-card-body { display: flex; flex: 1; flex-direction: column; padding: .95rem; }
.equipment-category { margin: 0 0 .25rem; color: var(--muted); font-size: .79rem; }
.equipment-card h3 { margin: 0 0 .4rem; font-size: 1.08rem; font-weight: 800; letter-spacing: -.02em; overflow-wrap: anywhere; }
.equipment-maintenance { display: flex; align-items: baseline; gap: .35rem; margin-bottom: .75rem; color: var(--muted); font-size: .82rem; }
.equipment-maintenance.needs-maintenance { color: #7d3e2f; font-weight: 700; }
.equipment-card-footer { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem; margin-top: auto; padding-top: .75rem; border-top: 1px solid var(--line); }
.equipment-rate { margin: 0; color: var(--muted); font-size: .82rem; overflow-wrap: anywhere; }
.equipment-rate strong { color: var(--ink); font-size: 1.08rem; }
.equipment-card-actions { display: flex; gap: .35rem; }
.equipment-delete-note { margin: .4rem 0 0; color: var(--muted); font-size: .78rem; }
.equipment-icon-button { display: inline-grid; width: 2.4rem; height: 2.4rem; place-items: center; padding: 0; border: 0; border-radius: .55rem; background: #fff0b8; color: #423306; text-decoration: none; }
.equipment-icon-button:hover { background: var(--accent); color: #211b0d; }
.equipment-icon-button.danger { background: #f2f2eb; color: #8d3931; }
.equipment-icon-button.danger:hover { background: #fae9df; color: #702c26; }
.equipment-pagination { display: flex; justify-content: center; flex-wrap: wrap; gap: .55rem; margin-top: 1.25rem; }
.equipment-pagination select { width: auto; min-height: 2.85rem; border-color: var(--line); border-radius: .65rem; }

@media (max-width: 1199.98px) {
  .equipment-filters { grid-template-columns: minmax(0, 1.4fr) repeat(2, minmax(0, 1fr)); }
  .filter-actions { grid-column: 1 / -1; justify-content: end; }
  .equipment-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 575.98px) {
  .equipment-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .equipment-search { grid-column: 1 / -1; }
  .filter-actions > * { flex: 1; }
  .equipment-grid { grid-template-columns: minmax(0, 1fr); }
}

@media (max-width: 359.98px) {
  .equipment-filters { grid-template-columns: minmax(0, 1fr); }
}
</style>
