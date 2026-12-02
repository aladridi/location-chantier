<template>
  <section aria-labelledby="owners-title">
    <h1 id="owners-title" class="h3 mb-4">Propriétaires</h1>
    <div class="card">
      <div v-if="loading" class="card-body" role="status">Chargement des propriétaires…</div>
      <div v-else-if="error" class="card-body">
        <p class="alert alert-danger" role="alert">{{ error }}</p>
        <button type="button" class="btn btn-outline-primary" @click="loadOwners(pagination.offset)">Réessayer</button>
      </div>
      <div v-else-if="owners.length === 0" class="card-body">Aucun propriétaire sur cette page.</div>
      <div v-else class="table-responsive">
        <table class="table table-striped align-middle mb-0">
          <thead>
            <tr>
              <th scope="col">Identifiant</th>
              <th scope="col">E-mail</th>
              <th scope="col" class="text-end">Équipements</th>
              <th scope="col">Compte</th>
              <th scope="col">Commission plateforme</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="owner in owners" :key="owner.id">
              <th scope="row" class="fw-normal">{{ owner.username }}</th>
              <td>{{ owner.email }}</td>
              <td class="text-end">{{ owner.equipment_count }}</td>
              <td>{{ owner.active ? 'Actif' : 'Désactivé' }}</td>
              <td>
                <form @submit.prevent="saveCommission(owner)">
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="input-group input-group-sm commission-input">
                      <input v-model="owner.commissionInput" type="number" min="0" max="100" step="0.01"
                             class="form-control" placeholder="À définir" :disabled="owner.savingCommission"
                             :aria-label="'Commission en pourcentage pour ' + owner.username"
                             @input="owner.commissionFeedback = ''">
                      <span class="input-group-text">%</span>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary" :disabled="owner.savingCommission">
                      Enregistrer
                    </button>
                  </div>
                  <p v-if="owner.commissionFeedback" class="small mb-0 mt-1"
                     :class="owner.commissionError ? 'text-danger' : 'text-success'"
                     :role="owner.commissionError ? 'alert' : 'status'">{{ owner.commissionFeedback }}</p>
                </form>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav v-if="!error && (pagination.offset > 0 || pagination.has_more)" class="card-footer d-flex gap-2"
           aria-label="Pages de propriétaires">
        <button type="button" class="btn btn-outline-secondary" :disabled="loading || pagination.offset === 0"
                @click="loadOwners(Math.max(0, pagination.offset - pagination.limit))">Précédent</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="loading || !pagination.has_more"
                @click="loadOwners(pagination.offset + pagination.limit)">Suivant</button>
      </nav>
    </div>
  </section>
</template>

<script setup>
import axios from 'axios'
import { onMounted, ref } from 'vue'

const owners = ref([])
const pagination = ref({ limit: 25, offset: 0, has_more: false })
const loading = ref(false)
const error = ref('')

async function loadOwners(offset = 0) {
  loading.value = true
  error.value = ''
  try {
    const { data } = await axios.get('/api/owners', { params: { offset } })
    owners.value = data.data.map(owner => ({
      ...owner,
      commissionInput: commissionInput(owner.commission_basis_points),
      savingCommission: false,
      commissionFeedback: '',
      commissionError: false
    }))
    pagination.value = data.pagination
  } catch (failure) {
    error.value = failure.response?.data?.error || 'Impossible de charger les propriétaires.'
  } finally {
    loading.value = false
  }
}

function commissionInput(basisPoints) {
  return basisPoints === null ? '' : String(basisPoints / 100)
}

async function saveCommission(owner) {
  const rate = owner.commissionInput === '' ? null : Math.round(Number(owner.commissionInput) * 100)
  owner.savingCommission = true
  owner.commissionFeedback = ''
  owner.commissionError = false
  try {
    const { data } = await axios.put(`/api/owners/${owner.id}/commission`, { commission_basis_points: rate })
    owner.commissionInput = commissionInput(data.data.commission_basis_points)
    owner.commissionFeedback = rate === null ? 'Commission à définir.' : 'Commission enregistrée.'
  } catch (failure) {
    owner.commissionError = true
    owner.commissionFeedback = failure.response?.data?.error || 'Impossible d’enregistrer la commission.'
  } finally {
    owner.savingCommission = false
  }
}

onMounted(() => loadOwners())
</script>


<style scoped>
.commission-input {
  width: 10rem;
}
</style>
