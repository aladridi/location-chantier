<template>
  <main class="catalog-page">
    <div class="container catalog-container">
      <header class="catalog-hero">
        <h1>Matériel de chantier<br>à louer<span>.</span></h1>
        <p>Trouvez votre matériel près de votre chantier, aux dates qui vous conviennent.</p>
      </header>

      <form class="catalog-search" aria-label="Rechercher du matériel" @submit.prevent="search">
        <div class="search-field search-location">
          <label class="form-label" for="catalog-location">Lieu de retrait</label>
          <div class="location-input">
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            <input id="catalog-location" v-model.trim="filters.location" class="form-control" placeholder="Ville ou secteur"
                   maxlength="160" autocomplete="off" role="combobox" aria-autocomplete="list"
                   :aria-expanded="showLocationSuggestions"
                   :aria-controls="showLocationSuggestions ? 'catalog-location-options' : undefined"
                   :aria-activedescendant="showLocationSuggestions && activeLocationIndex >= 0 ? locationOptionId(activeLocationIndex) : undefined"
                   @focus="suggestLocations = true" @input="suggestLocations = true" @blur="suggestLocations = false" @keydown="onLocationKeydown">
            <ul v-if="showLocationSuggestions" id="catalog-location-options" class="location-suggestions" role="listbox" aria-label="Suggestions de lieux de retrait">
              <li v-for="(location, index) in locationSuggestions" :id="locationOptionId(index)" :key="location.id"
                  role="option" :aria-selected="activeLocationIndex === index"
                  @mousedown.prevent @click="selectLocation(location)">
                <strong>{{ location.name }}</strong>
                <small v-if="location.context">{{ location.context }}</small>
              </li>
            </ul>
            <p v-else-if="suggestLocations && locationLookupFailed" class="location-suggestions location-lookup-error" role="status">
              Suggestions indisponibles. Vous pouvez saisir un lieu.
            </p>
          </div>
        </div>
        <div class="search-field search-category">
          <label class="form-label" for="catalog-category">Catégorie</label>
          <select id="catalog-category" v-model="filters.category" class="form-select">
            <option value="">Toutes les catégories</option>
            <option v-for="category in categories" :key="category.slug" :value="category.slug">{{ category.name }}</option>
          </select>
        </div>
        <div class="search-field">
          <label class="form-label" for="catalog-start">Retrait</label>
          <input id="catalog-start" v-model="filters.start_date" class="form-control" type="date" :required="!!filters.end_date">
        </div>
        <div class="search-field">
          <label class="form-label" for="catalog-end">Retour</label>
          <input id="catalog-end" v-model="filters.end_date" class="form-control" type="date"
                 :min="filters.start_date || undefined" :required="!!filters.start_date">
        </div>
        <button class="btn search-button" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Rechercher</button>
      </form>

      <section v-if="selectedPlace" class="location-map-panel" aria-labelledby="catalog-map-title">
        <div class="location-map-header">
          <div>
            <h2 id="catalog-map-title">Zone recherchée</h2>
            <p>{{ selectedPlace.name }}<template v-if="selectedPlace.context"> · {{ selectedPlace.context }}</template></p>
          </div>
          <button type="button" class="btn btn-outline-secondary" :aria-expanded="locationMapOpen" aria-controls="catalog-map-preview"
                  @click="locationMapOpen = !locationMapOpen">
            {{ locationMapOpen ? 'Masquer la carte' : 'Afficher la carte' }}
          </button>
        </div>
        <div id="catalog-map-preview" v-show="locationMapOpen">
          <CatalogLocationMap v-if="locationMapOpen" :place="selectedPlace" />
        </div>
      </section>

      <section v-if="isCatalogHome && categories.length" class="catalog-categories" aria-labelledby="catalog-categories-title">
        <h2 id="catalog-categories-title" class="catalog-section-title">Louer par catégorie</h2>
        <ul class="category-grid">
          <li v-for="category in categories.slice(0, 6)" :key="category.slug">
            <router-link :to="{ path: route.path, query: { category: category.slug }, hash: '#catalog-results-title' }"
                         aria-current-value="false" class="category-card">
              <span class="category-icon" aria-hidden="true"><i class="bi" :class="categoryIcons.get(category.slug) ?? 'bi-tools'"></i></span>
              <span class="category-name">{{ category.name }}</span>
              <i class="bi bi-arrow-up-right category-arrow" aria-hidden="true"></i>
            </router-link>
          </li>
        </ul>
      </section>

      <section class="catalog-results" aria-labelledby="catalog-results-title">
        <div class="results-header">
          <h2 id="catalog-results-title" class="catalog-section-title">{{ hasFilters ? 'Résultats de recherche' : 'Explorer le matériel' }}</h2>
          <div class="results-meta">
            <p v-if="!loading && !error && items.length" class="results-count" role="status">
              {{ items.length }} {{ items.length === 1 ? 'annonce affichée' : 'annonces affichées' }}
            </p>
            <router-link v-if="hasFilters" :to="{ name: 'catalog' }" class="reset-link">Effacer les filtres</router-link>
          </div>
        </div>

        <div v-if="loading" class="catalog-state" role="status">
          <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
          Chargement des annonces…
        </div>
        <div v-else-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-else-if="!items.length" class="catalog-state">
          <i class="bi bi-search state-icon" aria-hidden="true"></i>
          <p class="state-title">{{ hasFilters ? 'Aucun matériel pour cette recherche' : 'Aucune annonce sur cette page' }}</p>
          <p v-if="hasFilters" class="mb-0">Essayez un autre lieu, une autre catégorie ou d’autres dates.</p>
        </div>
        <div v-else class="listing-grid">
          <article v-for="item in items" :key="item.id" class="listing-card">
            <div class="listing-media">
              <img v-if="item.image_url && failedPhotos[item.id] !== item.image_url" :src="item.image_url" :alt="item.name"
                   class="listing-photo" loading="lazy" @error="failedPhotos[item.id] = item.image_url">
              <div v-else class="photo-placeholder" role="img" aria-label="Photo indisponible">
                <i class="bi bi-tools" aria-hidden="true"></i>
              </div>
              <span v-if="item.category_label" class="listing-category">{{ item.category_label }}</span>
            </div>
            <div class="listing-body">
              <h3 class="listing-name">
                <router-link class="stretched-link" :to="{ name: 'catalog.show', params: { id: item.id }, query: route.query }">
                  {{ item.name }}
                </router-link>
              </h3>
              <p class="listing-location"><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ item.pickup_location }}</p>
              <div class="listing-footer">
                <p class="listing-rate"><strong>{{ formatMoney(item.daily_rate, item.currency) }}</strong> <span>/ jour</span></p>
                <span class="listing-arrow" aria-hidden="true"><i class="bi bi-arrow-up-right"></i></span>
              </div>
            </div>
          </article>
        </div>

        <nav v-if="!loading && !error && (offset > 0 || hasMore)" aria-label="Pages du catalogue" class="catalog-pagination">
          <router-link v-if="offset > 0" :to="pageLink(Math.max(0, offset - pageSize))" class="btn btn-outline-dark">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Précédent
          </router-link>
          <router-link v-if="hasMore" :to="pageLink(offset + pageSize)" class="btn btn-outline-dark">
            Suivant <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
          </router-link>
        </nav>
      </section>

      <section v-if="isCatalogHome" class="rental-guide" aria-labelledby="rental-guide-title">
        <h2 id="rental-guide-title" class="catalog-section-title">Comment louer du matériel ?</h2>
        <ol class="rental-steps" role="list">
          <li>
            <span class="step-icon" aria-hidden="true"><i class="bi bi-search"></i></span>
            <h3>Trouvez votre matériel</h3>
            <p>Indiquez le lieu de retrait et vos dates pour voir les annonces qui correspondent à votre chantier.</p>
          </li>
          <li>
            <span class="step-icon" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
            <h3>Vérifiez le prix et la disponibilité</h3>
            <p>Ouvrez une annonce et connectez-vous pour vérifier la disponibilité et calculer le prix de votre location.</p>
          </li>
          <li>
            <span class="step-icon" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
            <h3>Réservez et retirez le matériel</h3>
            <p>Confirmez la réservation, puis retrouvez-la dans votre espace client. Le lieu de retrait figure sur l’annonce.</p>
          </li>
        </ol>
      </section>
      <CatalogSupport v-if="isCatalogHome" />
    </div>
  </main>
  <CatalogFooter :categories="categories" />
