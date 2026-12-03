<template>
  <main class="management-page">
    <header class="management-heading">
      <h1>Clients</h1>
      <router-link :to="{ name: 'client.create' }" class="management-action">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> Nouveau client
      </router-link>
    </header>

    <section class="management-panel management-section" aria-label="Liste des clients" :aria-busy="loading">
      <div class="client-search">
        <label for="client-search" class="form-label">Rechercher un client</label>
        <input id="client-search" v-model="search" type="search" class="form-control" placeholder="Nom, e-mail ou entreprise">
      </div>

      <p v-if="loading" class="management-list-state" role="status">Chargement des clients…</p>
      <div v-else-if="loadError" class="alert alert-danger mt-3">
        <p role="alert">{{ loadError }}</p>
        <button type="button" class="management-button" @click="loadClients">Réessayer</button>
      </div>
      <div v-else-if="!filteredClients.length" class="management-list-state">
        <i class="bi bi-inbox" aria-hidden="true"></i>
        <p>{{ search.trim() ? 'Aucun client ne correspond à la recherche.' : 'Aucun client enregistré.' }}</p>
      </div>
      <div v-else class="management-table-wrap">
        <table class="management-table" role="table" aria-label="Clients">
          <thead role="rowgroup">
            <tr role="row">
              <th scope="col" role="columnheader">Nom</th>
              <th scope="col" role="columnheader">E-mail</th>
              <th scope="col" role="columnheader">Téléphone</th>
              <th scope="col" role="columnheader">Entreprise</th>
              <th scope="col" role="columnheader">Actions</th>
            </tr>
          </thead>
          <tbody role="rowgroup">
            <tr v-for="client in filteredClients" :key="client.id" role="row">
              <th scope="row" role="rowheader" class="management-row-title">{{ clientName(client) }}</th>
              <td role="cell" data-label="E-mail" class="management-row-wide">{{ client.email }}</td>
              <td role="cell" data-label="Téléphone">{{ client.phone || '—' }}</td>
              <td role="cell" data-label="Entreprise">{{ client.company || '—' }}</td>
              <td role="cell" class="management-row-footer">
                <div class="management-table-actions">
                  <router-link :to="{ name: 'client.edit', params: { id: client.id } }" class="management-button" :aria-label="'Modifier ' + clientName(client)">
                    <i class="bi bi-pencil" aria-hidden="true"></i> Modifier
                  </router-link>
                  <button type="button" class="management-button action-danger" :aria-label="'Supprimer ' + clientName(client)"
                          title="Supprimer" @click="confirmDelete(client)">
                    <i class="bi bi-trash" aria-hidden="true"></i>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <dialog ref="deleteDialog" class="management-panel management-dialog" aria-labelledby="client-delete-title"
            @cancel="preventCloseWhileDeleting" @close="itemToDelete = null">
      <h2 id="client-delete-title" class="management-section-title">Supprimer ce client ?</h2>
      <p v-if="itemToDelete">La suppression de <strong>{{ clientName(itemToDelete) }}</strong> est définitive.</p>
      <p v-if="deleteError" class="alert alert-danger" role="alert">{{ deleteError }}</p>
      <div class="management-form-actions">
        <button type="button" class="management-button" autofocus :disabled="deleting" @click="deleteDialog.close()">Annuler</button>
        <button type="button" class="btn btn-danger" :disabled="deleting" @click="deleteClient">
          {{ deleting ? 'Suppression…' : 'Supprimer' }}
        </button>
      </div>
    </dialog>
  </main>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useClientStore } from '../stores/client'

const clientStore = useClientStore()
const loading = computed(() => clientStore.loading)
const loadError = ref('')
const search = ref('')
const clientName = client => client.full_name || [client.first_name, client.last_name].filter(Boolean).join(' ')
const filteredClients = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('fr')
  if (!term) return clientStore.clients
  return clientStore.clients.filter(client =>
    [clientName(client), client.email, client.company].some(value => value?.toLocaleLowerCase('fr').includes(term))
  )
})

const itemToDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteDialog = ref(null)

async function loadClients() {
  loadError.value = ''
  try {
    await clientStore.fetchAll()
  } catch {
    loadError.value = clientStore.error || 'Impossible de charger les clients.'
  }
}

async function confirmDelete(client) {
  itemToDelete.value = client
  deleteError.value = ''
  await nextTick()
  deleteDialog.value.showModal()
}

function preventCloseWhileDeleting(event) {
  if (deleting.value) event.preventDefault()
}

async function deleteClient() {
  if (!itemToDelete.value || deleting.value) return

  deleting.value = true
  deleteError.value = ''
  try {
    await clientStore.delete(itemToDelete.value.id)
    deleteDialog.value?.close()
  } catch {
    deleteError.value = clientStore.error || 'Impossible de supprimer ce client.'
  } finally {
    deleting.value = false
  }
}

onMounted(loadClients)
</script>

<style scoped>
.client-search { max-width: 25rem; margin-bottom: 1.15rem; }
</style>
