<template>
  <main class="management-page">
    <header class="management-heading">
      <div>
        <h1>Aide sur l’accueil</h1>
        <p>Modifiez la section d’aide affichée sur l’accueil du catalogue.</p>
      </div>
      <router-link :to="{ name: 'catalog' }" class="management-button">Voir le catalogue</router-link>
    </header>

    <section class="management-panel management-section" aria-label="Configuration de la section d’aide">
      <p v-if="loading" role="status">Chargement des réglages…</p>
      <div v-else-if="!settings">
        <p class="alert alert-danger" role="alert">{{ error }}</p>
        <button type="button" class="management-button" @click="load">Réessayer</button>
      </div>
      <form v-else @submit.prevent="save" @input="success = ''">
        <fieldset :disabled="saving" class="settings-fields">
          <label class="form-check">
            <input v-model="settings.enabled" class="form-check-input" type="checkbox">
            <span class="form-check-label">Afficher la section sur l’accueil</span>
          </label>

          <label>
            <span class="form-label d-block">Titre de la section</span>
            <input v-model.trim="settings.title" class="form-control" maxlength="100" required>
          </label>
          <label>
            <span class="form-label d-block">Introduction</span>
            <textarea v-model.trim="settings.description" class="form-control" maxlength="250" rows="2"></textarea>
          </label>

          <fieldset v-for="(card, index) in settings.cards" :key="index" class="card-fields">
            <legend>Carte {{ index + 1 }}</legend>
            <label>
              <span class="form-label d-block">Titre</span>
              <input v-model.trim="card.title" class="form-control" maxlength="80" required>
            </label>
            <label>
              <span class="form-label d-block">Icône</span>
              <select v-model="card.icon" class="form-select">
                <option v-for="(label, icon) in icons" :key="icon" :value="icon">{{ label }}</option>
              </select>
            </label>
            <label class="card-full-width">
              <span class="form-label d-block">Description</span>
              <textarea v-model.trim="card.description" class="form-control" maxlength="200" rows="2"></textarea>
            </label>
            <label>
              <span class="form-label d-block">Libellé du bouton</span>
              <input v-model.trim="card.label" class="form-control" maxlength="50" :required="!!card.href">
            </label>
            <div>
              <label>
                <span class="form-label d-block">Destination</span>
                <input v-model.trim="card.href" class="form-control" maxlength="500" :required="!!card.label"
                       :aria-describedby="`support-link-help-${index}`">
              </label>
              <span :id="`support-link-help-${index}`" class="form-text d-block">
                Chemin interne (/rentals), adresse HTTPS, lien mailto: ou tel:.
              </span>
            </div>
            <div class="card-full-width">
              <button type="button" class="management-button" :aria-label="`Retirer la carte ${index + 1}`"
                      @click="settings.cards.splice(index, 1); success = ''">Retirer la carte</button>
            </div>
          </fieldset>

          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="management-button" :disabled="settings.cards.length >= 4" @click="addCard">
              <i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter une carte
            </button>
            <button type="submit" class="management-action">
              {{ saving ? 'Enregistrement…' : 'Enregistrer' }}
            </button>
          </div>
        </fieldset>
        <p v-if="error" class="alert alert-danger mt-3 mb-0" role="alert">{{ error }}</p>
        <p v-if="success" class="alert alert-success mt-3 mb-0" role="status">{{ success }}</p>
      </form>
    </section>
  </main>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { homeSupportApi } from '../api/homeSupport'

const icons = {
  search: 'Recherche',
  'geo-alt': 'Lieu de retrait',
  headset: 'Assistance téléphonique',
  'calendar-check': 'Réservation',
  envelope: 'E-mail',
  'shield-check': 'Garantie',
  tools: 'Matériel'
}

const settings = ref(null)
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref('')

onMounted(load)

async function load() {
  loading.value = true
  error.value = ''
  try {
    settings.value = await homeSupportApi.loadSettings()
  } catch (failure) {
    error.value = failure.response?.data?.error || 'Impossible de charger les réglages.'
  } finally {
    loading.value = false
  }
}

function addCard() {
  settings.value.cards.push({ icon: 'headset', title: '', description: '', label: '', href: '' })
  success.value = ''
}

async function save() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    settings.value = await homeSupportApi.saveSettings(settings.value)
    success.value = 'Les réglages ont été enregistrés.'
  } catch (failure) {
    error.value = failure.response?.data?.error || 'Impossible d’enregistrer les réglages.'
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.settings-fields, .card-fields { display: grid; min-width: 0; gap: 1rem; }
.card-fields {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  padding: 1rem;
  border: 1px solid #dedfd5;
  border-radius: .75rem;
}
.card-fields legend { float: none; width: auto; margin: 0; padding-inline: .35rem; font-size: 1rem; font-weight: 750; }
.card-fields label { display: block; }
.card-full-width { grid-column: 1 / -1; }
@media (max-width: 575.98px) {
  .card-fields { grid-template-columns: 1fr; }
}
</style>
