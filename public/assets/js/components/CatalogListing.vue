<template>
  <main class="container py-4 py-lg-5">
    <router-link :to="{ name: 'catalog', query: $route.query }" class="d-inline-block mb-3">← Catalogue</router-link>
    <p v-if="loading" role="status">Chargement de l’annonce…</p>
    <p v-else-if="!listing" class="alert alert-danger" role="alert">{{ error }}</p>
    <div v-else class="row g-4">
      <article class="col-lg-8">
        <p class="text-muted mb-1">{{ listing.category_label }}</p>
        <h1 class="display-6">{{ listing.name }}</h1>
        <p><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ listing.pickup_location }}</p>
        <div v-if="listing.photos.length" class="row g-2 my-3">
          <div v-for="(photo, index) in listing.photos" :key="photo" :class="index === 0 ? 'col-12' : 'col-6 col-md-4'">
            <button type="button" class="photo-trigger rounded" aria-haspopup="dialog"
                    :aria-label="`Agrandir la photo ${index + 1}`" @click="openPhoto(photo, index)">
              <img :src="photo" :alt="`${listing.name}, photo ${index + 1}`" class="listing-photo rounded" :loading="index ? 'lazy' : 'eager'">
            </button>
          </div>
        </div>
        <p v-if="listing.description" class="description">{{ listing.description }}</p>
        <section v-if="listing.pickup_location" class="mt-4" aria-labelledby="public-pickup-title">
          <h2 id="public-pickup-title" class="h5">Emplacement de retrait</h2>
          <template v-if="pickupPlace">
            <p v-if="!listing.pickup_point" class="small text-muted mb-2">Emplacement estimé à partir du lieu indiqué.</p>
            <CatalogLocationMap :place="pickupPlace" :zoom="listing.pickup_point ? 16 : 13" />
          </template>
          <p v-else class="small text-muted" role="status">{{ pickupMapStatus }}</p>
        </section>
      </article>
      <section class="col-lg-4" aria-labelledby="reservation-title">
        <div class="card card-body p-4">
          <h2 id="reservation-title" class="h5">Réserver ce matériel</h2>
          <p><strong>{{ formatMoney(listing.daily_rate, listing.currency) }}</strong> / jour</p>
          <form @submit.prevent="getQuote">
            <fieldset :disabled="busy">
              <label class="form-label" for="reservation-start">Date de retrait</label>
              <input id="reservation-start" v-model="dates.start_date" class="form-control mb-3" type="date" required @input="clearQuote">
              <label class="form-label" for="reservation-end">Date de retour</label>
              <input id="reservation-end" v-model="dates.end_date" class="form-control" type="date"
                     :min="dates.start_date || undefined" required @input="clearQuote">
              <p class="form-text">La date de retour se situe après le dernier jour facturé.</p>
              <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
              <div v-if="quote" class="border-top pt-3 my-3" role="status">
                <p class="mb-1">{{ quote.days }} jour(s)</p>
                <strong>Total {{ formatMoney(quote.total_price, quote.currency) }}</strong>
              </div>
              <button v-if="quote" class="btn reservation-button w-100" type="button" @click="reserve">
                {{ quote.test_payment ? 'Continuer vers le paiement test' : 'Confirmer la réservation' }}
              </button>
              <button v-else class="btn reservation-button w-100" type="submit">
                {{ authStore.isAuthenticated ? 'Vérifier et calculer le prix' : 'Se connecter pour réserver' }}
              </button>
            </fieldset>
          </form>
        </div>
      </section>
    </div>
    <dialog ref="photoDialog" class="photo-dialog" aria-labelledby="photo-dialog-title"
            @click.self="closePhoto" @close="activePhoto = null">
      <header class="photo-dialog-header">
        <h2 id="photo-dialog-title" class="h6 mb-0">Photo agrandie</h2>
        <button type="button" class="btn btn-sm btn-outline-light" autofocus @click="closePhoto">Fermer</button>
      </header>
      <img v-if="activePhoto" :src="activePhoto.url" :alt="activePhoto.alt" class="photo-dialog-image">
    </dialog>
  </main>
</template>

