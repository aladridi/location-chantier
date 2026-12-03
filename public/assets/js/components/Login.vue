<template>
  <AuthLayout title="Connexion">
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>

    <form @submit.prevent="handleLogin">
      <div>
        <label for="identifier" class="form-label">E-mail ou nom d’utilisateur</label>
        <input id="identifier" v-model="form.identifier" type="text" class="form-control" autocomplete="username" required>
      </div>
      <div>
        <label for="password" class="form-label">Mot de passe</label>
        <input id="password" v-model="form.password" type="password" class="form-control" autocomplete="current-password" required>
      </div>
      <button type="submit" class="management-action" :disabled="loading">
        <span v-if="loading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        {{ loading ? 'Connexion…' : 'Se connecter' }}
      </button>
    </form>

    <template #footer>
      Pas encore de compte ?
      <router-link :to="{ name: 'register', query: { redirect: route.query.redirect } }">Créer un compte</router-link>
    </template>
  </AuthLayout>
</template>

<script setup>
import { ref } from 'vue'
import AuthLayout from './AuthLayout.vue'
import { useRoute, useRouter } from 'vue-router'
import { authDestination } from '../authNavigation'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const form = ref({
  identifier: '',
  password: ''
})

const loading = ref(false)
const error = ref(null)

const handleLogin = async () => {
  error.value = null
  loading.value = true

  try {
    await authStore.login(form.value.identifier, form.value.password)
    router.push(authDestination(route.query.redirect, authStore.isAdmin))
  } catch (err) {
    error.value = err
  } finally {
    loading.value = false
  }
}

</script>
