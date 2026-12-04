<template>
  <div class="catalog-map-preview">
    <div ref="mapElement" class="catalog-location-map" :class="{ 'is-picker': selectable && !disabled }"
         role="region" :aria-label="selectable ? 'Carte du point de retrait' : `Carte centrée sur ${place?.name}`"></div>
    <p v-if="tilesUnavailable" class="map-status" role="status">Le fond de carte est temporairement indisponible.</p>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { circleMarker, map, tileLayer } from 'leaflet'
import 'leaflet/dist/leaflet.css'

const props = defineProps({
  place: { type: Object, default: null },
  zoom: { type: Number, default: 12 },
  selectable: Boolean,
  disabled: Boolean
})
const emit = defineEmits(['select'])
const mapElement = ref(null)
const tilesUnavailable = ref(false)
let locationMap
let marker
let hasLoadedTile = false

function showPlace(place) {
  if (!place) {
    marker?.remove()
    return
  }
  const { latitude, longitude } = place
  const point = [latitude, longitude]
  locationMap.setView(point, props.selectable ? Math.max(locationMap.getZoom() ?? 0, 15) : props.zoom, { animate: false })
  marker.setLatLng(point).addTo(locationMap)
}

onMounted(() => {
  locationMap = map(mapElement.value, { scrollWheelZoom: false })
  marker = circleMarker([0, 0], {
    radius: 9, weight: 3, color: '#20231f', fillColor: '#ffd34e', fillOpacity: 1, interactive: false
  })
  if (props.place) showPlace(props.place)
  else locationMap.setView([25, 0], 2)

  tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }).on('tileload', () => {
    hasLoadedTile = true
    tilesUnavailable.value = false
  }).on('tileerror', () => {
    if (!hasLoadedTile) tilesUnavailable.value = true
  }).addTo(locationMap)

  if (props.selectable) {
    locationMap.on('click', event => {
      if (props.disabled) return
      const { lat, lng } = event.latlng.wrap()
      emit('select', { latitude: Number(lat.toFixed(7)), longitude: Number(lng.toFixed(7)) })
    })
  }
})

watch(() => props.place, showPlace)
onBeforeUnmount(() => locationMap?.remove())
</script>

<style scoped>
.catalog-location-map { z-index: 0; height: clamp(13rem, 26vw, 21rem); border-radius: .75rem; background: #eae9de; }
.catalog-location-map.is-picker { cursor: crosshair; }
.map-status { margin: .65rem 0 0; color: var(--catalog-muted); font-size: .85rem; }
</style>
