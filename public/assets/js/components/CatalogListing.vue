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
            <a :href="photo" target="_blank" rel="noopener" :aria-label="`Ouvrir la photo ${index + 1}`">
              <img :src="photo" :alt="`${listing.name}, photo ${index + 1}`" class="listing-photo rounded" :loading="index ? 'lazy' : 'eager'">
            </a>
          </div>
        </div>
        <p v-if="listing.description" class="description">{{ listing.description }}</p>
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
  </main>
</template>

<script setup>
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { catalogApi } from '../api/catalog'
import { formatMoney } from '../money'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const listing = ref(null)
const quote = ref(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const dates = reactive({ start_date: '', end_date: '' })

function clearQuote() {
  quote.value = null
  error.value = ''
}

watch(() => route.params.id, async (id, previous, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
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
.listing-photo { width: 100%; max-height: 540px; aspect-ratio: 4 / 3; object-fit: contain; background: var(--bs-light); }
.description { white-space: pre-line; overflow-wrap: anywhere; }
.reservation-button { --bs-btn-color: #211b0d; --bs-btn-bg: #ffd34e; --bs-btn-hover-color: #211b0d; --bs-btn-hover-bg: #f2bf2b; --bs-btn-active-bg: #f2bf2b; --bs-btn-disabled-bg: #ffd34e; font-weight: 750; }
</style>
