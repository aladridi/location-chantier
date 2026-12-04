<template>
  <main :class="personal ? 'personal-page' : 'management-page'">
    <header :class="personal ? 'personal-heading' : 'management-heading'">
      <h1>{{ personal ? 'Mes locations' : 'Locations' }}</h1>
      <router-link :to="{ name: 'catalog' }" :class="personal ? 'btn btn-outline-dark' : 'management-action'">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> Nouvelle location
      </router-link>
    </header>

    <section :class="{ 'management-panel management-section': !personal }" aria-label="Liste des locations" :aria-busy="loading">
      <p v-if="returnError" class="alert alert-danger" role="alert">{{ returnError }}</p>
      <p v-if="loading" class="management-list-state" role="status">Chargement des locations…</p>
      <div v-else-if="loadError" class="alert alert-danger mb-0">
        <p role="alert">{{ loadError }}</p>
        <button type="button" :class="personal ? 'btn btn-outline-dark' : 'management-button'" @click="loadRentals">Réessayer</button>
      </div>
      <div v-else-if="!rentals.length" :class="personal ? 'personal-card' : 'management-list-state'">
        <i v-if="!personal" class="bi bi-inbox" aria-hidden="true"></i>
        <p class="mb-0">Aucune location enregistrée.</p>
      </div>
      <ul v-else-if="personal" class="list-unstyled d-grid gap-3 mb-0">
        <li v-for="rental in rentals" :key="rental.id" class="personal-card">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <h2 class="h5 mb-0">{{ rental.equipment_name }}</h2>
            <span class="management-status" :class="scheduleByRental[rental.id].status">{{ scheduleByRental[rental.id].label }}</span>
          </div>
          <dl class="mt-3 mb-0">
            <dt>Période</dt>
            <dd>Du {{ formatRentalDate(rental.start_date) }} au {{ formatRentalDate(rental.end_date) }}</dd>
            <dt>Prix total</dt>
            <dd>{{ formatMoney(rental.total_price, rental.currency) }}</dd>
          </dl>
          <p v-if="scheduleByRental[rental.id].timing" class="fw-semibold mb-2">{{ scheduleByRental[rental.id].timing }}</p>
          <router-link :to="{ name: 'rental.show', params: { id: rental.id } }" class="link-dark"
                       :aria-label="'Voir la location ' + rental.id">Voir les détails</router-link>
        </li>
      </ul>
      <div v-else class="management-table-wrap">
        <table class="management-table" role="table" aria-label="Locations">
          <thead role="rowgroup">
            <tr role="row">
              <th scope="col" role="columnheader">Équipement</th>
              <th scope="col" role="columnheader">Client</th>
              <th scope="col" role="columnheader">Période</th>
              <th scope="col" role="columnheader">Prix total</th>
              <th scope="col" role="columnheader">Statut</th>
              <th scope="col" role="columnheader">Actions</th>
            </tr>
          </thead>
          <tbody role="rowgroup">
            <tr v-for="rental in rentals" :key="rental.id" role="row">
              <th scope="row" role="rowheader" class="management-row-title">
                {{ rental.equipment_name }}
                <span class="management-row-note">Location #{{ rental.id }}</span>
              </th>
              <td role="cell" data-label="Client">{{ rental.client_name }}</td>
              <td role="cell" data-label="Période">
                <span class="rental-period">{{ formatDate(rental.start_date) }} <span aria-hidden="true">→</span> {{ formatDate(rental.end_date) }}</span>
              </td>
              <td role="cell" data-label="Prix total"><strong>{{ formatMoney(rental.total_price, rental.currency) }}</strong></td>
              <td role="cell" data-label="Statut"><span class="management-status" :class="rental.status">{{ rental.status_label }}</span></td>
              <td role="cell" class="management-row-footer">
                <div class="management-table-actions">
                  <router-link :to="{ name: 'rental.show', params: { id: rental.id } }" class="management-button" :aria-label="'Voir la location ' + rental.id">
                    Détails
                  </router-link>
                  <button v-if="rental.can_return" type="button" class="management-button" :disabled="returningId !== null"
                          :aria-label="'Retourner la location ' + rental.id" @click="returnRental(rental)">
                    <i class="bi bi-arrow-return-left" aria-hidden="true"></i> {{ returningId === rental.id ? 'Retour en cours…' : 'Retourner' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { formatMoney } from '../money'
import { formatRentalDate, rentalSchedule, useRentalClock } from '../rentalTiming'
import { useAuthStore } from '../stores/auth'
import { useRentalStore } from '../stores/rental'

const rentalStore = useRentalStore()
const authStore = useAuthStore()
const personal = computed(() => !authStore.managesEquipment)
const rentals = computed(() => rentalStore.rentals)
const now = useRentalClock()
const scheduleByRental = computed(() => personal.value
  ? Object.fromEntries(rentals.value.map(rental => [rental.id, rentalSchedule(rental, now.value)]))
  : {})
const loading = computed(() => rentalStore.loading)
const loadError = ref('')
const returnError = ref('')
const returningId = ref(null)

async function loadRentals() {
  loadError.value = ''
  await rentalStore.fetchAll()
  loadError.value = rentalStore.error
}

onMounted(loadRentals)

const formatDate = date => date ? new Date(date).toLocaleDateString('fr-FR') : '—'

async function returnRental(rental) {
  if (returningId.value !== null || !confirm(`Retourner la location #${rental.id} ?`)) return

  returnError.value = ''
  returningId.value = rental.id
  try {
    await rentalStore.returnRental(rental.id)
    await loadRentals()
  } catch (failure) {
    returnError.value = failure.response?.data?.error || 'Impossible d’enregistrer le retour.'
  } finally {
    returningId.value = null
  }
}
</script>

<style scoped>
.rental-period { font-size: .85rem; }
</style>
