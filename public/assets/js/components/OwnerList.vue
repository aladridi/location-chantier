<template>
  <main class="management-page">
    <header class="management-heading">
      <h1>Propriétaires</h1>
    </header>

    <section class="management-panel management-section" aria-label="Comptes et commissions des propriétaires" :aria-busy="loading">
      <p v-if="loading" class="management-list-state" role="status">Chargement des propriétaires…</p>
      <div v-else-if="error" class="alert alert-danger">
        <p role="alert">{{ error }}</p>
        <button type="button" class="management-button" @click="loadOwners(pagination.offset)">Réessayer</button>
      </div>
      <div v-else-if="!owners.length" class="management-list-state">
        <i class="bi bi-inbox" aria-hidden="true"></i>
        <p>Aucun propriétaire sur cette page.</p>
      </div>
      <div v-else class="management-table-wrap">
        <table class="management-table" role="table" aria-label="Propriétaires">
          <thead role="rowgroup">
            <tr role="row">
              <th scope="col" role="columnheader">Identifiant</th>
              <th scope="col" role="columnheader">E-mail</th>
              <th scope="col" role="columnheader">Équipements</th>
              <th scope="col" role="columnheader">Compte</th>
              <th scope="col" role="columnheader">Commission plateforme</th>
            </tr>
          </thead>
          <tbody role="rowgroup">
            <tr v-for="owner in owners" :key="owner.id" role="row">
              <th scope="row" role="rowheader" class="management-row-title">{{ owner.username }}</th>
              <td role="cell" data-label="E-mail" class="management-row-wide">{{ owner.email }}</td>
              <td role="cell" data-label="Équipements">{{ owner.equipment_count }}</td>
              <td role="cell" data-label="Compte">
                <span class="management-status" :class="{ active: owner.active }">{{ owner.active ? 'Actif' : 'Désactivé' }}</span>
              </td>
              <td role="cell" data-label="Commission plateforme" class="management-row-footer">
                <form @submit.prevent="saveCommission(owner)">
                  <div class="management-table-actions">
                    <div class="input-group commission-input">
                      <input v-model="owner.commissionInput" type="number" min="0" max="100" step="0.01"
                             class="form-control" placeholder="À définir" :disabled="owner.savingCommission"
                             :aria-label="'Commission en pourcentage pour ' + owner.username"
                             @input="owner.commissionFeedback = ''">
                      <span class="input-group-text" aria-hidden="true">%</span>
                    </div>
                    <button type="submit" class="management-button" :disabled="owner.savingCommission">
                      {{ owner.savingCommission ? 'Enregistrement…' : 'Enregistrer' }}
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
      <nav v-if="!error && (pagination.offset > 0 || pagination.has_more)" class="management-pagination"
           aria-label="Pages de propriétaires">
        <button type="button" class="management-button" :disabled="loading || pagination.offset === 0"
                @click="loadOwners(Math.max(0, pagination.offset - pagination.limit))">
          <i class="bi bi-arrow-left" aria-hidden="true"></i> Précédent
        </button>
        <button type="button" class="management-button" :disabled="loading || !pagination.has_more"
                @click="loadOwners(pagination.offset + pagination.limit)">
          Suivant <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
      </nav>
    </section>
  </main>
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
.commission-input { width: min(100%, 8.5rem); }
.commission-input .form-control { min-height: 2.45rem; font-size: .85rem; }
.commission-input .input-group-text { border-color: #d9dbd0; background: #f5f5ee; color: var(--muted); font-size: .82rem; }
</style>
