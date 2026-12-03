<template>
  <div class="catalog-map-preview">
    <div ref="mapElement" class="catalog-location-map" role="region" :aria-label="`Carte centrée sur ${place.name}`"></div>
    <p v-if="tilesUnavailable" class="map-status" role="status">Le fond de carte est temporairement indisponible.</p>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { circleMarker, map, tileLayer } from 'leaflet'
import 'leaflet/dist/leaflet.css'

const props = defineProps({ place: { type: Object, required: true } })
const mapElement = ref(null)
const tilesUnavailable = ref(false)
let locationMap
let marker
let hasLoadedTile = false

function showPlace({ latitude, longitude }) {
  const point = [latitude, longitude]
  locationMap.setView(point, 12, { animate: false })
  marker.setLatLng(point)
}

onMounted(() => {
  locationMap = map(mapElement.value, { scrollWheelZoom: false })
  tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }).on('tileload', () => {
    hasLoadedTile = true
    tilesUnavailable.value = false
  }).on('tileerror', () => {
    if (!hasLoadedTile) tilesUnavailable.value = true
  }).addTo(locationMap)

  marker = circleMarker([props.place.latitude, props.place.longitude], {
    radius: 9, weight: 3, color: '#20231f', fillColor: '#ffd34e', fillOpacity: 1, interactive: false
  }).addTo(locationMap)
  showPlace(props.place)
})

watch(() => props.place, showPlace)
onBeforeUnmount(() => locationMap?.remove())
</script>

<style scoped>
.catalog-location-map { z-index: 0; height: clamp(13rem, 26vw, 21rem); border-radius: .75rem; background: #eae9de; }
.map-status { margin: .65rem 0 0; color: var(--catalog-muted); font-size: .85rem; }
</style>
