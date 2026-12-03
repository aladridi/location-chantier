<template>
  <AuthLayout title="Créer un compte">
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>

    <form @submit.prevent="handleRegister">
      <div>
        <label for="username" class="form-label">Nom d’utilisateur</label>
        <input id="username" v-model="form.username" type="text" class="form-control" autocomplete="username" required>
      </div>
      <div>
        <label for="email" class="form-label">E-mail</label>
        <input id="email" v-model="form.email" type="email" class="form-control" autocomplete="email" required>
      </div>
      <div>
        <label for="password" class="form-label">Mot de passe</label>
        <input id="password" v-model="form.password" type="password" class="form-control"
               autocomplete="new-password" aria-describedby="password-hint" required>
        <p id="password-hint" class="form-text mb-0">Au moins 8 caractères.</p>
      </div>
      <div>
        <label for="password_confirm" class="form-label">Confirmer le mot de passe</label>
        <input id="password_confirm" v-model="form.password_confirm" type="password" class="form-control"
               autocomplete="new-password" required>
      </div>
      <button type="submit" class="management-action" :disabled="loading">
        <span v-if="loading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        {{ loading ? 'Création du compte…' : 'Créer mon compte' }}
      </button>
    </form>

    <template #footer>
      Déjà un compte ?
      <router-link :to="{ name: 'login', query: { redirect: route.query.redirect } }">Se connecter</router-link>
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
  username: '',
  email: '',
  password: '',
  password_confirm: ''
})

const loading = ref(false)
const error = ref(null)

const handleRegister = async () => {
  error.value = null

  if (form.value.password !== form.value.password_confirm) {
    error.value = 'Les mots de passe ne correspondent pas'
    return
  }

  if (form.value.password.length < 8) {
    error.value = 'Le mot de passe doit faire au moins 8 caractères'
    return
  }

  loading.value = true

  try {
    await authStore.register(
        form.value.username,
        form.value.email,
        form.value.password,
        form.value.password_confirm
    )
    router.push(authDestination(route.query.redirect, authStore.isAdmin))
  } catch (err) {
    error.value = err
  } finally {
    loading.value = false
  }
}

</script>
