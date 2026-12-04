<template>
  <main :class="personal ? 'personal-page' : 'management-page'">
    <header :class="personal ? 'personal-heading' : 'management-heading'">
      <h1>Mon compte</h1>
      <router-link :to="{ name: 'rentals' }" :class="personal ? 'btn btn-outline-dark' : 'management-button'">
        {{ personal ? 'Mes locations' : 'Locations' }}
      </router-link>
    </header>
    <section :class="personal ? 'personal-card' : 'management-panel management-section'" aria-labelledby="account-details">
      <h2 id="account-details" :class="personal ? 'h5 mb-3' : 'management-section-title'">Mes informations</h2>
      <dl class="mb-0">
        <dt>Nom d’utilisateur</dt>
        <dd>{{ authStore.username }}</dd>
        <dt>Adresse e-mail</dt>
        <dd>{{ authStore.email }}</dd>
        <dt>Type de compte</dt>
        <dd class="mb-0">{{ accountType }}</dd>
      </dl>
    </section>
    <p v-if="personal" class="mt-4 mb-0">
      <router-link :to="{ name: 'equipment.create' }" class="link-dark">Proposer du matériel à la location</router-link>
    </p>
  </main>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'

const authStore = useAuthStore()
const personal = computed(() => !authStore.managesEquipment)
const accountType = computed(() => {
  if (authStore.isAdmin) return 'Administrateur'
  return authStore.managesEquipment ? 'Propriétaire' : 'Locataire'
})
</script>
