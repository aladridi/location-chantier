<template>
  <section class="management-panel management-section" aria-labelledby="registered-clients-title" :aria-busy="loading">
    <h2 id="registered-clients-title" class="management-section-title">Comptes inscrits en ligne</h2>
    <p v-if="loading" class="management-list-state" role="status">Chargement des comptes…</p>
    <div v-else-if="error" class="alert alert-danger mb-0">
      <p role="alert">{{ error }}</p>
      <button type="button" class="management-button" @click="loadAccounts()">Réessayer</button>
    </div>
    <p v-else-if="!accounts.length" class="management-list-state mb-0">
      {{ props.search ? 'Aucun compte ne correspond à la recherche.' : 'Aucun compte inscrit.' }}
    </p>
    <div v-else class="management-table-wrap">
      <table class="management-table" role="table" aria-label="Comptes inscrits en ligne">
        <thead role="rowgroup">
          <tr role="row">
            <th scope="col" role="columnheader">Nom d’utilisateur</th>
            <th scope="col" role="columnheader">E-mail</th>
            <th scope="col" role="columnheader">Inscription</th>
            <th scope="col" role="columnheader">Statut</th>
          </tr>
        </thead>
        <tbody role="rowgroup">
          <tr v-for="account in accounts" :key="account.id" role="row">
            <th scope="row" role="rowheader" class="management-row-title">{{ account.username }}</th>
            <td role="cell" data-label="E-mail" class="management-row-wide">{{ account.email }}</td>
            <td role="cell" data-label="Inscription">{{ account.created_at ? formatRegistrationDate(account.created_at) : '—' }}</td>
            <td role="cell" data-label="Statut">
              <span class="management-status" :class="{ active: account.active }">{{ account.active ? 'Actif' : 'Désactivé' }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <nav v-if="!loading && !error && (page.offset || page.has_more)" class="management-pagination" aria-label="Pages des comptes inscrits">
      <button type="button" class="management-button" :disabled="!page.offset"
              @click="loadAccounts(page.offset - page.limit)">Précédent</button>
      <button type="button" class="management-button" :disabled="!page.has_more"
              @click="loadAccounts(page.offset + page.limit)">Suivant</button>
    </nav>
  </section>
</template>

<script setup>
import axios from 'axios'
import { onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({ search: { type: String, default: '' } })
const accounts = ref([])
const loading = ref(true)
const error = ref('')
const page = ref({ offset: 0, has_more: false })
const dateFormatter = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' })
let requestedOffset = 0
let request

function formatRegistrationDate(date) {
  return dateFormatter.format(new Date(date.slice(0, 10) + 'T00:00:00'))
}

async function loadAccounts(offset = requestedOffset) {
  request?.abort()
  request = new AbortController()
  const { signal } = request
  requestedOffset = offset
  loading.value = true
  error.value = ''
  try {
    const { data } = await axios.get('/api/clients/accounts', { params: { search: props.search, offset }, signal })
    if (signal.aborted) return
    accounts.value = data.data
    page.value = data.pagination
  } catch (failure) {
    if (!signal.aborted) error.value = failure.response?.data?.error || 'Impossible de charger les comptes inscrits.'
  } finally {
    if (!signal.aborted) loading.value = false
  }
}

watch(() => props.search, () => loadAccounts(0), { immediate: true })
onBeforeUnmount(() => request?.abort())
</script>