<script setup>
import { defineAsyncComponent, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { catalogApi } from '../api/catalog'
import { findAddresses } from '../api/geocoding'
import { formatMoney } from '../money'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const CatalogLocationMap = defineAsyncComponent(() => import('./CatalogLocationMap.vue'))
const listing = ref(null)
const photoDialog = ref(null)
const activePhoto = ref(null)
const pickupPlace = ref(null)
const pickupMapStatus = ref('')
const quote = ref(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const dates = reactive({ start_date: '', end_date: '' })

function openPhoto(url, index) {
  activePhoto.value = { url, alt: `${listing.value.name}, photo ${index + 1}` }
  photoDialog.value.showModal()
}

function closePhoto() {
  photoDialog.value?.close()
}

function clearQuote() {
  quote.value = null
  error.value = ''
}

watch(() => route.params.id, async (id, previous, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
  closePhoto()
  clearQuote()
  dates.start_date = typeof route.query.start_date === 'string' ? route.query.start_date : ''
  dates.end_date = typeof route.query.end_date === 'string' ? route.query.end_date : ''
  listing.value = null
  loading.value = true
  try {
    const result = await catalogApi.show(id)
    if (current) listing.value = result
  } catch (failure) {
    if (current) error.value = failure.response?.data?.error || 'Impossible de charger cette annonce.'
  } finally {
    if (current) loading.value = false
  }
}, { immediate: true })

watch(listing, async (currentListing, _, onCleanup) => {
  pickupPlace.value = null
  pickupMapStatus.value = ''
  if (!currentListing?.pickup_location) return

  const name = currentListing.pickup_location
  if (currentListing.pickup_point) {
    pickupPlace.value = { ...currentListing.pickup_point, name }
    return
  }

  const request = new AbortController()
  onCleanup(() => request.abort())
  pickupMapStatus.value = 'Recherche du lieu de retrait…'
  try {
    const [match] = await findAddresses(name, request.signal)
    if (request.signal.aborted) return
    if (match) pickupPlace.value = { ...match, name }
    else pickupMapStatus.value = 'Ce lieu n’a pas été trouvé sur la carte.'
  } catch {
    if (!request.signal.aborted) pickupMapStatus.value = 'La localisation sur la carte est temporairement indisponible.'
  }
})

async function getQuote() {
  clearQuote()
  if (!authStore.isAuthenticated) {
    const redirect = router.resolve({ name: 'catalog.show', params: route.params, query: { ...route.query, ...dates } }).fullPath
    await router.push({ name: 'login', query: { redirect } })
    return
  }

  busy.value = true
  try {
    quote.value = await catalogApi.quote(listing.value.id, dates)
  } catch (failure) {
    error.value = failure.response?.data?.error || 'Impossible de calculer le prix.'
  } finally {
    busy.value = false
  }
}

async function reserve() {
  busy.value = true
  error.value = ''
  try {
    const booking = await catalogApi.reserve(listing.value.id, { ...dates, amount_minor: quote.value.amount_minor, currency: quote.value.currency })
    await router.push(booking.test_payment
      ? { name: 'catalog.checkout', params: { id: booking.id }, query: route.query }
      : { name: 'rental.show', params: { id: booking.id } })
  } catch (failure) {
    quote.value = null
    error.value = failure.response?.data?.error || 'Impossible de réserver ce matériel.'
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.photo-trigger { display: block; width: 100%; padding: 0; border: 0; cursor: zoom-in; }
.photo-trigger:focus-visible { outline: 2px solid #6e5305; outline-offset: 3px; }
.listing-photo { width: 100%; max-height: 540px; aspect-ratio: 4 / 3; object-fit: contain; background: var(--bs-light); }
.photo-dialog { width: min(94vw, 72rem); max-height: 92dvh; padding: 0; border: 0; border-radius: .75rem; background: #191a18; color: #fff; }
.photo-dialog::backdrop { background: rgb(0 0 0 / 75%); }
.photo-dialog-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .65rem 1rem; }
.photo-dialog-image { display: block; width: 100%; max-height: calc(92dvh - 3.5rem); object-fit: contain; }
.description { white-space: pre-line; overflow-wrap: anywhere; }
.reservation-button { --bs-btn-color: #211b0d; --bs-btn-bg: #ffd34e; --bs-btn-hover-color: #211b0d; --bs-btn-hover-bg: #f2bf2b; --bs-btn-active-bg: #f2bf2b; --bs-btn-disabled-bg: #ffd34e; font-weight: 750; }
</style>