</template>

<script setup>
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { catalogApi } from '../api/catalog'
import { findPlaces } from '../api/geocoding'
import { formatMoney } from '../money'
import CatalogFooter from './CatalogFooter.vue'
import CatalogSupport from './CatalogSupport.vue'

const route = useRoute()
const router = useRouter()
const CatalogLocationMap = defineAsyncComponent(() => import('./CatalogLocationMap.vue'))
const filterKeys = ['location', 'category', 'start_date', 'end_date']
const queryFilters = () => Object.fromEntries(filterKeys.map(key => [key, typeof route.query[key] === 'string' ? route.query[key] : '']))
const filters = ref(queryFilters())
const items = ref([])
const categories = ref([])
const failedPhotos = ref({})
const loading = ref(true)
const error = ref('')
const hasMore = ref(false)
const pageSize = ref(24)
const offset = computed(() => Math.max(0, Number(route.query.offset) || 0))
const hasFilters = computed(() => filterKeys.some(key => typeof route.query[key] === 'string' && route.query[key]))
const isCatalogHome = computed(() => !hasFilters.value && offset.value === 0)
const categoryIcons = new Map([
  ['bulldozer', 'bi-truck-front'],
  ['terrassement', 'bi-signpost-split'],
  ['crane', 'bi-building-up'],
  ['levage', 'bi-arrows-vertical'],
  ['excavator', 'bi-cone-striped'],
  ['outillage', 'bi-wrench-adjustable']
])
const suggestLocations = ref(false)
const locationTerm = computed(() => filters.value.location.trim())
const locationSuggestions = ref([])
const activeLocationIndex = ref(-1)
const locationLookupFailed = ref(false)
const selectedPlace = ref(null)
const locationMapOpen = ref(false)
const showLocationSuggestions = computed(() => suggestLocations.value && locationSuggestions.value.length > 0)
const locationOptionId = index => `catalog-location-option-${index}`

