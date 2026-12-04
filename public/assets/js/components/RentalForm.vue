<template>
  <main :class="personal ? 'personal-page' : 'management-page'">
    <header :class="personal ? 'personal-heading' : 'management-heading'">
      <h1>{{ isEdit ? 'Détails de la location' : 'Nouvelle location' }}</h1>
      <router-link :to="{ name: 'rentals' }" :class="personal ? 'btn btn-outline-dark' : 'management-button'">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ personal ? 'Mes locations' : 'Locations' }}
      </router-link>
    </header>

    <p v-if="errorMessage" class="alert alert-danger mb-0" role="alert">{{ errorMessage }}</p>

    <section v-if="!isEdit" class="management-panel management-section management-form" aria-labelledby="rental-form-title">
      <h2 id="rental-form-title" class="management-section-title">Équipement et durée</h2>
      <form class="row g-3" @submit.prevent="saveRental">
        <div class="col-12">
          <label for="equipment_id" class="form-label">Équipement *</label>
          <select id="equipment_id" v-model="form.equipment_id" class="form-select" required @change="estimatePrice">
            <option value="">Sélectionner un équipement</option>
            <option v-for="item in availableEquipment" :key="item.id" :value="item.id">
              {{ item.name }} – {{ formatMoney(item.daily_rate, item.currency) }} / jour
            </option>
          </select>
        </div>
        <div class="col-sm-6">
          <label for="days" class="form-label">Nombre de jours *</label>
          <input id="days" v-model.number="form.days" type="number" class="form-control" min="1" required @input="estimatePrice">
        </div>
        <div class="col-sm-6">
          <label for="strategy" class="form-label">Stratégie de tarification</label>
          <select id="strategy" v-model="form.strategy" class="form-select" @change="estimatePrice">
            <option value="">Automatique</option>
            <option value="daily">Journalier</option>
            <option value="weekly">Hebdomadaire</option>
            <option value="monthly">Mensuel</option>
          </select>
        </div>
        <div class="col-12">
          <div class="rental-estimate" role="status">
            <div>
              <h3>Estimation du prix</h3>
              <p v-if="estimating">Calcul en cours…</p>
              <p v-else-if="estimation">{{ estimation.breakdown?.strategy || 'Tarification automatique' }}</p>
              <p v-else>Sélectionnez un équipement et une durée.</p>
            </div>
            <strong v-if="!estimating && estimation">{{ formatMoney(estimation.best_price, estimation.currency) }}</strong>
          </div>
        </div>
        <div class="col-12 management-form-actions">
          <button type="submit" class="management-action" :disabled="saving || !form.equipment_id || !form.days">
            <span v-if="saving" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
            Créer la location
          </button>
          <router-link :to="{ name: 'rentals' }" class="management-button">Annuler</router-link>
        </div>
      </form>
    </section>

    <div v-else-if="rental" class="rental-detail-grid" :class="{ 'personal-rental-details': personal }">
      <section :class="personal ? 'personal-card' : 'management-panel management-section'" aria-labelledby="rental-summary-title">
        <div class="rental-detail-heading">
          <h2 id="rental-summary-title" class="management-section-title">{{ personal ? rental.equipment_name : 'Location #' + rental.id }}</h2>
          <span class="management-status" :class="schedule?.status ?? rental.status">{{ schedule?.label ?? rental.status_label }}</span>
        </div>
        <dl class="rental-details">
          <template v-if="!personal">
            <div><dt>Client</dt><dd>{{ rental.client_name }}</dd></div>
            <div><dt>Équipement</dt><dd>{{ rental.equipment_name }}</dd></div>
          </template>
          <div>
            <dt>Période</dt>
            <dd>Du {{ formatDate(rental.start_date) }} au {{ formatDate(rental.end_date) }}</dd>
          </div>
          <div><dt>Durée</dt><dd>{{ rental.duration_in_days }} {{ rental.duration_in_days === 1 ? 'jour' : 'jours' }}</dd></div>
        </dl>
        <p v-if="schedule?.timing" class="fw-semibold mt-3 mb-2">{{ schedule.timing }}</p>
        <div v-if="rental.test_payment" class="border-top pt-3 mb-3">
          <h3 class="h6">Paiement iPay simulé</h3>
          <p role="status">{{ paymentMessages[rental.test_payment.status] }}</p>
          <p v-if="rental.test_payment.status === 'pending'" class="small text-muted">
            Créneau réservé jusqu’au {{ new Date(rental.test_payment.expires_at).toLocaleString('fr-FR') }}.
          </p>
          <router-link v-if="rental.can_simulate_payment" :to="{ name: 'catalog.checkout', params: { id: rental.id } }"
                       :class="personal ? 'btn btn-outline-dark' : 'management-action'">
            Continuer vers le paiement test
          </router-link>
        </div>
        <button v-if="rental.can_return" type="button" class="management-action" :disabled="returning" @click="returnRental">
          <i class="bi bi-arrow-return-left" aria-hidden="true"></i> {{ returning ? 'Retour en cours…' : 'Retourner le matériel' }}
        </button>
      </section>

      <section :class="personal ? 'personal-card' : 'management-panel management-section'" aria-labelledby="rental-amounts-title">
        <h2 id="rental-amounts-title" class="management-section-title">Montants</h2>
        <dl class="rental-details">
          <div class="rental-total">
            <dt>Prix total</dt><dd>{{ formatMoney(rental.total_price, rental.currency) }}</dd>
          </div>
          <template v-if="rental.commission">
            <div>
              <dt>Commission plateforme</dt>
              <dd>
                {{ formatMoney(rental.commission.platform_amount_minor / minorPerUnit(rental.currency), rental.currency) }}
                <span class="management-row-note">{{ formatCommissionRate(rental.commission.rate_basis_points / 10000) }}</span>
              </dd>
            </div>
            <div>
              <dt>Part propriétaire</dt>
              <dd>{{ formatMoney(rental.commission.owner_amount_minor / minorPerUnit(rental.currency), rental.currency) }}</dd>
            </div>
          </template>
          <div v-else-if="rental.commission === null">
            <dt>Commission plateforme</dt><dd>Non définie à la réservation</dd>
          </div>
          <div v-if="!personal || rental.penalty_amount > 0"><dt>Pénalités</dt><dd>{{ formatMoney(rental.penalty_amount, rental.currency) }}</dd></div>
        </dl>
      </section>
    </div>

    <section v-else-if="!errorMessage" class="management-panel management-list-state" role="status">
      <p>Chargement de la location…</p>
    </section>
  </main>
