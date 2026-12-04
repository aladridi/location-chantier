<template>
  <section class="management-panel management-section" aria-labelledby="listing-title">
    <h2 id="listing-title" class="management-section-title">Annonce publique</h2>
    <p v-if="!listing && !error" role="status">Chargement de l’annonce…</p>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="saved" class="alert alert-success" role="status">Annonce enregistrée.</p>
    <form v-if="listing" @submit.prevent="save">
      <fieldset :disabled="saving">
        <label for="pickup-location" class="form-label">Ville ou secteur de retrait affiché dans le catalogue</label>
        <input id="pickup-location" v-model.trim="listing.pickup_location" class="form-control mb-3"
               maxlength="160" :required="listing.published">
        <EquipmentPickupPicker v-model:address="listing.pickup_address" :point="listing.pickup_point"
                               :disabled="saving" @update:point="setPickupPoint" />
        <div class="form-check mb-3">
          <input id="publish-pickup-point" v-model="listing.publish_pickup_point" class="form-check-input"
                 type="checkbox" :disabled="!listing.pickup_point">
          <label for="publish-pickup-point" class="form-check-label">Afficher le repère exact sur l’annonce publique</label>
        </div>
        <label for="listing-description" class="form-label">Description publique</label>
        <textarea id="listing-description" v-model.trim="listing.description" class="form-control mb-3"
                  rows="3" maxlength="5000"></textarea>
        <h3 class="listing-subtitle">Périodes indisponibles</h3>
        <p class="small text-muted">Le matériel redevient disponible à la date de fin.</p>
        <div v-for="(period, index) in listing.unavailable_periods" :key="index" class="row g-2 mb-2 align-items-end">
          <div class="col-sm">
            <label :for="'block-start-' + index" class="form-label">Début</label>
            <input :id="'block-start-' + index" v-model="period.start_date" class="form-control" type="date" required>
          </div>
          <div class="col-sm">
            <label :for="'block-end-' + index" class="form-label">Fin</label>
            <input :id="'block-end-' + index" v-model="period.end_date" class="form-control" type="date" required>
          </div>
          <div class="col-sm-auto">
            <button type="button" class="btn btn-outline-danger" @click="listing.unavailable_periods.splice(index, 1)">Retirer</button>
          </div>
        </div>
        <button type="button" class="management-button mb-3"
                @click="listing.unavailable_periods.push({ start_date: '', end_date: '' })">
          <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter une période
        </button>
        <div class="form-check mb-3">
          <input id="publish-listing" v-model="listing.published" class="form-check-input" type="checkbox">
          <label for="publish-listing" class="form-check-label">Publier dans le catalogue</label>
        </div>
        <div class="d-flex gap-3 flex-wrap align-items-center">
          <button type="submit" class="management-action">Enregistrer l’annonce</button>
          <router-link v-if="isPublished" :to="{ name: 'catalog.show', params: { id: equipmentId } }" class="listing-link">
            Voir l’annonce publiée
          </router-link>
        </div>
      </fieldset>
    </form>
  </section>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { catalogApi } from '../api/catalog'
import EquipmentPickupPicker from './EquipmentPickupPicker.vue'

const props = defineProps({ equipmentId: { type: String, required: true } })
const listing = ref(null)
const isPublished = ref(false)
const saving = ref(false)
const saved = ref(false)
const error = ref('')

onMounted(async () => {
  try {
    listing.value = await catalogApi.ownerListing(props.equipmentId)
    isPublished.value = listing.value.published
  } catch {
    error.value = 'Impossible de charger l’annonce.'
  }
})

function setPickupPoint(point) {
  listing.value.pickup_point = point
  if (!point) listing.value.publish_pickup_point = false
}

async function save() {
  saving.value = true
  saved.value = false
  error.value = ''
  try {
    listing.value = await catalogApi.saveListing(props.equipmentId, listing.value)
    isPublished.value = listing.value.published
    saved.value = true
  } catch (failure) {
    error.value = failure.response?.data?.error || 'Impossible d’enregistrer l’annonce.'
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.listing-subtitle { margin: 1.4rem 0 .4rem; font-size: 1rem; font-weight: 750; }
.listing-link { color: #654b0c; font-size: .88rem; font-weight: 700; text-underline-offset: .2em; }
.listing-link:hover { color: var(--ink); }
</style>
