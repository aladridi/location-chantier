<template>
  <main class="checkout-page">
    <div class="container checkout-container">
      <router-link :to="{ name: 'catalog', query: route.query }" class="checkout-back">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> Retour au catalogue
      </router-link>

      <header class="checkout-heading">
        <h1>Paiement simulé</h1>
        <p>Cette simulation iPay ne demande aucune donnée bancaire et ne déclenche aucun débit.</p>
      </header>

      <p v-if="loading" class="checkout-panel checkout-loading" role="status">Chargement de la réservation…</p>
      <div v-else-if="!rental" class="checkout-panel">
        <p class="mb-0" role="alert">{{ errorMessage || 'Aucun paiement test pour cette réservation.' }}</p>
      </div>
      <div v-else class="checkout-grid">
        <section class="checkout-panel checkout-summary" aria-labelledby="checkout-summary-title">
          <h2 id="checkout-summary-title">Votre réservation</h2>
          <p class="checkout-reference">Réservation n° {{ rental.id }}</p>
          <p class="checkout-equipment">{{ rental.equipment_name }}</p>
          <p class="checkout-dates"><i class="bi bi-calendar3" aria-hidden="true"></i> {{ rental.date_range }}</p>
          <dl class="checkout-total">
            <dt>Montant simulé</dt>
            <dd>{{ formatMoney(rental.total_price, rental.currency) }}</dd>
          </dl>
        </section>

        <section class="checkout-panel checkout-payment" aria-labelledby="checkout-payment-title" :aria-busy="paying">
          <h2 id="checkout-payment-title">Résultat du paiement</h2>
          <div class="checkout-status" :class="paymentStatus" role="status">
            <i class="bi" :class="statusDetails.icon" aria-hidden="true"></i>
            <div>
              <strong>{{ statusDetails.title }}</strong>
              <p>{{ statusDetails.description }}</p>
            </div>
          </div>
          <p v-if="paymentStatus === 'pending' && rental.test_payment.expires_at" class="checkout-deadline">
            Créneau réservé jusqu’au <time :datetime="rental.test_payment.expires_at">{{ deadline }}</time>.
          </p>
          <p v-if="errorMessage" class="alert alert-danger mt-3 mb-0" role="alert">{{ errorMessage }}</p>
          <div v-if="paymentStatus === 'pending' && rental.can_simulate_payment" class="checkout-actions">
            <button type="button" class="checkout-button checkout-primary" :disabled="paying" @click="simulatePayment('paid')">
              {{ paying ? 'Simulation en cours…' : 'Simuler un paiement réussi' }}
            </button>
            <button type="button" class="checkout-button" :disabled="paying" @click="simulatePayment('failed')">
              Simuler un refus
            </button>
          </div>
          <div v-else-if="['failed', 'expired'].includes(paymentStatus) && rental.equipment?.id" class="checkout-actions">
            <router-link :to="{ name: 'catalog.show', params: { id: rental.equipment.id }, query: route.query }" class="checkout-button checkout-primary">
              Revenir à l’annonce
            </router-link>
          </div>
          <router-link v-else-if="paymentStatus === 'paid'" :to="{ name: 'catalog', query: route.query }" class="checkout-button checkout-primary checkout-continue">
            Continuer à parcourir le catalogue
          </router-link>
        </section>
      </div>
    </div>
  </main>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { formatMoney } from '../money'
import { useRentalStore } from '../stores/rental'

const route = useRoute()
const rentalStore = useRentalStore()
const rental = ref(null)
const loading = ref(true)
const paying = ref(false)
const errorMessage = ref('')
const paymentStatus = computed(() => rental.value?.test_payment?.status)
const deadlineFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' })
const deadline = computed(() => deadlineFormat.format(new Date(rental.value.test_payment.expires_at)))

const statuses = {
  pending: { icon: 'bi-clock', title: 'En attente de simulation', description: 'Choisissez le résultat à simuler.' },
  paid: { icon: 'bi-check-circle', title: 'Paiement simulé réussi', description: 'Votre réservation est confirmée.' },
  failed: { icon: 'bi-x-circle', title: 'Paiement simulé refusé', description: 'Le créneau a été libéré.' },
  expired: { icon: 'bi-clock-history', title: 'Délai de paiement dépassé', description: 'Le créneau a été libéré.' }
}
const unavailable = { icon: 'bi-info-circle', title: 'Simulation indisponible', description: 'Vous pouvez consulter le récapitulatif de la réservation.' }
const statusDetails = computed(() => paymentStatus.value === 'pending' && !rental.value?.can_simulate_payment
  ? unavailable
  : statuses[paymentStatus.value] ?? unavailable)