</template>

<script setup>
import { formatMoney, minorPerUnit } from '../money'
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useRentalStore } from '../stores/rental'
import { useEquipmentStore } from '../stores/equipment'
import { useAuthStore } from '../stores/auth'
import { formatRentalDate, rentalSchedule, useRentalClock } from '../rentalTiming'

const route = useRoute()
const router = useRouter()
const rentalStore = useRentalStore()
const equipmentStore = useEquipmentStore()
const authStore = useAuthStore()
const personal = computed(() => !authStore.managesEquipment)

const isEdit = computed(() => !!route.params.id)
const saving = ref(false)
const returning = ref(false)
const paymentMessages = {
  pending: 'En attente du résultat du paiement test.',
  paid: 'Paiement simulé réussi. La réservation est confirmée.',
  failed: 'Paiement simulé refusé. Le créneau est libéré.',
  expired: 'Le délai de paiement test est dépassé. Le créneau est libéré.'
}
const estimating = ref(false)
const estimation = ref(null)
const rental = ref(null)
const now = useRentalClock()
const schedule = computed(() => personal.value && rental.value ? rentalSchedule(rental.value, now.value) : null)
const errorMessage = ref('')
const availableEquipment = ref([])

const form = ref({
  equipment_id: '',
  days: 1,
  strategy: ''
})

watch(() => route.params.id, async (id, _, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
  rental.value = null
  errorMessage.value = ''
  try {
    if (id) {
      const result = await rentalStore.fetchOne(id)
      if (current) rental.value = result
    } else {
      const result = await equipmentStore.fetchRentable()
      if (current) availableEquipment.value = result
    }
  } catch (error) {
    if (current) errorMessage.value = error.response?.data?.error || 'Impossible de charger la location.'
  }
}, { immediate: true })

const estimatePrice = async () => {
  if (!form.value.equipment_id || !form.value.days) {
    estimation.value = null
    return
  }

  estimating.value = true
  try {
    const response = await fetch(`/api/rentals/estimate?equipment_id=${form.value.equipment_id}&days=${form.value.days}&strategy=${form.value.strategy}`)
    const data = await response.json()
    estimation.value = data.data
  } catch (error) {
    console.error('Erreur lors de l\'estimation:', error)
  } finally {
    estimating.value = false
  }
}

const saveRental = async () => {
  errorMessage.value = ''
  saving.value = true
  try {
    await rentalStore.create(form.value)
    router.push('/rentals')
  } catch (error) {
    errorMessage.value = error.response?.data?.error || 'Impossible de créer la location.'
  } finally {
    saving.value = false
  }
}

const returnRental = async () => {
  if (returning.value || !confirm(`Retourner la location #${rental.value.id} ?`)) return

  errorMessage.value = ''
  returning.value = true
  try {
    await rentalStore.returnRental(rental.value.id)
    rental.value = await rentalStore.fetchOne(route.params.id)
  } catch (error) {
    errorMessage.value = error.response?.data?.error || 'Impossible d’enregistrer le retour.'
  } finally {
    returning.value = false
  }
}

const formatDate = (date) => {
  if (!date) return '—'
  return personal.value ? formatRentalDate(date) : new Date(date).toLocaleDateString('fr-FR')
}

const formatCommissionRate = new Intl.NumberFormat('fr-FR', {
  style: 'percent',
  maximumFractionDigits: 2
}).format

</script>

<style scoped>
.rental-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: clamp(1rem, 2vw, 1.5rem); align-items: start; }
.personal-rental-details { --line: #e2e3da; --muted: #565b50; }
.rental-detail-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: .45rem .8rem; }
.rental-detail-heading h2 { margin: 0; }
.rental-details { margin: .85rem 0 0; }
.rental-details > div { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: .35rem .65rem; padding: .7rem 0; border-top: 1px solid var(--line); }
.rental-details dt { color: var(--muted); font-size: .85rem; }
.rental-details dd { margin: 0; font-size: .9rem; font-weight: 750; overflow-wrap: anywhere; }
.rental-detail-grid button { margin-top: .65rem; }
.rental-details .rental-total, .rental-estimate { padding: .85rem; border: 0; border-radius: .65rem; background: #f5f5ee; }
.rental-details .rental-total { align-items: baseline; margin-bottom: .35rem; }
.rental-total dd, .rental-estimate strong { font-size: clamp(1.05rem, 2vw, 1.5rem); font-weight: 800; letter-spacing: -.025em; }
.rental-estimate { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .35rem 1rem; }
.rental-estimate h3 { margin: 0 0 .2rem; font-size: .9rem; font-weight: 750; }
.rental-estimate p { margin: 0; color: var(--muted); font-size: .85rem; }
@media (max-width: 991.98px) { .rental-detail-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
