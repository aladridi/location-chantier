<template>
  <main class="management-page">
    <header class="management-heading">
      <h1>{{ isEdit ? 'Modifier le client' : 'Nouveau client' }}</h1>
      <router-link :to="{ name: 'clients' }" class="management-button">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> Clients
      </router-link>
    </header>

    <section class="management-panel management-section management-form" aria-labelledby="client-details-title">
        <h2 id="client-details-title" class="management-section-title">Coordonnées</h2>
        <div v-if="errors.general" class="alert alert-danger" role="alert">{{ errors.general }}</div>
        <p v-if="loadingClient" class="management-list-state" role="status">Chargement du client…</p>
        <form v-else-if="!loadFailed" @submit.prevent="saveClient">
          <div class="row g-3">
            <div class="col-md-6">
              <label for="first_name" class="form-label">Prénom *</label>
              <input
                  type="text"
                  class="form-control"
                  id="first_name"
                  v-model="form.first_name"
                  required
                  :class="{ 'is-invalid': errors.first_name }"
              >
              <div class="invalid-feedback" v-if="errors.first_name">{{ errors.first_name }}</div>
            </div>

            <div class="col-md-6">
              <label for="last_name" class="form-label">Nom *</label>
              <input
                  type="text"
                  class="form-control"
                  id="last_name"
                  v-model="form.last_name"
                  required
                  :class="{ 'is-invalid': errors.last_name }"
              >
              <div class="invalid-feedback" v-if="errors.last_name">{{ errors.last_name }}</div>
            </div>

            <div class="col-md-6">
              <label for="email" class="form-label">Email *</label>
              <input
                  type="email"
                  class="form-control"
                  id="email"
                  v-model="form.email"
                  required
                  :class="{ 'is-invalid': errors.email }"
              >
              <div class="invalid-feedback" v-if="errors.email">{{ errors.email }}</div>
            </div>

            <div class="col-md-6">
              <label for="phone" class="form-label">Téléphone</label>
              <input
                  type="tel"
                  class="form-control"
                  id="phone"
                  v-model="form.phone"
                  placeholder="01 23 45 67 89"
              >
            </div>

            <div class="col-md-6">
              <label for="company" class="form-label">Entreprise</label>
              <input
                  type="text"
                  class="form-control"
                  id="company"
                  v-model="form.company"
                  placeholder="Nom de l'entreprise (optionnel)"
              >
            </div>

            <div class="col-md-6">
              <label for="address" class="form-label">Adresse</label>
              <input
                  type="text"
                  class="form-control"
                  id="address"
                  v-model="form.address"
                  placeholder="Adresse (optionnel)"
              >
            </div>

            <div class="col-md-4">
              <label for="city" class="form-label">Ville</label>
              <input
                  type="text"
                  class="form-control"
                  id="city"
                  v-model="form.city"
                  placeholder="Ville"
              >
            </div>

            <div class="col-md-4">
              <label for="postal_code" class="form-label">Code postal</label>
              <input
                  type="text"
                  class="form-control"
                  id="postal_code"
                  v-model="form.postal_code"
                  placeholder="Code postal"
              >
            </div>

            <div class="col-12 management-form-actions">
              <button type="submit" class="management-action" :disabled="saving">
                <span v-if="saving" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                {{ isEdit ? 'Enregistrer les modifications' : 'Créer le client' }}
              </button>
              <router-link :to="{ name: 'clients' }" class="management-button">Annuler</router-link>
            </div>
          </div>
        </form>
    </section>
  </main>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useClientStore } from '../stores/client'

const route = useRoute()
const router = useRouter()
const clientStore = useClientStore()

const isEdit = computed(() => !!route.params.id)
const saving = ref(false)
const errors = ref({})
const loadingClient = ref(false)
const loadFailed = ref(false)

const form = ref({
  first_name: '',
  last_name: '',
  email: '',
  phone: '',
  company: '',
  address: '',
  city: '',
  postal_code: ''
})

onMounted(async () => {
  if (!isEdit.value) return
  loadingClient.value = true
  try {
    const item = await clientStore.fetchOne(Number(route.params.id))
    form.value = {
      first_name: item.first_name || '',
      last_name: item.last_name || '',
      email: item.email || '',
      phone: item.phone || '',
      company: item.company || '',
      address: item.address || '',
      city: item.city || '',
      postal_code: item.postal_code || ''
    }
  } catch (error) {
    loadFailed.value = true
    errors.value = { general: error.response?.data?.error || error.message }
  } finally {
    loadingClient.value = false
  }
})

const saveClient = async () => {
  errors.value = {}
  saving.value = true

  try {
    if (isEdit.value) {
      await clientStore.update(parseInt(route.params.id), form.value)
    } else {
      await clientStore.create(form.value)
    }
    router.push('/clients')
  } catch (error) {
    if (error.response?.data?.errors) {
      errors.value = error.response.data.errors
    } else {
      errors.value = { general: error.response?.data?.error || error.message }
    }
  } finally {
    saving.value = false
  }
}
</script>