let currentCheckout
watch(() => route.params.id, async (id, _, onCleanup) => {
  const checkout = { id }
  currentCheckout = checkout
  onCleanup(() => { currentCheckout = null })
  rental.value = null
  loading.value = true
  paying.value = false
  errorMessage.value = ''
  try {
    const result = await rentalStore.fetchOne(id)
    if (currentCheckout === checkout && result.test_payment) rental.value = result
  } catch (failure) {
    if (currentCheckout === checkout) errorMessage.value = failure.response?.data?.error || 'Impossible de charger la réservation.'
  } finally {
    if (currentCheckout === checkout) loading.value = false
  }
}, { immediate: true })

async function simulatePayment(outcome) {
  if (paying.value || !rental.value?.can_simulate_payment || paymentStatus.value !== 'pending') return

  const checkout = currentCheckout
  paying.value = true
  errorMessage.value = ''
  try {
    const result = await rentalStore.simulatePayment(checkout.id, outcome)
    if (currentCheckout === checkout) rental.value = result
  } catch (failure) {
    if (currentCheckout !== checkout) return
    errorMessage.value = failure.response?.data?.error || 'Impossible de simuler le paiement.'
    if (failure.response?.status === 409) {
      try {
        const result = await rentalStore.fetchOne(checkout.id)
        if (currentCheckout !== checkout) return
        rental.value = result
        if (paymentStatus.value !== 'pending') errorMessage.value = ''
      } catch {
        // Keep the original error if refreshing the reservation fails.
      }
    }
  } finally {
    if (currentCheckout === checkout) paying.value = false
  }
}
</script>

<style scoped>
.checkout-page { min-height: calc(100dvh - 69px); padding: clamp(1.25rem, 3.5vw, 3rem) 0 4rem; background: #f7f7f2; color: #20231f; }
.checkout-container { --bs-gutter-x: clamp(1.5rem, 5vw, 3rem); max-width: 67rem; }
.checkout-back { display: inline-flex; align-items: center; gap: .45rem; color: #654b0c; font-size: .9rem; font-weight: 720; text-underline-offset: .2em; }
.checkout-heading { margin: 1.15rem 0 1.4rem; }
.checkout-heading h1 { margin: 0 0 .45rem; font-size: clamp(2rem, 4.5vw, 3.35rem); font-weight: 800; letter-spacing: -.05em; }
.checkout-heading p { max-width: 55ch; margin: 0; color: #565b50; }
.checkout-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: clamp(1rem, 2.5vw, 1.5rem); align-items: start; }
.checkout-panel { min-width: 0; padding: clamp(1rem, 2.5vw, 1.5rem); border: 1px solid #e2e3da; border-radius: 1rem; background: #fff; box-shadow: 0 4px 14px #21231b08; }
.checkout-panel h2 { margin: 0 0 .85rem; font-size: 1.15rem; font-weight: 780; letter-spacing: -.025em; }
.checkout-reference, .checkout-dates, .checkout-deadline, .checkout-loading { color: #565b50; font-size: .88rem; }
.checkout-reference { margin-bottom: .35rem; }
.checkout-equipment { margin-bottom: .3rem; font-size: 1.15rem; font-weight: 750; overflow-wrap: anywhere; }
.checkout-dates { margin: 0; }
.checkout-total { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: .35rem .7rem; margin: 1rem 0 0; padding-top: .9rem; border-top: 1px solid #e2e3da; }
.checkout-total dt { color: #565b50; font-size: .88rem; }
.checkout-total dd { margin: 0; font-size: 1.45rem; font-weight: 800; letter-spacing: -.035em; overflow-wrap: anywhere; }
.checkout-status { display: flex; gap: .65rem; padding: .8rem; border-radius: .65rem; background: #f3f3ec; color: #40463b; }
.checkout-status.pending { background: #fff5d5; color: #654b0c; }
.checkout-status.paid { background: #e5eee1; color: #345240; }
.checkout-status:is(.failed, .expired) { background: #fae9df; color: #7d3e2f; }
.checkout-status p { margin: .2rem 0 0; font-size: .9rem; }
.checkout-deadline { margin: .75rem 0 0; }
.checkout-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1rem; }
.checkout-button { display: inline-flex; justify-content: center; align-items: center; min-height: 2.85rem; padding: .55rem .85rem; border: 1px solid #dedfd5; border-radius: .65rem; background: #fff; color: #20231f; font-size: .9rem; font-weight: 750; text-align: center; text-decoration: none; }
.checkout-button:hover { background: #f3f3ec; color: #20231f; }
.checkout-primary { border-color: #ffd34e; background: #ffd34e; color: #211b0d; }
.checkout-primary:hover { border-color: #f2bf2b; background: #f2bf2b; color: #211b0d; }
.checkout-button:disabled { opacity: .65; }
.checkout-continue { margin-top: 1rem; }
.checkout-page :is(a, button):focus-visible { outline: 2px solid #735709; outline-offset: 3px; }
@media (max-width: 767.98px) { .checkout-grid { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 575.98px) { .checkout-button { width: 100%; } }
</style>
