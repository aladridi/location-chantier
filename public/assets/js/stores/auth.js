import { defineStore } from 'pinia'
import axios from 'axios'

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        loading: false,
        error: null,
        isAuthenticated: false
    }),

    getters: {
        isAdmin: (state) => {
            return state.user?.roles?.includes('ROLE_ADMIN') || false
        },
        managesEquipment() {
            return this.isAdmin || this.user?.has_equipment === true
        },
        username: (state) => {
            return state.user?.username || ''
        },
        email: (state) => {
            return state.user?.email || ''
        }
    },

    actions: {
        async login(identifier, password) {
            this.loading = true
            this.error = null

            try {
                const response = await axios.post('/api/auth/login', {
                    identifier,
                    password
                })

                const data = response.data.data
                this.user = data.user
                this.isAuthenticated = true



                return data
            } catch (error) {
                this.error = error.response?.data?.error || error.message
                throw this.error
            } finally {
                this.loading = false
            }
        },

        async register(username, email, password, passwordConfirm) {
            this.loading = true
            this.error = null

            try {
                const response = await axios.post('/api/auth/register', {
                    username,
                    email,
                    password,
                    password_confirm: passwordConfirm
                })

                const data = response.data.data
                this.user = data.user
                this.isAuthenticated = true


                return data
            } catch (error) {
                this.error = error.response?.data?.error || error.message
                throw this.error
            } finally {
                this.loading = false
            }
        },

        async logout() {
            try {
                await axios.post('/api/auth/logout')
            } catch (error) {
                // Ignorer les erreurs de logout
            } finally {
                this.user = null
                this.isAuthenticated = false
            }
        },

        async checkAuth() {
            try {
                const response = await axios.get('/api/auth/me')
                this.user = response.data.data
                this.isAuthenticated = true
            } catch {
                this.user = null
                this.isAuthenticated = false
            }
        }
    }
})
