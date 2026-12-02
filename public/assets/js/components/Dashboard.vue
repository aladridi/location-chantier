<template>
  <div>
    <h1 class="h3 mb-4"><i class="bi bi-speedometer2 me-2"></i>Dashboard</h1>

    <div class="row g-4 mb-4">
      <div class="col-md-4" v-for="stat in stats" :key="stat.label">
        <div class="card" :class="stat.colorClass">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center">
              <div>
                <h6 class="card-title mb-2">{{ stat.label }}</h6>
                <h2 class="mb-0">{{ stat.value }}</h2>
              </div>
              <i class="bi fs-1 opacity-50" :class="stat.icon"></i>
            </div>
            <small class="text-white-50" v-if="stat.subtext">
              <i class="bi me-1" :class="stat.subIcon"></i> {{ stat.subtext }}
            </small>
          </div>
        </div>
      </div>
    </div>

    <section class="mb-4" aria-labelledby="booking-amounts-title">
      <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
        <h2 id="booking-amounts-title" class="h5 mb-0">Montants des réservations</h2>
        <div class="d-flex align-items-center gap-2">
          <label for="dashboard-currency">Devise</label>
          <select id="dashboard-currency" v-model="currency" class="form-select form-select-sm">
            <option value="TND">TND</option>
            <option value="EUR">EUR</option>
          </select>
        </div>
      </div>
      <div class="row g-3">
        <div v-for="metric in bookingMetrics" :key="metric.label" class="col-md-4">
          <div class="card h-100">
            <div class="card-body">
              <div class="text-muted mb-2">{{ metric.label }}</div>
              <div class="fs-4 fw-semibold">{{ metric.value }}</div>
            </div>
          </div>
        </div>
      </div>
      <p v-if="bookingsWithoutCommission" class="small mb-0 mt-2">
        {{ bookingsWithoutCommission }} {{ bookingsWithoutCommission === 1 ? 'réservation sans taux enregistré' : 'réservations sans taux enregistré' }}.
        Le volume inclut ces réservations. La répartition utilise les taux enregistrés.
      </p>
    </section>

    <div class="row g-4">
      <div class="col-md-8">
        <div class="card">
          <div class="card-header bg-white">
            <h5 class="card-title mb-0"><i class="bi bi-graph-up me-2"></i>Montants par mois de réservation</h5>
          </div>
          <div class="card-body">
            <canvas ref="revenueChart" height="250" role="img" aria-label="Volume réservé et commissions prévues par mois"></canvas>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card">
          <div class="card-header bg-white">
            <h5 class="card-title mb-0"><i class="bi bi-list-task me-2"></i>Locations récentes</h5>
          </div>
          <div class="card-body p-0">
            <div class="list-group list-group-flush">
              <router-link
                  v-for="rental in recentRentals"
                  :key="rental.id"
                  :to="'/rentals/' + rental.id"
                  class="list-group-item list-group-item-action"
              >
                <div class="d-flex w-100 justify-content-between">
                  <h6 class="mb-1">{{ rental.equipment_name }}</h6>
                  <small>{{ rental.status_label }}</small>
                </div>
                <p class="mb-1 small">{{ rental.client_name }}</p>
                <small>{{ rental.date_range }}</small>
              </router-link>
              <div v-if="recentRentals.length === 0" class="list-group-item text-center text-muted py-4">
                <i class="bi bi-inbox fs-4 d-block mb-2"></i>
                Aucune location récente
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { useEquipmentStore } from '../stores/equipment'
import { useRentalStore } from '../stores/rental'
import Chart from 'chart.js/auto'
import { formatMoney, minorPerUnit } from '../money'

const equipmentStore = useEquipmentStore()
const rentalStore = useRentalStore()

const stats = ref([])
const recentRentals = ref([])
const revenueChart = ref(null)
const currency = ref('TND')
let chartInstance = null

onMounted(async () => {
  await Promise.all([
    equipmentStore.fetchStats(),
    rentalStore.fetchStats(currency.value),
    rentalStore.fetchRecent(5),
    rentalStore.fetchMonthlyBookingAmounts(currency.value)
  ])

  const equipmentStats = equipmentStore.stats
  const rentalStats = rentalStore.stats

  stats.value = [
    {
      label: 'Total Équipements',
      value: equipmentStats.total || 0,
      icon: 'bi-tools',
      colorClass: 'bg-primary text-white',
      subtext: `${equipmentStats.available || 0} disponibles`,
      subIcon: 'bi-check-circle'
    },
    {
      label: 'Locations Actives',
      value: rentalStats.active || 0,
      icon: 'bi-clock',
      colorClass: 'bg-success text-white',
      subtext: `${rentalStats.overdue || 0} en retard`,
      subIcon: 'bi-exclamation-triangle'
    },
    {
      label: 'Maintenance',
      value: equipmentStats.needs_maintenance || 0,
      icon: 'bi-gear',
      colorClass: 'bg-danger text-white',
      subtext: 'Nécessite une attention',
      subIcon: 'bi-clock'
    }
  ]

  recentRentals.value = rentalStore.recent || []
})

const matchingStats = computed(() => rentalStore.stats.currency === currency.value ? rentalStore.stats : {})
const bookingsWithoutCommission = computed(() => Number(matchingStats.value.bookings_without_commission || 0))
const displayMinorAmount = amount => formatMoney(amount / minorPerUnit(currency.value), currency.value)

const bookingMetrics = computed(() => {
  const stats = matchingStats.value
  const hasBookingTotals = stats.booking_amount_minor !== undefined
  const canShowSplit = hasBookingTotals
    && (bookingsWithoutCommission.value === 0 || Number(stats.confirmed_bookings) > bookingsWithoutCommission.value)
  return [
    { label: 'Volume réservé', value: hasBookingTotals ? displayMinorAmount(stats.booking_amount_minor) : '—' },
    { label: 'Commissions prévues', value: canShowSplit ? displayMinorAmount(stats.platform_commission_minor) : '—' },
    { label: 'Part des propriétaires', value: canShowSplit ? displayMinorAmount(stats.owner_share_minor) : '—' }
  ]
})

const createChart = () => {
  if (chartInstance) {
    chartInstance.destroy()
    chartInstance = null
  }

  const monthlyData = rentalStore.monthlyBookingAmounts
  if (monthlyData[0]?.currency !== currency.value) return

  const labels = monthlyData.map(item => item.month)
  const commissionAmounts = monthlyData.map(item =>
    Number(item.bookings_without_commission) > 0
      && Number(item.bookings_without_commission) === Number(item.confirmed_bookings)
      ? null
      : Number(item.platform_commission_minor) / minorPerUnit(currency.value)
  )

  if (revenueChart.value) {
    chartInstance = new Chart(revenueChart.value, {
      type: 'bar',
      data: {
        labels: labels,
        datasets: [
          {
            label: 'Volume réservé',
            data: monthlyData.map(item => Number(item.booking_amount_minor) / minorPerUnit(currency.value)),
            backgroundColor: 'rgba(13, 110, 253, 0.7)'
          },
          {
            label: 'Commissions prévues',
            data: commissionAmounts,
            backgroundColor: 'rgba(25, 135, 84, 0.8)'
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            ticks: {
              callback: (value) => formatMoney(value, currency.value)
            }
          }
        }
      }
    })
  }
}
watch(currency, async (selected) => {
  await Promise.all([rentalStore.fetchStats(selected), rentalStore.fetchMonthlyBookingAmounts(selected)])
})
watch([() => rentalStore.monthlyBookingAmounts, currency], createChart, { flush: 'post' })
onBeforeUnmount(() => chartInstance?.destroy())
</script>