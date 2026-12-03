import { defineStore } from 'pinia'
import axios from 'axios'

export const useRentalStore = defineStore('rental', {
    state: () => ({
        rentals: [],
        stats: {},
        recent: [],
        monthlyBookingAmounts: [],
        loading: false,
        error: null
    }),

    actions: {
        async fetchAll() {
            this.error = null
            this.loading = true
            try {
                const response = await axios.get('/api/rentals')
                this.rentals = response.data.data || []
            } catch (error) {
                this.error = error.response?.status === 401
                    ? 'Ta session a expiré. Reconnecte-toi pour consulter les locations.'
                    : error.response?.data?.error || 'Impossible de charger les locations.'
            } finally {
                this.loading = false
            }
        },

        async fetchOne(id) {
            const response = await axios.get('/api/rentals/' + id)
            return response.data.data
        },

        async simulatePayment(id, outcome) {
            const response = await axios.post('/api/rentals/' + id + '/test-payment', { outcome })
            return response.data.data
        },

        async fetchStats(currency = 'EUR') {
            try {
                const response = await axios.get('/api/rentals/stats', { params: { currency } })
                this.stats = response.data.data || {}
            } catch (error) {
                console.error('Error fetching stats:', error)
            }
        },

        async fetchRecent(limit = 5) {
            try {
                const response = await axios.get(`/api/rentals/recent?limit=${limit}`)
                this.recent = response.data.data || []
            } catch (error) {
                console.error('Error fetching recent rentals:', error)
            }
        },

        async fetchEndingSoon() {
            const response = await axios.get('/api/rentals/ending-soon')
            return response.data.data
        },

        async fetchMonthlyBookingAmounts(currency = 'EUR') {
            try {
                const response = await axios.get('/api/rentals/monthly-bookings', { params: { currency } })
                this.monthlyBookingAmounts = response.data.data || []
            } catch (error) {
                console.error('Error fetching monthly booking amounts:', error)
            }
        },

        async create(data) {
            this.loading = true
            try {
                const response = await axios.post('/api/rentals', data)
                this.rentals.push(response.data.data.rental)
                return response.data
            } catch (error) {
                this.error = error.response?.data?.error || error.message
                throw error
            } finally {
                this.loading = false
            }
        },

        async returnRental(id) {
            try {
                const response = await axios.post(`/api/rentals/${id}/return`)
                return response.data
            } catch (error) {
                this.error = error.response?.data?.error || error.message
                throw error
            }
        }
    }
})
