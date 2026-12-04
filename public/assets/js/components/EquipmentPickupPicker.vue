<template>
  <div class="mb-3">
    <label for="pickup-address" class="form-label">Adresse exacte de retrait</label>
    <div class="input-group">
      <input id="pickup-address" :value="address" class="form-control" maxlength="255"
             aria-describedby="pickup-address-help" @input="editAddress" @keydown.enter="search">
      <button type="button" class="btn btn-outline-secondary" :disabled="address.trim().length < 3"
              @click="search">Rechercher</button>
    </div>
    <p id="pickup-address-help" class="form-text mb-2">
      Adresse privée. Recherchez une adresse ou cliquez sur la carte pour placer le repère.
    </p>
    <p v-if="status" role="status" class="small mb-2">{{ status }}</p>
    <ul v-if="results.length" class="list-group mb-2" aria-label="Adresses trouvées">
      <li v-for="(result, index) in results" :key="index" class="list-group-item p-0">
        <button type="button" class="btn btn-light w-100 text-start" @click="selectAddress(result)">
          {{ result.address }}
        </button>
      </li>
    </ul>
    <CatalogLocationMap :place="point" :disabled="disabled" selectable @select="selectPoint" />
    <div v-if="point" class="d-flex flex-wrap gap-2 align-items-center mt-2">
      <span class="small" role="status">Point de retrait {{ point.latitude.toFixed(5) }}, {{ point.longitude.toFixed(5) }}</span>
      <button type="button" class="btn btn-sm btn-outline-secondary" @click="clearPoint">Retirer le repère</button>
    </div>
    <button v-if="suggestedAddress" type="button" class="btn btn-sm btn-outline-secondary text-start mt-2"
            @click="useSuggestedAddress">Utiliser « {{ suggestedAddress }} »</button>
  </div>
</template>

<script setup>
import { defineAsyncComponent, onBeforeUnmount, ref, watch } from 'vue'
import { findAddresses, findAddressAt } from '../api/geocoding'

const CatalogLocationMap = defineAsyncComponent(() => import('./CatalogLocationMap.vue'))
const props = defineProps({ disabled: Boolean })
const address = defineModel('address', { type: String, required: true })
const point = defineModel('point', { type: Object, default: null })
const results = ref([])
const suggestedAddress = ref('')
const status = ref('')
let lookup

function resetLookup() {
  lookup?.abort()
  results.value = []
  suggestedAddress.value = ''
  status.value = ''
}

function editAddress(event) {
  resetLookup()
  address.value = event.target.value
}

async function search(event) {
  if (event.isComposing) return
  if (event.type === 'keydown') event.preventDefault()
  if (props.disabled || address.value.trim().length < 3) return
  resetLookup()
  const { signal } = lookup = new AbortController()
  status.value = 'Recherche en cours…'
  try {
    const matches = await findAddresses(address.value.trim(), signal)
    if (signal.aborted) return
    results.value = matches
    status.value = matches.length ? '' : 'Aucune adresse trouvée. Vous pouvez choisir un point sur la carte.'
  } catch {
    if (!signal.aborted) status.value = 'La recherche est indisponible. Vous pouvez saisir l’adresse et choisir un point sur la carte.'
  }
}

function selectAddress(result) {
  resetLookup()
  address.value = result.address
  point.value = { latitude: result.latitude, longitude: result.longitude }
}

async function selectPoint(coordinates) {
  resetLookup()
  point.value = coordinates
  const { signal } = lookup = new AbortController()
  status.value = 'Recherche de l’adresse du repère…'
  try {
    const match = await findAddressAt(coordinates, signal)
    if (signal.aborted) return
    suggestedAddress.value = match
    status.value = match ? '' : 'Aucune adresse trouvée à proximité du repère. Vous pouvez la saisir.'
  } catch {
    if (!signal.aborted) status.value = 'Impossible de rechercher l’adresse du repère. Vous pouvez la saisir.'
  }
}

function useSuggestedAddress() {
  address.value = suggestedAddress.value
  resetLookup()
}

function clearPoint() {
  resetLookup()
  point.value = null
}

watch(() => props.disabled, disabled => {
  if (disabled) resetLookup()
})
onBeforeUnmount(() => lookup?.abort())
</script>