watch([locationTerm, suggestLocations], ([term, enabled], _, onCleanup) => {
  locationSuggestions.value = []
  activeLocationIndex.value = -1
  locationLookupFailed.value = false
  if (selectedPlace.value && selectedPlace.value.name !== term) selectedPlace.value = null
  if (!enabled || Array.from(term).length < 2) return

  const request = new AbortController()
  const timer = setTimeout(async () => {
    try {
      const suggestions = await findPlaces(term, request.signal)
      if (!request.signal.aborted) locationSuggestions.value = suggestions
    } catch {
      if (!request.signal.aborted) locationLookupFailed.value = true
    }
  }, 400)
  onCleanup(() => {
    clearTimeout(timer)
    request.abort()
  })
})

function selectLocation(location) {
  suggestLocations.value = false
  selectedPlace.value = location
  filters.value.location = location.name
  locationMapOpen.value = true
}

function onLocationKeydown(event) {
  if (event.isComposing) return

  if (event.key === 'Escape' && suggestLocations.value) {
    event.preventDefault()
    suggestLocations.value = false
  } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    if (!showLocationSuggestions.value) {
      suggestLocations.value = true
      return
    }
    event.preventDefault()
    const last = locationSuggestions.value.length - 1
    const active = activeLocationIndex.value
    activeLocationIndex.value = event.key === 'ArrowDown'
      ? (active === last ? 0 : active + 1)
      : (active <= 0 ? last : active - 1)
    nextTick(() => document.getElementById(locationOptionId(activeLocationIndex.value))?.scrollIntoView({ block: 'nearest' }))
  } else if (event.key === 'Enter' && showLocationSuggestions.value && activeLocationIndex.value >= 0) {
    event.preventDefault()
    selectLocation(locationSuggestions.value[activeLocationIndex.value])
  }
}

function pageLink(nextOffset) {
  return { name: 'catalog', query: { ...route.query, offset: nextOffset || undefined } }
}

function search() {
  suggestLocations.value = false
  const query = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value))
  router.push({ name: 'catalog', query })
}

watch([...filterKeys.map(key => () => route.query[key]), offset], async (_, previous, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
  suggestLocations.value = false
  filters.value = queryFilters()
  loading.value = true
  error.value = ''
  try {
    const result = await catalogApi.list({ ...filters.value, offset: offset.value })
    if (!current) return
    items.value = result.items
    failedPhotos.value = {}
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
.catalog-page {
  --catalog-ink: #20231f;
  --catalog-muted: #595c52;
  --catalog-line: #dedfd5;
  --catalog-accent: #ffd34e;
  flex: 1;
  padding: clamp(1rem, 3vw, 2rem) 0 4rem;
  background: #f7f7f2;
  color: var(--catalog-ink);
}

.catalog-container { --bs-gutter-x: clamp(1.5rem, 5vw, 3rem); }

.catalog-hero {
  padding: clamp(3rem, 5vw, 4.5rem) clamp(1.5rem, 5vw, 4.5rem) clamp(4.5rem, 7vw, 5.5rem);
  border-radius: 1.5rem;
  background-color: #21211d;
  background-image: linear-gradient(90deg, #171915 5%, #171915c7 32%, transparent 76%), url('../../images/catalog-hero.webp');
  background-position: center, right center;
  background-size: cover;
  color: #fff;
}

.catalog-hero h1 {
  margin: 0 0 1rem;
  font-size: clamp(2.8rem, 5.2vw, 4.5rem);
  font-weight: 800;
  line-height: .99;
  letter-spacing: -.065em;
}

.catalog-hero h1 span { color: var(--catalog-accent); }
.catalog-hero p {
  max-width: 39ch;
  margin: 0;
  color: #f1eee5;
  font-size: clamp(1rem, 1.6vw, 1.175rem);
}

.catalog-search {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1.4fr) repeat(2, minmax(0, 1fr)) auto;
  align-items: end;
  gap: .85rem;
  margin: -2.35rem clamp(1rem, 3vw, 3rem) 0;
  padding: clamp(1rem, 2vw, 1.5rem);
  border: 1px solid var(--catalog-line);
  border-radius: 1rem;
  background: #fff;
  box-shadow: 0 14px 35px #25261712;
}

.search-field { min-width: 0; }
.search-field label { margin-bottom: .4rem; font-size: .85rem; font-weight: 700; }
.search-field :is(.form-control, .form-select) {
  min-height: 3rem;
  min-width: 0;
  border-color: var(--catalog-line);
  border-radius: .65rem;
  background-color: #fafaf7;
  color: var(--catalog-ink);
}

.search-field :is(.form-control, .form-select):focus {
  border-color: #876710;
  box-shadow: 0 0 0 .18rem #ffd34e65;
}

.location-input { position: relative; }
.location-input i { position: absolute; top: 50%; left: .85rem; transform: translateY(-50%); color: var(--catalog-muted); pointer-events: none; }
.location-input input { padding-left: 2.2rem; }
.location-suggestions {
  position: absolute;
  z-index: 4;
  inset: calc(100% + .35rem) 0 auto;
  max-height: 14rem;
  margin: 0;
  padding: .3rem;
  overflow: auto;
  border: 1px solid var(--catalog-line);
  border-radius: .65rem;
  background: #fff;
  box-shadow: 0 12px 24px #25261724;
  list-style: none;
}
.location-suggestions li { padding: .6rem .7rem; border-radius: .4rem; overflow-wrap: anywhere; cursor: pointer; }
.location-suggestions li:is(:hover, [aria-selected='true']) { background: #fff0b8; }
.location-suggestions small { display: block; color: var(--catalog-muted); }
.location-lookup-error { padding: .7rem; color: var(--catalog-muted); font-size: .85rem; }
.location-map-panel { margin-top: 1.25rem; padding: 1rem; border: 1px solid var(--catalog-line); border-radius: 1rem; background: #fff; }
.location-map-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem 1rem; }
.location-map-header h2 { margin: 0 0 .15rem; font-size: 1rem; font-weight: 750; }
.location-map-header p { margin: 0; color: var(--catalog-muted); font-size: .9rem; overflow-wrap: anywhere; }
#catalog-map-preview { margin-top: .75rem; }
.search-button {
  display: flex;
  min-height: 3rem;
  align-items: center;
  justify-content: center;
  gap: .5rem;
  padding-inline: 1.1rem;
  border-radius: .65rem;
  background: var(--catalog-accent);
  color: #211b0d;
  font-weight: 750;
}

.search-button:is(:hover, :focus-visible, :active) { background: #f2bf2b; color: #211b0d; }
.catalog-page :is(a, button):focus-visible { outline: 2px solid #6e5305; outline-offset: 3px; }
.catalog-categories, .catalog-results, .rental-guide { margin-top: clamp(2rem, 5vw, 3.75rem); }

.catalog-section-title {
  margin: 0;
  font-size: clamp(1.6rem, 3.2vw, 2.25rem);
  font-weight: 800;
  letter-spacing: -.045em;
}

.category-grid, .rental-steps {
  display: grid;
  gap: clamp(.65rem, 1.5vw, 1.15rem);
  margin: 1.25rem 0 0;
  padding: 0;
  list-style: none;
}

.category-grid { grid-template-columns: repeat(6, minmax(0, 1fr)); }
.category-card {
  display: grid;
  height: 100%;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: .75rem .4rem;
  padding: clamp(.65rem, 1.4vw, 1.15rem);
  border: 1px solid var(--catalog-line);
  border-radius: .85rem;
  background: #fff;
  color: var(--catalog-ink);
  text-decoration: none;
}
.category-card:is(:hover, :focus-visible) { border-color: #b18b25; background: #fffbeb; color: var(--catalog-ink); }
.category-icon, .step-icon {
  display: grid;
  width: 2.5rem;
  height: 2.5rem;
  place-items: center;
  border-radius: .65rem;
  background: #fff0b8;
  color: #604708;
  font-size: 1.2rem;
}
.category-icon { grid-column: 1 / -1; }
.category-name { font-size: .94rem; font-weight: 750; overflow-wrap: anywhere; }
.category-arrow { color: #725716; font-size: .85rem; }

.results-header {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: .5rem 1rem;
  margin-bottom: 1.25rem;
}

.results-meta { display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem 1rem; }
.results-count { margin: 0; color: var(--catalog-muted); font-size: .9rem; }
.reset-link { color: #654b0c; font-size: .9rem; font-weight: 650; text-underline-offset: .2em; }
.reset-link:hover { color: var(--catalog-ink); }

.listing-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: clamp(1rem, 2vw, 1.5rem);
}

.listing-card {
  position: relative;
  display: flex;
  flex-direction: column;
  border: 1px solid var(--catalog-line);
  border-radius: 1rem;
  background: #fff;
  box-shadow: 0 2px 6px #28281f0a;
  transition: box-shadow .2s ease, transform .2s ease;
}

.listing-card:is(:hover, :focus-within) {
  transform: translateY(-3px);
  box-shadow: 0 12px 28px #28281f19;
}

.listing-media {
  position: relative;
  overflow: hidden;
  aspect-ratio: 16 / 10;
  border-radius: calc(1rem - 1px) calc(1rem - 1px) 0 0;
  background: #f7f7f2;
}

.listing-photo, .photo-placeholder {
  width: 100%;
  height: 100%;
}

.listing-photo { display: block; padding: .5rem; object-fit: contain; }
.photo-placeholder {
  display: grid;
  place-items: center;
  background: repeating-linear-gradient(135deg, #f1f0e8 0 1px, transparent 1px 12px), #eae9de;
  color: #626357;
  font-size: 2.5rem;
}

.listing-category {
  position: absolute;
  inset: .85rem auto auto .85rem;
  max-width: calc(100% - 1.7rem);
  padding: .3rem .65rem;
  border-radius: .4rem;
  background: #fff;
  font-size: .75rem;
  font-weight: 750;
  overflow-wrap: anywhere;
}

.listing-body { display: flex; flex: 1; flex-direction: column; padding: 1.1rem; }
.listing-name { margin: 0 0 .4rem; font-size: 1.2rem; font-weight: 800; letter-spacing: -.025em; overflow-wrap: anywhere; }
.listing-name a { color: inherit; text-decoration: none; }
.listing-name a:focus-visible { outline: none; }
.listing-name a:focus-visible::after { border-radius: 1rem; outline: 2px solid #6e5305; outline-offset: 3px; }
.listing-location { display: flex; gap: .4rem; margin-bottom: .95rem; color: var(--catalog-muted); font-size: .9rem; overflow-wrap: anywhere; }
.listing-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: .6rem;
  margin-top: auto;
  padding-top: .9rem;
  border-top: 1px solid var(--catalog-line);
}

.listing-rate { margin: 0; }
.listing-rate strong { font-size: 1.3rem; font-weight: 800; letter-spacing: -.035em; }
.listing-rate span { color: var(--catalog-muted); font-size: .85rem; }
.listing-arrow {
  display: grid;
  flex: 0 0 2.25rem;
  height: 2.25rem;
  place-items: center;
  border-radius: .55rem;
  background: #fff0b8;
}

.listing-card:is(:hover, :focus-within) .listing-arrow { background: var(--catalog-accent); }
.catalog-state { padding: clamp(1.5rem, 6vw, 3.5rem) 1rem; border: 1px dashed var(--catalog-line); border-radius: 1rem; background: #fff; color: var(--catalog-muted); text-align: center; }
.state-icon { color: #725716; font-size: 1.5rem; }
.state-title { margin: .55rem 0 .25rem; color: var(--catalog-ink); font-size: 1.1rem; font-weight: 750; }
.catalog-pagination { display: flex; justify-content: center; gap: .75rem; margin-top: 1.75rem; }

.rental-guide {
  padding: clamp(1rem, 3vw, 2rem);
  border: 1px solid #e8dfc7;
  border-radius: 1rem;
  background: #faf4e3;
}
.rental-steps { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.rental-steps li {
  padding: clamp(.85rem, 2vw, 1.25rem);
  border: 1px solid #e8dfc7;
  border-radius: .75rem;
  background: #fff;
}
.rental-steps h3 { margin: .75rem 0 .4rem; font-size: 1.05rem; font-weight: 800; }
.rental-steps p { margin: 0; color: var(--catalog-muted); font-size: .93rem; }

@media (max-width: 991.98px) {
  .catalog-search { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .search-button { grid-column: 1 / -1; }
  .category-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .listing-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 767.98px) {
  .rental-steps { grid-template-columns: 1fr; }
}

@media (max-width: 575.98px) {
  .catalog-hero {
    padding: 10rem 1.15rem 1.75rem;
    border-radius: 1rem;
    background-image: linear-gradient(180deg, transparent 5%, #17191566 30%, #171915 68%), url('../../images/catalog-hero.webp');
    background-position: center, right top;
    background-repeat: no-repeat;
    background-size: cover, auto 15rem;
  }

  .catalog-hero h1 { font-size: clamp(2.1rem, 9.5vw, 3.35rem); }
  .catalog-search { gap: .75rem; margin: .75rem 0 0; }
  .search-location, .search-category { grid-column: 1 / -1; }
  .search-field input[type='date'] { padding-inline: .5rem; }
  .category-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .listing-grid { grid-template-columns: 1fr; }
}

@media (prefers-reduced-motion: reduce) {
  .listing-card { transition: none; }
  .listing-card:is(:hover, :focus-within) { transform: none; }
}
</style>
